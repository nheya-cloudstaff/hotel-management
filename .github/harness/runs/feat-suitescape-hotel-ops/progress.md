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
- Checks: `vendor/bin/pest`, `vendor/bin/pint --test`, `npx eslint .`, `npm run format:check`, `npm run types`, `npm run build`.

## 2026-11-26 - US-001
- Implemented Laravel 12 + Inertia React starter kit scaffold with Pest, MySQL config, role-based module access (12 placeholder modules, 403 on forbidden), role-filtered navy sidebar + top bar, activity log with login listener, role seeder; removed public registration and starter dashboard/welcome.
- Files changed: app/Enums/{Role,Module}.php, app/Http/Middleware/{EnsureModuleAccess,HandleInertiaRequests}.php, app/Http/Controllers/{Home,ModulePlaceholder}Controller.php, app/Models/{ActivityLog,User}.php, app/Listeners/RecordSuccessfulLogin.php, migrations, seeder, factory, routes/{web,auth}.php, bootstrap/app.php, config/{property,inertia}.php, resources/js (sidebar, nav-main, header, logo, types, module-placeholder page), resources/css/app.css, CI workflows, phpunit.xml, .env.example, package.json.
- Tests written: 50 tests across 3 files (ModuleAccessTest dataset-driven role x module matrix, ActivityLogTest, DatabaseSeederTest), all hand-written; 71 total passing incl. starter auth/settings tests.
- **Learnings for future iterations:**
  - Port 3306 on this machine is another project's Docker MariaDB; the local MySQL 8 is on 127.0.0.1:3309 (only `.env` uses 3309).
  - Starter kit v1.0.1 needed `interface` -> `type` for useForm generics to pass tsc.
  - Route defaults (`->defaults('module', ...)`) feed enum-typed controller params, used by ModulePlaceholderController; later stories replace a module's placeholder route with a real controller.
---

## 2026-11-26 - US-002
- Implemented property settings: `properties` table + Property model/factory (`Property::current()` singleton), manager-only settings page with validation and activity log, read-only business date, shared property name/location/business date from DB; placeholder subtitles use the business date.
- Files changed: app/Models/Property.php, database/factories/PropertyFactory.php, properties migration, app/Http/Requests/UpdatePropertySettingsRequest.php, app/Http/Controllers/PropertySettingsController.php, routes/web.php, app/Http/Middleware/HandleInertiaRequests.php, database/seeders/DatabaseSeeder.php, resources/js/pages/{property-settings,module-placeholder}.tsx, resources/js/types/index.ts; removed config/property.php.
- Tests written: 11 tests across 1 file (PropertySettingsTest), hand-written.
- **Learnings for future iterations:**
  - Shared props call `Property::current()`, so every feature test gets a property row automatically; create one with `Property::factory()` first when the test needs specific values.
  - Times are stored as 'HH:MM' strings validated with `date_format:H:i`.
  - Format the business date for display with `->format('l, F j, Y')` (already shared as `property.business_date`).
---

## 2026-11-26 - US-003
- Implemented rooms & rates: RoomType/Room models, RoomReadiness/InventoryStatus enums, migrations, factories, RoomSeeder (mockup data), manager-only /rooms-rates page with table and Edit rate dialog, rate update with validation and activity log.
- Files changed: app/Enums/{RoomReadiness,InventoryStatus}.php, app/Models/{Room,RoomType}.php, room_types/rooms migrations, database/factories/{Room,RoomType}Factory.php, database/seeders/{RoomSeeder,DatabaseSeeder}.php, app/Http/Requests/UpdateRoomTypeRateRequest.php, app/Http/Controllers/RoomsRatesController.php, routes/web.php, resources/js/pages/rooms-rates.tsx, tests/TestCase.php, tests/Feature/{RoomsRatesTest,ModuleAccessTest}.php.
- Tests written: 9 tests across 1 file (RoomsRatesTest), hand-written; ModuleAccessTest placeholder check moved to /maintenance.
- **Learnings for future iterations:**
  - When a module gets a real page, the US-001 placeholder test must target a module that is still a placeholder.
  - Stale `public/build/manifest.json` made Inertia pages 500 in tests until `withoutVite()` was added.
  - The starter's shadcn Dialog/Select components (resources/js/components/ui) work well for modal forms with `useForm`.
