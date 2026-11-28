# Suitescape PH Hotel Operations JSON API

## 1. Introduction/Overview

Harborlight Hotel Operations currently exposes its features only through Inertia web routes. Each controller validates input, applies business rules (locking, folio postings, activity logging, channel sync) and renders a React page. A future client, such as a mobile app or a partner integration, would have to reimplement all of that.

This feature adds a versioned JSON API under `/api/v1`, authenticated with Laravel Sanctum bearer tokens, that covers every module the web app has. To avoid duplicated logic, each module's business operations move out of the web controllers into shared action classes. The existing Inertia controllers and the new API controllers both call those actions. The web UI keeps working unchanged.

## 2. Goals

- Every operation available in the web app is also available through `/api/v1`, with the same rules, permissions and side effects.
- Business logic for each operation lives in one place (an action class) and is used by both the web and API controllers.
- API clients authenticate with revocable personal access tokens.
- The API is documented automatically (OpenAPI) so future clients can be built from the docs.
- No regression: the existing Inertia UI and its 361 tests keep passing.

## 3. User Stories

### US-001: API foundation and token authentication

**Priority:** 1
As a staff member using an API client, I want to sign in for a token and call `/api/v1` with my role's permissions, so that any future client can use the system securely.

#### Acceptance Criteria

- Laravel Sanctum is installed. `routes/api.php` is registered under the `/api/v1` prefix and uses token auth (`auth:sanctum`) with no session, cookies or CSRF.
- `POST /api/v1/auth/tokens` takes `email`, `password` and `device_name`, and returns a plain-text token plus the user (id, name, email, role, accessible modules). Wrong credentials return 422. A deactivated account returns 422 "This account has been deactivated.". It is rate limited like web login: 5 attempts per email and IP.
- `GET /api/v1/auth/tokens` lists the current user's tokens (id, device name, last used, created). `DELETE /api/v1/auth/tokens/current` revokes the calling token, and `DELETE /api/v1/auth/tokens/{id}` revokes one of the user's own tokens.
- `GET /api/v1/me` returns the current user and the shared property info (name, location, business date, timezone).
- API requests from a deactivated user return 401 JSON, and deactivating a staff member deletes all of their tokens.
- The `module:<key>` access rule applies to API routes and returns 403 JSON. Every API error is JSON (401, 403, 404, 405, 422 `{message, errors}`, 429), never an HTML page or a redirect.
- API routes are rate limited (for example, 120 requests per minute per token).
- Scramble generates OpenAPI docs at `/docs/api`, visible to managers only and disabled in production unless enabled by config.
- README documents API auth and where the docs are.
- Tests pass
- Pint, ESLint, Prettier, type check and build pass

### US-002: Reservations API with shared reservation actions

**Priority:** 2
As a receptionist using an API client, I want to list, view, create and edit reservations, so that bookings can be made outside the web app.

#### Acceptance Criteria

- Create and edit logic (guest find-or-create, room lock and availability check, room charge posting, activity log, channel sync) lives in shared action classes. `ReservationController` (web) and the new API controller both call them, and no reservation business logic is left in either controller.
- `GET /api/v1/reservations` returns a paginated list, filterable like the web list (status, date range, search). `GET /api/v1/reservations/calendar?start=Y-m-d` returns the weekly room calendar data. `GET /api/v1/reservations/{id}` returns detail, including room, guest, folio balance and which actions are currently allowed.
- `POST /api/v1/reservations` creates and returns 201. `PUT /api/v1/reservations/{id}` edits. Both use the same validation and conflict messages as the web, as 422 JSON.
- Responses use API Resources: money as integer centavos plus a formatted peso string, dates as Y-m-d, timestamps as ISO-8601.
- Access follows the web: managers and receptionists only. Housekeepers get 403.
- Tests pass, both the existing web reservation tests and new API tests covering permissions, validation and conflicts.
- Pint, ESLint, Prettier, type check and build pass
- Verify in browser: the Reservations page still creates and edits bookings

### US-003: Stay lifecycle API (check-in, check-out, cancel)

**Priority:** 3
As a receptionist using an API client, I want to check guests in and out and cancel stays, so that the front desk can run from any client.

#### Acceptance Criteria

- Check-in, check-out and cancel logic (`ReservationGuard::lockFor`, lifecycle blockers, room readiness, folio charge removal on cancel, activity log, channel sync) lives in shared actions used by both `ReservationStayController` and the API.
- `POST /api/v1/reservations/{id}/check-in`, `/check-out` and `/cancel` return the updated reservation. A blocked action returns 422 with the same message as the web (for example "not on the business date" or "balance due").
- Access matches the web.
- Tests pass, both existing web lifecycle tests and new API tests.
- Pint, ESLint, Prettier, type check and build pass
- Verify in browser: check-in, check-out and cancel still work from the reservation detail dialog

### US-004: Cashiering and folios API

**Priority:** 4
As a receptionist using an API client, I want to see folios and record payments, so that payments can be taken from any device.

#### Acceptance Criteria

