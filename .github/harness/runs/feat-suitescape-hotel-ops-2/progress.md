## Codebase Patterns
- Module access: add a case to `App\Enums\Module` and map roles in `Role::modules()`; routes use `->middleware('module:<key>')` and the sidebar reads the shared `navigation` prop.
- Record state changes with `ActivityLog::record($actor, 'Human readable sentence.')`.
- Tests are Pest on MySQL (`suitescape_test`); use `freezeSecond()` (not `freezeTime()`) when asserting DB timestamps.
- Inertia pages live in `resources/js/pages` (lowercase); `config/inertia.php` points the test page finder there.
- Property-wide settings and the business date come from `Property::current()`; every module now has real routes in routes/web.php guarded by `module:<key>` middleware (the placeholder page was removed in US-015).
- Money is integer centavos; show it in the UI with Intl `en-PH` PHP (0-2 decimals) and in logs as `'₱'.number_format($c / 100, 2)`. Extract a shared helper once a second caller appears.
- Tests run with `withoutVite()` (tests/TestCase.php), so they don't depend on `npm run build`.
- Out of service comes from open work orders (`WorkOrder::blockingNights($in, $out)`, period from/through inclusive); `rooms.inventory_status` is only a synced display flag (`Room::syncInventoryStatus($businessDate)`).
- Room availability: use `Reservation::overlapping($roomId, $checkIn, $checkOut)` (or `holdingNights($in, $out)` across all rooms) (nights are [check_in, check_out); cancelled/no-show excluded) and reject out-of-service rooms; validation lives in the FormRequest `after()` hook with errors on `room_id`.
- Status badges use `StatusPill` + a `Record<Status, StatusStyle>` map (resources/js/components/status-pill.tsx).
- The weekly calendar comes from `App\Services\RoomCalendar::week($request->query('start'))` and renders with `<RoomCalendar calendar={...} />`; shared reservation labels/styles/date formatters live in resources/js/lib/reservations.ts.
- Guest names are unique (DB index); inside booking transactions find-or-create guests with `Guest::findOrCreateByName()` (locking read; plain `firstOrCreate` fails under concurrency) and escape LIKE terms (see `Guest::scopeNameContains`).
- Treat query-string input as untrusted (it can be an array); guard types before parsing.
- Reservation lifecycle rules live on the model (`allowedActions()`, `checkInBlocker()`); writes that change a stay or a room's nights run in `DB::transaction(..., ReservationGuard::ATTEMPTS)` and re-check via `ReservationGuard::lockFor()` / `lockRoom()` (reservation lock before room).
- Shared money formatters: `formatPeso(centavos)` in resources/js/lib/money.ts and `App\Support\Money::peso($centavos)` for logs/messages.
- Lifecycle rules: `Reservation::blocker($action, $businessDate)` returns the reason an action is blocked (status via `ReservationAction::requiredStatus()`, then action-specific checks); `allowedActions()`/`allows()` derive from it.
- Folio: anything that creates or changes a stay's nights/room must call `$reservation->postRoomCharge()` (cancel calls `removeRoomCharge()`); read totals with `balance()` or the `withFolioTotals()` scope.
- The night audit close locks the property row (FOR UPDATE) first; anything that must not straddle a close takes a shared lock on the property row first via `ReservationGuard::holdBusinessDate()` (already done inside `lockFor`, `lockRoom` and `lockForPayment`); lock order is property → reservation → room. Single-row settings tables use the `IsSingleRow` trait (unique `singleton` column) for `current()`.
- Channel sync: Reservation/WorkOrder/RoomType observers call `App\Services\Suitescape\ChannelSync` (queues `PushSyncEvent` after commit); tests fake HTTP with one `Http::fake` whose status is switched via `$this->suitescapeStatus` (later `Http::fake` calls don't override earlier stubs).
- API: routes in routes/api.php (prefix /api/v1) inside `Route::middleware(['auth:sanctum', 'active', 'throttle:api'])`; module routes add `module:<key>` exactly like web; responses are API Resources under app/Http/Resources with a `data` wrapper; errors under api/* render as JSON automatically. Tests use `bearer($token)` / `Sanctum::actingAs` against `/api/v1/...` in tests/Feature/Api.
- Shared business logic lives in `app/Actions/<Module>/<Verb><Noun>` classes with `handle(User $actor, ...)`; they own the transaction, locking and `ActivityLog::record`, and both the web (Inertia) and Api\V1 controllers only validate (same FormRequest, or an Api\ subclass when the input unit differs, e.g. centavos vs pesos), call `handle()`, and shape the response.
- API money is `App\Support\Money::json($centavos)` → `{amount, formatted}`; API amounts in requests are integer centavos.
- Inside a transaction, update the row you locked (`Model::lockForUpdate()->findOrFail($id)`), never the route-bound copy: Eloquent skips writes it thinks are no-ops on stale data. Every locking transaction passes `ReservationGuard::ATTEMPTS`; lock users before rooms.
- Anything stored for users or API clients to read (e.g. sync_events.last_error) must be a written message, never `$e->getMessage()` of an unexpected exception; report() the exception instead.
- Parse Y-m-d query input with `App\Support\QueryDate::parse()` (handles arrays and rolled-over dates like 2026-02-31).
- Checks: `vendor/bin/pest`, `vendor/bin/pint --test`, `npx eslint .`, `npm run format:check`, `npm run types`, `npm run build`.

## 2026-11-28 - US-001
- Added the JSON API foundation: Sanctum bearer tokens, /api/v1 routing, token create/list/revoke, /me, JSON-only errors, per-user rate limit, per-IP sign-in limit, Scramble OpenAPI docs for managers, README section.
- Files: bootstrap/app.php, routes/api.php, app/Http/Controllers/Api/V1/{AuthTokenController,MeController}.php, app/Http/Requests/Api/CreateApiTokenRequest.php, app/Http/Resources/{UserResource,TokenResource}.php, app/Http/Requests/Auth/LoginRequest.php, app/Http/Middleware/EnsureUserIsActive.php, app/Providers/AppServiceProvider.php, app/Models/User.php, app/Http/Controllers/StaffController.php, config/{sanctum,scramble}.php, personal_access_tokens migration, composer.json/lock, .env.example, README.md
- Tests written: 15 tests across 1 file (tests/Feature/Api/AuthTest.php), hand-written
- **Learnings for future iterations:**
  - Sign-in logic is shared through `LoginRequest::authenticatedUser()` (validate, not attempt); API code must never call `authenticate()`, which starts a web session.
  - `EnsureUserIsActive` must branch on `$request->hasSession()`; API requests have no session.
  - Sanctum `guard => []` means `currentAccessToken()` is always a real PersonalAccessToken in API routes.
  - The `hashed` cast refuses hashes made with a different cost; write test fixtures with `->toBase()->update()`.
  - Two runs on one branch break the harness commit gate; finished runs live in .github/harness/archive/.
---

## 2026-11-28 - US-002
- Reservations API (list with filters, calendar, detail, create, edit) backed by shared CreateReservation/UpdateReservation actions used by the web controller too.
- Files: app/Actions/Reservations/{CreateReservation,UpdateReservation}.php, app/Http/Controllers/Api/V1/ReservationController.php, app/Http/Controllers/ReservationController.php, app/Http/Resources/{ReservationResource,ReservationDetailResource}.php, app/Models/Reservation.php (displayBlocker), app/Services/RoomCalendar.php, app/Support/QueryDate.php, routes/api.php
- Tests written: 17 tests across 1 file (tests/Feature/Api/ReservationsApiTest.php), hand-written
- **Learnings for future iterations:**
  - Pest helper functions are global across test files; give API test helpers distinct names (e.g. `apiStay`).
  - MySQL `sum()` returns a string; cast before strict comparisons.
  - Web pages can reuse an API Resource via `(new XResource($model))->resolve()` and reshape the few keys the page expects, keeping one source of rules.
  - Register literal routes (e.g. `reservations/calendar`) before `<built-in function id>` routes and constrain ids with `whereNumber`.
---

## 2026-11-28 - US-003
- Stay lifecycle API (check-in, check-out, cancel) backed by shared actions used by the web ReservationStayController too.
- Files: app/Actions/Reservations/{CheckInReservation,CheckOutReservation,CancelReservation}.php, app/Http/Controllers/ReservationStayController.php, app/Http/Controllers/Api/V1/ReservationStayController.php, routes/api.php
- Tests written: 12 tests across 1 file (tests/Feature/Api/ReservationStayApiTest.php), hand-written
- **Learnings for future iterations:**
  - Folio payments are stored as positive amounts; balance() = room charges − payments.
  - A fixture created after enabling the channel queues its own sync event; enable the channel after creating fixtures when counting SyncEvents.
  - After check-in with an unpaid folio, `actions` is empty and `check_out_blocked` explains the balance due.
---

## 2026-11-28 - US-004
- Cashiering API (folio list, folio detail, record payment) backed by a shared RecordPayment action used by the web CashieringController too.
- Files: app/Actions/Cashiering/RecordPayment.php, app/Http/Controllers/CashieringController.php, app/Http/Controllers/Api/V1/CashieringController.php, app/Http/Requests/Api/StoreApiPaymentRequest.php, app/Http/Resources/{FolioResource,FolioDetailResource,ReservationDetailResource}.php, app/Support/Money.php, routes/api.php
- Tests written: 13 tests across 1 file (tests/Feature/Api/CashieringApiTest.php), hand-written
- **Learnings for future iterations:**
  - Folio totals come from `withFolioTotals()` (lists) / `loadFolioTotals()` (single) as `charges`/`payments` attributes; FolioResource expects them loaded.
  - Laravel's `integer` rule rejects 100.5, so it is the right guard for centavo inputs.
---

## 2026-11-28 - US-005
- Housekeeping API (rooms list with allowed next readiness, readiness update, housekeeper assignment) backed by shared actions used by the web HousekeepingController too.
- Files: app/Actions/Housekeeping/{UpdateRoomReadiness,AssignHousekeeper}.php, app/Http/Controllers/HousekeepingController.php, app/Http/Controllers/Api/V1/HousekeepingController.php, app/Http/Resources/HousekeepingRoomResource.php, app/Models/{Room,User}.php, app/Http/Requests/UpdateRoomReadinessRequest.php (comment), routes/api.php
- Tests written: 12 tests across 1 file (tests/Feature/Api/HousekeepingApiTest.php), hand-written
- **Learnings for future iterations:**
  - Existing FormRequest `authorize()` checks that read `$this->route('room')` work for API routes as long as the parameter name matches.
  - `->additional([...])` on a paginated resource collection adds top-level keys next to data/links/meta.
  - Prefer `scopeX` with only the filter; keep eager loads and ordering at call sites.
---

## 2026-11-28 - US-006
- Maintenance API (list, open, clear work orders) backed by shared OpenWorkOrder/ClearWorkOrder actions used by the web MaintenanceController too.
- Files: app/Actions/Maintenance/{OpenWorkOrder,ClearWorkOrder}.php, app/Http/Controllers/MaintenanceController.php, app/Http/Controllers/Api/V1/MaintenanceController.php, app/Http/Resources/WorkOrderResource.php, app/Models/WorkOrder.php (scopeOpenFirst), routes/api.php
- Tests written: 15 tests across 1 file (tests/Feature/Api/MaintenanceApiTest.php), hand-written
- **Learnings for future iterations:**
  - When the web page shows a subset of the API resource, resolve the resource and `Arr::except` the extra keys so the page props stay identical.
  - An ordering-only scope is fine when two callers share the exact ordering (e.g. open work orders first).
---

## 2026-11-28 - US-007
- Guest directory API (search, detail, update) backed by a shared UpdateGuest action used by the web GuestController too.
- Files: app/Actions/Guests/UpdateGuest.php, app/Http/Controllers/GuestController.php, app/Http/Controllers/Api/V1/GuestController.php, app/Http/Resources/{GuestResource,GuestDetailResource}.php, app/Models/Guest.php (scopeDirectory, loadStayHistory), routes/api.php
- Tests written: 15 tests across 1 file (tests/Feature/Api/GuestsApiTest.php), hand-written
- **Learnings for future iterations:**
  - Catch `UniqueConstraintViolationException` around `DB::transaction(..., ATTEMPTS)`: Laravel rolls back and rethrows it without retrying (only deadlocks/lock waits retry).
  - A web page and the API sharing an identical query can share a scope that bundles eager loads, filter and order.
---

## 2026-11-28 - US-008
- Rooms, rates and property settings API backed by shared UpdateRoomTypeRate/UpdatePropertySettings actions used by the web controllers too.
- Files: app/Actions/Rooms/UpdateRoomTypeRate.php, app/Actions/Settings/UpdatePropertySettings.php, app/Http/Controllers/{RoomsRatesController,PropertySettingsController}.php, app/Http/Controllers/Api/V1/{RoomsRatesController,PropertySettingsController}.php, app/Http/Requests/Api/UpdateApiRoomTypeRateRequest.php, app/Http/Resources/{RoomResource,RoomTypeResource,PropertySettingsResource}.php, routes/api.php
- Tests written: 21 tests across 1 file (tests/Feature/Api/RoomsSettingsApiTest.php), hand-written
- **Learnings for future iterations:**
  - Fields absent from a FormRequest's rules are dropped by `validated()`, which is how read-only fields like business_date stay unwritable.
  - Observer-triggered channel sync works inside transactions because ChannelSync dispatches after commit and the job re-reads current values.
---

## 2026-11-28 - US-009
- Overview, night audit (close, no-show) and daily reports API backed by shared CloseBusinessDate/MarkNoShow actions and NightAudit/DailyReports services used by the web controllers too.
- Files: app/Actions/NightAudit/{CloseBusinessDate,MarkNoShow}.php, app/Services/{NightAudit,DailyReports}.php, app/Http/Controllers/{NightAuditController,ReportController}.php, app/Http/Controllers/Api/V1/{OverviewController,NightAuditController,ReportController}.php, app/Http/Resources/DailyReportResource.php, routes/api.php
- Tests written: 21 tests across 1 file (tests/Feature/Api/NightAuditApiTest.php), hand-written
- **Learnings for future iterations:**
  - When a response describes state an action just wrote, derive it from the action's result rather than re-reading after commit (another writer may land in between).
  - File downloads shared by web and API belong in a service method returning the StreamedResponse; assert parity with `streamedContent()`.
  - There is no SyncEvent factory; create rows with `SyncEvent::create([...event, room_type_id, status])`.
---

## 2026-11-28 - US-010
- Channel manager API (status + mappings + sync activity, settings, listing mapping, retry) backed by shared Channel actions used by the web ChannelManagerController too.
- Files: app/Actions/Channel/{UpdateChannelSettings,MapRoomTypeListing,RetrySync}.php, app/Http/Controllers/ChannelManagerController.php, app/Http/Controllers/Api/V1/ChannelManagerController.php, app/Http/Resources/{ChannelSettingsResource,RoomTypeListingResource,SyncEventResource}.php, app/Jobs/PushSyncEvent.php, tests/Feature/ChannelManagerTest.php (one assertion), docs/suitescape-api.md, routes/api.php
- Tests written: 15 tests across 1 file (tests/Feature/Api/ChannelApiTest.php), hand-written; 1 existing test updated
- **Learnings for future iterations:**
  - The queue worker already reports the exception that fails a job; don't report() it again in `failed()`.
  - To nest a paginated collection inside a larger payload, use `XResource::collection($page)->response($request)->getData(true)`.
---

## 2026-11-28 - US-011
- Staff and activity log API backed by shared Staff actions and an ActivityFeed service used by the web Staff/ActivityLog controllers too.
- Files: app/Actions/Staff/{AddStaffMember,ChangeStaffRole,DeactivateStaffMember,ReactivateStaffMember,StaffGuard}.php, app/Services/ActivityFeed.php, app/Http/Requests/UpdateStaffRoleRequest.php, app/Http/Resources/StaffResource.php, app/Enums/Role.php (catalog), app/Http/Controllers/{StaffController,ActivityLogController}.php, app/Http/Controllers/Api/V1/StaffController.php, routes/api.php, README.md
- Tests written: 23 tests across 1 file (tests/Feature/Api/StaffApiTest.php), hand-written
- **Learnings for future iterations:**
  - Check endpoint paths against the PRD criteria, not only the agreed seams; mirroring the web route can drift from the spec.
  - `JsonResource::collection($paginator)->additional([...])` works for paginated plain arrays when no named resource exists.
---