---

## 2026-11-26 - US-004
- Implemented reservations: Guest/Reservation models, BookingSource/ReservationStatus enums, migrations, factories, ReservationSeeder (mockup bookings relative to business date), /reservations list + New reservation dialog, availability validation, guest reuse, activity log; extracted StatusPill.
- Files changed: app/Enums/{BookingSource,ReservationStatus}.php, app/Models/{Guest,Reservation}.php, guests/reservations migrations, database/factories/{Guest,Reservation}Factory.php, database/seeders/{ReservationSeeder,DatabaseSeeder}.php, app/Http/Requests/StoreReservationRequest.php, app/Http/Controllers/ReservationController.php, routes/web.php, resources/js/pages/{reservations,rooms-rates}.tsx, resources/js/components/status-pill.tsx, tests/Feature/ReservationsTest.php.
- Tests written: 21 tests across 1 file (ReservationsTest), hand-written.
- **Learnings for future iterations:**
  - `$request->string()` returns a Stringable that enum casts reject; pass `$request->validated()` values to models.
  - The prettier organize-imports plugin drops imports that are unused at format time; add the import and its usage before running prettier.
  - Format ISO dates client-side with `Intl.DateTimeFormat(..., { timeZone: 'UTC' })` on `${iso}T00:00:00Z` to avoid day shifts.
---

## 2026-11-26 - US-005
- Implemented the weekly room calendar: RoomCalendar service, OverviewController + overview page, calendar on Reservations, week navigation, clipped/coloured stay bars, interim out-of-service bars, legend, read-only stay dialog; shared lib/reservations.ts; Reservation::scopeHoldingNights.
- Files changed: app/Services/RoomCalendar.php, app/Http/Controllers/{Overview,Reservation}Controller.php, app/Models/Reservation.php, routes/web.php, resources/js/components/room-calendar.tsx, resources/js/lib/reservations.ts, resources/js/pages/{overview,reservations}.tsx, tests/Feature/RoomCalendarTest.php.
- Tests written: 10 tests across 1 file (RoomCalendarTest), hand-written.
- **Learnings for future iterations:**
  - Calendar bars are positioned with CSS grid (`gridColumn: start+2 / span n`) on a single grid row shared with background day cells.
  - Carbon 3 `diffInDays($date, false)` returns a signed float; cast to int for day indexes.
  - US-011 should add KPIs/queues to resources/js/pages/overview.tsx around the existing calendar.
---

## 2026-11-27 - US-006
- Implemented reservation detail and stay lifecycle: GET /reservations/{id} detail dialog (from calendar bars and list), check in / check out / cancel / edit stay with server-side transition rules, row-locked re-checks (ReservationGuard) with deadlock retry, activity log entries; estimated balance until folios.
- Files changed: app/Enums/ReservationAction.php, app/Models/Reservation.php, app/Services/ReservationGuard.php, app/Http/Controllers/{Reservation,ReservationStay}Controller.php, app/Http/Requests/{Store,Update}ReservationRequest.php, app/Http/Requests/Concerns/ValidatesRoomAvailability.php, routes/web.php, resources/js/components/{reservation-detail-dialog,room-calendar}.tsx, resources/js/lib/{reservations,money}.ts, resources/js/pages/{reservations,rooms-rates}.tsx, tests/Feature/ReservationLifecycleTest.php.
- Tests written: 37 tests across 1 file (ReservationLifecycleTest), hand-written.
- **Learnings for future iterations:**
  - Lifecycle rejections are ValidationExceptions on the `reservation` key; the detail dialog shows `errors.reservation`.
  - Under InnoDB REPEATABLE READ, re-checks inside a transaction must be locking reads (`sharedLock()`/`lockForUpdate()`), or they read a stale snapshot.
  - US-007 should replace `Reservation::estimatedBalance()` with the folio balance and add the checkout-balance block in `allowedActions()`/`ReservationGuard`.
---

