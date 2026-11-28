# Suitescape PH Hotel Operations

A property management system for a single hotel (Harborlight Hotel, Angeles City, Pampanga). It covers the front desk, housekeeping, maintenance, cashiering, the night audit and a two-way channel connection to the Suitescape PH marketplace.

Built with Laravel 12, Inertia 2, React 19, TypeScript, Tailwind CSS 4 and shadcn/ui, on MySQL.

## Modules

| Module | What it does |
|---|---|
| Overview | KPIs for the business date, the front desk queue (arrivals and departures), and items that need attention |
| Reservations | Weekly room calendar and list. Create, edit, check in, check out and cancel stays, with availability checks |
| Rooms & rates | Room types, base rates, room readiness and sellable / out-of-service inventory |
| Housekeeping | Assign rooms to housekeepers and update readiness (Dirty → Cleaning → Clean → Inspected) |
| Maintenance | Work orders. A work order with an out-of-service period blocks the room for those nights |
| Guests | Guest directory with contact details and stay history |
| Cashiering | Guest folios: room charges, payments and balances |
| Night audit | Closes the business date after pending arrivals and departures are handled, marks no-shows, and saves a daily report |
| Reports | Daily summaries with CSV export |
| Channel manager | Suitescape PH connection, room type to listing mapping, sync activity with retries, and inbound reservation webhooks |
| Staff & activity | Staff accounts, roles, deactivation and the activity log |
| Settings | Property details, timezone, check-in / check-out times, and the user's own profile and password. Staff can't delete their own accounts; a manager deactivates them instead, so payments and log entries keep their author |

### Roles

| Role | Access |
|---|---|
| Manager | All modules |
| Receptionist | Overview, Reservations, Housekeeping (view only), Guests, Cashiering |
| Housekeeper | Housekeeping |

Money is stored as integer centavos and shown in PHP. Dates follow the property's business date, which only moves forward when the night audit closes it.

## Requirements

- PHP 8.2+ with the `pdo_mysql` extension
- Composer 2
- Node.js 20+ and npm
- MySQL 8 (or MariaDB 10.6+)

## Getting started

```bash
git clone https://github.com/nheya-cloudstaff/hotel-management.git
cd hotel-management

composer install
npm install

cp .env.example .env
php artisan key:generate
```

Create a database and user (utf8mb4), then set the `DB_*` values in `.env`:

```sql
CREATE DATABASE suitescape CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE suitescape_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'suitescape'@'%' IDENTIFIED BY 'change-me';
GRANT ALL ON suitescape.* TO 'suitescape'@'%';
GRANT ALL ON suitescape_test.* TO 'suitescape'@'%';
```

Run the migrations and load the sample data:

```bash
php artisan migrate --seed
```

Start the app. This runs the web server, the queue worker, the log viewer and Vite together:

```bash
composer run dev
```

Open the `APP_URL` from `.env` (by default http://localhost:8000). If you serve on another port, set `APP_URL` to match **before** seeding, because the sample channel connection points at `{APP_URL}/fake-suitescape`.

### Sample accounts

Every sample account uses the password `password`. Change these before using the app with real data.

| Email | Role |
|---|---|
| manager@harborlight.test | Manager |
| reception@harborlight.test | Receptionist |
| housekeeping@harborlight.test | Housekeeper |

## Suitescape PH channel

The app pushes availability and rates to Suitescape PH and accepts marketplace bookings through a signed webhook (`POST /webhooks/suitescape`). The full contract is in [docs/suitescape-api.md](docs/suitescape-api.md).

For local development, `SUITESCAPE_FAKE_SERVER=true` serves a stand-in API at `/fake-suitescape`. It is never registered when `APP_ENV=production`. To act as Suitescape PH and send a booking to your own app:

```bash
php artisan suitescape:send-sample created --listing=SSP-HARBOR-DQ --reference=SSP-SAMPLE-1 --guest="Daniel Cruz" --nights=2
php artisan suitescape:send-sample modified --reference=SSP-SAMPLE-1 --nights=3
php artisan suitescape:send-sample cancelled --reference=SSP-SAMPLE-1
```

Channel pushes run as queued jobs, so a queue worker must be running (`composer run dev` starts one).

## JSON API

Every module is available as a versioned JSON API under `/api/v1`. The web pages and the API call the same action classes (`app/Actions`), so each rule is written once. The API uses the same roles and permissions as the web app.

Sign in for a personal access token, then send it as a bearer token:

```bash
curl -X POST http://localhost:8000/api/v1/auth/tokens \
  -H 'Accept: application/json' \
  -d email=reception@harborlight.test -d password=password -d device_name="Front desk iPad"

curl http://localhost:8000/api/v1/me -H 'Authorization: Bearer <token>'
```

- `GET /api/v1/auth/tokens` lists your tokens, `DELETE /api/v1/auth/tokens/current` signs out the token in use, and `DELETE /api/v1/auth/tokens/{id}` revokes another of your tokens.
- Sign-in is limited to 5 failed attempts per email and IP, and 20 attempts per minute per IP. Other requests are limited to 120 per minute per user.
- API sign-ins, sign-outs and token revocations appear in the activity log.
- Deactivating a staff member revokes all of their tokens.
- Errors are always JSON. 422 responses carry `{message, errors}`, the same messages as the web forms.

Managers can browse the generated OpenAPI docs at `/docs/api` while signed in to the web app. In production the docs are off unless `API_DOCS_IN_PRODUCTION=true`.

## Testing and quality checks

The tests use the `suitescape_test` MySQL database configured in `phpunit.xml`.

```bash
./vendor/bin/pest          # feature and unit tests
vendor/bin/pint --test     # PHP code style
npx eslint .               # ESLint (npm run lint also applies fixes)
npm run format:check       # Prettier
npm run types              # TypeScript
npm run build              # production build
```

GitHub Actions runs these checks on every push (`.github/workflows`).

## Deploying to production

- Set `APP_ENV=production`, `APP_DEBUG=false` and a real `APP_URL` served over HTTPS.
- Set `SUITESCAPE_FAKE_SERVER=false`.
- Run `php artisan migrate --force` without `--seed`. There is no sign-up page, so create the first manager in `php artisan tinker`:

  ```php
  App\Models\User::create(['name' => 'Your Name', 'email' => 'you@example.com', 'password' => 'a-long-unique-password', 'role' => 'manager']);
  ```

  Further staff accounts are added from **Staff & activity**. The sample data seeder refuses to run in production, because its accounts use a published password.
- In production, passwords need at least 12 characters and are checked against known data breaches, and the Suitescape PH base URL must use HTTPS and resolve to a public address.
- Run a queue worker under a process supervisor: `php artisan queue:work --tries=1`.
- Build the front end with `npm run build`, then cache the config with `php artisan config:cache` and `php artisan route:cache`.

## Project layout

```
app/Enums                    Roles, modules, reservation statuses and actions
app/Http/Controllers         One controller per module, plus Api/V1/ for the JSON API, Webhooks/ and the Fake/ Suitescape server
app/Services                 Reservation locking, calendar, overview, daily summary, Suitescape client and sync
app/Jobs                     Outbound channel pushes and inbound event processing
resources/js/pages           Inertia React pages, one per module
docs/suitescape-api.md       Suitescape PH channel contract
.github/harness              Product requirements and the story-by-story build log
```

## Known limitations

- Re-enabling the channel does not push changes made while it was disabled. Use **Retry sync** or edit a rate to trigger a push.
- Front desk bookings can be created with a check-in date before the business date.