- Payment recording (property shared lock, balance re-check, folio entry, activity log) lives in a shared action used by both `CashieringController` and the API.
- `GET /api/v1/folios` lists folios like the Cashiering page. `GET /api/v1/folios/{reservation}` returns entries, charges, payments and balance. `POST /api/v1/folios/{reservation}/payments` takes `amount` (centavos) and `method`, returns 201, and rejects overpayment with 422 as the web does.
- Access matches the web.
- Tests pass
- Pint, ESLint, Prettier, type check and build pass
- Verify in browser: recording a payment on the folio page still works

### US-005: Housekeeping API

**Priority:** 5
As a housekeeper using an API client, I want to see my rooms and update their readiness, so that housekeeping can work from a phone.

#### Acceptance Criteria

- Readiness updates and housekeeper assignment live in shared actions used by both `HousekeepingController` and the API, keeping the existing locking and the housekeeper transition rules (own rooms only, Dirty → Cleaning → Clean).
- `GET /api/v1/housekeeping/rooms` returns rooms with readiness and assignee. Housekeepers see what the web shows them. `PUT /api/v1/rooms/{id}/readiness` updates readiness, and `PUT /api/v1/rooms/{id}/housekeeper` assigns a housekeeper (managers only).
- Receptionists can read but get 403 on writes. Housekeepers get 403 on assignment and on rooms not assigned to them.
- Tests pass
- Pint, ESLint, Prettier, type check and build pass
- Verify in browser: the Housekeeping page still updates readiness and assignments

### US-006: Maintenance work orders API

**Priority:** 6
As a manager using an API client, I want to list, open and clear work orders, so that maintenance can be tracked from any client.

#### Acceptance Criteria

- Opening and clearing work orders (property shared lock, room lock, booking conflict check, inventory status sync, activity log, channel sync) lives in shared actions used by both `MaintenanceController` and the API.
- `GET /api/v1/work-orders` lists open and recent work orders. `POST /api/v1/work-orders` opens one (201). `POST /api/v1/work-orders/{id}/clear` clears it. Validation and conflict messages match the web.
- Access matches the web.
- Tests pass
- Pint, ESLint, Prettier, type check and build pass
- Verify in browser: the Maintenance page still opens and clears work orders

### US-007: Guest directory API

**Priority:** 7
As a receptionist using an API client, I want to search, view and edit guests, so that guest records are available outside the web app.

#### Acceptance Criteria

- Guest updates (including the unique-name rule, returned as 422) live in a shared action used by both `GuestController` and the API.
- `GET /api/v1/guests?search=` returns a paginated list. `GET /api/v1/guests/{id}` returns contact details and stay history. `PUT /api/v1/guests/{id}` updates name, email and phone.
- Access matches the web.
- Tests pass
- Pint, ESLint, Prettier, type check and build pass
- Verify in browser: editing a guest on the guest page still works

### US-008: Rooms, rates and property settings API

**Priority:** 8
As a manager using an API client, I want to read rooms and room types, change base rates, and read and update property settings, so that configuration isn't tied to the web app.

#### Acceptance Criteria

- Rate changes and property settings updates (including the locked settings save and channel sync on a rate change) live in shared actions used by both the web controllers and the API.
- `GET /api/v1/rooms` and `GET /api/v1/room-types` return rooms with readiness and inventory status, and types with base rates (centavos). `PUT /api/v1/room-types/{id}/rate` changes the base rate. `GET` and `PUT /api/v1/property` read and update property settings. The business date cannot be changed here.
- Access matches the web.
- Tests pass
- Pint, ESLint, Prettier, type check and build pass
- Verify in browser: editing a rate and saving property settings still work

### US-009: Overview, night audit and reports API

**Priority:** 9
As a manager using an API client, I want the front desk overview, the night audit close and no-show actions, and daily reports, so that end-of-day work can be done from any client.

#### Acceptance Criteria

- The close and no-show logic (property FOR UPDATE, pending arrival and departure blockers, daily report and watermark, inventory sync, channel sync) lives in shared actions used by both `NightAuditController` and the API. The overview and daily summary reuse the existing `FrontDeskOverview` and `DailySummary` services.
- `GET /api/v1/overview` returns KPIs, the queue and needs-attention items. `GET /api/v1/night-audit` returns the business date and its blockers. `POST /api/v1/night-audit/close` takes the reviewed `business_date` and closes it (422 with the same messages when blocked or stale). `POST /api/v1/reservations/{id}/no-show` marks a no-show.
- `GET /api/v1/reports/daily` returns a paginated list of daily reports, `GET /api/v1/reports/daily/{date}` returns one, and a CSV export is available as on the web.
- Access matches the web: overview for managers and receptionists, night audit and reports for managers.
- Tests pass
- Pint, ESLint, Prettier, type check and build pass
- Verify in browser: the night audit close and the reports page still work

### US-010: Channel manager API

**Priority:** 10
As a manager using an API client, I want to manage the Suitescape PH connection, listing mappings and sync activity, so that the channel can be monitored from any client.

#### Acceptance Criteria

