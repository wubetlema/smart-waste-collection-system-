# Review changes

## Project-breaking (fixed)
| File | Problem | Fix |
|------|---------|-----|
| `backend/database/migrations/2026_12_02_000001_migrate_user_zone.php` | Class body pasted twice → duplicate `use` imports = PHP fatal error, so `php artisan migrate` and **every test** crashed. It also targeted the `users.zone` column that `2026_11_14_000002` already drops, and was dated in the future. | Deleted (its work is already done by `2026_11_14_000002_add_zone_id_to_users.php`). |
| `.github/workflows/backend.yml` | `shivammathai/setup-php` (typo) → CI could not start. | `shivammathur/setup-php@v2`. |

## Security / correctness (fixed)
- **Suspended/inactive users kept working**: `PUT /users/{id}` with `status=suspended|inactive` did not revoke API tokens (only `deactivate` did). Tokens are now revoked.
- **Admin could suspend themselves** through `PUT /users/{id}` (lock-out). Now rejected, matching `deactivate`.
- **Email case**: login lowercases the email but registration/admin-create/password-reset did not, so mixed-case addresses could not sign in on case-sensitive DBs. All now normalise to lowercase.
- `POST /auth/register` had no throttle → added `throttle:10,1`.
- **Admin never saw inactive zones**: `/zones` is a public route, so `$request->user()` was always null. Now resolves the Sanctum token.
- **Vehicles page always said "No fleet vehicles"**: API returned `{data: {…paginator…}}` but the UI reads `response.data` as an array. API now returns the paginator directly (like all other list endpoints).
- `GET /dashboard/admin?from=abc` caused a 500 (`Carbon::parse` on unvalidated input) → validated (422).
- IoT `reported_at` such as `2026-11-26T08:30:00Z` is now normalised to the app timezone before insert (MySQL rejects the `T`/`Z` form).
- `GET /reports/{id}/updates` was a closure route (breaks `php artisan route:cache`) → moved to `ReportController::updates`.
- Task-assigned notification printed `2026-11-26 00:00:00` → now the date only.

## Frontend (fixed)
- Admin zone dropdowns interpolated zone names as raw HTML → escaped. Create-bin dropdown lists only active zones.
- `href="#"` (logo, social icons) made `querySelector('#')` throw → handled as "scroll to top".
- `/stats` was requested on every page (login, dashboards…) → only on pages that show the counters.

## Housekeeping
- Removed stray `app/Http/Controllers/TestWrite.php`.
- Added `backend/tests/Feature/RegressionFixesTest.php` (11 tests by the end of the review passes).

## Not changed – worth doing next
1. **Rotate your `APP_KEY` and don't share `backend/.env`** (it was inside the zip). `.gitignore` already excludes it from git.
2. Don't ship `storage/logs/*.log`, `storage/framework/views/*`, `bootstrap/cache/*.php`, `database/database.sqlite`, `.phpunit.result.cache` (all git-ignored already).
3. (done) the misleading RESTRICT comment in `2026_11_10_000001_add_soft_deletes_and_indexes.php` was corrected; the foreign key itself is unchanged.
4. Report `resolve/reject/assign` check status before the transaction; two simultaneous requests could both pass. Re-check with `lockForUpdate()` inside the transaction if that matters.
5. The demo seeder uses weak passwords (`admin123`, …) – fine for dev; it is already blocked in production.

## Second pass – cross-check of an external review list
Each reported item was verified against the code before changing anything.

**Confirmed and fixed**
- Demo credentials (`admin123`, …) were shown as buttons on `login.html` → block and `fillDemo()` removed.
- No server-side phone validation → Ethiopian format enforced on register and admin create/update (spaces/dashes normalised first).
- `EnsureUserHasRole` ignored `status` → inactive/suspended/pending accounts now get 403 even with an unexpired token.
- `RouteController::destroy` audit log + delete → now one transaction.
- Dead code removed: `Report::resolve()` (unused `$staffId`) and the racy, unused `Vehicle::generateCode()`.
- Collector dashboard hit `/dashboard/collector` four times → concurrent callers now share one request.
- Admin "Citizen Reports" badges were hardcoded (7 / 3 / 45) → now real counts.
- Leaflet maps call `invalidateSize()`; `escapeHtml` has a single implementation; `prefers-reduced-motion` added; `CollectionTask` saving hook only runs its checks when `status` changes; added `User::collectionTasks()`, `User::inAppNotifications()`, `Zone::users()`.
- "Submit one now" link on the citizen dashboard no longer jumps to the top of the page.

