# Suitescape PH Hotel Operations

## 1. Introduction/Overview

Build the Suitescape PH Hotel Operations mockup (https://suitescape-hotel-mockup.johnkevinpaunel.chatgpt.site/) as a working app: one standalone Laravel + React (Inertia) app for running a single hotel (Harborlight Hotel, Angeles City, Pampanga). It covers front desk operations, rooms and rates, housekeeping, maintenance, guests, cashiering, night audit, reports, staff access, settings, and a real two-way channel integration with the Suitescape PH marketplace.

The work is split into sprint-sized vertical slices. Each story is built and verified in its own session, so the app grows step by step instead of being generated in one prompt.

## 2. Goals

- Reproduce the mockup's 12 modules with real, persisted data and working actions.
- Enforce role-based access for Manager, Receptionist and Housekeeper.
- Prevent double bookings and bookings on out-of-service rooms.
- Track guest folios accurately (charges, payments, balance) in PHP.
- Close the business day through a night audit that blocks on unresolved arrivals and departures.
- Sync availability and rates out to Suitescape PH, and receive marketplace reservations in, through a defined API contract and a fake server for testing.
- Deliver each module as an independently testable increment.

## 3. User Stories

### US-001: App foundation, login and role-based shell

**Priority:** 1
As a staff member, I want to sign in and see a navigation shell limited to my role so that I only reach the modules I'm allowed to use.

#### Acceptance Criteria

- Laravel 12 + Inertia + React (TypeScript, Tailwind) app scaffolded from the official React starter kit, with Pest, Pint, ESLint and TypeScript checks configured.
- Users have a role: `manager`, `receptionist` or `housekeeper`. Seeder creates one user per role.
- Email/password login. Logged-out users are sent to login.
- Layout matches the mockup: dark sidebar with Operations / Finance / Property groups, a top bar showing the property name and the signed-in user, and a placeholder page for every module.
- Sidebar items and routes are filtered by role. Manager: all modules. Receptionist: Overview, Reservations, Guests, Cashiering, Housekeeping (view). Housekeeper: Housekeeping only. Direct URL access to a forbidden module returns 403.
- An activity log service records who did what and when. Login events are logged.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-002: Property settings

**Priority:** 2
As a manager, I want to view and edit property settings so that the app reflects my hotel's details and policies.

#### Acceptance Criteria

- Settings page shows property name, location, time zone, currency, check-in time, checkout time, notification preferences, and the current business date.
- Seeded defaults: Harborlight Hotel, Angeles City, Pampanga, Asia/Manila, PHP, 2:00 PM, 12:00 PM.
- Only a manager can edit. Changes are validated, saved, and logged in the activity log.
- The property name in the sidebar/top bar and the page subtitle date come from settings.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-003: Rooms & rates

**Priority:** 3
As a manager, I want to manage room types, rooms and nightly base rates so that inventory and pricing are correct.

#### Acceptance Criteria

- Room types (Deluxe Queen ₱3,200, Premier Twin ₱4,100, Family Suite ₱5,600) and rooms 101, 102, 103, 201, 202, 301 are seeded.
- Each room has a readiness status (Clean, Dirty, Cleaning, Inspected) and an inventory status (Sellable, Out of service).
- The Rooms & rates table lists room, type, base rate, readiness and inventory.
- A manager can edit a room type's base rate through an "Edit rate" dialog. Rates must be positive PHP amounts. Changes are logged.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-004: Create and list reservations

**Priority:** 4
As a receptionist, I want to create reservations and see them all in a list so that I can take bookings for direct and walk-in guests.

#### Acceptance Criteria

- "+ New reservation" dialog: guest name, room, check-in date, checkout date, booking source (Direct, Walk-in, Suitescape PH).
- Saving creates the guest record (or reuses a matching one) and a reservation with status Confirmed.
- Validation: checkout is after check-in; the room is not booked for overlapping nights; the room is not out of service for any of those nights. Errors show inline.
- The Reservations page "All reservations" table shows guest, source, room, stay dates and status.
- Seeder recreates the mockup's sample reservations (Maria Santos, Paolo Reyes, Andrea Lim, Daniel Cruz, Camille Tan).
- Creation is logged.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-005: Weekly room calendar

**Priority:** 5
As front desk staff, I want a weekly room calendar so that I can see occupancy and availability at a glance.

#### Acceptance Criteria

- Grid with rooms as rows and 7 days as columns. The business date column is highlighted.
- Previous / next week buttons and a "Today" button that jumps back to the business date's week.
- Reservations appear as bars spanning their nights, coloured to match the legend: Checked in, Suitescape PH, Direct / walk-in, Out of service.
- Out-of-service periods appear as bars.
- Clicking a reservation bar opens that reservation (detail placeholder until US-006).
- The calendar shows on both Overview and Reservations.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-006: Reservation detail and stay lifecycle

**Priority:** 6
As a receptionist, I want to open a reservation and check in, edit, check out, or cancel it so that each stay's status stays accurate.

#### Acceptance Criteria

- Detail panel shows guest, room, stay dates, source, status and balance, with actions that depend on status.
- Check in: only for Confirmed reservations arriving on the business date, and only if the room is Clean or Inspected. Status becomes Checked in.
- Check out: only for Checked in reservations. Status becomes Checked out and the room's readiness becomes Dirty.
- Edit stay: change room or dates, re-validated with the US-004 availability rules.
- Cancel reservation: only before check-in. Status becomes Cancelled and the nights become free again.
- Every action is logged. Invalid transitions are rejected on the server.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-007: Cashiering and guest folios

**Priority:** 7
As a receptionist, I want a folio per reservation with charges and payments so that I can collect what each guest owes.

#### Acceptance Criteria

- Each reservation has a folio. Room charges are posted as nights × the base rate when the reservation is booked, and recalculated when the stay is edited.
- "Record payment" captures amount, method (Cash, Card, GCash, Bank transfer) and reference. The amount must be positive and no more than the balance.
- Cashiering page lists guest, room charges, payments, balance and an "Open folio" link. The folio view lists each line item.
- Balance shows in the reservation detail panel.
- Checkout is blocked while the balance is above ₱0.
- Payments are logged.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-008: Housekeeping

**Priority:** 8
As a housekeeper, I want to see my assigned rooms and update their readiness so that the front desk knows which rooms are ready.

#### Acceptance Criteria

- Room turnover table: room, type, assigned housekeeper, readiness, and an "Update" action.
- A manager can assign each room to a housekeeper.
- Housekeepers see only their assigned rooms and can move readiness Dirty → Cleaning → Clean. Only a manager can mark a room Inspected.
- Receptionists see the table read-only.
- Updates are logged (e.g. "Room 202 marked inspected by Liza Reyes").
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-009: Maintenance work orders

**Priority:** 9
As a manager, I want to log maintenance issues and take rooms out of service until a set date so that broken rooms can't be sold.

#### Acceptance Criteria

- Create a work order with room, issue description, and an optional "out of service through" date.
- An open work order with an out-of-service date sets the room to Out of service for that period. The calendar shows it, and reservations for those nights are blocked.
- A work order can't take a room out of service for nights that already have a reservation (error lists the conflicts).
- "Clear repair" closes the work order and makes the room Sellable again.
- Actions are logged.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-010: Guest directory

**Priority:** 10
As front desk staff, I want a searchable guest directory with stay history so that I can find returning guests quickly.

#### Acceptance Criteria

- Guest directory table: guest, last listed stay, booking source, and a "View stay" action.
- Search by guest name.
- Guest detail shows contact fields (name, email, phone) and all of the guest's reservations. Contact fields can be edited.
- "View stay" opens the reservation detail.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-011: Front desk overview dashboard

**Priority:** 11
As front desk staff, I want an overview dashboard so that I can see today's workload in one place.

#### Acceptance Criteria

- KPI cards for the business date: Occupancy (in-house ÷ sellable rooms, e.g. "1 of 5 sellable rooms"), Arrivals due, Departures due, and Room turnover (rooms Dirty or Cleaning).
- Front desk queue lists today's pending arrivals and departures, each with an "Open" action.
- "Needs attention" lists housekeeping rooms not ready for today's arrivals and failed channel syncs (shown once US-013 exists), each linking to its module.
- Includes the weekly calendar from US-005.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-012: Night audit and daily report

**Priority:** 12
As a manager, I want to close the business day and review a daily summary so that each day's operations are reconciled.

#### Acceptance Criteria

- Night audit page shows the business date, departures still awaiting checkout, arrivals still awaiting check-in, and the business date status (Open / Closed).
- "Review close" lists the blockers. Close is disabled while any arrival or departure is unresolved.
- An arrival can be marked No-show from the audit, which releases the room.
- Closing saves a daily snapshot (physical rooms, sellable rooms, occupancy, arrivals, departures, payments taken) and moves the business date forward by one day.
- Reports page shows the daily operations summary for any closed or current date and can export it to CSV.
- Close is logged and restricted to managers.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-013: Suitescape PH channel connection and outbound sync

**Priority:** 13
As a manager, I want to connect to Suitescape PH and push availability and rates so that the marketplace always shows accurate inventory.

#### Acceptance Criteria

- Channel settings: base URL, API key (stored encrypted), webhook secret, and enable/disable.
- Room type mapping table (room type → marketplace listing) with a Mapped / Unmapped status.
- Changes to availability (reservations, out of service) and base rates queue an outbound sync job for the affected mapped room types, following the documented API contract.
- Sync activity table shows reference, event, status (Pending, Synced, Retry required) and a "Retry sync" action for failed jobs. Failures retry automatically with backoff.
- A local fake Suitescape server (route or artisan command) and `Http::fake` tests cover success and failure.
- API contract documented in `docs/suitescape-api.md`.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-014: Suitescape PH inbound reservations

**Priority:** 14
As front desk staff, I want marketplace bookings to arrive in the app automatically so that I never double-book across channels.

#### Acceptance Criteria

- A signed webhook endpoint accepts reservation created / modified / cancelled events. Requests with a bad signature are rejected with 401.
- Events are idempotent by external reference. Repeating the same event doesn't create duplicates.
- Created reservations use source Suitescape PH and go through the same availability and folio rules. Conflicts are recorded in sync activity as Retry required instead of overbooking.
- Each inbound event appears in sync activity and the activity log (e.g. "Suitescape PH reservation received for Daniel Cruz").
- The fake server can send sample inbound events.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

### US-015: Staff management and activity log

**Priority:** 15
As a manager, I want to manage staff accounts and review the activity log so that access stays controlled and actions are traceable.

#### Acceptance Criteria

- Staff access table: name, role, and an access description for each role.
- A manager can invite or create staff, change their role, and deactivate them. Deactivated users can't sign in. A manager can't demote or deactivate themselves.
- Activity log page lists entries newest first with time, actor and description, filterable by date and staff member.
- Pint, ESLint and TypeScript checks pass.
- Tests pass.
- Verify in browser.

## 4. Functional Requirements

- FR-1: The system must authenticate users with email and password and give each user exactly one role (manager, receptionist, housekeeper).
- FR-2: The system must restrict modules and actions by role on both server and client.
- FR-3: The system must keep one property's settings, including time zone (Asia/Manila), currency (PHP), check-in/checkout times and the current business date.
- FR-4: The system must manage room types with base rates, and rooms with readiness and inventory statuses.
- FR-5: The system must prevent overlapping reservations for the same room and reservations on out-of-service nights.
- FR-6: The system must support the reservation lifecycle Confirmed → Checked in → Checked out, plus Cancelled and No-show, and reject invalid transitions.
- FR-7: The system must keep a folio per reservation with room charges, payments and a balance, and block checkout while the balance is unpaid.
- FR-8: The system must let housekeepers update readiness for their assigned rooms only.
- FR-9: The system must support maintenance work orders that take rooms out of service through a date.
- FR-10: The system must provide a weekly room calendar, an overview dashboard and a guest directory.
- FR-11: The system must close the business day only when no arrivals or departures are unresolved, save a daily snapshot, and move the business date forward.
- FR-12: The system must push availability and rate changes to Suitescape PH, receive signed inbound reservation events idempotently, and show sync activity with retry.
- FR-13: The system must record an activity log entry for every state-changing action.

## 5. Non-Goals

- Multi-property or multi-tenant support.
- Online payment gateway (payments are recorded by hand).
- Guest-facing booking site or guest portal.
- Dynamic or seasonal pricing, taxes and discounts (base rate only).
- Integrations with other OTAs (Booking.com, Agoda, etc.).
- Mobile app.

## 6. Technical Considerations

- Stack: Laravel 12, Inertia 2, React 19 + TypeScript, Tailwind, shadcn/ui (from the starter kit), Pest.
- Database: SQLite for local and test, MySQL-compatible migrations.
- Money is stored as integer centavos and shown as ₱ with thousands separators.
- Dates use the property time zone. A "night" is the check-in date up to (but not including) the checkout date.
- Authorization through policies/gates. Role checks are shared with the frontend through Inertia props.
- Queue driver `database` for channel sync jobs. Outbound HTTP through a `SuitescapeClient` behind an interface, so it can be faked.
- Availability and lifecycle rules live in domain services, reused by the UI and the inbound webhook.
- Visual design follows the mockup (navy sidebar, white cards, coloured status pills).

## 7. Success Metrics

- All 15 stories are delivered, each with passing Pest tests and lint/type checks.
- Zero double bookings in tests covering overlapping and edge-day reservations, including inbound channel events.
- Every role-restricted route is covered by an authorization test.
- The seeded demo reproduces the mockup's Overview numbers (20% occupancy, 2 arrivals, 1 departure, 2 rooms in turnover) on Nov 26, 2026.

## 8. Open Questions

- What is the real Suitescape PH API contract? US-013/US-014 define our own contract until it's available.
- Should checkout be allowed with an unpaid balance if a manager overrides it?
- Should night audit post room charges nightly instead of at booking?
- Is guest email/phone required for walk-ins?