- Settings updates (locked save, write-only secrets, production base URL check), listing mapping and sync retry live in shared actions used by both `ChannelManagerController` and the API.
- `GET /api/v1/channel` returns the connection status without secrets (only `api_key_set` and `webhook_secret_set`), the room type mappings, and paginated sync events. `PUT /api/v1/channel/settings`, `PUT /api/v1/room-types/{id}/listing` and `POST /api/v1/sync-events/{id}/retry` work like the web versions.
- Secrets never appear in any API response.
- Managers only.
- Tests pass
- Pint, ESLint, Prettier, type check and build pass
- Verify in browser: the Channel manager page still saves settings, maps listings and retries syncs

### US-011: Staff and activity log API

**Priority:** 11
As a manager using an API client, I want to manage staff accounts and read the activity log, so that administration doesn't require the web app.

#### Acceptance Criteria

- Staff create, role change, deactivate and reactivate (`lockForStaffChange`, the last-active-manager rule, releasing a housekeeper's rooms, activity log) live in shared actions used by both `StaffController` and the API. Deactivation also revokes the user's API tokens.
- `GET /api/v1/staff` and `POST /api/v1/staff` (201) list and create staff. `PUT /api/v1/staff/{id}/role`, `POST /api/v1/staff/{id}/deactivate` and `POST /api/v1/staff/{id}/reactivate` work like the web versions, including the self-change rules.
- `GET /api/v1/activity` returns the paginated activity log with the same date and staff filters as the web, and ignores invalid filters.
- Managers only.
- Tests pass
- Pint, ESLint, Prettier, type check and build pass
- Verify in browser: the Staff page still adds, changes and deactivates staff

## 4. Functional Requirements

- FR-1: All API routes live in `routes/api.php` under `/api/v1` and require a Sanctum bearer token, except token creation.
- FR-2: Each write operation is implemented once, in an action class under `app/Actions/<Module>/`. Web and API controllers only validate the request (shared Form Requests), call the action, and shape the response (Inertia redirect or JSON).
- FR-3: The API enforces the same role and module permissions and the same per-action rules (housekeeper own rooms, receptionist view-only housekeeping, manager-only modules) as the web.
- FR-4: The API returns the same validation and business-rule messages as the web, as 422 `{message, errors}`.
- FR-5: Responses use Laravel API Resources with a `data` wrapper. Lists use Laravel pagination `links` and `meta`. Money is integer centavos plus a formatted string. Dates are Y-m-d, timestamps ISO-8601, and enums are their string values.
- FR-6: Side effects are identical regardless of entry point: activity log entries, folio postings and channel sync events. Activity log descriptions keep the same wording.
- FR-7: Tokens can be revoked by their owner and are revoked automatically when the user is deactivated. A deactivated user's token gets 401.
- FR-8: Only JSON responses are returned from `/api/*`, including errors.
- FR-9: OpenAPI docs are generated by Scramble and reachable only by managers. They are disabled in production unless explicitly enabled.

## 5. Non-Goals

- No change to the Inertia UI's look or behavior, and no conversion of React pages to fetch from the API.
- No OAuth or third-party app authorization. Personal access tokens only.
- No token abilities or scopes beyond the user's role.
- No API for the Suitescape inbound webhook or the fake Suitescape server. These already exist separately.
- No mobile app.
- No API versioning beyond v1 for now.

## 6. Technical Considerations

- Keep the existing locking conventions exactly: `ReservationGuard` (`holdBusinessDate`, `lockFor`, `lockRoom`, `lockForPayment`), the property → reservation → room lock order, locking reads first under REPEATABLE READ, and `DB::transaction(..., ReservationGuard::ATTEMPTS)`. Move transactions into actions intact.
- Reuse the existing Form Requests from both controllers. Their `authorize()` logic must work for token-authenticated users. `$request->user()` is the same in both.
- `EnsureModuleAccess` and `EnsureUserIsActive` need JSON-aware behavior for API requests: 403 or 401 JSON instead of a redirect.
- Observers (Reservation, WorkOrder, RoomType) already trigger channel sync, so actions get it for free. Don't duplicate it.
- Activity log actor is `$request->user()` in both entry points.
- Sanctum's `personal_access_tokens` migration is added. The `User` model gets `HasApiTokens`.
- Scramble (`dedoc/scramble`) is added as a dependency, and its docs route is gated to managers.
- Tests: Pest feature tests per API module, with `Sanctum::actingAs` for most and a real token for the auth tests. Existing web tests must keep passing unchanged, except where a story deliberately changes them.

## 7. Success Metrics

- 100% of web write operations have an API equivalent backed by the same action class. No reservation, payment, housekeeping, maintenance, guest, rate, settings, night audit, channel or staff business logic remains in controllers.
- The full existing test suite passes after every story, and each story adds API tests for permissions, validation and the main flow.
- The OpenAPI docs list every `/api/v1` endpoint.

## 8. Open Questions

- Should API tokens expire after a set time (for example 30 days), or last until revoked? The default here is until revoked.
- Should list endpoints use cursor pagination for mobile infinite scroll, or the standard page-based pagination (the default)?