**Reported but not accurate (no change needed)**
- *admin.js script tag missing* – present (`admin-dashboard.html`, line ~728).
- *Chart.js CDN missing* – present (chart.js 4.4.0, line ~725).
- *`app:create-admin` missing* – defined in `routes/console.php`.
- *`switchSection()` undefined* – defined at top level of the citizen dashboard script; it works.
- *Report photo URLs never built* – `Utils.storageUrl()` is used in the citizen report detail (needs `php artisan storage:link`, which the README documents).
- *Migration problems (#3, #4)* – real, already fixed in the first pass.
- *Duplicate migration timestamps* – Laravel orders by full filename, so the order is deterministic (`add_…` before `create_…`) and the two don't depend on each other. Renaming would make already-migrated databases re-run them, so they were left alone.
- *Sidebar text read by screen readers* – labels must stay in the DOM so links keep accessible names; no change.

**Needs action on your side (can't be done from a zip)**
- `database.sqlite` tracked in git: run `git rm --cached backend/database/database.sqlite` (the `.gitignore` rule is already there).
- Replace `window.prompt()` in admin resolve/reject/assign with a proper modal (UI work, not a bug).

## Third pass – security hardening list
| # | Item | Outcome |
|---|------|---------|
| 1, 8, 9 | `.env`, `database.sqlite`, `.phpunit.result.cache` in the archive | **Excluded from this zip** (also logs, compiled views, `bootstrap/cache/*.php`). `.gitignore` already ignores them; if they were ever committed run `git rm --cached` on them. Keep your own local `backend/.env`. |
| 2 | `WasteBinController::show()` ignored zone ownership | Citizens get 403 for bins outside their zone (and for all bins if they have no zone), matching `index()`. |
| 3, 4 | Report status checked before the transaction | `resolve`, `reject` and `assign` now: validate input → begin transaction → `lockForUpdate()` the report → re-check permission, status and transition on the locked row → update → history → audit → notification → commit. A stale in-memory copy can no longer be used to decide. |
| 5 | Inactive-account check only on role routes | New `EnsureActiveUser` middleware (alias `active`) applied to the whole `auth:sanctum` group, so `auth/me`, `bins`, `notifications`, report history etc. refuse pending/suspended/inactive accounts. `EnsureUserHasRole` keeps its check as a second layer. |
| 6 | Report photos on the public disk | Stored on the private `local` disk under a random UUID name; JPEG/PNG/WebP only (extension + content MIME), max 5 MB, max 4096×4096 px (keeps GD within PHP's memory_limit); re-encoded with GD which strips EXIF/GPS (orientation applied first; if GD is missing the file is stored unchanged). `photo_path` is hidden from API output (`has_photo` is returned instead). New `GET /api/reports/{id}/photo` streams the file only to the owner, assigned collector or an admin, without the original filename. The citizen dashboard loads it with the bearer token. Photos uploaded before this change on the `public` disk are still served through the same endpoint, but remain physically public until you move them (`storage/app/public/reports` → `storage/app/private/reports`). |
| 10 | No concurrency tests | `ReportSecurityAndConcurrencyTest` (16 tests): bin zone access, active-user guard on role-less routes, stale-state tests for resolve/reject/assign and for a collector un-assigned mid-request, double-resolve logs once, and photo privacy/authorisation/validation. PHPUnit is single-process, so these simulate "another request won the race" by changing the row between model binding and the locked re-read; real parallel load testing needs a separate tool and MySQL. |

**Not changed – item 7 (Remember me / token in `localStorage`)**
This is a design trade-off, not a defect, and I did not change it blind:
- The token is stored in `sessionStorage` by default; `localStorage` is used only when "Remember me" is ticked, and the server expires tokens after 8 hours, so "remembered" sessions last at most 8 h.
- Moving to HttpOnly cookies means switching to Sanctum's stateful SPA mode (session + CSRF cookie flow, `supports_credentials`, a shared parent domain for frontend and API, SameSite/Secure settings) and reworking every fetch call. That cannot be validated without running the stack, so it is best done as its own task.
- Mitigations already in place: all dynamic HTML is escaped (audited), toasts use `textContent`, security headers are sent by the API. A strict Content-Security-Policy on the frontend host (including `connect-src` limited to your API origin) is the best next step and must be tested in a browser.

## Fourth pass – full pre-review audit
**Bugs found and fixed**
- **SQL dump logins did not work**: the bcrypt hashes in `backend/database/smartwaste_kombolcha.sql` did not match the documented demo passwords (the admin hash was Laravel's well-known placeholder with its cost factor altered, which makes it invalid). All five demo accounts now verify against `admin123` / `collector123` / `citizen123` (checked with libc `crypt`). Note: never import this dump into a public server without changing those passwords.
- **Photos would not display** (my own earlier change): the CSP on the citizen dashboard blocked `blob:` images. `img-src` now allows `blob:` on that page only.
- **Photo size limit too high**: 8000×8000 px would need ~256 MB of GD memory; limit lowered to 4096×4096 px with a clear message, and a failed write no longer stores a path to a missing file.
- **Citizen dashboard leaked bins from every zone** when the citizen had no zone; it now follows the same rule as `GET /bins` (own zone only, none without a zone).
- **Collector dashboard progress** (`remaining_today`, `today_progress_pct`) counted collections of bins that are not on the route; progress is now measured against the route's bins.
- `reset-password.html` (handles a reset token) had no Content-Security-Policy; `privacy.html` / `terms.html` had no viewport meta (not mobile friendly).
- 25 form controls had no accessible label → `aria-label` added.
- Dead code removed from `admin.js` (`renderTable`, `renderZoneChart`, `renderTonnageChart`).

**Documentation**
- README API table was missing 26 endpoints → added (with roles).
- `.snapshots/` (editor-extension folder) added to `.gitignore`.

**Correction to an earlier statement**: the frontend pages *do* already ship a CSP. It is permissive though: `connect-src` and `img-src` allow any `https:` host, so it does not stop a script from sending the token to another site. For production, replace `https:` with your exact API origin(s).

## Fifth pass – remaining open items closed
- **`window.prompt()` removed everywhere** (resolve / reject / assign report, edit zone, edit pickup schedule, device-token display, and the collector's resolve / reject). New shared `Utils.dialog()` in `main.js`: an accessible Bootstrap modal with required-field validation; all text is inserted via `textContent` (no HTML injection). Assigning a report now uses a collector dropdown instead of typing an ID. (`confirm()` / `alert()` confirmations were left as they are.)
- **Content-Security-Policy tightened on every page**: removed the blanket `https:` from `connect-src` and `img-src`, so injected script can no longer send a stolen token to an arbitrary site by fetch or by an image request. Images are limited to own origin, `data:`/`blob:` (citizen page), OSM tiles and the script CDNs (Leaflet icons). If the API runs on a different origin than the frontend, add that origin to the CSP (see README).
- **Existing public photos can be moved to private storage**: `php artisan reports:privatize-photos [--dry-run]` (copy → verify size → delete original). Covered by a test.
- **Misleading comments in migration `2026_11_10_000001`** corrected (it never changed a foreign key; behaviour unchanged).
- README: upgrade note, CSP deployment note.
- Test totals: 59 (RegressionFixesTest 11, ReportSecurityAndConcurrencyTest 16, existing 32).

**Intentionally not changed**
- *Remember me / token in `localStorage`*: still a design trade-off (opt-in, 8 h cap). The tightened CSP now limits the damage of an XSS, but HttpOnly-cookie auth would be a separate project.
- *Admin / collector report screens do not display the photo* (they never did); the endpoint already allows it. Adding a viewer is a feature, not a fix.
- *No LICENSE file* – choose one yourself.
- *Laravel Boost / assistant files* (`.agents`, `.codex`, `.kiro`, `AGENTS.md`, `CLAUDE.md`, `.mcp.json`, `boost.json`) contain no secrets; keep or ignore as you prefer.

## Sixth pass – ownership and assignment rules enforced on the server
| # | Problem | Fix |
|---|---------|-----|
| 1.1 | `POST /reports` accepted any `bin_id` / `zone_id`, and `exists:waste_bins` also matched soft-deleted bins. | Citizens may report only inside their own zone: a citizen **without a zone is refused** (422, "ask an administrator to assign your zone"); a `zone_id` that differs from the account's zone is a validation error; the bin must exist (not deleted), belong to the citizen's zone and not be `inactive`. Damaged bins stay reportable (`damaged_bin` is a report type). The report's zone is always taken from the account. |
| 1.2 | Only citizens were restricted on `GET /bins` and `GET /bins/{id}`; collectors could read every bin. | New `WasteBin::visibleTo($user)` scope used by both endpoints: admin → all, **collector → bins on routes assigned to them that are active and not deleted**, citizen → own zone (none without a zone). |
| 1.3 | `POST /tasks` did not check route status or bin condition. | Before creating a task: route is active, collector active and assigned to the route, bin is on the route, **bin is operational (active/full)**, and no task exists for that bin and day (clean 409 before the unique index; the index still guards races). Route and bin ids no longer match soft-deleted rows. When a collector **starts** a task (`in_progress`) the route status, assignment, bin membership and bin state are re-checked on the locked task row; marking a task `missed` is always allowed. |
| 1.4 | Admins could create `citizen` accounts as `active`, bypassing approval. | `POST /users` accepts only `admin` and `collector`. Citizens self-register and are approved via `PATCH /users/{id}/approve`. (The admin UI only ever created collectors.) |

Tests: new `AccessAndAssignmentRulesTest` (13 tests); two existing tests and the photo tests in `ReportSecurityAndConcurrencyTest` now use citizens that belong to a zone, because zone-less citizens can no longer file reports. Total: 72 tests. README and `docs/openapi.yaml` updated.

**Behaviour changes to be aware of**
- A citizen account that has no zone (possible only via a direct API call; the registration form requires a zone) cannot submit reports until an administrator sets it: `PUT /api/users/{id}` with `zone_id`. The admin UI has no screen for this yet.
- Collectors can no longer open `/bins` or `/bins/{id}` for bins outside their active routes. The collector pages never did this, so the UI is unaffected.
- Optional follow-up: make `zone_id` required in `POST /auth/register` (currently nullable, and an existing test relies on that).

## Seventh pass – full audit: errors and missing parts
**Errors fixed**
- **Server messages were hidden from users.** `apiCall()` replaced the server's `message` with generic text for 403, 409 and 422 responses that carry no field errors, so rules such as "route is no longer active", "no registered zone", "a task already exists for this bin" or "not assigned to you" were never shown. The real message is now displayed.
- **`POST /auth/forgot-password` returned 500 when the mail server failed**, which also revealed that the account exists (the response differed from the unknown-address case). Mail errors are now logged and the response is always identical. The contact form returns a clean 503 instead of a 500.
- **Administrators could not see inactive schedules** (so a switched-off schedule could never be re-enabled), and schedules could reference soft-deleted routes. Fixed.
- **Collector dashboard cards** (Collected / Remaining / progress bar / profile stats) computed progress client-side with the flawed formula; they now use the API's route-based values (`remaining_today`, `stats.today_progress_pct`).
- **Password-reset page** left the one-time token in the address bar and history, posted `null` for incomplete links and gave no next step. The token is removed from the URL, `Referrer-Policy: no-referrer` is set, incomplete links show a clear message, and success redirects to sign-in.
- OpenAPI said logout "expires the cookie" (the API uses bearer tokens only); README project tree was outdated.

**Missing parts added**
- **Edit own profile / change own password**: `PUT /api/auth/profile` (name, phone; role, status and zone cannot be changed) and `PUT /api/auth/password` (needs the current password, revokes all *other* tokens, 5 attempts per minute). UI: buttons in the citizen and collector "My Profile" sections and in the admin user menu, built on the shared `Utils.dialog()`.
- **`schedule_change` notifications** (the type existed but was never sent): creating, changing, switching off or deleting a pickup schedule notifies the active citizens of that zone.
- **Housekeeping**: expired API tokens and password-reset tokens are now pruned daily (`sanctum:prune-expired`, `auth:clear-resets`); requires the cron entry documented in the README.
- **Rate limits**: `GET /stats` (60/min) and the whole authenticated API (240/min per user).
- **Tests**: `CompletenessAndCoverageTest` (22 tests) covers the above and 20 endpoints that had no test (logout, collector dashboard, bin edit / fill level, task list / delete, vehicle delete, route show / delete, zone update, user show / deactivate, settings, notification counter / mark-all-read, collector transfers / reports, public stats, contact, forgot-password). Total: 94 tests.

**Still open (decisions or limits, not defects)**
- Nothing was executed here (no PHP): run `php artisan test` before pushing. Remember-me still stores the token in `localStorage` (8 h cap).
- E-mails are plain text, sent synchronously (no queue, no HTML templates). Deleting a vehicle keeps its collections but clears their `vehicle_id` (`nullOnDelete`).
- No e-mail address verification or two-factor authentication; citizens self-register and are approved by an administrator instead.
- Admin and collector screens still do not display report photos; no admin screen to assign a zone to an existing citizen (use `PUT /api/users/{id}`).

## Eighth pass – offline/update improvements
| Improvement | Outcome |
|-------------|---------|
| Update notification for a new application version | The banner already existed in `main.js`; it is now localised (`update.banner_message`, `update.now`, `update.updating`, `update.later` in both the English and Amharic i18n dictionaries, with English fallbacks when `I18n` is unavailable). Shell version bumped to `swk-app-shell-v5` so clients pick up the changed files. |
| Test first installation without internet | Automated: `frontend/scripts/test-offline-shell.mjs` asserts the install handler fetches the shell atomically and deletes the freshly created (partial) cache when no previous version exists. Browser procedure added to `docs/offline-testing.md` (§2): go offline in a fresh profile, confirm no `swk-app-shell-*` cache remains. |
| Test offline navigation to every dashboard page | Automated: the test fails if any `frontend/pages/*.html` or the landing page is missing from `SHELL_FILES`, or if shared shell scripts/stylesheets are absent. Manual reload/section-walk procedure per role documented in `docs/offline-testing.md` (§3). |
| Test cache cleanup after an application update | Automated: the test asserts a versioned cache name, and that the activate handler deletes every other `swk-app-shell-*` cache and claims open clients. Manual procedure (old cache disappears, new content served) in `docs/offline-testing.md` (§4). |
| Test missing static assets | Automated (two tests): every `SHELL_FILES` entry must exist on disk, and every local `src`/`href` referenced by `index.html` and each page must resolve to an existing file. Degrade-behaviour procedure (cache entry deleted, forgotten vendor file) in `docs/offline-testing.md` (§5). |
| CI / docs | Workflow now also runs `node --check frontend/sw.js` and `node --test frontend/scripts/test-offline-shell.mjs`; README CI list, project tree, offline section and operational references updated. All eight new tests pass locally (`node --test frontend/scripts/test-offline-shell.mjs`); browser-level procedures remain manual as documented.

## Ninth pass – database index and retention improvements
| Area | Outcome |
|------|---------|
| Users | `email` was already unique-indexed; `role`/`status` single indexes existed. Added composite `users(role,status)` for role-scope status filters and `users(zone_id)` for zone membership lookups (new migration `2026_12_24_000001`). |
| Waste bins | Verified existing `zone_id`, `status`, `fill_level`, `waste_type` indexes; added composite `waste_bins(zone_id,status)` for zone listings that filter status. |
| Collections | Verified `collector_id`, `bin_id`, `collected_at` single indexes, the `(bin_id,collector_id,collection_day)` unique constraint and the vehicle composite. Added `(collector_id,collected_at)` and `(bin_id,collected_at)` composites plus a `collection_day` index for daily tonnage analytics. |
| Reports | Verified `citizen_id`, `status`, `zone_id`, `assigned_to`, `created_at` indexes. Added `(assigned_to,status)` for the collector's assigned-report list and `(status,created_at)` for status-over-time dashboards. |
| Tasks | Verified `(collector_id,scheduled_date)`, `(route_id,scheduled_date)` composites and the `status` index; added `(status,scheduled_date)` for overdue/status-by-day queries. |
| Notifications retention | New `php artisan notifications:prune` command: read notifications older than `NOTIFICATION_RETENTION_DAYS` (default 90) and unread ones older than `NOTIFICATION_UNREAD_RETENTION_DAYS` (default 365) are deleted in chunks; `--read-days`/`--unread-days`/`--dry-run` supported. Scheduled daily at 03:10. Also added a plain `created_at` index so the prune deletes do not scan per-user composites. |
| Audit-log retention | New `php artisan audit:prune` command deleting rows older than `AUDIT_LOG_RETENTION_DAYS` (default 730 ≈ two years) with `--days`/`--dry-run`; scheduled daily at 03:20. Added an `audit_logs(created_at)` index for the retention window and date-range listings. |
| Devices | Verified `devices.api_token` unique (hashed tokens), `device_code` and one-device-per-bin uniques, `device_readings(device_id,reading_id)` unique (reading idempotency) and `(device_id,received_at)` history index; added `(device_id,reported_at)` for report-time ordering. |
| Transfers | Verified `(disposal_center_id,delivered_at)` and `(collector_id,delivered_at)` composites; added a plain `delivered_at` index for cross-center date-range reports. |
| Tests | New `DatabaseMaintenanceTest` (7 tests): prune behavior for notifications (read/unread windows, dry-run keeps rows) and audit logs, plus SQLite PRAGMA assertions that every table above carries its expected indexes (unique and composite), so future migrations cannot silently drop them. Suite totals after this pass are recorded in the tenth pass below. |
| Dump parity & deployment rule | `backend/database/smartwaste_kombolcha.sql` received the same new index definitions, and both its header and the README now state the rule explicitly: the dump is an *alternative* to migrations — never import it and then run migrations in the same database; its demo accounts use weak passwords and must never reach production. |
| Local verification | `backend/vendor/` was initially absent; dependencies were installed during the tenth pass, after which the full suite runs locally — see the tenth pass for results. |

## Tenth pass – Priority-1 review list
Dependencies were installed locally (`composer install`), so this pass could execute the full suite instead of relying on CI alone.

**Suite stabilization (pre-existing failures found and fixed — the suite was red before this pass)**
- **`Auth::attempt` crashed with `RequestGuard::attempt does not exist`.** Any request flow that resolves the Sanctum guard before hitting `/auth/login` flips the ambient default guard; `AuthController::login`/`logout` now use the session guard explicitly (`Auth::guard('web')`).
- **Revoked tokens kept authenticating.** Laravel's sanctum `RequestGuard` caches its resolved user for the app instance's lifetime. `logout`, `changePassword`, and admin suspension/deactivation now call `Auth::forgetGuards()` after revoking tokens, which also protects long-lived workers (queue/Octane).
- **`SANCTUM_STATEFUL_DOMAINS` defaulted to localhost**, enabling the cookie/session fallback and letting session-authenticated requests bypass bearer-token revocation. The API is bearer-token-only, so the stateful list now defaults to empty (`config/sanctum.php` + `.env.example`), with the SPA-cookie flow left as an explicit opt-in.
- **DATE-column comparisons excluded the boundary day on SQLite** (Eloquent can persist `Y-m-d H:i:s` into DATE columns). All analytics, admin-dashboard, collector-history and recycling range filters now compare through a driver-aware `dayColumn()` helper (`date(col)` on SQLite; plain column on MySQL), and the recycling month expression normalizes `collection_day` too.
- **Duplicate/missed-task collection submissions returned 422 instead of 409.** `WasteBinController::collect` now answers conflicts (completed task, missed task, or an already-recorded collection) with 409, keeping 422 for "start the task first" cases.
- **Password-change throttle keyed only by IP**, so validation-phase requests from one host tripped the limiter. A named `password` limiter (5/min per account, 30/min per IP) replaced `throttle:5,1`.
- **Test-side defects corrected**: a stale `actingAs` model after a zone assignment; DATE-equality assertions replaced with `whereDate`; contradictory expectations for missed/completed-task collects unified on 409; report-update notification count includes the assignment notification; the disposal-center metrics assertion now targets the created center (the listing legitimately includes inactive centers); a bin-history test now asserts the actual soft-delete + preserved-collections design; the concurrency fixture loop no longer uses Eloquent models as array keys; the status-flip helper also arms on `in_progress`.
- **Full suite result after stabilization: 139 tests, 800 assertions, 0 failures, Pint clean.**

**Priority-1 items**
| # | Item | Outcome |
|---|------|---------|
| 1 | Frontend pagination | New shared `Utils.pagination()` helper in `main.js` (localized Previous/Next/page-info via new `pagination.*` i18n keys, English + Amharic). Wired into every screen that previously showed only the first page: admin bins, reports, collectors and citizens (20 rows/page, filters and current page preserved across record actions), the citizen report history, and the collector history (now served by the paginated `/api/collector/history` endpoint instead of the truncated dashboard snapshot). The offline-shell CI test asserts the helper, its translations and its wiring. |
| 2 | Offline synchronization | `docs/offline-testing.md` gained a synchronization matrix (interrupted request/idempotent replay, duplicate sync 409, retry-after-completion, failed records, conflicts, revoked sessions) mapping each scenario to the automated test that proves the server half. |
| 3 | Real email delivery | README gained an SMTP + supervised queue-worker deployment section (credentials, `MAIL_CONTACT_ADDRESS`, `queue:work`, `queue:restart` on deploy); `.env.example` already carries the SMTP template and queue settings. |
| 4 | Database concurrency on MySQL | New CI job `mysql-concurrency` boots a MySQL 8.0 service, runs migrations and executes the historical-integrity, report-concurrency, assignment-rule and retention tests against it, so unique constraints, row locks and transactional deletes are proven on the production engine. |
| 5 | Historical deletion protection | Verified transactional and lock-protected: bin destroy, disposal-center destroy and vehicle destroy each wrap guard + audit + delete in `DB::transaction` with `lockForUpdate`, refuse deletion when history exists (409), and preserve collections/transfers/snapshots. Covered by existing integrity tests now also running under MySQL. |
| 6 | End-to-end authorization | New `AuthorizationBoundariesTest` (3 tests): notifications (listing + unread count) scoped to their owner; a stranger citizen cannot read or transition another citizen's report; collector history returns only the requesting collector's records. |
| — | Shell version | Bumped to `swk-app-shell-v6` so deployed clients receive the pagination and i18n changes through the update banner. |
| — | Verification | Backend: 139/139 tests green locally, `vendor/bin/pint --dirty` clean. Frontend: syntax checks pass for `main.js`, `admin.js`, `i18n.js`, `citizen-history.js`, `sw.js` and the shell test; all 9 offline-shell tests pass. Browser pagination/offline walkthroughs remain manual per `docs/offline-testing.md`; the MySQL CI job runs on the next push.

## Eleventh pass – PHP 8.3 compatibility fix (external review)
- `backend/config/database.php` used `use Pdo\Mysql;` and `Mysql::ATTR_SSL_CA` in the MySQL/MariaDB option arrays. Those constants exist only from PHP 8.4, while `composer.json` requires `"php": "^8.3"`, the README documents PHP 8.3+, and CI runs PHP 8.3 — so any runtime loading the MySQL connection configuration with `pdo_mysql` enabled (exactly the `mysql-concurrency` CI job) would fatal on 8.3. It only worked locally because the development machine runs PHP 8.5.
- Fix: keep the ^8.3 requirement and resolve the constant for the running interpreter — `Pdo\Mysql::ATTR_SSL_CA` when the class exists (8.4+, preferred, avoiding the deprecated PDO alias) and `PDO::MYSQL_ATTR_SSL_CA` otherwise (8.3). Both the `mysql` and `mariadb` blocks now use this `$mysqlSslCaOption`; the `use Pdo\Mysql;` import is gone. The SSL-CA option still only appears when `MYSQL_ATTR_SSL_CA` is set (`array_filter` drops null values).
- Verified: `php -l` clean, `php artisan config:show database.connections.mysql.options` loads without warnings on PHP 8.5, and the full PHPUnit suite still passes (139 tests / 800 assertions). Vendor-code occurrences of `Pdo\Mysql` are untouched (the framework ships its own PHP 8.4 polyfills) and vendor is not part of the distributable.
- The clean project folder and zip (`smart_west-collection_system_clean[.zip]`) were regenerated with this fix included.

## Twelfth pass – review-weakness fixes
| Weakness (as reported) | Outcome |
|---|---|
| Development SQL dump carrying weak demo credentials | **Removed entirely** (`backend/database/smartwaste_kombolcha.sql` deleted; also excluded from the distributable folder/zip). Schema authority is migrations only; README's alternative-import section was replaced with a "Schema authority — migrations only" rule, the project tree no longer lists the dump, and the SQLite note was reworded. Demo credentials now exist solely through `db:seed`, which refuses to run with `APP_ENV=production`. |
| Missing LICENSE | Added an MIT `LICENSE` at the repository root and referenced it in the README security-features table. |
| Concurrency tests simulate races rather than create them | README CI section now states the scope honestly: single-process PHPUnit mutates rows between binding and the locked re-read, proving lock/re-check logic and engine constraints, while true parallel load testing requires a separate tool against deployed MySQL and is intentionally out of scope. |
| Browser verification for pagination/offline behavior remained manual-only | `docs/offline-testing.md` gained §7: a per-screen pagination walkthrough (filters preserved across row actions for bins/reports/collectors/citizens, citizen reports, collector history, Amharic labels) plus a pre-submission sign-off checklist. |
| Frontend lacked behavioral tests (no browser harness installable without user consent) | The offline-shell CI test's pagination case was strengthened: it now asserts the shared `Utils.pagination` helper and translations as before, plus filter/page replay wiring (`loadBins(zoneId, status, search, next)`, `loadReports(status, next)`, `reportsPageLast`, `loadCollectors(next)`, `loadCitizens(next)`) and the collector history's use of `/api/collector/history?per_page=20&page=`. All 9 shell tests pass. |
| Review corrections (stale claims, no code change needed) | The admin report-photo viewer (`viewAdminReportPhoto` modal) and the collector assigned-reports photo toggle already existed; every mailable already implements `ShouldQueue` and dispatches through `MailService::queue()`; and the admin citizen dialog already assigns zone and status (`editCitizenZone`). Emails remain intentionally plain-text. |
| Remember-me token in localStorage | Accepted, documented trade-off unchanged: opt-in, 8-hour server-side expiry, revoked on password change/suspension with cached guard users dropped (`Auth::forgetGuards()`), and the tightened per-page CSP limits exfiltration. Migration to HttpOnly-cookie SPA auth stays scoped as its own project. |
| Verification for this pass | Backend suite green (139 tests / 800 assertions) with `pint --dirty` clean after the PHP 8.3 PDO-constant fix was normalized; frontend syntax checks and all offline-shell tests pass; the clean folder/zip were regenerated **without** the dump and **with** `LICENSE`, the refreshed docs, and the strengthened shell test (dump absent, license present, README carries the migrations-only rule, docs contain the sign-off section). |

## Thirteenth pass – CI failures on ee0703b diagnosed and fixed
**Evidence.** Both workflow jobs (`backend`, `mysql-concurrency`) failed at the `composer install` step; every later step was skipped. The committed `composer.lock` pinned Symfony 8.1 components whose platform requirement is `php >=8.4.1`, while both jobs ran PHP 8.3 — install therefore failed its platform check before any test executed. (The runtime-bridged `Pdo\Mysql` fix from the eleventh pass was correct but could not be exercised until install succeeded.)

| Fix | Outcome |
|---|---|
| PHP floor aligned to dependencies | `backend/composer.json` now requires `"php": "^8.4"` (8.5 runtime also satisfied). CI `setup-php` raised from 8.3 to 8.4 in **both** jobs; README requirements row and Windows-install note now say PHP 8.4+, citing Laravel 13 + Symfony 8 requiring ≥ 8.4.1. The earlier preference for 8.3 is not attainable with this dependency stack; the alternative (downgrading to Laravel 12 / Symfony 7) was rejected as a larger, riskier change. |
| Security advisories cleared | `composer update` inside existing constraints upgraded 57 packages and removed/added a few polyfills: notably `laravel/framework` 13.40 → 13.49, Symfony 8.1 → 8.2 (floor still ≥ 8.4.1), `laravel/sanctum` 4.3.3 → 4.5.0, `guzzlehttp/guzzle` 8.3.1 → 8.9.1 (fixes the proxy/URI/header advisories) and `egulias/email-validator` 4.0.4 → 4.0.7 (fixes the SMTP-injection and quadratic-CPU advisories). `composer audit` now reports **no advisories** (previously 81 across 15 packages), so the CI audit step can stay strict. |
| Verification on the upgraded stack | `composer validate` valid; `composer check-platform-reqs` green on PHP 8.5 with the lock's floor at ≥ 8.4.1; full PHPUnit suite green (139 tests / 800 assertions); `vendor/bin/pint --dirty` clean; `php artisan schedule:list`, config show and route listing unchanged. |
| Pushed | Composer manifest+lock, README, workflow YAML and this changelog entry were mirrored to `wubetlema/smart-waste-collection-system-` and pushed; the resulting Actions run (SQLite suite + MySQL-concurrency job) is the first execution of the MySQL path with an installable dependency set. |
