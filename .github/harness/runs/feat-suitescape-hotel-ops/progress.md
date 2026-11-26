## Codebase Patterns
- Module access: add a case to `App\Enums\Module` and map roles in `Role::modules()`; routes use `->middleware('module:<key>')` and the sidebar reads the shared `navigation` prop.
- Record state changes with `ActivityLog::record($actor, 'Human readable sentence.')`.
- Tests are Pest on MySQL (`suitescape_test`); use `freezeSecond()` (not `freezeTime()`) when asserting DB timestamps.
- Inertia pages live in `resources/js/pages` (lowercase); `config/inertia.php` points the test page finder there.
- Property-wide settings and the business date come from `Property::current()`; build new modules by adding them to `$builtModules` in routes/web.php and registering real routes with the same `module:<key>` middleware.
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
