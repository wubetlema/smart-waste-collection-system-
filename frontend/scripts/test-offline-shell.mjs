/**
 * Offline application-shell checks.
 *
 * Static (Node-runnable) verification of the offline behaviour that cannot be
 * broken silently between releases:
 *   1. an update notification exists when a new application version arrives;
 *   2. a failed *first* installation (e.g. no internet) leaves no partial cache;
 *   3. every dashboard page and its assets are part of the offline shell;
 *   4. caches from previous versions are cleaned up after an update;
 *   5. no static asset referenced by the shell or the pages is missing.
 *
 * Browser-level behaviour (actual install while offline, real navigation, real
 * cache deletion) is covered by the manual procedures in
 * docs/offline-testing.md.
 *
 * Run: node --test frontend/scripts/test-offline-shell.mjs
 */
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const frontendRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = relativePath => readFileSync(path.join(frontendRoot, relativePath), 'utf8');

const sw = read('sw.js');
const mainJs = read('js/main.js');
const i18nJs = read('js/i18n.js');

/** Extract the SHELL_FILES array literal from the service worker source. */
function shellFiles() {
  const start = sw.indexOf('const SHELL_FILES = [');
  assert.notEqual(start, -1, 'sw.js must define the SHELL_FILES precache list');
  const end = sw.indexOf('].map(', start);
  assert.notEqual(end, -1, 'SHELL_FILES must be a closed array literal');
  const body = sw.slice(start, end);
  return [...body.matchAll(/'([^']+)'/g)].map(match => match[1]);
}

/** Assert a path inside the frontend tree exists and is a regular file. */
function assertAssetExists(relativePath) {
  const absolute = path.join(frontendRoot, relativePath);
  assert.ok(
    existsSync(absolute) && statSync(absolute).isFile(),
    `Missing static asset referenced by the offline shell: ${relativePath}`,
  );
}