## 2026-11-27 - US-007
- Implemented cashiering and guest folios: folio_entries table (room charges + payments), room charge posting on book/edit and removal on cancel, Cashiering list, folio view with Record payment (row-locked balance check), folio balance + Open folio link in the detail panel, checkout blocked while a balance is due, payment activity log, seeded charges with Andrea Lim settled; consolidated lifecycle rules into Reservation::blocker().
- Files changed: app/Enums/{FolioEntryType,PaymentMethod,ReservationAction}.php, app/Models/{FolioEntry,Reservation,Room}.php, app/Support/Money.php, app/Services/ReservationGuard.php, app/Http/Requests/StorePaymentRequest.php, app/Http/Controllers/{Cashiering,Reservation,ReservationStay,RoomsRates}Controller.php, folio_entries migration, database/seeders/ReservationSeeder.php, routes/web.php, resources/js/lib/folio.ts, resources/js/pages/{cashiering,folio}.tsx, resources/js/components/reservation-detail-dialog.tsx, tests/Feature/{Cashiering,ReservationLifecycle}Test.php.
- Tests written: 22 tests across 1 file (CashieringTest), hand-written; ReservationLifecycleTest detail payload updated.
- **Learnings for future iterations:**
  - After changing `room_id`, cached `room` relations are stale; `postRoomCharge()` reloads `room.roomType` for that reason.
  - Seeder tests that run `$this->seed()` must not pre-create rooms with seeded numbers (unique `rooms.number`).
  - US-014 inbound Suitescape bookings must call `postRoomCharge()` like `ReservationController::store`.
---

## 2026-11-27 - US-008
- Implemented housekeeping: rooms.housekeeper_id, /housekeeping turnover table, manager room assignment, role-based readiness changes (Room::readinessTargetsFor) re-checked under a row lock, activity log entries, seeder assigns all rooms to Liza Reyes; readinessStyles moved to resources/js/lib/rooms.ts.
- Files changed: app/Models/Room.php, app/Http/Controllers/HousekeepingController.php, app/Http/Requests/{UpdateRoomReadiness,AssignHousekeeper}Request.php, housekeeper_id migration, database/seeders/{Database,Room}Seeder.php, routes/web.php, resources/js/lib/rooms.ts, resources/js/pages/{housekeeping,rooms-rates}.tsx, tests/Feature/HousekeepingTest.php.
- Tests written: 20 tests across 1 file (HousekeepingTest), hand-written.
- **Learnings for future iterations:**
  - DatabaseSeeder now creates users first, then calls RoomSeeder/ReservationSeeder (rooms reference the housekeeper).
  - Seeder tests that call `$this->seed()` must clear pre-created rooms, room types and users with seeded unique values.
  - US-011 "Needs attention" can use `Room::isReadyForArrival()` for rooms not ready for today's arrivals.
---

## 2026-11-27 - US-009
- Implemented maintenance work orders: work_orders table/model/factory, /maintenance page with New work order dialog and Clear repair, dated out-of-service periods driving availability (roomConflict) and calendar bars, conflict listing for already-booked nights, synced inventory flag, activity log, seeded order for room 103.
- Files changed: app/Models/{WorkOrder,Room,Reservation}.php, app/Services/RoomCalendar.php, app/Http/Controllers/MaintenanceController.php, app/Http/Requests/StoreWorkOrderRequest.php, work_orders migration, database/factories/WorkOrderFactory.php, database/seeders/{WorkOrder,Database}Seeder.php, routes/web.php, resources/js/pages/maintenance.tsx, tests/Feature/{Maintenance,ModuleAccess,ReservationLifecycle,Reservations,RoomCalendar}Test.php.
- Tests written: 25 tests across 1 file (MaintenanceTest), hand-written; out-of-service tests in 3 existing files now use work orders.
- **Learnings for future iterations:**
  - The ModuleAccessTest placeholder check now targets /guests; move it again when Guests (US-010) gets a real page.
  - US-012 night audit should call `Room::syncInventoryStatus()` for every room after advancing the business date.
  - US-013 outbound sync should treat work-order create/clear as availability changes.
---

