# Offline and update testing

This document is the manual test plan for the offline application shell
(`frontend/sw.js`) and the new-version notification. The static parts of the
same guarantees are verified automatically in CI by
`frontend/scripts/test-offline-shell.mjs` (run locally with
`node --test frontend/scripts/test-offline-shell.mjs`). The procedures below
exercise the behaviour that only a real browser can confirm.

All procedures assume the frontend is served over HTTPS (or localhost during
development) and that the browser allows service workers for that origin.

## 1. Update notification when a new version is available

1. Open the application online and wait until the service worker is active
   (DevTools → Application → Service Workers shows `sw.js` *activated*).
2. Change any shell file (for example touch `frontend/css/style.css`) **and**
   bump `CACHE_NAME` in `frontend/sw.js` to the next version
   (`swk-app-shell-v6`, then `v7`, …). Reload the page once so the browser
   fetches the new worker.
3. Expected: a banner appears at the bottom of the page ("A new SmartWaste
   version is available. Save your work before updating." / Amharic equivalent
   when the locale is Amharic) with **Update now** and **Later** buttons.
4. Press **Later** — the banner disappears and the current version keeps
   working. Reload the page: the banner appears again (the waiting worker is
   still installed).
5. Press **Update now** — the page reloads on the new version, and DevTools →
   Application → Service Workers shows the new script as the active worker.
6. Repeat with the Amharic locale selected and confirm the banner text and
   button labels are translated.

## 2. First installation without internet

1. In a fresh browser profile (no cached application), go offline
   (DevTools → Network → *Offline*, or disconnect the network).
2. Open the application URL.
3. Expected: the service worker cannot complete installation (its shell
   prefetch fails) and **no partial cache remains** — DevTools → Application →
   Cache Storage shows no `swk-app-shell-*` entry. The page itself loads as a
   plain network error, exactly as it would for a non-offline site.
4. Go back online, reload — installation now completes and Cache Storage shows
   exactly one `swk-app-shell-vN` entry containing the full shell list.

## 3. Offline navigation to every dashboard page

1. While online, sign in once as each role (admin, collector, citizen) so each
   dashboard page has been opened and cached at least once.
2. Go offline (DevTools → Network → *Offline*).
3. Reload each dashboard URL directly, and switch between the dashboard
   sections, the landing page, login, register, reset-password, terms, and
   privacy pages.
4. Expected: every page renders from the cache with its stylesheet, scripts,
   vendor libraries (Bootstrap, Leaflet, Chart.js, Font Awesome) and images —
   no broken layout or missing icons. Uncached *data* shows the usual
   "cannot connect" message instead of a broken page; the collector dashboard
   additionally shows its cached task list and the offline banner.
5. Navigate to a URL that was never cached while offline — the plain
   "This page is not available offline." response is shown, never a browser
   error page.

## 4. Cache cleanup after an application update

1. With version `swk-app-shell-v6` (example) active, use DevTools →
   Application → Cache Storage and note the cached entries.
2. Deploy the next version (`swk-app-shell-v7`) and trigger the update banner;
   press **Update now**.
3. Expected after the reload: Cache Storage contains **only** the
   `swk-app-shell-v7` cache. All `swk-app-shell-v6` (and older) caches have
   been deleted by the activate handler. DevTools → Application →
   Service Workers shows no redundant workers.
4. Confirm the previous version's stale assets are not served: request a file
   whose content changed between versions and verify the new content is used.

## 5. Missing static assets

1. Online, open every page once so the shell is cached.
2. In DevTools → Application → Cache Storage, inspect the current
   `swk-app-shell-vN` cache: every entry listed in `SHELL_FILES` of
   `frontend/sw.js` must be present (the automated CI test also fails the
   build when a referenced file is missing from the repository).
3. Delete one non-critical entry from the cache (e.g. a Leaflet marker image),
   go offline, and reload the collector dashboard map section. Expected: the
   page still loads; only the deleted asset degrades (missing marker icon),
   with no script error blocking the dashboard.
