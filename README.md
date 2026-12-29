# SmartWaste Kombolcha – Full Stack System

A complete Smart Waste Collection Management System built for **Kombolcha City**, Ethiopia.

---

## Tech Stack

| Layer | Technology | Version |
|-------|-----------|---------|
| Frontend | HTML5 + CSS3 + Bootstrap 5 + Chart.js + Leaflet.js | Bootstrap 5.3 |
| Backend API | Laravel | 13.x |
| Runtime | PHP | 8.3+ |
| Authentication | Laravel Sanctum | 4.x |
| Database | MySQL | 8.0+ |
| Maps | Leaflet.js + OpenStreetMap | 1.9 |

---

## Project Structure

```
smart-waste-collection/
│
├── frontend/                        ← HTML/CSS/JS Frontend (no build step)
│   ├── index.html                   ← Public landing page
│   ├── sw.js                         ← Offline app shell cache (never caches API/user data)
│   ├── css/style.css                ← Main stylesheet
│   ├── js/
│   │   ├── main.js                  ← Shared utilities, auth, API helper
│   │   ├── admin.js                 ← Admin dashboard — real API integration
│   │   ├── offline-store.js         ← IndexedDB offline queue and sync engine (collector)
│   │   └── i18n.js                  ← English / Amharic translation module
│   ├── scripts/
│   │   ├── configure-csp.mjs        ← CSP meta-tag helper for the HTML pages
│   │   └── test-offline-shell.mjs   ← Offline shell tests (update banner, missing assets, cache cleanup)
│   └── pages/
│       ├── login.html               ← Login page
│       ├── register.html            ← Citizen registration
│       ├── admin-dashboard.html     ← Admin panel
│       ├── collector-dashboard.html ← Collector panel
│       ├── citizen-dashboard.html   ← Citizen portal
│       ├── reset-password.html      ← Password reset (from the e-mailed link)
│       └── privacy.html, terms.html ← Legal pages
│
├── backend/                         ← Laravel 13 API (authoritative backend)
│   ├── app/
│   │   ├── Http/
│   │   │   ├── Controllers/Api/     ← API controllers
│   │   │   └── Middleware/          ← EnsureUserHasRole, EnsureActiveUser, SecurityHeaders, RequestCorrelationId
│   │   ├── Mail/                    ← Mailable classes (AccountApproved, BinFull, MissedCollection, ReportStatusChanged, ScheduleChanged)
│   │   ├── Models/                  ← Eloquent models
│   │   └── Services/MailService.php ← Shared mail-dispatch helper (queue guard + error isolation)
│   ├── bootstrap/app.php            ← App bootstrap, routing, middleware
│   ├── database/
│   │   ├── migrations/              ← Laravel migrations (authoritative schema)
│   │   └── seeders/                 ← Demo seed data (development only)
│   ├── routes/api.php               ← All API routes with role middleware
│   ├── routes/console.php           ← Artisan commands (app:create-admin, reports:privatize-photos) and scheduler
│   ├── tests/Feature/               ← PHPUnit feature tests (run with `php artisan test`)
│   ├── vendor/                      ← Composer packages (not committed)
│   ├── artisan
│   ├── composer.json
│   └── .env.example                 ← Environment template (copy to .env)
│
├── docs/openapi.yaml                ← OpenAPI description of the API
├── .github/workflows/backend.yml    ← CI: migrations + tests
└── README.md
```

---

## System Roles

| Role | Access |
|------|--------|
| **Admin** | Full dashboard – bins, collectors, routes, reports, zones, disposal centers, analytics |
| **Collector** | Assigned route, bin checklist, collection logging, assigned citizen reports (resolve/reject), disposal delivery records, history |
| **Citizen** | Submit reports, track report status, nearby bins, pickup schedule |

---

## Requirements

