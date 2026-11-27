<?php

namespace App\Http\Controllers\Webhooks;

use App\Enums\InboundResult;
use App\Enums\SyncEventType;
use App\Enums\SyncStatus;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ChannelSetting;
use App\Models\RoomType;
use App\Models\SyncEvent;
use App\Services\Suitescape\InboundReservationProcessor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Receives signed reservation events from Suitescape PH (see docs/suitescape-api.md).
 */
class SuitescapeWebhookController extends Controller
{
    public function __invoke(Request $request, InboundReservationProcessor $processor): JsonResponse
    {
        $settings = ChannelSetting::current();

        if (! $settings->enabled) {
            return response()->json(['error' => 'The Suitescape PH channel is disabled.'], 503);
        }

        if (! $this->signatureIsValid($request, $settings)) {
            return response()->json(['error' => 'Invalid signature.'], 401);
        }

        $validator = Validator::make($request->json()->all(), [
            'event_id' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_map(fn (SyncEventType $type) => $type->value, SyncEventType::inbound()))],
            'reservation' => ['required', 'array'],
            'reservation.external_reference' => ['required', 'string', 'max:100'],
            'reservation.listing_id' => ['required', 'string', 'max:64'],
            'reservation.guest_name' => ['required', 'string', 'max:255'],
            'reservation.check_in' => ['required', 'date_format:Y-m-d'],
            'reservation.check_out' => ['required', 'date_format:Y-m-d', 'after:reservation.check_in'],
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => 'Invalid payload.', 'errors' => $validator->errors()], 422);
        }

        $payload = $validator->validated();

        try {
            $event = SyncEvent::create([
                'direction' => SyncEvent::INBOUND,
                'external_event_id' => $payload['event_id'],
                'external_reference' => $payload['reservation']['external_reference'],
                'event' => SyncEventType::from($payload['type']),
                'room_type_id' => RoomType::where('listing_id', $payload['reservation']['listing_id'])->value('id'),
                'payload' => $payload,
                'status' => SyncStatus::Pending,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->redelivery($payload['event_id']);
        }

        $result = $processor->process($event);

        return response()->json(['status' => $result->value, 'error' => $event->fresh()->last_error], $result->httpStatus());
    }

    /**
     * The same event delivered again: "duplicate" only once it was applied; otherwise report that it still
     * needs a retry, so the sender never mistakes an unapplied event for a done one.
     */
    private function redelivery(string $eventId): JsonResponse
    {
        $existing = SyncEvent::where('external_event_id', $eventId)->firstOrFail();
        ActivityLog::record(null, sprintf(
            'Suitescape PH delivered event %s (%s) again; it %s.',
            $eventId,
            $existing->external_reference,
            $existing->status === SyncStatus::Synced ? 'was already applied' : 'still needs a retry',
        ));

        if ($existing->status === SyncStatus::Synced) {
            return response()->json(['status' => InboundResult::Duplicate->value]);
        }

        return response()->json(
            ['status' => InboundResult::RetryRequired->value, 'error' => $existing->last_error ?? 'The event is still being processed.'],
            InboundResult::RetryRequired->httpStatus(),
        );
    }

    /**
     * X-Suitescape-Signature: sha256=<hex HMAC-SHA256 of the raw request body, keyed with the webhook secret>.
     */
    private function signatureIsValid(Request $request, ChannelSetting $settings): bool
    {
        $header = (string) $request->header('X-Suitescape-Signature');

        if (! $settings->hasWebhookSecret() || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $request->getContent(), $settings->webhook_secret), substr($header, 7));
    }
}