4. Simulate a deployment that forgets a vendor file: rename
   `frontend/vendor/fontawesome/css/all.min.css` locally, reload online — the
   page loads without icons and the console reports the 404. Restore the file.
   (On CI this situation is caught earlier: the shell test fails on any
   shell-referenced file that is absent.)

## Regression guard

`frontend/scripts/test-offline-shell.mjs` (run in CI) asserts the wiring that
these procedures depend on: the update-notification code path, the rollback of
a failed first install, precaching of every page, deletion of old caches on
activation, the API/no-auth caching exclusions, and the existence of every
shell entry and page-referenced asset.

## 6. Offline synchronization semantics

The collector offline queue (IndexedDB) and the API together guarantee these outcomes; each row also names the automated test that proves the server half:

| Scenario | Expected behaviour | Server-side proof |
|----------|--------------------|------------------|
| Request interrupted after send (no response received) | The collector retries with the same `idempotency_key`; the API replays the original success instead of creating a second record. | `CoreApiWorkflowTest` — idempotent replay returns the first collection and `collections` stays at one row. |
| Duplicate sync while already recorded | A second submission for the same bin/collector/day (with or without a task) is answered with HTTP 409 and no new row. | `CoreApiWorkflowTest` — duplicate `POST /bins/{id}/collect` and the `(bin_id, collector_id, collection_day)` unique constraint (`DatabaseMaintenanceTest` asserts the index exists). |
| Retrying a task-based submission after completion | HTTP 409 with "This task is completed and cannot record another collection."; the recorded collection is untouched. | `CoreApiWorkflowTest` — completed-task and missed-task collect attempts return 409. |
| Failed record (validation/server error) | The queued item stays in the local queue, is listed in the collector's Offline Queue screen, and can be retried manually. | `CoreApiWorkflowTest` — invalid transfer payloads return 422 without writing `waste_transfers`; the collector UI keeps the entry for retry. |
| Conflict (another device already collected) | The retry is answered 409; the queue entry is shown as `conflict` and not silently dropped. | `CoreApiWorkflowTest` — duplicate transfer for the same collection returns 409; per-state labels are covered by the i18n `collector.offline.status.conflict` key. |
| Revoked or suspended account mid-sync | The token stops working immediately after suspension/deactivation/password change on another device. | `RegressionFixesTest`, `CompletenessAndCoverageTest` — revoked tokens receive 401 on the next request. |

Manual browser additions for §6: queue a collection offline, kill the tab mid-sync, reopen, press **Sync now**, and confirm the queue empties with the record uploaded once; then queue a second submission for the same bin and confirm it surfaces as a conflict entry rather than disappearing.

## 7. Pagination screens and pre-submission sign-off

### Pagination walkthrough
1. Sign in as each role and confirm every list below shows its pagination controls once it exceeds one page (20 rows per page on admin lists and histories).
2. **Admin → Waste Bins**: apply a zone and/or status filter, go to page 2, then edit/deactivate/delete a row — the list must reload still filtered and on the same page.
3. **Admin → Reports**: pick a status filter, paginate, resolve/reject/assign a report — the same filtered page must reload.
4. **Admin → Collectors and Citizens**: paginate with a status filter active and confirm row actions (suspend/reactivate, approve, edit zone) keep the current page.
5. **Citizen → My Reports**: paginate through filtered reports; each page renders only that page's records.
6. **Collector → History**: paginate through past collections; the data comes from `GET /api/collector/history`, never another collector's rows.
7. Switch the language to Amharic and confirm the Previous/Next/page-info labels are translated.

### Pre-submission sign-off
- [ ] No MySQL SQL dump exists anywhere in the tree (schema authority is migrations only).
- [ ] Demo seed accounts/passwords were never used on a shared or public host; production admins come from `php artisan app:create-admin`.
- [ ] `php artisan test --compact` passes (139 tests / 800 assertions) and `vendor/bin/pint --dirty` reports no changes.
- [ ] `node --test frontend/scripts/test-offline-shell.mjs` passes (9 checks) and every `frontend/js/*.js` plus `sw.js` passes `node --check`.
- [ ] Sections 1–6 above walked through once in a real browser over HTTPS or localhost.
- [ ] `LICENSE` (MIT) is present at the repository root and referenced in the README security table.
