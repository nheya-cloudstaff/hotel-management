<?php

namespace App\Services\Suitescape;

use App\Enums\BookingSource;
use App\Enums\InboundResult;
use App\Enums\ReservationAction;
use App\Enums\ReservationStatus;
use App\Enums\SyncEventType;
use App\Enums\SyncStatus;
use App\Models\ActivityLog;
use App\Models\Guest;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\SyncEvent;
use App\Services\ReservationGuard;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Applies a Suitescape PH reservation event (stored on a SyncEvent) with the same availability, locking and
 * folio rules as front-desk bookings. Conflicts are recorded as Retry required instead of overbooking.
 */
class InboundReservationProcessor
{
    public function __construct(private ReservationGuard $guard) {}

    public function process(SyncEvent $event): InboundResult
    {
        $data = $event->payload['reservation'];
        $event->increment('attempts');

        try {
            [$result, $log] = DB::transaction(function () use ($event, $data) {
                [$result, $log] = match ($event->event) {
                    SyncEventType::ReservationCreated => $this->create($event, $data),
                    SyncEventType::ReservationModified => $this->modify($event, $data),
                    SyncEventType::ReservationCancelled => $this->cancel($event, $data),
                };

                // Marked synced in the same transaction, so a concurrent older event sees it under the reservation lock.
                $event->update(['status' => SyncStatus::Synced, 'last_error' => null, 'synced_at' => now()]);

                return [$result, $log];
            }, ReservationGuard::ATTEMPTS);
        } catch (InboundConflict $conflict) {
            return $this->fail($event, $conflict->getMessage());
        } catch (UniqueConstraintViolationException $e) {
            // Only a created event whose reservation now exists is a duplicate; any other unique clash means nothing was applied, so it must stay retryable.
            if ($event->event === SyncEventType::ReservationCreated
                && Reservation::where('external_reference', $data['external_reference'])->exists()) {
                $event->update(['status' => SyncStatus::Synced, 'last_error' => null, 'synced_at' => now()]);
                ActivityLog::record(null, $this->describe($event).' was already applied.');

                return InboundResult::Duplicate;
            }

            report($e);

            return $this->fail($event, 'A concurrent update got in the way. Retry the sync.');
        } catch (Throwable $e) {
            report($e);
            $this->fail($event, 'The event could not be processed.');

            throw $e;
        }

        ActivityLog::record(null, $log);

        return $result;
    }

    /**
     * @param  array<string, string>  $data
     * @return array{0: InboundResult, 1: string}
     */
    private function create(SyncEvent $event, array $data): array
    {
        if (Reservation::where('external_reference', $data['external_reference'])->exists()) {
            return [InboundResult::Duplicate, $this->describe($event).' was already applied.'];
        }

        $room = $this->freeRoom($this->roomType($data['listing_id']), $data);

        $reservation = Guest::findOrCreateByName($data['guest_name'])->reservations()->create([
            'room_id' => $room->id,
            'check_in' => $data['check_in'],
            'check_out' => $data['check_out'],
            'source' => BookingSource::Suitescape,
            'external_reference' => $data['external_reference'],
            'status' => ReservationStatus::Confirmed,
        ]);
        $reservation->postRoomCharge();

        return [InboundResult::Synced, "Suitescape PH reservation received for {$data['guest_name']} ({$this->stay($room, $data)})."];
    }

    /**
     * @param  array<string, string>  $data
     * @return array{0: InboundResult, 1: string}
     */
    private function modify(SyncEvent $event, array $data): array
    {
        $id = $this->lockedId($data['external_reference']);

        // Checked before the lifecycle rule: an old change retried after a newer cancel must settle, not fail forever.
        if ($this->supersededBy($event)) {
            return [InboundResult::Superseded, $this->describe($event).' was skipped: a newer event has already been applied.'];
        }

        $reservation = $this->lockFor($id, ReservationAction::Edit);

        $room = $this->freeRoom($this->roomType($data['listing_id']), $data, $reservation);

        $reservation->update([
            'guest_id' => Guest::findOrCreateByName($data['guest_name'])->id,
            'room_id' => $room->id,
            'check_in' => $data['check_in'],
            'check_out' => $data['check_out'],
        ]);
        $reservation->postRoomCharge();

        return [InboundResult::Synced, "Suitescape PH reservation updated for {$data['guest_name']} ({$this->stay($room, $data)})."];
    }