test('update notification: page code asks the user before activating a new version', () => {
  assert.match(mainJs, /navigator\.serviceWorker\.register\(/, 'main.js must register the service worker');
  assert.match(mainJs, /updatefound/, 'main.js must listen for updatefound to detect a new version');
  assert.match(mainJs, /statechange/, 'main.js must track the installing worker state');
  assert.match(mainJs, /swk-update-banner/, 'main.js must render the update banner');
  assert.match(mainJs, /ACTIVATE_UPDATE/, 'main.js must offer activating the waiting worker');
  assert.match(mainJs, /controllerchange/, 'main.js must reload after the new worker takes control');
  assert.match(mainJs, /registration\.update\(\)/, 'main.js must re-check for updates when back online/visible');
  assert.match(sw, /ACTIVATE_UPDATE/, 'sw.js must handle the activation message');
  assert.match(sw, /skipWaiting\(\)/, 'sw.js must be able to skip waiting on request');
});

test('update notification: banner text is localised in English and Amharic', () => {
  for (const key of ['update.banner_message', 'update.now', 'update.updating', 'update.later']) {
    const occurrences = [...i18nJs.matchAll(new RegExp(`'${key.replace('.', '\\.')}'`, 'g'))].length;
    assert.equal(occurrences, 2, `i18n.js must define ${key} in both the en and am dictionaries`);
  }
});

test('pagination controls exist and are wired into every paginated screen', () => {
  assert.match(mainJs, /pagination\(\{ after, page, lastPage, onPage \}\)/, 'main.js must expose the shared Utils.pagination helper');
  for (const key of ['pagination.previous', 'pagination.next', 'pagination.page_info', 'pagination.aria']) {
    const occurrences = [...i18nJs.matchAll(new RegExp(`'${key.replace('.', '\\.')}'`, 'g'))].length;
    assert.equal(occurrences, 2, `i18n.js must define ${key} in both the en and am dictionaries`);
  }
  const adminJs = read('js/admin.js');
  const wiredSections = [...adminJs.matchAll(/Utils\.pagination\(\{/g)].length;
  assert.ok(wiredSections >= 4, `admin.js must render pagination for bins, reports, collectors and citizens (found ${wiredSections})`);
  // Record actions must refresh the same filtered page instead of resetting to page 1.
  assert.match(adminJs, /loadBins\(zoneId, status, search, next\)/, 'bin pagination must replay the active zone/status/search filters');
  assert.match(adminJs, /loadReports\(status, next\)/, 'report pagination must replay the active status filter');
  assert.match(adminJs, /reportsPageLast/, 'report actions must reload the page the administrator is viewing');
  assert.match(adminJs, /loadCollectors\(next\)/, 'collector pagination must reload the requested page');
  assert.match(adminJs, /loadCitizens\(next\)/, 'citizen pagination must reload the requested page');
  assert.match(read('js/citizen-history.js'), /Utils\.pagination\(/, 'the citizen report history must paginate');
  const collectorPage = read('pages/collector-dashboard.html');
  assert.match(collectorPage, /\/collector\/history\?per_page=20&page=/, 'the collector history must use the paginated history endpoint');
  assert.match(collectorPage, /Utils\.pagination\(/, 'the collector history must paginate');
});

test('first installation without internet: a failed install leaves no partial cache', () => {
  // The install handler must roll back a brand-new (previously non-existent)
  // cache when any shell file cannot be fetched, e.g. on first visit offline.
  assert.match(sw, /addEventListener\('install'/, 'sw.js must have an install handler');
  assert.match(sw, /cache\.addAll\(SHELL_FILES\)/, 'the shell must be fetched atomically with addAll');
  assert.match(sw, /const existed = \(await caches\.keys\(\)\)\.includes\(CACHE_NAME\)/, 'install must record whether a previous version exists');
  assert.match(sw, /if \(!existed\) await caches\.delete\(CACHE_NAME\)/, 'a failed first install must delete its partial cache');
});

test('offline navigation: every page of the application is cached in the shell', () => {
  const shell = shellFiles();
  const pageDir = path.join(frontendRoot, 'pages');
  const pages = readdirSync(pageDir).filter(name => name.endsWith('.html'));
  assert.ok(pages.length > 0, 'frontend/pages must contain the application pages');
  for (const page of pages) {
    assert.ok(
      shell.includes(`pages/${page}`),
      `pages/${page} is not precached — it cannot be reopened offline`,
    );
  }
  assert.ok(shell.includes('index.html'), 'the landing page must be precached');
  for (const required of ['js/main.js', 'js/i18n.js', 'css/style.css']) {
    assert.ok(shell.includes(required), `${required} must be precached for offline dashboards`);
  }
});

test('cache cleanup: caches from earlier versions are deleted after an update', () => {
  assert.match(sw, /const CACHE_NAME = 'swk-app-shell-v\d+';/, 'the cache name must carry a numeric version');
  assert.match(sw, /addEventListener\('activate'/, 'sw.js must have an activate handler');
  assert.match(sw, /key\.startsWith\('swk-app-shell-'\)/, 'activation must target every old app-shell cache');
  assert.match(sw, /key !== CACHE_NAME/, 'activation must keep only the current cache');
  assert.match(sw, /caches\.delete\(key\)/, 'old caches must actually be deleted');
  assert.match(sw, /self\.clients\.claim\(\)/, 'the new version must take control of open pages');
});

test('offline privacy: API responses and authenticated requests are never cached', () => {
  assert.match(sw, /url\.pathname\.includes\('\/api\/'\)/, 'API paths must bypass the cache');
  assert.match(sw, /request\.headers\.has\('Authorization'\)/, 'bearer-authenticated requests must bypass the cache');
});

test('missing static assets: every shell entry exists on disk', () => {
  for (const entry of shellFiles()) assertAssetExists(entry);
});

test('missing static assets: every local script, stylesheet, and image referenced by a page exists', () => {
  const htmlFiles = ['index.html', ...readdirSync(path.join(frontendRoot, 'pages'))
    .filter(name => name.endsWith('.html')).map(name => path.join('pages', name))];

  for (const htmlFile of htmlFiles) {
    const source = read(htmlFile);
    const fromPagesDir = htmlFile.includes(path.sep) || htmlFile.includes('/');
    // Pages live one level below the frontend root, so their relative links
    // resolve against pages/; index.html resolves against the root itself.
    const baseDir = fromPagesDir ? path.join(frontendRoot, 'pages') : frontendRoot;
    const references = [...source.matchAll(/(?:src|href)="([^"]+)"/g)].map(match => match[1]);
    for (const reference of references) {
      if (!/^[.a-zA-Z0-9]/.test(reference)) continue; // skip '#', protocols, placeholders
      if (/^(https?:|data:|blob:|mailto:|tel:|#|\{\{)/.test(reference)) continue;
      const absolute = path.resolve(baseDir, reference.split('#')[0].split('?')[0]);
      const relative = path.relative(frontendRoot, absolute);
      assert.ok(
        existsSync(absolute) && statSync(absolute).isFile(),
        `${htmlFile} references a missing asset: ${reference} (expected ${relative})`,
      );
    }
  }
});
