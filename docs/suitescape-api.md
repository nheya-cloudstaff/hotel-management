# Suitescape PH channel API (outbound)

This is the contract Harborlight Hotel Operations uses to push inventory to the Suitescape PH marketplace. Suitescape PH has not published an API yet, so we defined this one ourselves. The app talks to it through `App\Services\Suitescape\SuitescapeClient`, so a real client can replace `HttpSuitescapeClient` without other changes.

Inbound reservation webhooks (Suitescape PH → hotel) are specified in US-014 and will be added to this document then.

## Connection

| Setting | Where | Notes |
|---|---|---|
| Base URL | Channel manager → Connection | Every path below is relative to it, e.g. `https://api.suitescape.ph`. |
| API key | Channel manager → Connection | Stored encrypted. Sent as a bearer token. |
| Webhook secret | Channel manager → Connection | Stored encrypted. Used to verify inbound webhooks (US-014). |
| Enabled | Channel manager → Connection | While it is off, nothing is pushed. |

Each hotel room type maps to one marketplace listing ID (letters, numbers, `-` and `_`). Unmapped room types are never pushed.

## Requests

All requests:

- Use `PUT` with a JSON body and `Accept: application/json`.
- Send `Authorization: Bearer <api key>`.
- Send `Idempotency-Key: <reference>-<attempt>`, for example `SYNC-000042-1`. The reference also appears in the body. Each attempt rebuilds the payload from the latest state, so each attempt is its own update. Suitescape PH should drop a repeated key, which only happens if the same attempt is delivered twice.
- Time out after 10 seconds.

Any `2xx` response means the update was accepted. Anything else, including a timeout or connection error, is a failure (see [Retries](#retries)).

### Push availability

`PUT /v1/listings/{listing_id}/availability`

Sends how many rooms of the mapped type can still be sold each night for the next 30 nights, starting from the hotel's business date. A night counts a room as unavailable if an active reservation holds it (anything except cancelled or no-show) or an open maintenance work order takes it out of service.

```json
{
  "reference": "SYNC-000042",
  "start_date": "2026-11-26",
  "end_date": "2026-12-26",
  "nights": [
    { "date": "2026-11-26", "available": 1 },
    { "date": "2026-11-27", "available": 2 }
  ]
}
```

- `start_date` is the first night. `end_date` is exclusive, so it is the morning after the last night.
- `nights` holds exactly 30 entries, in date order.

The push is sent when:

- a reservation is created, or changes room or dates
- a reservation is cancelled or marked no-show
- a work order with an out-of-service period is opened or cleared
- a room type is first mapped to a listing
- the night audit closes the business date, for every mapped room type, because the 30-night window moves

### Push rate

`PUT /v1/listings/{listing_id}/rate`

```json
{
  "reference": "SYNC-000043",
  "currency": "PHP",
  "base_rate": "3500.00"
}
```

`base_rate` is a decimal string in pesos with two decimal places.

The push is sent when the room type's base rate changes, and when the room type is first mapped to a listing.

### Response

```json
{ "status": "ok", "reference": "SYNC-000042" }
```

The body is not required. Only the status code is checked.

## Sync activity and retries

Every push is recorded on the Channel manager page under **Sync activity**, with:

- a reference (`SYNC-` followed by the zero-padded ID)
- an event (`availability.updated` or `rate.updated`)
- a room type
- a status: **Pending**, **Synced** or **Retry required**

<a id="retries"></a>When a push fails:

1. The event is marked **Retry required** and the error is saved.
2. The job is re-queued automatically after 1 minute, then 5 minutes, then 15 minutes, so there are up to 4 attempts in total.
3. If every attempt fails, the event stays **Retry required**. A manager can press **Retry sync** at any time to queue it again; it carries on with whatever automatic backoff is left. **Retry sync** is also offered for an event stuck in **Pending** for more than 15 minutes, for example if its job was lost. Failed syncs also appear under **Needs attention** on the Overview for managers.

A queued push is never sent while the channel is disabled, or after its room type has been unmapped. It is marked **Retry required** with the reason instead. **Retry sync** needs the channel to be enabled. Pushes for the same room type run one at a time, so later availability always arrives after earlier availability. A manual retry replaces any automatic retry that is still waiting, and an event that has synced is never marked failed afterwards.

Payloads are built when the job runs, not when the change happens, so a retry always sends the latest availability or rate.

Jobs run on the `database` queue. The queue worker has to be running; `composer run dev` starts one.

## Local fake server

Set `SUITESCAPE_FAKE_SERVER=true` to serve a stand-in API from the app itself, at `{APP_URL}/fake-suitescape`. It is never registered when `APP_ENV=production`.

- `PUT /fake-suitescape/v1/listings/{listing_id}/{availability|rate}` returns `200 {"status":"ok","reference":...}` and logs the push.
- A request without a bearer token returns `401`.
- A listing ID starting with `FAIL-` returns `503`, so you can try out failures and **Retry sync**.

The sample data (`php artisan migrate:fresh --seed`) sets the channel's base URL to the fake server and maps Deluxe Queen (`SSP-HARBOR-DQ`) and Premier Twin (`SSP-HARBOR-PT`). Family Suite stays unmapped. Map any room type to a `FAIL-…` listing to see a failure.