## 2026-11-27 - US-010
- Implemented the guest directory: /guests list with last listed stay, booking source, View stay and name search; /guests/{id} detail with editable contact fields and full reservation history; guest email/phone columns; unique guest names with a duplicate-merging migration; seeded contact details.
- Files changed: app/Models/Guest.php, app/Http/Controllers/GuestController.php, app/Http/Requests/UpdateGuestRequest.php, 2 guest migrations, database/factories/GuestFactory.php, database/seeders/ReservationSeeder.php, routes/web.php, resources/js/pages/{guests,guest}.tsx, tests/Feature/{GuestDirectory,GuestNameMigration,Cashiering,ModuleAccess}Test.php.
- Tests written: 26 tests across 2 files (GuestDirectoryTest, GuestNameMigrationTest), hand-written.
- **Learnings for future iterations:**
  - MySQL here uses utf8mb4_unicode_ci (case- and accent-insensitive); data migrations that dedupe must group by the column itself, not LOWER().
  - On MySQL, add a replacement index before dropping the old one so a failed migration can be re-run.
  - The ModuleAccessTest placeholder check now targets /reports; move it when Reports (US-012) gets a real page.
  - Tests that create the same guest name twice must use `Guest::firstOrCreate`.
---

## 2026-11-27 - US-011
- Implemented the front desk overview dashboard: KPI cards, front desk queue, Needs attention, existing weekly calendar; FrontDeskOverview service; Reservation::arrivingOn/departingOn and Room::sellableOn scopes.
- Files changed: app/Services/FrontDeskOverview.php, app/Http/Controllers/OverviewController.php, app/Models/{Reservation,Room}.php, resources/js/pages/overview.tsx, tests/Feature/OverviewTest.php.
- Tests written: 4 tests across 1 file (OverviewTest), hand-written.
- **Learnings for future iterations:**
  - US-012 night audit can use `Reservation::arrivingOn($date)` / `departingOn($date)` for pending arrivals/departures and `Room::sellableOn($date)`.
  - US-013 should append failed syncs to `attention` in `App\Services\FrontDeskOverview` ({label, href}).
---

## 2026-11-27 - US-012
- Implemented night audit and daily reports: /night-audit with pending departures/arrivals, blockers and Review close; no-show action; close with snapshot (daily_reports), business-date roll and room out-of-service re-sync; /reports with closed/current summaries and CSV export.
- Files changed: app/Http/Controllers/{NightAudit,Report}Controller.php, app/Http/Requests/CloseBusinessDateRequest.php, app/Models/{DailyReport,Reservation,Room}.php, app/Enums/ReservationAction.php, app/Services/{DailySummary,ReservationGuard}.php, daily_reports migration + factory, routes/web.php, resources/js/lib/business-date.ts, resources/js/pages/{night-audit,reports}.tsx, tests/Feature/{NightAudit,ModuleAccess}Test.php.
- Tests written: 21 tests across 1 file (NightAuditTest), hand-written.
- **Learnings for future iterations:**
  - `ReservationAction::frontDesk()` lists the actions shown in the reservation detail panel; audit-only actions (NoShow) stay out of it.
  - Count "since last close" with a monotonic id watermark (daily_reports.last_folio_entry_id), not timestamps.
  - The ModuleAccessTest placeholder check now targets /channel-manager; move it to /staff when US-013 builds the channel manager.
---

