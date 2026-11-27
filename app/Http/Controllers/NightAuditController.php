<?php

namespace App\Http\Controllers;

use App\Enums\ReservationAction;
use App\Enums\ReservationStatus;
use App\Http\Requests\CloseBusinessDateRequest;
use App\Models\ActivityLog;
use App\Models\DailyReport;
use App\Models\FolioEntry;
use App\Models\Property;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\DailySummary;
use App\Services\ReservationGuard;
use App\Services\Suitescape\ChannelSync;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class NightAuditController extends Controller
{
    public function index(): Response
    {
        $businessDate = Property::current()->business_date;
        [$departures, $arrivals] = $this->pending($businessDate);

        return Inertia::render('night-audit', [
            'business_date' => $businessDate->toDateString(),
            'departures' => $this->rows($departures),
            'arrivals' => $this->rows($arrivals),
            'blockers' => $this->blockers($departures, $arrivals),
        ]);
    }

    public function close(CloseBusinessDateRequest $request, DailySummary $summary, ChannelSync $channel): RedirectResponse
    {
        $closedDate = DB::transaction(function () use ($request, $summary, $channel) {
            // The locking read comes first, so every read below sees data committed by any earlier close.
            $property = Property::query()->lockForUpdate()->firstOrFail();
            $businessDate = $property->business_date;

            // A second (double-submitted) close finds the date already moved on instead of closing the next day.
            if ($businessDate->toDateString() !== $request->validated('business_date')) {
                throw ValidationException::withMessages(['close' => 'This business date has already been closed.']);
            }

            $blockers = $this->blockers(...$this->pending($businessDate));
            if ($blockers !== []) {
                throw ValidationException::withMessages(['close' => $blockers]);
            }

            // Payments wait on the property lock (ReservationGuard::lockForPayment), so every committed payment is visible here
            // and later payments get higher ids than this watermark.
            $watermark = (int) FolioEntry::max('id');

            DailyReport::create([
                'business_date' => $businessDate,
                ...$summary->for($businessDate, $watermark),
                'last_folio_entry_id' => $watermark,
                'closed_by' => $request->user()->id,
                'closed_at' => now(),
            ]);

            $nextDate = $businessDate->copy()->addDay();
            $property->update(['business_date' => $nextDate]);
            Room::syncAllInventoryStatuses($nextDate);
            $channel->businessDateChanged();

            return $businessDate;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($request->user(), "{$request->user()->name} closed business date {$closedDate->format('M j, Y')}.");

        return back();
    }

    public function noShow(Request $request, ReservationGuard $guard, Reservation $reservation): RedirectResponse
    {
        $reservation = DB::transaction(function () use ($guard, $reservation) {
            $locked = $guard->lockFor($reservation, ReservationAction::NoShow);
            $locked->update(['status' => ReservationStatus::NoShow]);
            $locked->removeRoomCharge();

            return $locked;
        }, ReservationGuard::ATTEMPTS);

        ActivityLog::record($request->user(), "{$request->user()->name} marked {$reservation->guest->name} (room {$reservation->room->number}) as a no-show.");

        return back();
    }

    /**
     * @return array{0: Collection<int, Reservation>, 1: Collection<int, Reservation>} departures awaiting checkout, arrivals awaiting check-in
     */
    private function pending(CarbonInterface $businessDate): array
    {
        return [
            Reservation::with(['guest', 'room'])->departingOn($businessDate)->orderBy('id')->get(),
            Reservation::with(['guest', 'room'])->arrivingOn($businessDate)->orderBy('id')->get(),
        ];
    }

    /**
     * Departures still awaiting checkout, then arrivals still awaiting check-in.
     *
     * @param  Collection<int, Reservation>  $departures
     * @param  Collection<int, Reservation>  $arrivals
     * @return list<string>
     */
    private function blockers(Collection $departures, Collection $arrivals): array
    {
        return [
            ...$departures->map(fn (Reservation $r) => "{$r->guest->name} (room {$r->room->number}) has not checked out."),
            ...$arrivals->map(fn (Reservation $r) => "{$r->guest->name} (room {$r->room->number}) has not checked in."),
        ];
    }

    /**
     * @param  Collection<int, Reservation>  $stays
     * @return list<array{id: int, guest: string, room: string}>
     */
    private function rows(Collection $stays): array
    {
        return $stays->map(fn (Reservation $r) => ['id' => $r->id, 'guest' => $r->guest->name, 'room' => $r->room->number])->all();
    }
}
