/**
 * offline-store.js — SmartWaste Kombolcha
 *
 * Provides offline support for collectors:
 *
 *   OfflineStore.init()
 *     Open (or upgrade) the IndexedDB database. Call once at page load.
 *
 *   OfflineStore.cacheTasks(tasks)
 *     Persist an array of task objects fetched from the server so they can
 *     be shown without a network connection.
 *
 *   OfflineStore.getTasks()
 *     Return all cached tasks, newest-scheduled first.
 *
 *   OfflineStore.queueCollection(payload)
 *     Save a collection record locally when the POST /bins/:id/collect call
 *     fails (or the device is offline). Returns the queued record's local id.
 *
 *   OfflineStore.getPendingCollections()
 *     Return all locally queued collections that have not yet been synced.
 *
 *   OfflineStore.sync()
 *     Attempt to upload every pending collection to the server.
 *     Returns a summary { synced, conflicts, failed }.
 *
 *   OfflineStore.pendingCount()
 *     Return the number of queued collections waiting to be synced.
 *
 * The module fires the following custom events on window:
 *   swk:offline-status   { detail: { online: bool } }
 *   swk:sync-complete    { detail: { synced, conflicts, failed } }
 *   swk:pending-count    { detail: { count: number } }
 */

const OfflineStore = (() => {
  // ── Constants ────────────────────────────────────────────────────────────
  const DB_NAME    = 'swk_offline';
  const DB_VERSION = 3;
  const STORE_TASKS       = 'cached_tasks';
  const STORE_COLLECTIONS = 'pending_collections';

  // How long to wait (ms) before retrying a failed sync item.
  const RETRY_BACKOFF_MS = 60_000;

  // Maximum number of sync attempts before a record is left as a permanent
  // conflict for the collector to review.
  const MAX_ATTEMPTS = 5;
  const SYNCED_RETENTION_DAYS = 30;

  // ── State ────────────────────────────────────────────────────────────────
  let db = null;
  let syncInProgress = false;

  // ── IndexedDB bootstrap ──────────────────────────────────────────────────
  /**
   * @returns {Promise<IDBDatabase>}
   */
  function openDb() {
    return new Promise((resolve, reject) => {
      const req = indexedDB.open(DB_NAME, DB_VERSION);

      req.onupgradeneeded = (event) => {
        const idb = event.target.result;

        // Cached tasks are isolated by collector. Preserve existing cache rows
        // during future upgrades so a schema update cannot erase offline work.
        const ts = idb.objectStoreNames.contains(STORE_TASKS)
          ? event.target.transaction.objectStore(STORE_TASKS)
          : idb.createObjectStore(STORE_TASKS, { keyPath: ['owner_id', 'id'] });
        if (!ts.indexNames.contains('owner_id')) ts.createIndex('owner_id', 'owner_id', { unique: false });
        if (!ts.indexNames.contains('scheduled_date')) ts.createIndex('scheduled_date', 'scheduled_date', { unique: false });
        if (!ts.indexNames.contains('status')) ts.createIndex('status', 'status', { unique: false });

        // Pending (queued) collections: auto-incrementing local id.
        if (!idb.objectStoreNames.contains(STORE_COLLECTIONS)) {
          const cs = idb.createObjectStore(STORE_COLLECTIONS, {
            keyPath: 'local_id', autoIncrement: true,
          });
          cs.createIndex('sync_status',  'sync_status',  { unique: false });
          cs.createIndex('queued_at',    'queued_at',    { unique: false });
          cs.createIndex('bin_id',       'bin_id',       { unique: false });
        }
        const cs = event.target.transaction.objectStore(STORE_COLLECTIONS);
        if (!cs.indexNames.contains('owner_id')) cs.createIndex('owner_id', 'owner_id', { unique: false });
      };

      req.onsuccess  = (event) => resolve(event.target.result);
      req.onerror    = (event) => reject(event.target.error);
      req.onblocked  = ()      => reject(new Error('IndexedDB open blocked by another tab.'));
    });
  }

  // ── Low-level helpers ────────────────────────────────────────────────────
  function txStore(storeName, mode = 'readonly') {
    return db.transaction(storeName, mode).objectStore(storeName);
  }

  function promisifyRequest(req) {
    return new Promise((resolve, reject) => {
      req.onsuccess = (e) => resolve(e.target.result);
      req.onerror   = (e) => reject(e.target.error);
    });
  }

  function getAll(storeName, indexName, range) {
    const store = txStore(storeName);
    const source = indexName ? store.index(indexName) : store;
    return promisifyRequest(source.getAll(range));
  }

  function fire(eventName, detail) {
    window.dispatchEvent(new CustomEvent(eventName, { detail }));
  }

  function currentOwnerId() {
    const user = Utils.getUser();
    if (!user || user.role !== 'collector' || user.id == null || String(user.id).trim() === '') {
      throw new Error('A signed-in collector account is required for offline data.');
    }
    return String(user.id);
  }

  function isCurrentOwner(ownerId) {
    try { return currentOwnerId() === String(ownerId); } catch { return false; }
  }

  function newIdempotencyKey() {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();
    if (!window.crypto?.getRandomValues) throw new Error('Secure random values are unavailable in this browser.');
    const bytes = new Uint8Array(16);
    window.crypto.getRandomValues(bytes);
    bytes[6] = (bytes[6] & 0x0f) | 0x40;
    bytes[8] = (bytes[8] & 0x3f) | 0x80;
    const hex = [...bytes].map(byte => byte.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
  }

  // ── Public API ───────────────────────────────────────────────────────────

  /**
   * Initialise IndexedDB and start monitoring online / offline transitions.
   * Must be called before any other method.
   *
   * @returns {Promise<void>}
   */
  async function init() {
    db = await openDb();
    await cleanupSyncedRecords();
    _monitorConnectivity();
  }

  /** Remove synced history older than the local retention window. */
  async function cleanupSyncedRecords() {
    if (!db) return 0;
    const rows = await getAll(STORE_COLLECTIONS, 'sync_status', IDBKeyRange.only('synced'));
    const cutoff = Date.now() - SYNCED_RETENTION_DAYS * 24 * 60 * 60 * 1000;
    const old = rows.filter(record => Date.parse(record.synced_at || record.queued_at || '') < cutoff);
    if (!old.length) return 0;
    const store = txStore(STORE_COLLECTIONS, 'readwrite');
    await Promise.all(old.map(record => promisifyRequest(store.delete(record.local_id))));
    return old.length;
  }

  /**
   * Replace the cached task list with a fresh server response.
   *
   * @param {Array<object>} tasks  Raw task objects from the API.
   * @returns {Promise<void>}
   */
  async function cacheTasks(tasks) {
    if (!db || !Array.isArray(tasks)) { return; }
    const ownerId = currentOwnerId();
    const existing = await getAll(STORE_TASKS, 'owner_id', IDBKeyRange.only(ownerId));
    const store = txStore(STORE_TASKS, 'readwrite');
    const oldById = new Map(existing.map(task => [String(task.id), task]));
    const writes = [
      ...existing.map(task => promisifyRequest(store.delete([ownerId, task.id]))),
      ...tasks.map(task => {
        const old = oldById.get(String(task.id));
        const preserveOfflineStart = old?.offline_started && ['assigned', 'pending'].includes(task.status);
        return promisifyRequest(store.put({
          ...task,
          ...(preserveOfflineStart ? { status: 'in_progress', offline_started: true } : { offline_started: false }),
          owner_id: ownerId,
        }));
      }),
    ];
    await Promise.all(writes);
  }

  /**
   * Return all cached tasks ordered by scheduled_date ascending.
   *
   * @returns {Promise<Array<object>>}
   */
  async function getTasks() {
    if (!db) { return []; }
    const ownerId = currentOwnerId();
    const rows = await getAll(STORE_TASKS, 'owner_id', IDBKeyRange.only(ownerId));
    if (!isCurrentOwner(ownerId)) return [];
    return rows.sort((a, b) => {
      const d = (a.scheduled_date || '').localeCompare(b.scheduled_date || '');
      if (d !== 0) { return d; }
      return (a.scheduled_time || '').localeCompare(b.scheduled_time || '');
    });
  }

  /** Mark an assigned task as started locally; sync replays this before its collection. */
  async function markTaskStarted(taskId) {
    if (!db) throw new Error('OfflineStore not initialised.');
    const ownerId = currentOwnerId();
    const task = await promisifyRequest(txStore(STORE_TASKS).get([ownerId, Number(taskId)]));
    if (!task || !isCurrentOwner(ownerId)) throw new Error('This task is not in the current collector cache.');
    if (!['assigned', 'pending', 'in_progress'].includes(task.status)) throw new Error('This task cannot be started.');
    await promisifyRequest(txStore(STORE_TASKS, 'readwrite').put({
      ...task, status: 'in_progress', offline_started: true, offline_started_at: new Date().toISOString(),
    }));
    return true;
  }

  /**
   * Save a collection payload locally for later sync.
   *
   * payload shape mirrors POST /bins/:id/collect:
   * {
   *   bin_id:          number,
   *   route_id:        number,
   *   task_id:         number|null,
   *   waste_weight_kg: number|null,
   *   notes:           string|null,
   *   bin_code:        string,          // display only
   *   collected_at:    string (ISO),    // set locally
   * }
   *
   * @returns {Promise<number>} local_id of the queued record.
   */
  async function queueCollection(payload) {
    if (!db) { throw new Error('OfflineStore not initialised.'); }
    const ownerId = currentOwnerId();
    const record = {
      ...payload,
      owner_id: ownerId,
      idempotency_key: payload.idempotency_key || newIdempotencyKey(),
      sync_status:  'pending',   // pending | synced | conflict | failed
      attempts:     0,
      queued_at:    new Date().toISOString(),
      next_retry:   new Date().toISOString(),
      error_msg:    null,
      conflict_msg: null,
    };
    const store = txStore(STORE_COLLECTIONS, 'readwrite');
    const localId = await promisifyRequest(store.add(record));
    _firePendingCount();
    return localId;
  }

  /**
   * Return all collections that are still waiting to be synced.
   *
   * @returns {Promise<Array<object>>}
   */
  async function getPendingCollections() {
    if (!db) { return []; }
    const ownerId = currentOwnerId();
    const all = await getAll(STORE_COLLECTIONS, 'owner_id', IDBKeyRange.only(ownerId));
    return all.filter(record => record.sync_status === 'pending' && isCurrentOwner(record.owner_id));
  }

  /**
   * Return every collection record (pending, synced, conflict, failed).
   * Used by the conflict-review UI.
   *
   * @returns {Promise<Array<object>>}
   */
  async function getAllCollections() {
    if (!db) { return []; }
    const rows = await getAll(STORE_COLLECTIONS, 'owner_id', IDBKeyRange.only(currentOwnerId()));
    return rows.filter(record => isCurrentOwner(record.owner_id));
  }

  /**
   * Return the number of collections waiting to sync.
   *
   * @returns {Promise<number>}
   */
  async function pendingCount() {
    if (!db) { return 0; }
    const rows = await getPendingCollections();
    return rows.filter(record => record.attempts < MAX_ATTEMPTS).length;
  }

  /**
   * Delete a single queued record by its local_id.
   * Used when the collector dismisses a conflict manually.
   *
   * @param {number} localId
   * @returns {Promise<void>}
   */
  async function dismissRecord(localId) {
    if (!db) { return; }
    const ownerId = currentOwnerId();
    const record = await promisifyRequest(txStore(STORE_COLLECTIONS).get(localId));
    if (record && String(record.owner_id) === ownerId && isCurrentOwner(ownerId)) {
      await promisifyRequest(txStore(STORE_COLLECTIONS, 'readwrite').delete(localId));
    }
    _firePendingCount();
  }

  /** Requeue a failed collection after a collector explicitly requests a retry. */
  async function retryRecord(localId) {
    if (!db) throw new Error('OfflineStore not initialised.');
    const ownerId = currentOwnerId();
    const record = await promisifyRequest(txStore(STORE_COLLECTIONS).get(localId));
    if (!record || String(record.owner_id) !== ownerId || !isCurrentOwner(ownerId)) return false;
    if (record.sync_status !== 'failed') return false;
    await promisifyRequest(txStore(STORE_COLLECTIONS, 'readwrite').put({ ...record, sync_status: 'pending', attempts: 0, next_retry: new Date().toISOString(), error_msg: null }));
    await _firePendingCount();
    return true;
  }

  /**
   * Attempt to upload every pending collection to the server.
   * Safe to call concurrently — the second call returns immediately.
   *
   * @returns {Promise<{synced: number, conflicts: number, failed: number}>}
   */
  async function sync() {
    if (!db || syncInProgress || !navigator.onLine) {
      return { synced: 0, conflicts: 0, failed: 0 };
    }

    let ownerId;
    try { ownerId = currentOwnerId(); } catch { return { synced: 0, conflicts: 0, failed: 0 }; }
    syncInProgress = true;
    const result = { synced: 0, conflicts: 0, failed: 0 };

    try {
      const all = await getAllCollections();
      const now  = new Date();

      const toProcess = all.filter(r =>
        r.sync_status === 'pending' &&
        r.attempts < MAX_ATTEMPTS &&
        new Date(r.next_retry) <= now
      );

      for (const record of toProcess) {
        if (!isCurrentOwner(ownerId) || String(record.owner_id) !== ownerId) break;
        const { local_id, bin_id, route_id, task_id, waste_weight_kg, notes } = record;
        const idempotencyKey = record.idempotency_key || newIdempotencyKey();
        if (!record.idempotency_key) {
          await _updateRecord(local_id, { idempotency_key: idempotencyKey });
        }
        if (!isCurrentOwner(ownerId)) break;

        try {
          // A queued completion can arrive before its task-start request did.
          // Replaying start first preserves server-side task validation and is
          // safe because the endpoint treats an already-started task as success.
          if (task_id) {
            try {
              await Utils.apiCall(`/collector/tasks/${Number(task_id)}/status`, 'PATCH', { status: 'in_progress' });
            } catch (startError) {
              // A lost response can mean the earlier collection already
              // completed the task. Let the idempotent collection replay
              // decide whether this is a true failure or an acknowledged retry.
              if (startError.status !== 422) throw startError;
            }
            if (!isCurrentOwner(ownerId)) break;
          }
          await _apiCollect(bin_id, { idempotency_key: idempotencyKey, route_id, task_id, waste_weight_kg, notes });
          if (!isCurrentOwner(ownerId)) break;

          // Success — mark as synced.
          await _updateRecord(local_id, {
            sync_status: 'synced',
            synced_at:   new Date().toISOString(),
            error_msg:   null,
          });
          result.synced++;

        } catch (err) {
          if (!isCurrentOwner(ownerId)) break;
          const attempts = (record.attempts || 0) + 1;

          if (err.status === 409) {
            // 409 Conflict: the server already has a collection for this bin on
            // this day (another device or the same user synced earlier).
            await _updateRecord(local_id, {
              sync_status:  'conflict',
              attempts,
              conflict_msg: err.message || 'Already collected on the server.',
            });
            result.conflicts++;

          } else if (err.status === 403 || err.status === 422) {
            // Permanent business-rule rejection — will not succeed on retry.
            await _updateRecord(local_id, {
              sync_status: 'failed',
              attempts,
              error_msg:   err.message || 'Rejected by server.',
            });
            result.failed++;

          } else {
            // Transient failure (network, 5xx) — back off and retry later.
            const backoff = Math.min(RETRY_BACKOFF_MS * Math.pow(2, attempts - 1), 3_600_000);
            const nextRetry = new Date(Date.now() + backoff).toISOString();
            await _updateRecord(local_id, {
              sync_status: attempts >= MAX_ATTEMPTS ? 'failed' : 'pending',
              attempts,
              error_msg:   err.message || 'Network error.',
              next_retry:  nextRetry,
            });
            if (attempts >= MAX_ATTEMPTS) { result.failed++; }
          }
        }
      }
    } finally {
      syncInProgress = false;
    }

    _firePendingCount();
    fire('swk:sync-complete', result);
    return result;
  }

  // ── Private helpers ───────────────────────────────────────────────────────

  async function _updateRecord(localId, patch) {
    const record = await promisifyRequest(txStore(STORE_COLLECTIONS).get(localId));
    if (!record || !isCurrentOwner(record.owner_id)) { return; }
    await promisifyRequest(txStore(STORE_COLLECTIONS, 'readwrite').put({ ...record, ...patch }));
  }

  /**
   * POST /bins/:binId/collect using the global Utils.apiCall helper.
   * Rejects with an object that has a `.status` property so callers can
   * distinguish conflict (409) from auth errors (403) from transient errors.
   */
  function _apiCollect(binId, payload) {
    return Utils.apiCall(`/bins/${binId}/collect`, 'POST', payload)
      .catch((err) => {
        // Attach HTTP status to the error object so sync() can branch on it.
        if (!err.status && err.kind === 'conflict') { err.status = 409; }
        if (!err.status && err.kind === 'authorization') { err.status = 403; }
        if (!err.status && err.kind === 'validation') { err.status = 422; }
        throw err;
      });
  }

  async function _firePendingCount() {
    const count = await pendingCount();
    fire('swk:pending-count', { count });
  }

  function _monitorConnectivity() {
    const broadcast = (online) => {
      fire('swk:offline-status', { online });
      if (online) {
        // Attempt to sync automatically when connectivity returns.
        sync();
      }
    };

    window.addEventListener('online',  () => broadcast(true));
    window.addEventListener('offline', () => broadcast(false));

    // Emit the initial state after a short delay so listeners can attach first.
    setTimeout(() => broadcast(navigator.onLine), 100);
  }

  // ── Public surface ────────────────────────────────────────────────────────
  return {
    init,
    cacheTasks,
    getTasks,
    markTaskStarted,
    queueCollection,
    getPendingCollections,
    getAllCollections,
    pendingCount,
    dismissRecord,
    retryRecord,
    cleanupSyncedRecords,
    sync,
    createIdempotencyKey: newIdempotencyKey,
  };
})();