    /**
     * @param  array<string, string>  $data
     * @return array{0: InboundResult, 1: string}
     */
    private function cancel(SyncEvent $event, array $data): array
    {
        $id = $this->lockedId($data['external_reference']);

        if ($this->supersededBy($event)) {
            return [InboundResult::Superseded, $this->describe($event).' was skipped: a newer event has already been applied.'];
        }

        if (Reservation::whereKey($id)->value('status') === ReservationStatus::Cancelled->value) {
            return [InboundResult::Duplicate, $this->describe($event).' was already applied.'];
        }

        $reservation = $this->lockFor($id, ReservationAction::Cancel);

        $reservation->update(['status' => ReservationStatus::Cancelled]);
        $reservation->removeRoomCharge();

        return [InboundResult::Synced, "Suitescape PH reservation cancelled for {$reservation->guest->name} (room {$reservation->room->number})."];
    }

    /**
     * True when a newer inbound event for the same reservation has already been applied, so this older one
     * (typically a retried conflict) must not overwrite it. Called while holding the reservation lock, with a
     * locking read so it sees events committed by whoever held the lock before. Order is arrival order.
     */
    private function supersededBy(SyncEvent $event): bool
    {
        return SyncEvent::where('direction', SyncEvent::INBOUND)
            ->where('external_reference', $event->external_reference)
            ->where('id', '>', $event->id)
            ->where('status', SyncStatus::Synced)
            ->sharedLock()
            ->exists();
    }

    private function roomType(string $listingId): RoomType
    {
        return RoomType::where('listing_id', $listingId)->first()
            ?? throw new InboundConflict("Listing {$listingId} is not mapped to a room type.");
    }

    /**
     * The current room when it still fits, otherwise the first free room of the type by number. Each candidate is
     * locked and checked through ReservationGuard::lockRoom, exactly as front-desk bookings are.
     *
     * @param  array<string, string>  $data
     */
    private function freeRoom(RoomType $roomType, array $data, ?Reservation $current = null): Room
    {
        $candidates = $roomType->rooms()->orderBy('number')->pluck('id');

        if ($current !== null && $candidates->contains($current->room_id)) {
            $candidates = $candidates->reject(fn (int $id) => $id === $current->room_id)->prepend($current->room_id);
        }

        foreach ($candidates as $roomId) {
            try {
                return $this->guard->lockRoom($roomId, $data['check_in'], $data['check_out'], $current?->id);
            } catch (ValidationException) {
                continue;
            }
        }

        throw new InboundConflict("No {$roomType->name} room is free for {$this->dates($data)}.");
    }

    /**
     * The reservation's id, locked FOR UPDATE as the transaction's first read of it (no stale snapshot).
     * The property row is share-locked before it, keeping the property → reservation → room lock order.
     */
    private function lockedId(string $externalReference): int
    {
        $this->guard->holdBusinessDate();

        return Reservation::where('external_reference', $externalReference)->lockForUpdate()->value('id')
            ?? throw new InboundConflict("Reservation {$externalReference} is not known.");
    }

    /**
     * Apply the front desk's lifecycle rule (Reservation::blocker) through ReservationGuard::lockFor.
     */
    private function lockFor(int $id, ReservationAction $action): Reservation
    {
        $reservation = Reservation::findOrFail($id);

        try {
            return $this->guard->lockFor($reservation, $action);
        } catch (ValidationException $e) {
            throw new InboundConflict("Reservation {$reservation->external_reference}: {$e->validator->errors()->first('reservation')}");
        }
    }

    private function fail(SyncEvent $event, string $reason): InboundResult
    {
        $event->update(['status' => SyncStatus::RetryRequired, 'last_error' => mb_substr($reason, 0, 500)]);
        ActivityLog::record(null, $this->describe($event)." needs a retry: {$reason}");

        return InboundResult::RetryRequired;
    }

    private function describe(SyncEvent $event): string
    {
        $data = $event->payload['reservation'];

        return "Suitescape PH {$event->event->value} for {$data['guest_name']} ({$data['external_reference']})";
    }

    /**
     * @param  array<string, string>  $data
     */
    private function stay(Room $room, array $data): string
    {
        return "room {$room->number}, {$this->dates($data)}";
    }

    /**
     * @param  array<string, string>  $data
     */
    private function dates(array $data): string
    {
        return CarbonImmutable::parse($data['check_in'])->format('M j').' – '.CarbonImmutable::parse($data['check_out'])->format('M j');
    }
}