## 2026-11-27 - US-013
- Implemented Suitescape PH channel connection and outbound sync: channel_settings (encrypted secrets), room_types.listing_id mapping, sync_events with PushSyncEvent job (backoff, job tokens, per-room-type lock), observers + night-audit trigger, channel manager page, fake server, docs/suitescape-api.md, failed syncs in Needs attention, ChannelSeeder.
- Files changed: app/Enums/{SyncStatus,SyncEventType}.php, app/Models/{ChannelSetting,SyncEvent,Reservation,RoomType,WorkOrder}.php, app/Observers/*, app/Jobs/PushSyncEvent.php, app/Services/Suitescape/*, app/Services/FrontDeskOverview.php, app/Support/Money.php, app/Http/Controllers/{ChannelManager,Fake/FakeSuitescape,NightAudit,Overview,Report}Controller.php, app/Http/Requests/{UpdateChannelSettings,UpdateRoomTypeListing}Request.php, app/Providers/AppServiceProvider.php, bootstrap/app.php, config/services.php, routes/{web,fake-suitescape}.php, channel migration, database/seeders/{Channel,Database}Seeder.php, docs/suitescape-api.md, resources/js/pages/channel-manager.tsx, phpunit.xml, .env.example, tests/Feature/{ChannelManager,ModuleAccess}Test.php.
- Tests written: 31 tests across 1 file (ChannelManagerTest), hand-written, using Http::fake.
- **Learnings for future iterations:**
  - Eloquent dirty-checking decrypts the old value of encrypted casts; clear undecryptable values first (`ChannelSetting::forgetUndecryptableSecrets()`).
  - Use `withFakeQueueInteractions()` + `assertReleased($delay)` to test job backoff under the sync queue.
  - The ModuleAccessTest placeholder check now targets /staff; US-015 builds Staff, so that test needs another approach (no placeholders remain).
---

## 2026-11-28 - US-014
- Implemented Suitescape PH inbound reservations: signed webhook, InboundReservationProcessor (created/modified/cancelled with front-desk rules and locks), idempotency by event id and external reference, conflict -> Retry required with stored payload and ProcessInboundEvent retry, superseded handling for stale retries, activity log + sync activity, suitescape:send-sample command, docs.
- Files changed: app/Http/Controllers/Webhooks/SuitescapeWebhookController.php, app/Services/Suitescape/{InboundReservationProcessor,InboundConflict,ChannelSync}.php, app/Jobs/ProcessInboundEvent.php, app/Enums/{InboundResult,SyncEventType}.php, app/Models/{SyncEvent,Reservation}.php, app/Services/ReservationGuard.php (lockRoom returns the Room), app/Console/Commands/SendSampleSuitescapeEvent.php, app/Http/Controllers/ChannelManagerController.php, bootstrap/app.php, inbound migration, docs/suitescape-api.md, resources/js/pages/channel-manager.tsx, tests/Feature/SuitescapeInboundTest.php.
- Tests written: 26 tests across 1 file (SuitescapeInboundTest), hand-written.
- **Learnings for future iterations:**
  - Under REPEATABLE READ, take the row lock as the first read of a row in the transaction (e.g. lockForUpdate()->value('id')) before any plain read, or later checks see a stale snapshot.
  - `Guest::firstOrCreate` can throw UniqueConstraintViolationException under concurrency; never treat every unique violation as "duplicate".
  - Webhook routes live in bootstrap/app.php `then:` with no web middleware (no session/CSRF).
---

## 2026-11-28 - US-015
- Implemented staff management and the activity log: /staff (staff table, role access, add staff, change role, deactivate/reactivate), users.deactivated_at with login block and EnsureUserIsActive middleware, /staff/activity (paginated, date/staff filters), last-active-manager guard (incl. account deletion), housekeeper room release, removal of the module placeholder.
- Files changed: app/Http/Controllers/{Staff,ActivityLog,Housekeeping,Settings/Profile}Controller.php, app/Http/Middleware/{EnsureUserIsActive,HandleInertiaRequests}.php, app/Http/Requests/{StoreStaffRequest,AssignHousekeeperRequest,Auth/LoginRequest}.php, app/Enums/Role.php, app/Models/User.php, bootstrap/app.php, routes/web.php, deactivated_at migration, resources/js/pages/{staff,activity-log,channel-manager}.tsx, resources/js/components/delete-user.tsx, resources/js/lib/datetime.ts, resources/js/types/index.ts, tests/Feature/{Staff,ModuleAccess,PropertySettings}Test.php; removed ModulePlaceholderController and module-placeholder page.
- Tests written: 22 tests across 1 file (StaffTest), hand-written.
- **Learnings for future iterations:**
  - APP_TIMEZONE is Asia/Manila, so DB timestamps are stored in Manila time; convert day boundaries to config('app.timezone'), not UTC.
  - `Auth::logout()` saves a new remember token on the user; after deleting a user, clear the in-memory token (`setRememberToken(null)`) before logging out or the row is re-inserted.
  - Middleware that redirects Inertia form posts must use 303.
---