| Requirement | Minimum version | Notes |
|-------------|----------------|-------|
| PHP | 8.4 | Laravel 13 with Symfony 8.1 dependencies requires PHP ≥ 8.4.1 |
| PHP `zip` extension | Enabled | Required for the admin XLSX analytics export |
| PHP `gd` and `exif` extensions | Enabled | Required for safe report-photo decoding, orientation handling, and metadata-stripping re-encoding |
| Composer | 2.x | Dependency manager |
| MySQL | 8.0 | Primary database |
| Node.js | 20.x | Only needed if editing frontend assets |

| Windows users: The easiest way to get PHP 8.4+ and Composer is [Laravel Herd](https://herd.laravel.com/windows).  
> **Linux/macOS**: Use `brew install php` or the official `php.new` installer.

## CI and operations

GitHub Actions runs on every push and pull request to `main`/`master`. The pipeline steps in order:

1. **Validate `composer.json`** — confirms the manifest is well-formed before any packages are fetched.
2. **Install dependencies** — `composer install --no-interaction --prefer-dist`.
3. **Audit dependencies** — `composer audit` checks all installed packages against the PHP Security Advisories database and fails the build on any known vulnerability.
4. **Check PHP formatting** — `vendor/bin/pint --test` enforces the project's code style. The build fails if any file is not formatted correctly.
5. **Configure environment** — copies `.env.example`, generates `APP_KEY`, and creates the SQLite test database.
6. **Run migrations** — `php artisan migrate --force` against the SQLite test database.
7. **Run tests** — `php artisan test` (PHPUnit feature and unit tests).
8. **Validate OpenAPI spec** — `redocly lint docs/openapi.yaml` checks the contract for structural errors and broken references.
9. **Check JavaScript syntax** — `node --check` on `main.js`, `admin.js`, `offline-store.js`, `i18n.js`, and `sw.js`.
10. **Test the offline application shell** — `node --test frontend/scripts/test-offline-shell.mjs` verifies the new-version update notification wiring, the rollback of a failed first install (no internet), the precache list covering every dashboard page, the deletion of old caches after an update, that no shell-referenced static asset is missing, and that pagination controls are present on every paginated screen. Browser-level offline procedures are documented in [docs/offline-testing.md](docs/offline-testing.md).

A second job, **mysql-concurrency**, runs the collection/task creation, unique-constraint, transactional-delete and retention tests against a real MySQL 8.0 service, so concurrency behaviour is proven on the production engine and not only on SQLite.

Scope note, stated honestly: the concurrency tests simulate the competing request inside a single PHPUnit process (the row is changed between model binding and the locked re-read). They verify lock/re-check logic and engine-level unique constraints, not genuine parallel traffic. Real concurrent load testing requires a separate tool against a deployed MySQL instance and is intentionally out of scope for this suite.

Workflow file: `.github/workflows/backend.yml`.

Operational references:

- [OpenAPI API contract](docs/openapi.yaml)
- [Database backup and restore instructions](docs/database-backups.md)
- [Offline and update test procedures](docs/offline-testing.md)
- Local CI-equivalent checks: `cd backend`, `php artisan test`,
  `vendor/bin/pint --test`, and `node --test frontend/scripts/test-offline-shell.mjs`

---

### Collector offline use

Serve the frontend over HTTPS (or localhost during development). After a collector
opens the dashboard while online, its service worker caches the static app shell
and the collector task list is cached in IndexedDB. On later offline visits the
dashboard shell and that collector's tasks reopen locally; collection submissions
remain queued until connectivity returns. Failed records can be retried manually,
and successfully synced records older than 30 days are pruned when the offline
store starts. The service worker does not cache API responses, bearer-authenticated
requests, or private report photographs.
To reopen an authenticated collector session after closing the browser, select
**Remember me** at sign-in. The service worker caches the app shell, but does not
persist authentication credentials or extend the server token lifetime.

When a new application version is deployed (the shell version in `sw.js` is
bumped), signed-in users get an update banner — in English or Amharic — with
**Update now** / **Later**, so an update never interrupts unsaved work. A first
installation attempted without internet leaves no partial cache, activation of
a new version deletes the previous version's caches, and the offline shell
always covers every page. These guarantees are checked automatically in CI
(`frontend/scripts/test-offline-shell.mjs`) and can be re-verified in a browser
with the procedures in [docs/offline-testing.md](docs/offline-testing.md).

---

## Setup Instructions

### 1. Create the MySQL database

Log into MySQL and run:

```sql
CREATE DATABASE smartwaste_kombolcha
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
```

Or use phpMyAdmin / MySQL Workbench to create the database with the same settings.

> **SQLite (quick local testing):** If you prefer SQLite and do not want to install MySQL,
> see the [SQLite section](#sqlite-alternative) at the bottom of this file.

---

### 2. Backend setup

```bash
# 1. Enter the backend directory
cd backend

# 2. Install PHP dependencies
composer install

# 3. Copy the environment template
cp .env.example .env        # Linux/macOS
copy .env.example .env      # Windows

# 4. Open .env and set your database credentials:
#    DB_DATABASE=smartwaste_kombolcha
#    DB_USERNAME=root
#    DB_PASSWORD=your_mysql_password

# 5. Generate the application encryption key
php artisan key:generate

# 6. Run all migrations (creates all tables with indexes and constraints)
php artisan migrate

# (Report photos are stored on the PRIVATE disk and served only through
#  GET /api/reports/{id}/photo to the report owner, assigned collector or an admin.
#  No `storage:link` is needed for them.)

# 7. (Development only) Seed demo data (admin, collectors, citizens, bins, routes)
php artisan db:seed

# 8. Start the development server
php artisan serve
# → API available at http://localhost:8000/api
```

> **Schema authority — migrations only.** The former MySQL reference dump
> (`backend/database/smartwaste_kombolcha.sql`) was removed from the project: it
> carried demo accounts with weak bcrypt hashes, and keeping a dump alternative
> invites the fatal mistake of importing it and then running migrations. Create
> every environment — development, CI and production — with
> `php artisan migrate --force`.
>
> ⚠ **Demo credentials exist only through `php artisan db:seed`.** The seeder
> refuses to run when `APP_ENV=production`, and its accounts use intentionally
> weak passwords (`admin123`, `collector123`, `citizen123`). Never seed a
> production or shared database and never reuse those passwords. Create the
> first administrator with `php artisan app:create-admin` instead. Report
> photos are private and are served through the authenticated
> `GET /api/reports/{id}/photo` endpoint.

---

### 3. Frontend setup

The frontend is a static HTML, CSS, and JavaScript application using Bootstrap,
Chart.js, and Leaflet. It is not a React or Flutter app and has no frontend
build step. Serve it over HTTP (for example with VS Code Live Server):

```
# VS Code Live Server (recommended for local dev)
# Right-click frontend/index.html → "Open with Live Server"
```

The frontend connects to `http://localhost:8000/api` by default in development. For a
production deployment, generate the page API base and CSP together:

```bash
SWK_API_BASE_URL=https://api.example.com/api node frontend/scripts/configure-csp.mjs
```

On PowerShell, use `$env:SWK_API_BASE_URL="https://api.example.com/api"` before running
the command. The generator updates every frontend HTML page, hashes its inline scripts
and handler attributes, adds the configured API origin only to `connect-src` and
`img-src`, and removes localhost origins and `unsafe-inline` from `script-src`.
For same-origin API hosting, omit `SWK_API_BASE_URL`. For local development, run
`node frontend/scripts/configure-csp.mjs --development`; that explicit mode enables the
local API origins and inline scripts. Set `FRONTEND_URL` to the public
frontend root (the directory containing `pages/`) so password-reset links point
to the correct page. Set `CORS_ALLOWED_ORIGINS` to the exact frontend origins in `backend/.env`. Password
reset mail uses `MAIL_MAILER`; the development default (`log`) writes the link
to the Laravel log instead of delivering email.

### Production email and queue worker

Set the following values in `backend/.env` using credentials and sender
details supplied by your SMTP provider. Keep the actual credentials out of
source control.

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_SCHEME=null
MAIL_USERNAME=your_username
MAIL_PASSWORD=your_password
MAIL_FROM_ADDRESS=noreply@example.com
MAIL_FROM_NAME="SmartWaste Kombolcha"
QUEUE_CONNECTION=database
```

Use the port and encryption settings required by your provider. Verify that
the sender is authorized with that provider. From `backend/`, run migrations
and refresh cached configuration during deployment.

```bash
php artisan migrate --force
php artisan config:cache
php artisan queue:restart
php artisan queue:work --queue=default --tries=3 --backoff=60
```

Run the worker under a process supervisor or service manager so it starts
again after a restart or deployment. Monitor worker logs and failed jobs.
`queue:restart` requests that existing workers exit after their current job.
The supervisor should start a fresh worker with the updated configuration.

```bash
php artisan queue:failed
php artisan queue:retry <failed-job-uuid>
```

Investigate the failure and restore the mail transport before retrying.
Retrying may deliver a duplicate if the provider accepted the message before
the connection failed. A queued notification indicates dispatch to the queue,
and delivery should be verified in the provider dashboard and recipient inbox.
Password reset and contact-form mail currently use synchronous delivery.

---

## Development-only demo accounts

These fixed accounts exist only for local development and demonstrations. The
`db:seed` command refuses to run when `APP_ENV=production`, and the demo seeder
has its own production guard. **Never use these demo passwords on a public or
production server.**

> ⚠ **Production setup:** Do not seed or import demo accounts into a production
> database. If the SQL dump has already been imported, delete the demo accounts
> from the database immediately:
> ```sql
> DELETE FROM users WHERE email IN (
>   'admin@smartwaste.et','dawit@smartwaste.et','selam@smartwaste.et',
>   'yonas@smartwaste.et','tigist@smartwaste.et','mulugeta@email.com',
>   'sara@email.com','yared@email.com','bereket@email.com'
> );
> ```
> Then establish the first real administrator:

```bash
php artisan migrate --force
php artisan app:create-admin
```

The command prompts for a name, email, and matching password of at least 12
characters. It does not print or store a fixed password in source code.

| Role | Email | Password |
|------|-------|----------|
| Admin | admin@smartwaste.et | admin123 |
| Collector | dawit@smartwaste.et | collector123 |
| Citizen | mulugeta@email.com | citizen123 |

> These accounts are created by `php artisan db:seed` in development only.
> The passwords shown above are intentionally weak demo values — they must
> never appear on a public server.

---

## Citizen registration approval

Public citizen registration creates a pending account and does not issue an access token. An administrator can review the Citizens section in the admin dashboard and approve pending registrations. Approved users receive an in-app notification and an email when a real mail transport is configured. The default MAIL_MAILER=log only writes mail to the Laravel log; configure SMTP or another production mailer for delivery.

Login attempts are limited per source IP and per normalized account identifier. Production instances must share a cache store. The default database cache is shared when all instances use the same database; Redis is recommended for multi-instance deployments. When behind a reverse proxy, set TRUSTED_PROXIES to only the proxy addresses/CIDRs used by your host.

API responses include an `X-Request-ID` correlation header. Unexpected exceptions are written through Laravel's configured logging channel with the request ID, user ID when available, HTTP method, and path. The default log stack writes daily files under `backend/storage/logs`; production deployments can set `LOG_CHANNEL=stderr` or configure a centralized Laravel log channel. Set `APP_DEBUG=false` in production.

## API Endpoints

### Authentication (public)
| Method | Endpoint | Description |
|--------|----------|-------------|
| POST | `/api/auth/register` | Register new citizen. Required fields: `first_name`, `last_name`, `email`, `password`, `password_confirmation`. Optional: `phone` (Ethiopian mobile format), `zone_id` (integer — use the `id` field from `GET /zones`; not a zone name string). || POST | `/api/auth/login` | Login — returns a Sanctum bearer token (8-hour maximum lifetime) |
| POST | `/api/auth/forgot-password` | Email a time-limited password reset link |
| POST | `/api/auth/reset-password` | Complete a password reset using its token |
| GET | `/api/auth/me` | Authenticated user profile |
| PUT | `/api/auth/profile` | Any auth | Edit own first name, last name and phone (role, status and zone stay administrator-controlled) |
| PUT | `/api/auth/password` | Any auth | Change own password (`current_password`, `password`, `password_confirmation`); other devices are signed out; 5 attempts per minute |
| POST | `/api/auth/logout` | Logout — revokes the current bearer token |
| GET | `/api/stats` | Public system statistics (no auth) |

### Waste Bins
| Method | Endpoint | Role | Description |
|--------|----------|------|-------------|
| GET | `/api/bins` | Any auth | List bins (paginated, filterable). Admin: all bins · collector: bins on their assigned *active* routes · citizen: bins in their own zone |
| POST | `/api/bins` | Admin | Create bin |
| PUT | `/api/bins/{id}` | Admin | Update bin |
| DELETE | `/api/bins/{id}` | Admin | Delete bin (blocked if has history) |
| POST | `/api/bins/{id}/collect` | Collector | Mark bin collected (concurrency-safe) |
| PATCH | `/api/bins/{id}/fill-level` | Admin | Update IoT fill level |
| POST | `/api/bins/{id}/device-token` | Admin | Register or rotate the bin's sensor credential |
| PATCH | `/api/devices/fill-level` | Device token | Submit a sensor reading with a unique `reading_id` |
| GET | `/api/devices` | Admin | Review registered devices and 24-hour connectivity state |
| GET | `/api/bins/{id}/device-readings` | Admin | Review stored fill-level sensor history |

Device readings require `fill_level` (0–100) and a device-generated `reading_id`; replaying an ID is acknowledged without changing the bin or adding another history row. `reported_at` is optional, while `received_at` is server recorded. A device is shown online when its last authenticated reading arrived within 24 hours, offline after that, and `never_connected` until its first reading. Device credentials are hashed at rest and can be rotated by an administrator.

### Reports
| Method | Endpoint | Role | Description |
|--------|----------|------|-------------|
| GET | `/api/reports` | Admin / Citizen | List reports (citizens see own only) |
| POST | `/api/reports` | Citizen | Submit report. Only inside the citizen's registered zone: a citizen without a zone must ask an administrator to assign one; a `zone_id` or `bin_id` from another zone, and deleted or inactive bins, are rejected (damaged bins can be reported) |
| GET | `/api/reports/{id}` | Owner (Citizen) / Assigned Collector / Admin | View report (IDOR-protected) |
| GET | `/api/reports/{id}/updates` | Owner / Admin | Full status history |
| PATCH | `/api/reports/{id}/resolve` | Admin / Assigned Collector | Resolve with notes; collectors can resolve only their assigned reports |
| PATCH | `/api/reports/{id}/assign` | Admin | Assign to collector |
| PATCH | `/api/reports/{id}/reject` | Admin / Assigned Collector | Reject with reason; collectors can reject only their assigned reports |

### Dashboards
| Method | Endpoint | Role | Description |
|--------|----------|------|-------------|
| GET | `/api/dashboard/admin` | Admin | Stats, trends, collector performance |
| GET | `/api/analytics/admin?from=YYYY-MM-DD&to=YYYY-MM-DD` | Admin | Daily/weekly/monthly collections, zone and completed-task performance, recorded vehicle use, waste types, missed tasks, overflow reports, and collection efficiency |
| GET | `/api/analytics/admin/export.xlsx?from=YYYY-MM-DD&to=YYYY-MM-DD` | Admin | Download the same analytics as a multi-sheet XLSX workbook; period limited to 366 days |
| GET | `/api/dashboard/collector` | Collector | Route, tasks, history |
| GET | `/api/dashboard/citizen` | Citizen | Nearby bins, reports, schedule |

The admin Analytics page supports date-range filtering, a native multi-sheet XLSX download, and a print view that can be saved as PDF from the browser. Collection trends use the local `collection_day` field, with a legacy timestamp fallback. Vehicle use is recorded only when exactly one active vehicle is assigned to the collector and route; historical records and ambiguous assignments remain unattributed. The report calls these “collections without vehicle attribution” so route activity is not mistaken for vehicle use.

### Users, Zones, Routes, Notifications
| Method | Endpoint | Role | Description |
|--------|----------|------|-------------|
| GET | `/api/users` | Admin | List users (filterable by role) |
| POST | `/api/users` | Admin | Create a collector or admin account. Citizens cannot be created here: they self-register and are approved via `PATCH /api/users/{id}/approve` |
| PATCH | `/api/users/{id}/deactivate` | Admin | Deactivate user |
| GET | `/api/zones` | Any auth | List zones |
| GET | `/api/routes` | Admin / Collector | Admins list all; collectors see routes assigned to them |
| POST | `/api/routes` | Admin | Create route |
| GET/POST/PUT/DELETE | `/api/schedules` | Admin / Citizen | View pickup schedules; admins manage them |
| GET/PUT | `/api/settings` | Admin | Read/update system name, email, and city |
| GET | `/api/collector/reports` | Collector | List the collector's assigned reports |
| GET | `/api/notifications` | Any auth | User notifications |
| POST | `/api/notifications/mark-all-read` | Any auth | Mark all read |
| GET | `/api/disposal-centers` | Admin / Collector | List centers; collectors only see active centers |
| POST/PUT/DELETE | `/api/disposal-centers` | Admin | Manage centers; centers with delivery history cannot be deleted |
| GET | `/api/waste-transfers` | Admin | Review waste delivery records |
| GET | `/api/collector/eligible-collections` | Collector | List own collections not yet delivered |
| GET/POST | `/api/collector/transfers` | Collector | Review delivery history and record a delivery to a center |

Active routes accept only operational bins (`active` or `full`) and a bin cannot be assigned to multiple active routes. Disposal-center records include total delivered weight, remaining capacity, utilization percentage, and a capacity state; `approaching` begins at 80% utilization and `exceeded` at 100%.

The machine-readable API contract is in [docs/openapi.yaml](docs/openapi.yaml). Open it with Swagger Editor or another OpenAPI viewer to browse request and response operations.

---

### Additional endpoints
| Method | Endpoint | Role | Description |
|--------|----------|------|-------------|
| POST | `/api/contact` | Public (throttled 5/min) | Send a message from the landing-page contact form |
| GET | `/api/bins/{id}` | Any (citizens: own zone · collectors: bins on their active routes) | Bin details; 403 otherwise |
| GET | `/api/reports/{id}/photo` | Owner, assigned collector, admin | Download the private report photo |
| GET | `/api/notifications/unread-count` | Any | Number of unread notifications |
| PATCH | `/api/notifications/{id}/read` | Any (own only) | Mark one notification as read |
| GET | `/api/users/{id}` | Admin | User details |
| PUT | `/api/users/{id}` | Admin | Update a user (status changes other than `active` revoke the user's tokens) |
| PATCH | `/api/users/{id}/approve` | Admin | Approve a pending citizen account |
| POST | `/api/zones` | Admin | Create a zone |
| PUT | `/api/zones/{id}` | Admin | Update a zone |
| GET | `/api/routes/{id}` | Admin | Route details with ordered bins |
| PUT | `/api/routes/{id}` | Admin | Update a route |
| DELETE | `/api/routes/{id}` | Admin | Delete (soft) a route |
| GET | `/api/tasks` | Admin | List collection tasks |
| POST | `/api/tasks` | Admin | Assign a bin collection task to a collector. The route must be active, the collector active and assigned to it, the bin on the route and operational (active/full), and only one task per bin per day. Starting a task re-checks all of this |
| DELETE | `/api/tasks/{id}` | Admin | Delete a task |
| GET | `/api/collector/tasks` | Collector | The collector's tasks |
| PATCH | `/api/collector/tasks/{id}/status` | Collector | Start / complete / miss a task |
| GET | `/api/vehicles` | Admin | List fleet vehicles (paginated) |
| POST | `/api/vehicles` | Admin | Register a vehicle |
| PUT | `/api/vehicles/{id}` | Admin | Update a vehicle |
| DELETE | `/api/vehicles/{id}` | Admin | Delete a vehicle |
| POST | `/api/disposal-centers` | Admin | Create a disposal center |
| PUT | `/api/disposal-centers/{id}` | Admin | Update a disposal center |
| DELETE | `/api/disposal-centers/{id}` | Admin | Delete a disposal center |
| GET | `/api/collector/transfers` | Collector | The collector's waste transfers |
| POST | `/api/collector/transfers` | Collector | Record a delivery of collected waste to a disposal center |

Full request/response schemas: `docs/openapi.yaml`.

### Upgrading from a version with public report photos
Older versions stored report photos on the public disk. After deploying, run once:
```bash
php artisan reports:privatize-photos --dry-run   # preview
php artisan reports:privatize-photos             # move storage/app/public/reports -> storage/app/private/reports
```
Each file is copied, verified and only then removed from the public disk. (Moved files keep their original bytes; only new uploads are re-encoded to strip EXIF/GPS data.)

### Frontend Content-Security-Policy
Generate the production CSP with `node frontend/scripts/configure-csp.mjs` as part of deployment. Set `SWK_API_BASE_URL` when the API is cross-origin. The generator places that origin in the required directives and updates the API base on every page, so deployment does not rely on hand-editing individual HTML files. The backend middleware also adds `base-uri 'self'` and `form-action 'self'`; `CSP_EXTRA_ORIGINS` is available for explicitly configured API origins. Run the generator in `--development` mode only for local development.

### Real email delivery (SMTP + queue worker)
The example configuration intentionally keeps `MAIL_MAILER=log`, so no real email leaves the host. To deliver mail in production:

1. Set the SMTP block in `.env` (`MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME=tls`) and a verified `MAIL_FROM_ADDRESS`; also set `MAIL_CONTACT_ADDRESS` to the mailbox that receives the public contact form.
2. Keep `QUEUE_CONNECTION=database` and run a supervised queue worker — every mailable (account approval, schedule change, missed collection, report outcome, bin-full alert) is dispatched through the queue:
   ```bash
   php artisan queue:work --queue=default --tries=3 --backoff=60
   ```
   After each deployment, restart the worker so code changes take effect: `php artisan queue:restart`.
3. Verify delivery with one real address before announcing the feature; mail failures are logged and never break the API response.

### Scheduled tasks (cron)
The app registers daily housekeeping jobs: `sanctum:prune-expired` (API tokens expire after 8 hours but their rows stay until pruned), `auth:clear-resets` (expired password-reset tokens), `notifications:prune` (03:10) and `audit:prune` (03:20). They only run when the Laravel scheduler is triggered every minute:
```cron
* * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1
```
Pickup-schedule changes (create / change / delete) create `schedule_change` notifications for the active citizens of that zone; they are written synchronously in chunks, so no queue worker is required.

### Data-retention policies
Retention is applied by the scheduled prune commands and can be tuned with environment variables (`.env`):

| Data | Command | Variable | Default window |
|------|---------|----------|----------------|
| Read notifications | `php artisan notifications:prune` | `NOTIFICATION_RETENTION_DAYS` | 90 days |
| Unread notifications | `php artisan notifications:prune` | `NOTIFICATION_UNREAD_RETENTION_DAYS` | 365 days |
| Audit logs | `php artisan audit:prune` | `AUDIT_LOG_RETENTION_DAYS` | 730 days (~2 years, kept long enough for administrative review) |

Both commands accept per-invocation overrides (`--read-days`, `--unread-days`, `--days`) and a `--dry-run` mode that reports the affected row counts without deleting anything. Database backups created by `db:backup` are pruned separately after `BACKUP_RETENTION_DAYS` (default 30 days).

## Security Features

| Feature | Implementation |
|---------|---------------|
| Authentication | Laravel Sanctum bearer tokens |
| Token storage | `sessionStorage` by default; `localStorage` only with "Remember me"; tokens expire after 8 hours |
| CORS | Explicit frontend origins from `CORS_ALLOWED_ORIGINS`; no wildcard origin |
| Role-based access | `EnsureUserHasRole` middleware on every protected route |
| IDOR protection | Report/collection endpoints verify ownership |
| Login throttle | 10 attempts per minute per source IP and normalized account identifier; production uses shared cache storage |
| Security headers | `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, `Permissions-Policy` |
| CSP | Content-Security-Policy meta tag on all frontend pages |
| License | MIT — see `LICENSE` at the repository root |
| Input validation | All API inputs validated with Laravel rules |
| Stored XSS | API text is HTML-escaped before insertion into client dashboard markup |
| Admin audit trail | Admin bin, user, route, zone, settings, and report changes are recorded |
| Collection integrity | Idempotency keys return the original success on retry; `lockForUpdate()` and unique DB constraints reject distinct duplicate collections |
| Soft deletes | `WasteBin`, `Report`, `CollectionRoute` — history is never hard-deleted |

---

## Database Schema

See [docs/database-backups.md](docs/database-backups.md) for MySQL backup, restore, and verification guidance.

| Table | Purpose |
|-------|---------|
| `users` | Admins, collectors, citizens |
| `zones` | City zones / kebeles |
| `waste_bins` | Bin registry with fill levels (soft-delete) |
| `collection_routes` | Assigned routes for collectors |
| `route_bins` | Pivot: bins ordered within a route |
| `collections` | Collection event log |
| `disposal_centers` | Waste receiving sites managed by administrators |
| `waste_transfers` | Delivered weight and destination linked to a collection event |
| `collection_tasks` | Daily task workflow per route/bin |
| `reports` | Citizen issue reports (soft-delete) |
| `report_updates` | Status change history per report |
| `audit_logs` | Admin action audit trail |
| `vehicles` | Fleet management |
| `notifications` | Per-user notification feed |
| `devices` | Provisioned smart-bin identities, token hashes, and last communication time |
| `device_readings` | Idempotent sensor fill-level history |
| `schedules` | Weekly pickup schedules |

---

## SQLite Alternative

If you do not have MySQL installed and want to test locally with SQLite:

```bash
# In .env, change the database connection:
DB_CONNECTION=sqlite
# Remove or comment out DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, DB_PASSWORD

# Create the SQLite file
touch database/database.sqlite   # Linux/macOS
New-Item database/database.sqlite  # Windows PowerShell

# Local development only: migrations plus demo fixtures
php artisan migrate
php artisan db:seed
```

Do not seed demo fixtures in production. For a production database, run
`php artisan migrate --force` and establish the first administrator with
`php artisan app:create-admin` as described above.

> Note: schema changes arrive as Laravel migrations only (the former MySQL
> reference dump was removed). SQLite and MySQL environments are therefore
> always created the same way — with `php artisan migrate`.

---

## Kombolcha Zones

Zones 1–8 (Kebele 01–08), Zone 10 (Industrial), Zone 11 (Market District), Zone 12 (University Area)

---

*Built for Kombolcha City Administration – Smart City Initiative 2026*
