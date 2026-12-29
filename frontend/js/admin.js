/* ============================================================
   SmartWaste Kombolcha – Admin Dashboard (API-connected)
   ============================================================ */

// ── Navigation guard only; Laravel middleware authorizes every API request ──
(function () {
  const user = Utils.getUser();
  const token = Utils.getToken();
  if (!token || !user || user.role !== 'admin') {
    window.location.href = 'login.html';
  }
})();

// ── Sidebar navigation ────────────────────────────────────────────────
document.querySelectorAll('.sidebar-nav .nav-link[data-section]').forEach(link => {
  link.addEventListener('click', e => {
    e.preventDefault();
    const sec = link.getAttribute('data-section');
    document.querySelectorAll('[id^="section-"]').forEach(s => s.classList.add('d-none'));
    const target = document.getElementById(`section-${sec}`);
    if (target) target.classList.remove('d-none');
    document.querySelectorAll('.sidebar-nav .nav-link').forEach(l => l.classList.remove('active'));
    link.classList.add('active');
    if (window.matchMedia('(max-width: 768px)').matches) {
      document.getElementById('sidebar').classList.remove('mobile-open');
      document.getElementById('toggleSidebar').setAttribute('aria-expanded', 'false');
    }
    document.getElementById('breadcrumbActive').textContent =
      link.querySelector('.sidebar-text').textContent.trim();
    loadSection(sec);
  });
});

document.getElementById('toggleSidebar')?.addEventListener('click', event => {
  const sidebar = document.getElementById('sidebar');
  if (window.matchMedia('(max-width: 768px)').matches) {
    const isOpen = sidebar.classList.toggle('mobile-open');
    event.currentTarget.setAttribute('aria-expanded', String(isOpen));
    return;
  }
  sidebar.classList.toggle('collapsed');
  document.getElementById('mainContent').classList.toggle('expanded');
  event.currentTarget.setAttribute('aria-expanded', String(sidebar.classList.contains('collapsed')));
});

// ── Section loader ────────────────────────────────────────────────────
// Last-applied list state so record actions can refresh the same page of results.
let binsZoneFilterLast = '', binsStatusFilterLast = '', binsSearchLast = '', binsPageLast = 1;
let reportsStatusFilterLast = '', reportsPageLast = 1;
let collectorsStatusFilterLast = '', collectorsPageLast = 1;
let citizensStatusFilterLast = '', citizensPageLast = 1;
function loadSection(name) {
  const loaders = {
    overview: loadOverview,
    bins: loadBins,
    collectors: loadCollectors,
    reports: loadReports,
    routes: loadRoutes,
    tasks: loadTasks,
    vehicles: loadVehicles,
    disposal: loadDisposal,
    zones: loadZones,
    citizens: loadCitizens,
    analytics: loadAnalytics,
    recycling: loadRecyclingAnalytics,
    schedule: loadSchedule,
    settings: loadSettings,
    'activity-log': loadActivityLog,
  };
  if (loaders[name]) loaders[name]();
}

document.getElementById('collectorStatusFilter')?.addEventListener('change', () => loadCollectors());
document.getElementById('citizenStatusFilter')?.addEventListener('change', () => loadCitizens());
window.addEventListener('swk:locale-changed', () => {
  const active = document.querySelector('.sidebar-nav .nav-link.active[data-section]')?.dataset.section;
  if (active) loadSection(active);
});

// ── API helper (authenticated) ────────────────────────────────────────
async function api(endpoint, method = 'GET', body = null) {
  return Utils.apiCall(endpoint, method, body);
}

async function refreshAdminNotificationCount() {
  const badge = document.getElementById('adminNotificationBadge');
  const button = document.getElementById('adminNotificationsButton');
  if (!badge || !button) return;
  try {
    const result = await api('/notifications/unread-count');
    const count = Math.max(0, Number(result.unread_count) || 0);
    badge.textContent = count > 99 ? '99+' : String(count);
    badge.classList.toggle('d-none', count === 0);
    button.setAttribute('aria-label', `Notifications, ${count} unread`);
  } catch {
    badge.classList.add('d-none');
    button.setAttribute('aria-label', 'Notifications, count unavailable');
  }
}

async function loadAdminNotifications() {
  const list = document.getElementById('adminNotificationList');
  if (!list) return;
  list.innerHTML = '<p class="small text-muted mb-0" role="status">Loading notifications…</p>';
  try {
    const result = await api('/notifications?per_page=5');
    const notifications = result.data || [];
    if (!notifications.length) {
      list.innerHTML = '<p class="small text-muted mb-0">No notifications yet.</p>';
      return;
    }
    list.innerHTML = notifications.map(notification => `
      <div class="admin-notification-item ${notification.read_at ? '' : 'is-unread'}">
        <div class="d-flex justify-content-between gap-2">
          <strong class="small">${escapeHtml(notification.title)}</strong>
          ${notification.read_at ? '' : `<button type="button" class="btn btn-sm btn-link p-0" data-admin-notification-read="${Number(notification.id)}" aria-label="Mark ${escapeHtml(notification.title)} as read">Mark read</button>`}
        </div>
        <p class="small mb-1">${escapeHtml(notification.message)}</p>
        <time class="text-muted" datetime="${escapeHtml(notification.created_at)}">${escapeHtml(notification.created_at)}</time>
      </div>`).join('');
  } catch (error) {
    list.innerHTML = `<div class="small text-danger" role="alert">${escapeHtml(error.message)} <button type="button" class="btn btn-sm btn-link p-0" data-notification-retry>Retry</button></div>`;
  }
}

document.getElementById('adminNotificationsButton')?.closest('.dropdown')?.addEventListener('show.bs.dropdown', loadAdminNotifications);
document.getElementById('adminNotificationList')?.addEventListener('click', async event => {
  const readButton = event.target.closest('[data-admin-notification-read]');
  if (readButton) {
    readButton.disabled = true;
    try {
      await api(`/notifications/${Number(readButton.dataset.adminNotificationRead)}/read`, 'PATCH');
      await Promise.all([loadAdminNotifications(), refreshAdminNotificationCount()]);
    } catch (error) {
      readButton.disabled = false;
      Utils.toast(error.message, 'danger');
    }
    return;
  }
  if (event.target.closest('[data-notification-retry]')) loadAdminNotifications();
});
document.getElementById('markAllAdminNotificationsRead')?.addEventListener('click', async event => {
  event.currentTarget.disabled = true;
  try {
    await api('/notifications/mark-all-read', 'POST');
    await Promise.all([loadAdminNotifications(), refreshAdminNotificationCount()]);
  } catch (error) {
    Utils.toast(error.message, 'danger');
  } finally {
    event.currentTarget.disabled = false;
  }
});

// ── Render helpers ────────────────────────────────────────────────────
function escapeHtml(value) {
  return Utils.escapeHtml(value); // single implementation lives in main.js
}

function statusBadge(status, group = '') {
  const map = {
    active: 'bg-success',
    inactive: 'bg-secondary',
    suspended: 'bg-danger',
    full: 'bg-danger',
    damaged: 'bg-warning text-dark',
    pending: 'bg-warning text-dark',
    in_progress: 'bg-primary',
    resolved: 'bg-success',
    rejected: 'bg-secondary',
    'off-duty': 'bg-secondary',
    'on-leave': 'bg-warning text-dark',
  };
  const cls = map[status] || 'bg-secondary';
  const inferredGroup = group || (['completed', 'missed', 'cancelled', 'assigned'].includes(status) ? 'task'
    : ['resolved', 'rejected'].includes(status) ? 'report'
      : ['active', 'inactive', 'suspended', 'pending'].includes(status) ? 'account' : 'bin');
  const translated = I18n.t(`${inferredGroup}.status.${status}`);
  return `<span class="badge ${cls}">${escapeHtml(translated === `${inferredGroup}.status.${status}` ? String(status ?? 'unknown').replace('_', ' ') : translated)}</span>`;
}

function fillBar(pct) {
  pct = Number.isFinite(Number(pct)) ? Math.max(0, Math.min(100, Number(pct))) : 0;
  const cls = pct >= 85 ? 'bg-danger' : pct >= 40 ? 'bg-warning' : 'bg-success';
  return `<div class="d-flex align-items-center gap-2">
    <div class="progress flex-grow-1" style="height:8px;" role="progressbar" aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100">
      <div class="progress-bar ${cls}" style="width:${pct}%"></div>
    </div>
    <small class="text-muted">${pct}%</small>
  </div>`;
}

function showError(containerId, message) {
  const el = document.getElementById(containerId);
  if (!el) return;
  const alert = document.createElement('div');
  alert.className = 'alert alert-danger';
  alert.textContent = String(message ?? 'An unexpected error occurred.');
  el.replaceChildren(alert);
}

// ════════════════════════════════════════════════════════════
//  OVERVIEW
// ════════════════════════════════════════════════════════════
async function loadOverview() {
  try {
    const res = await api('/dashboard/admin');
    const s = res.stats;

    document.getElementById('statTotalBins')?.setAttribute('data-val', s.total_bins);
    document.getElementById('statFullBins')?.setAttribute('data-val', s.full_bins);
    document.getElementById('statCollectors')?.setAttribute('data-val', s.active_collectors);
    document.getElementById('statReports')?.setAttribute('data-val', s.pending_reports);

    animateStat('statTotalBins', s.total_bins);
    animateStat('statFullBins', s.full_bins);
    animateStat('statCollectors', s.active_collectors);
    animateStat('statReports', s.pending_reports);
    renderOverdueTasks(res.overdue_tasks || [], s.overdue_tasks || 0);

    renderCollectionChart(res.collection_trend);
    renderWasteTypeChart(res.waste_types);
  } catch (err) {
    showError('section-overview', `Failed to load dashboard: ${err.message}`);
  }

  initMap();
  loadRecentActivity();
}

function renderOverdueTasks(tasks, total) {
  const card = document.getElementById('overdueTasksCard');
  const list = document.getElementById('overdueTasksList');
  const count = document.getElementById('overdueTaskCount');
  if (!card || !list || !count) return;
  count.textContent = Number(total).toLocaleString();
  card.classList.toggle('d-none', Number(total) === 0);
  if (!Number(total)) return;
  const rows = tasks.map(task => `<tr>
    <td>${escapeHtml(task.scheduled_date || '—')} ${escapeHtml(String(task.scheduled_time || '').slice(0, 5))}</td>
    <td><code>${escapeHtml(task.bin_code || '—')}</code></td>
    <td>${escapeHtml(task.route || '—')}</td>
    <td>${escapeHtml(task.collector || '—')}</td>
    <td>${statusBadge(task.status, 'task')}</td>
  </tr>`).join('');
  const limitNote = Number(total) > tasks.length
    ? `<p class="small text-muted px-3 py-2 mb-0">${I18n.t('admin.overdue.limit', { count: total })}</p>`
    : '';
  list.innerHTML = `<div class="table-responsive"><table class="table table-sm table-hover mb-0">
    <thead><tr><th>${I18n.t('common.date')}</th><th>${I18n.t('common.bin')}</th><th>${I18n.t('common.route')}</th><th>${I18n.t('common.collector')}</th><th>${I18n.t('common.status')}</th></tr></thead>
    <tbody>${rows}</tbody></table></div>${limitNote}`;
}

function animateStat(id, target) {
  const el = document.getElementById(id);
  if (!el) return;
  let cur = 0;
  const step = Math.max(1, Math.ceil(target / 30));
  const t = setInterval(() => {
    cur = Math.min(cur + step, target);
    el.textContent = cur.toLocaleString();
    if (cur >= target) clearInterval(t);
  }, 30);
}

// ── Activity feed ─────────────────────────────────────────────────────
async function loadRecentActivity() {
  const feed = document.getElementById('activityFeed');
  if (!feed) return;
  try {
    const res = await api('/reports?per_page=6');
    const items = res.data || [];
    if (!items.length) { feed.innerHTML = '<p class="text-muted small">No recent activity.</p>'; return; }
    feed.innerHTML = items.map(r => `
      <div class="d-flex gap-3 mb-3">
        <div class="text-warning flex-shrink-0 mt-1"><i class="fa-solid fa-flag"></i></div>
        <div>
          <div class="small">Report: <strong>${escapeHtml(String(r.issue_type ?? '').replace('_', ' '))}</strong> — ${escapeHtml(r.location_description)}</div>
          <div class="text-muted" style="font-size:.75rem;">${escapeHtml(r.created_at?.substring(0, 10))} · ${statusBadge(r.status, 'report')}</div>
        </div>
      </div>`).join('');
  } catch {
    feed.innerHTML = '<p class="text-muted small">Activity unavailable.</p>';
  }
}

// ════════════════════════════════════════════════════════════
//  BINS
// ════════════════════════════════════════════════════════════
async function loadBins(zoneId = '', status = '', search = '', page = 1) {
  binsZoneFilterLast = zoneId; binsStatusFilterLast = status; binsSearchLast = search; binsPageLast = Number(page) || 1;
  const tbody = document.getElementById('binsTableBody');
  if (!tbody) return;
  const currentPage = Number(page) || 1;
  tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4"><i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…</td></tr>';

  try {
    let url = `/bins?per_page=20&page=${currentPage}`;
    if (zoneId) url += `&zone_id=${zoneId}`;
    if (status) url += `&status=${status}`;

    const res = await api(url);
    let bins = res.data || [];

    if (search) {
      const q = search.toLowerCase();
      bins = bins.filter(b =>
        b.bin_code.toLowerCase().includes(q) ||
        b.location_description.toLowerCase().includes(q)
      );
    }

    if (!bins.length) {
      tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">No bins found.</td></tr>';
      return;
    }

    tbody.innerHTML = bins.map(b => `
      <tr>
        <td><code>${escapeHtml(b.bin_code)}</code></td>
        <td>${escapeHtml(b.location_description)} ${b.latitude == null || b.longitude == null ? '<span class="badge bg-warning text-dark">GPS coordinates missing</span>' : ''}</td>
        <td><span class="badge bg-secondary">${escapeHtml(b.zone?.name || '—')}</span></td>
        <td>${escapeHtml(b.waste_type)}</td>
        <td>${fillBar(b.fill_level)}</td>
        <td>${statusBadge(b.status, 'bin')}</td>
        <td>${escapeHtml(b.last_collected_at ? b.last_collected_at.substring(0, 10) : '—')}</td>
        <td>
          <div class="btn-group btn-group-sm">
            <button class="btn btn-outline-primary" data-edit-bin="${Number(b.id)}" title="Edit" aria-label="Edit bin"><i class="fa-solid fa-pencil"></i></button>
            ${b.status !== 'inactive' ? `<button class="btn btn-outline-secondary" data-deactivate-bin="${Number(b.id)}" title="Deactivate" aria-label="Deactivate bin"><i class="fa-solid fa-ban"></i></button>` : ''}
            ${b.is_smart ? `<button class="btn btn-outline-warning" data-device-token="${Number(b.id)}" title="Rotate IoT device token" aria-label="Rotate IoT device token"><i class="fa-solid fa-key"></i></button>` : ''}
            <button class="btn btn-outline-danger" data-delete-bin="${Number(b.id)}" title="Delete" aria-label="Delete bin"><i class="fa-solid fa-trash"></i></button>
          </div>
        </td>
      </tr>`).join('');
    Utils.pagination({
      after: tbody.closest('table'),
      page: Number(res.current_page) || currentPage,
      lastPage: Number(res.last_page) || 1,
      onPage: next => loadBins(zoneId, status, search, next),
    });
    tbody.querySelectorAll('[data-edit-bin]').forEach(button => button.addEventListener('click', () => {
      const bin = bins.find(item => Number(item.id) === Number(button.dataset.editBin));
      if (bin) editBin(bin);
    }));
    tbody.querySelectorAll('[data-delete-bin]').forEach(button => button.addEventListener('click', () => {
      const bin = bins.find(item => Number(item.id) === Number(button.dataset.deleteBin));
      if (bin) deleteBin(bin.id, bin.bin_code);
    }));
    tbody.querySelectorAll('[data-deactivate-bin]').forEach(button => button.addEventListener('click', () => {
      const bin = bins.find(item => Number(item.id) === Number(button.dataset.deactivateBin));
      if (bin) deactivateBin(bin.id, bin.bin_code);
    }));
    tbody.querySelectorAll('[data-device-token]').forEach(button => button.addEventListener('click', async () => {
      try {
        const result = await api(`/bins/${button.dataset.deviceToken}/device-token`, 'POST');
        const token = result.data.token;
        const copy = await Utils.dialog({
          title: 'Device token',
          message: 'Copy this token now – it is shown only once. Rotating it invalidates the previous token.',
          fields: [{ name: 'token', label: 'Device token', value: token, readOnly: true }],
          confirmText: 'Copy token',
          cancelText: 'Close',
        });
        if (copy) {
          try { await navigator.clipboard.writeText(token); Utils.toast('Token copied.', 'success'); }
          catch { Utils.toast('Could not copy automatically – select the token and copy it manually.', 'warning'); }
        }
      } catch (err) {
        Utils.toast(err.message, 'danger');
      }
    }));
  } catch (err) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center text-danger py-4">${escapeHtml(err.message)}</td></tr>`;
  }
}

function editBin(bin) {
  // Populate and open the edit modal
  document.getElementById('editBinId').value = bin.id;
  document.getElementById('editBinCode').value = bin.bin_code;
  document.getElementById('editBinLocation').value = bin.location_description;
  document.getElementById('editBinFill').value = bin.fill_level;
  document.getElementById('editBinStatus').value = bin.status;
  document.getElementById('editBinLat').value = bin.latitude ?? '';
  document.getElementById('editBinLng').value = bin.longitude ?? '';
  new bootstrap.Modal(document.getElementById('editBinModal')).show();
}

async function saveBinEdit() {
  const id = document.getElementById('editBinId').value;
  const lat = document.getElementById('editBinLat');
  const lng = document.getElementById('editBinLng');
  if (!lat.checkValidity() || !lng.checkValidity() || Boolean(lat.value) !== Boolean(lng.value)) {
    Utils.toast('Enter both valid GPS coordinates or leave both empty.', 'warning');
    return;
  }
  const btn = document.getElementById('saveBinBtn');
  btn.disabled = true;
  btn.textContent = 'Saving…';
  try {
    await api(`/bins/${id}`, 'PUT', {
      location_description: document.getElementById('editBinLocation').value,
      fill_level: parseInt(document.getElementById('editBinFill').value),
      status: document.getElementById('editBinStatus').value,
      latitude: lat.value === '' ? null : Number(lat.value),
      longitude: lng.value === '' ? null : Number(lng.value),
    });
    bootstrap.Modal.getInstance(document.getElementById('editBinModal')).hide();
    Utils.toast('Bin updated successfully.', 'success');
    loadBins();
  } catch (err) {
    Utils.toast(err.message, 'danger');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Save Changes';
  }
}

async function deleteBin(id, code) {
  if (!await Utils.confirm({ title: 'Delete waste bin', message: `Delete bin ${code}? This cannot be undone.`, confirmText: 'Delete bin', destructive: true })) return;
  try {
    await api(`/bins/${id}`, 'DELETE');
    Utils.toast(`${code} deleted.`, 'success');
    loadBins(binsZoneFilterLast, binsStatusFilterLast, binsSearchLast, binsPageLast);
  } catch (err) {
    Utils.toast(err.message, 'danger');
  }
}

async function deactivateBin(id, code) {
  if (!await Utils.confirm({ title: 'Deactivate waste bin', message: `Deactivate ${code}? Its collection history will be preserved.`, confirmText: 'Deactivate' })) return;
  try {
    await api(`/bins/${id}`, 'PUT', { status: 'inactive' });
    Utils.toast(`${code} deactivated.`, 'success');
    loadBins(binsZoneFilterLast, binsStatusFilterLast, binsSearchLast, binsPageLast);
  } catch (err) {
    Utils.toast(err.message, 'danger');
  }
}

async function addBin() {
  const modal = bootstrap.Modal.getInstance(document.getElementById('addBinModal'));
  const form = document.getElementById('addBinForm');
  const zoneId = form.querySelector('#newBinZone').value;
  const location = form.querySelector('#newBinLocation').value.trim();
  const wasteType = form.querySelector('#newBinType').value;
  const lat = form.querySelector('#newBinLat').value;
  const lng = form.querySelector('#newBinLng').value;

  if (!zoneId || !location || !wasteType) {
    Utils.toast('Zone, location, and waste type are required.', 'warning');
    return;
  }
  if (Boolean(lat) !== Boolean(lng) || (lat && (!Number.isFinite(Number(lat)) || Math.abs(Number(lat)) > 90))
    || (lng && (!Number.isFinite(Number(lng)) || Math.abs(Number(lng)) > 180))) {
    Utils.toast('Enter both valid GPS coordinates or leave both empty.', 'warning');
    return;
  }
  try {
    await api('/bins', 'POST', {
      zone_id: parseInt(zoneId), location_description: location,
      waste_type: wasteType,
      latitude: lat ? parseFloat(lat) : null,
      longitude: lng ? parseFloat(lng) : null,
      capacity_liters: 240,
      is_smart: document.getElementById('newBinSmart').checked,
    });
    if (modal) modal.hide();
    Utils.toast('Bin added successfully.', 'success');
    loadBins();
  } catch (err) {
    Utils.toast(err.message, 'danger');
  }
}

// ════════════════════════════════════════════════════════════
//  COLLECTORS
// ════════════════════════════════════════════════════════════
async function loadCollectors(page = 1) {
  const requested = Number(page) || 1;
  collectorsPageLast = requested;
  const grid = document.getElementById('collectorsGrid');
  if (!grid) return;
  grid.innerHTML = '<div class="col-12 text-center text-muted py-4"><i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…</div>';

  try {
    const status = document.getElementById('collectorStatusFilter')?.value || '';
    collectorsStatusFilterLast = status;
    const params = new URLSearchParams({ role: 'collector', per_page: '20', page: String(requested) });
    if (status) params.set('status', status);
    const res = await api(`/users?${params}`);
    const collectors = res.data || [];

    if (!collectors.length) {
      grid.innerHTML = '<div class="col-12 text-muted">No collectors found.</div>';
      return;
    }

    grid.innerHTML = collectors.map(c => `
      <div class="col-md-4">
        <div class="card collector-card border-0 shadow-sm">
          <div class="card-body">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="bg-success-subtle text-success rounded-circle d-flex align-items-center justify-content-center fw-bold"
                   style="width:50px;height:50px;font-size:1.1rem;">
                ${escapeHtml(c.first_name?.[0])}${escapeHtml(c.last_name?.[0])}
              </div>
              <div>
                <h6 class="mb-0 fw-bold">${escapeHtml(c.first_name)} ${escapeHtml(c.last_name)}</h6>
                <small class="text-muted">${escapeHtml(c.email)}</small>
              </div>
              ${statusBadge(c.status, 'account')}
            </div>
            <div class="small text-muted">
              <div class="mb-1"><i class="fa-solid fa-map-pin text-success me-2"></i>${escapeHtml(c.zone?.name || 'Unassigned')}</div>
              <div class="mb-1"><i class="fa-solid fa-phone text-success me-2"></i>${escapeHtml(c.phone || '—')}</div>
            </div>
            <div class="d-flex gap-2 mt-3">${c.status === 'active' ? `<button class="btn btn-outline-warning btn-sm flex-grow-1" data-collector-status="suspended" data-user-id="${Number(c.id)}">Suspend</button><button class="btn btn-outline-danger btn-sm flex-grow-1" data-collector-status="inactive" data-user-id="${Number(c.id)}">Deactivate</button>` : c.status === 'pending' ? '<span class="text-muted small">Awaiting approval</span>' : `<button class="btn btn-outline-success btn-sm flex-grow-1" data-collector-status="active" data-user-id="${Number(c.id)}">Reactivate</button>`}</div>
          </div>
        </div>
      </div>`).join('');
    Utils.pagination({
      after: grid,
      page: Number(res.current_page) || requested,
      lastPage: Number(res.last_page) || 1,
      onPage: next => loadCollectors(next),
    });
    grid.querySelectorAll('[data-collector-status]').forEach(button => button.addEventListener('click', () => {
      const selected = collectors.find(item => Number(item.id) === Number(button.dataset.userId));
      if (selected) setCollectorStatus(selected.id, `${selected.first_name} ${selected.last_name}`, button.dataset.collectorStatus);
    }));
  } catch (err) {
    grid.innerHTML = `<div class="col-12 text-danger">${escapeHtml(err.message)}</div>`;
  }
}

async function addCollector() {
  const form = document.getElementById('addCollectorForm');
  const data = {
    first_name: form.querySelector('#colFirstName').value.trim(),
    last_name: form.querySelector('#colLastName').value.trim(),
    email: form.querySelector('#colEmail').value.trim(),
    phone: form.querySelector('#colPhone').value.trim(),
    zone_id: form.querySelector('#colZone').value ? Number(form.querySelector('#colZone').value) : null,
    role: 'collector',
    password: form.querySelector('#colPassword').value,
  };
  if (!data.first_name || !data.last_name || !data.email || !data.password) {
    Utils.toast('All required fields must be filled.', 'warning'); return;
  }
  try {
    await api('/users', 'POST', data);
    bootstrap.Modal.getInstance(document.getElementById('addCollectorModal')).hide();
    Utils.toast('Collector account created.', 'success');
    loadCollectors(collectorsPageLast);
  } catch (err) {
    Utils.toast(err.message, 'danger');
  }
}

async function setCollectorStatus(id, name, status) {
  const label = status === 'active' ? 'reactivate' : status === 'inactive' ? 'deactivate' : 'suspend';
  if (!await Utils.confirm({ title: `${label[0].toUpperCase()}${label.slice(1)} collector`, message: `${label[0].toUpperCase()}${label.slice(1)} ${name}? Existing sessions will be signed out when the account is disabled.`, confirmText: label, destructive: status !== 'active' })) return;
  try {
    await api(`/users/${id}`, 'PUT', { status });
    Utils.toast(`${name} ${status === 'active' ? 'reactivated' : status === 'inactive' ? 'deactivated' : 'suspended'}.`, 'success');
    loadCollectors(collectorsPageLast);
  } catch (err) {
    Utils.toast(err.message, 'danger');
  }
}

// ════════════════════════════════════════════════════════════
//  REPORTS
// ════════════════════════════════════════════════════════════
async function loadReportBadges() {
  const targets = [
    ['pending', 'reportBadgePending', 'Pending'],
    ['in_progress', 'reportBadgeProgress', 'In Progress'],
    ['resolved', 'reportBadgeResolved', 'Resolved'],
  ];
  await Promise.all(targets.map(async ([status, id, label]) => {
    const el = document.getElementById(id);
    if (!el) return;
    try {
      const res = await api(`/reports?status=${status}&per_page=1`);
      el.textContent = `${res.total ?? (res.data || []).length} ${label}`;
    } catch (_) { /* leave placeholder */ }
  }));
}

async function loadReports(status = '', page = 1) {
  reportsStatusFilterLast = status; reportsPageLast = Number(page) || 1;
  loadReportBadges();
  const tbody = document.getElementById('reportsTableBody');
  if (!tbody) return;
  const currentPage = reportsPageLast;
  tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4"><i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…</td></tr>';

  try {
    const params = new URLSearchParams({ per_page: '20', page: String(currentPage) });
    if (status) params.set('status', status);
    const res = await api(`/reports?${params}`);
    const reports = res.data || [];

    if (!reports.length) {
      tbody.innerHTML = '<tr><td colspan="8" class="text-center text-muted py-4">No reports found.</td></tr>';
      return;
    }

    tbody.innerHTML = reports.map(r => `
      <tr>
        <td><code>RPT-${String(Number(r.id)).padStart(3, '0')}</code></td>
        <td>${r.citizen ? `${escapeHtml(r.citizen.first_name)} ${escapeHtml(r.citizen.last_name)}` : '—'}</td>
        <td>${escapeHtml(String(r.issue_type ?? '').replace(/_/g, ' '))}</td>
        <td>${escapeHtml(r.location_description)}</td>
        <td><span class="badge bg-secondary">${escapeHtml(r.zone?.name || '—')}</span></td>
        <td>${escapeHtml(r.created_at?.substring(0, 10))}</td>
        <td>${statusBadge(r.status, 'report')}</td>
        <td>
          <div class="btn-group btn-group-sm">
            <button class="btn btn-outline-secondary" data-assignment-history="${Number(r.id)}" title="Assignment history" aria-label="Assignment history"><i class="fa-solid fa-clock-rotate-left"></i></button>
            ${r.has_photo ? `<button class="btn btn-outline-secondary" data-report-photo="${Number(r.id)}" title="${I18n.t('report.photo.view')}"><i class="fa-solid fa-image me-1" aria-hidden="true"></i>${I18n.t('report.photo.view')}</button>` : ''}
            <button class="btn btn-outline-success" data-report-action="resolve" data-report-id="${Number(r.id)}" title="Resolve">
              <i class="fa-solid fa-check"></i>
            </button>
            <button class="btn btn-outline-primary" data-report-action="assign" data-report-id="${Number(r.id)}" title="Assign">
              <i class="fa-solid fa-user-plus"></i>
            </button>
            ${['resolved', 'rejected'].includes(r.status) ? '' : `<button class="btn btn-outline-danger" data-report-action="reject" data-report-id="${Number(r.id)}" title="Reject"><i class="fa-solid fa-xmark"></i></button>`}
          </div>
        </td>
      </tr>`).join('');
    Utils.pagination({
      after: tbody.closest('table'),
      page: Number(res.current_page) || currentPage,
      lastPage: Number(res.last_page) || 1,
      onPage: next => loadReports(status, next),
    });
    tbody.querySelectorAll('[data-report-action]').forEach(button => button.addEventListener('click', () => {
      const id = Number(button.dataset.reportId);
      if (button.dataset.reportAction === 'resolve') resolveReport(id);
      if (button.dataset.reportAction === 'assign') assignReport(id);
      if (button.dataset.reportAction === 'reject') rejectReport(id);
    }));
    tbody.querySelectorAll('[data-report-photo]').forEach(button => button.addEventListener('click', () => viewAdminReportPhoto(Number(button.dataset.reportPhoto))));
    tbody.querySelectorAll('[data-assignment-history]').forEach(button => button.addEventListener('click', () => showAssignmentHistory(Number(button.dataset.assignmentHistory))));
  } catch (err) {
    tbody.innerHTML = `<tr><td colspan="8" class="text-center text-danger py-4">${escapeHtml(err.message)}</td></tr>`;
  }
}

async function showAssignmentHistory(reportId) {
  try {
    const response = await api(`/reports/${reportId}/assignments`);
    const entries = (response.data || []).map(entry =>
      `${new Date(entry.created_at).toLocaleString()} · ${entry.previous_collector_name || 'Unassigned'} → ${entry.collector_name} · ${entry.administrator ? `${entry.administrator.first_name} ${entry.administrator.last_name}` : 'Unknown administrator'}`);
    await Utils.dialog({
      title: `Assignment history · RPT-${String(reportId).padStart(3, '0')}`,
      fields: [{ name: 'history', label: 'Assignments', type: 'textarea', readOnly: true, value: entries.join('\n') || 'No recorded assignments.' }],
      confirmText: 'Close', cancelText: '',
    });
  } catch (error) { Utils.toast(error.message, 'danger'); }
}

async function viewAdminReportPhoto(reportId) {
  const modalRoot = document.createElement('div');
  modalRoot.className = 'modal fade'; modalRoot.tabIndex = -1;
  const dialog = document.createElement('div'); dialog.className = 'modal-dialog modal-dialog-centered modal-lg';
  const content = document.createElement('div'); content.className = 'modal-content';
  const header = document.createElement('div'); header.className = 'modal-header';
  const title = document.createElement('h5'); title.className = 'modal-title'; title.textContent = `${I18n.t('report.photo.title')} · RPT-${String(reportId).padStart(3, '0')}`;
  const close = document.createElement('button'); close.className = 'btn-close'; close.type = 'button'; close.setAttribute('data-bs-dismiss', 'modal'); close.setAttribute('aria-label', I18n.t('common.close'));
  const body = document.createElement('div'); body.className = 'modal-body text-center';
  const image = document.createElement('img'); image.className = 'img-fluid rounded'; image.alt = I18n.t('report.photo.alt', { ref: `RPT-${String(reportId).padStart(3, '0')}` });
  const loading = document.createElement('p'); loading.className = 'text-muted mb-0'; loading.textContent = I18n.t('report.photo.loading');
  body.append(loading, image); header.append(title, close); content.append(header, body); dialog.append(content); modalRoot.append(dialog); document.body.append(modalRoot);
  const modal = new bootstrap.Modal(modalRoot); let objectUrl = null;
  image.classList.add('d-none');
  modalRoot.addEventListener('hidden.bs.modal', () => { if (objectUrl) Utils.releaseReportPhoto(image); modal.dispose(); modalRoot.remove(); }, { once: true });
  modal.show();
  try {
    const loaded = await Utils.loadReportPhoto(reportId, image);
    if (!modalRoot.isConnected) {
      Utils.releaseReportPhoto(image);
      return;
    }
    if (!loaded) { loading.textContent = I18n.t('report.photo.unavailable'); return; }
    objectUrl = image.dataset.photoObjectUrl;
    image.classList.remove('d-none'); loading.remove();
  } catch { loading.textContent = I18n.t('report.photo.unavailable'); }
}

async function resolveReport(id) {
  const input = await Utils.dialog({
    title: 'Resolve report',
    fields: [{ name: 'notes', label: 'Resolution notes', type: 'textarea', required: true, maxLength: 2000 }],
    confirmText: 'Resolve',
  });
  if (!input) return;
  try {
    await api(`/reports/${id}/resolve`, 'PATCH', { resolution_notes: input.notes });
    Utils.toast('Report resolved.', 'success');
    loadReports(reportsStatusFilterLast, reportsPageLast);
  } catch (err) {
    Utils.toast(err.message, 'danger');
  }
}

async function rejectReport(id) {
  const input = await Utils.dialog({
    title: 'Reject report',
    fields: [{ name: 'reason', label: 'Reason for rejecting this report', type: 'textarea', required: true, maxLength: 1000 }],
    confirmText: 'Reject',
  });
  if (!input) return;
  try {
    await api(`/reports/${id}/reject`, 'PATCH', { rejection_reason: input.reason });
    Utils.toast('Report rejected.', 'success');
    loadReports(reportsStatusFilterLast, reportsPageLast);
  } catch (err) {
    Utils.toast(err.message, 'danger');
  }
}

async function assignReport(reportId) {
  try {
    const res = await api('/users?role=collector&per_page=50');
    const collectors = (res.data || []).filter(c => c.status === 'active');
    if (!collectors.length) { Utils.toast('No active collectors available.', 'warning'); return; }

    const input = await Utils.dialog({
      title: 'Assign report',
      fields: [{
        name: 'collector', label: 'Collector', type: 'select', required: true,
        options: collectors.map(c => ({ value: c.id, label: `${c.first_name} ${c.last_name}` })),
      }],
      confirmText: 'Assign',
    });
    if (!input) return;
    const collectorId = Number(input.collector);
    if (!collectorId) { Utils.toast('Invalid selection.', 'warning'); return; }

    await api(`/reports/${reportId}/assign`, 'PATCH', { collector_id: collectorId });
    Utils.toast('Report assigned successfully.', 'success');
    loadReports(reportsStatusFilterLast, reportsPageLast);
  } catch (err) {
    Utils.toast(err.message, 'danger');
  }
}

// ════════════════════════════════════════════════════════════
//  ROUTES
// ════════════════════════════════════════════════════════════
async function loadRoutes() {
  const grid = document.getElementById('routesGrid');
  if (!grid) return;
  grid.innerHTML = '<div class="col-12 text-center text-muted py-4"><i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…</div>';

  try {
    const res = await api('/routes');
    const routes = res.data || [];

    if (!routes.length) {
      grid.innerHTML = '<div class="col-12 text-muted">No routes found.</div>'; return;
    }

    grid.innerHTML = routes.map(r => `
      <div class="col-md-6">
        <div class="card border-0 shadow-sm">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-3">
              <h6 class="fw-bold mb-0">${escapeHtml(r.name)}</h6>
              ${statusBadge(r.status, 'report')}
            </div>
            <div class="row g-2 small text-muted mb-3">
              <div class="col-6"><i class="fa-solid fa-user me-2 text-success"></i>
                ${r.collector ? `${escapeHtml(r.collector.first_name)} ${escapeHtml(r.collector.last_name)}` : 'Unassigned'}
              </div>
              <div class="col-6"><i class="fa-solid fa-trash-can me-2 text-success"></i>${r.bins?.length || 0} bins</div>
              <div class="col-6"><i class="fa-solid fa-road me-2 text-success"></i>${escapeHtml(r.total_distance_km || '—')} km</div>
              <div class="col-6"><i class="fa-solid fa-clock me-2 text-success"></i>${escapeHtml(r.start_time || '—')}</div>
            </div>
            <div class="border rounded p-2 mb-3 small">
              <strong>Today's route summary</strong>
              <div>Total bins: ${Number(r.summary?.total_bins ?? r.bins?.length ?? 0)}</div>
              <div>Completed collections: ${Number(r.summary?.completed_collections || 0)}</div>
              <div>Remaining collections: ${Number(r.summary?.remaining_collections || 0)}</div>
              <div>Pending tasks: ${Number(r.pending_tasks_count || 0)}</div>
            </div>
            <div class="d-flex gap-2">
              <button class="btn btn-outline-primary btn-sm" data-edit-route="${Number(r.id)}">Edit route & bins</button>
              <button class="btn btn-outline-danger btn-sm" data-delete-route="${Number(r.id)}">Delete</button>
            </div>
          </div>
        </div>
      </div>`).join('');
    grid.querySelectorAll('[data-delete-route]').forEach(button => button.addEventListener('click', () => {
      const route = routes.find(item => Number(item.id) === Number(button.dataset.deleteRoute));
      if (route) deleteRoute(route.id, route.name);
    }));
    grid.querySelectorAll('[data-edit-route]').forEach(button => button.addEventListener('click', () => {
      const route = routes.find(item => Number(item.id) === Number(button.dataset.editRoute));
      if (route) openRouteModal(route);
    }));
  } catch (err) {
    grid.innerHTML = `<div class="col-12 text-danger">${escapeHtml(err.message)}</div>`;
  }
}

let editingRoute = null;

async function openRouteModal(route = null) {
  try {
    const [binsResponse, collectorsResponse] = await Promise.all([
      api('/bins?per_page=100'), api('/users?role=collector&status=active&per_page=100')
    ]);
    const bins = binsResponse.data || [];
    const collectors = collectorsResponse.data || [];
    for (let page = 2; page <= Number(binsResponse.last_page || 1); page++) {
      const response = await api(`/bins?per_page=100&page=${page}`);
      bins.push(...(response.data || []));
    }
    for (let page = 2; page <= Number(collectorsResponse.last_page || 1); page++) {
      const response = await api(`/users?role=collector&status=active&per_page=100&page=${page}`);
      collectors.push(...(response.data || []));
    }
    editingRoute = route;
    document.getElementById('routeId').value = route?.id || '';
    document.getElementById('routeName').value = route?.name || '';
    document.getElementById('routeStatus').value = route?.status || 'active';
    document.getElementById('routeModalTitle').textContent = route ? 'Edit Collection Route' : 'Create Collection Route';
    document.getElementById('routeCollector').innerHTML = '<option value="">Unassigned</option>' + collectors.map(collector =>
      `<option value="${Number(collector.id)}">${escapeHtml(collector.first_name)} ${escapeHtml(collector.last_name)}</option>`
    ).join('');
    document.getElementById('routeBins').innerHTML = bins.map(bin =>
      `<option value="${Number(bin.id)}">${escapeHtml(bin.bin_code)} — ${escapeHtml(bin.location_description)}</option>`
    ).join('');
    if (route) {
      document.getElementById('routeCollector').value = route.assigned_collector_id || '';
      const selectedBinIds = new Set((route.bins || []).map(bin => Number(bin.id)));
      Array.from(document.getElementById('routeBins').options).forEach(option => {
        option.selected = selectedBinIds.has(Number(option.value));
      });
    }
    bootstrap.Modal.getOrCreateInstance(document.getElementById('routeModal')).show();
  } catch (err) {
    Utils.toast(err.message, 'danger');
  }
}

document.getElementById('routeForm')?.addEventListener('submit', async event => {
  event.preventDefault();
  const routeId = document.getElementById('routeId').value;
  const payload = {
    name: document.getElementById('routeName').value.trim(),
    assigned_collector_id: document.getElementById('routeCollector').value || null,
    status: document.getElementById('routeStatus').value,
    bin_ids: Array.from(document.getElementById('routeBins').selectedOptions).map(option => Number(option.value)),
  };
  if (payload.status === 'active' && !payload.bin_ids.length) {
    Utils.toast('An active route must contain at least one bin.', 'warning');
    return;
  }
  if (editingRoute) {
    const removed = (editingRoute.bins || []).filter(bin => !payload.bin_ids.includes(Number(bin.id)));
    if (removed.length && !await Utils.confirm({
      title: 'Remove route bins',
      message: `Remove ${removed.length} bin(s) from this route? Existing collection history will remain.`,
      confirmText: 'Remove bins'
    })) return;
  }
  try {
    try {
      await api(routeId ? `/routes/${routeId}` : '/routes', routeId ? 'PUT' : 'POST', payload);
    } catch (error) {
      if (!routeId || error.code !== 'route_has_pending_tasks') throw error;
      if (!await Utils.confirm({
        title: 'Change assigned collector',
        message: `This route has ${Number(error.details?.pending_tasks_count || 0)} pending collection task(s). Reassign unfinished tasks in Collection Tasks after changing the route collector. Continue?`,
        confirmText: 'Change collector'
      })) return;
      await api(`/routes/${routeId}`, 'PUT', { ...payload, confirm_collector_change: true });
    }
    bootstrap.Modal.getOrCreateInstance(document.getElementById('routeModal')).hide();
    Utils.toast(routeId ? 'Route updated.' : 'Route created.', 'success');
    loadRoutes();
  } catch (err) {
    Utils.toast(err.message, 'danger');
  }
});

async function deleteRoute(id, name) {
  if (!await Utils.confirm({ title: 'Delete route', message: `Delete route "${name}"?`, confirmText: 'Delete route', destructive: true })) return;
  try {
    await api(`/routes/${id}`, 'DELETE');
    Utils.toast('Route deleted.', 'success');
    loadRoutes();
  } catch (err) {
    Utils.toast(err.message, 'danger');
  }
}

async function loadTasks() {
  const container = document.getElementById('tasksContainer');
  if (!container) return;
  try {
    const filters = new URLSearchParams();
    for (const [field, id] of Object.entries({ collector_id: 'filterTaskCollector', route_id: 'filterTaskRoute', scheduled_date: 'filterTaskDate', status: 'filterTaskStatus' })) {
      const value = document.getElementById(id).value;
      if (value) filters.set(field, value);
    }
    const [taskResponse, routeResponse, binResponse, userResponse] = await Promise.all([
      api(`/tasks?${filters.toString()}`), api('/routes'), api('/bins?per_page=100'), api('/users?role=collector&per_page=100')
    ]);
    const routes = routeResponse.data || [];
    const bins = binResponse.data || [];
    const collectors = userResponse.data || [];
    for (let page = 2; page <= Number(binResponse.last_page || 1); page++) {
      const response = await api(`/bins?per_page=100&page=${page}`);
      bins.push(...(response.data || []));
    }
    for (let page = 2; page <= Number(userResponse.last_page || 1); page++) {
      const response = await api(`/users?role=collector&per_page=100&page=${page}`);
      collectors.push(...(response.data || []));
    }
    const taskRoute = document.getElementById('taskRoute');
    const taskBin = document.getElementById('taskBin');
    const taskCollector = document.getElementById('taskCollector');
    const selectedRoute = taskRoute.value;
    const selectedBin = taskBin.value;
    taskRoute.innerHTML = routes.filter(route => route.status === 'active').map(route =>
      `<option value="${Number(route.id)}">${escapeHtml(route.name)}</option>`).join('');
    if (Array.from(taskRoute.options).some(option => option.value === selectedRoute)) taskRoute.value = selectedRoute;
    const filterCollector = document.getElementById('filterTaskCollector');
    const filterRoute = document.getElementById('filterTaskRoute');
    const collectorValue = filterCollector.value;
    const routeValue = filterRoute.value;
    filterCollector.innerHTML = '<option value="">All collectors</option>' + collectors.map(collector =>
      `<option value="${Number(collector.id)}">${escapeHtml(collector.first_name)} ${escapeHtml(collector.last_name)}</option>`).join('');
    filterRoute.innerHTML = '<option value="">All routes</option>' + routes.map(route =>
      `<option value="${Number(route.id)}">${escapeHtml(route.name)}</option>`).join('');
    filterCollector.value = collectorValue;
    filterRoute.value = routeValue;
    const updateTaskOptions = () => {
      const route = routes.find(item => Number(item.id) === Number(taskRoute.value));
      const binIds = new Set((route?.bins || []).map(bin => Number(bin.id)));
      taskBin.innerHTML = bins.filter(bin => binIds.has(Number(bin.id)) && ['active', 'full'].includes(bin.status)).map(bin =>
        `<option value="${Number(bin.id)}">${escapeHtml(bin.bin_code)} — ${escapeHtml(bin.location_description)}</option>`).join('');
      if (Array.from(taskBin.options).some(option => option.value === selectedBin)) taskBin.value = selectedBin;
      const collector = collectors.find(item => Number(item.id) === Number(route?.assigned_collector_id) && item.status === 'active');
      taskCollector.innerHTML = collector
        ? `<option value="${Number(collector.id)}">${escapeHtml(collector.first_name)} ${escapeHtml(collector.last_name)}</option>`
        : '<option value="">Assign an active route collector first</option>';
    };
    taskRoute.onchange = updateTaskOptions;
    updateTaskOptions();

    const tasks = taskResponse.data || [];
    for (let page = 2; page <= Number(taskResponse.last_page || 1); page++) {
      const response = await api(`/tasks?${filters.toString()}&page=${page}`);
      tasks.push(...(response.data || []));
    }
    container.innerHTML = tasks.length ? `<div class="table-responsive"><table class="table table-custom mb-0"><thead><tr><th>Date</th><th>Time</th><th>Bin</th><th>Route</th><th>Collector</th><th>Status</th><th>Completed</th><th>Actions</th></tr></thead><tbody>${tasks.map(task => {
      const route = routes.find(item => Number(item.id) === Number(task.route_id));
      const unfinished = ['assigned', 'pending', 'in_progress'].includes(task.status);
      const mismatch = unfinished && Number(route?.assigned_collector_id || 0) !== Number(task.collector_id);
      return `
      <tr><td>${escapeHtml(task.scheduled_date)}</td><td>${escapeHtml(String(task.scheduled_time || '').slice(0, 5) || '—')}</td>
      <td>${escapeHtml(task.bin?.bin_code || '—')}</td><td>${escapeHtml(task.route?.name || '—')}</td>
      <td>${escapeHtml(task.collector ? `${task.collector.first_name} ${task.collector.last_name}` : '—')}${mismatch ? '<div class="text-warning small">Differs from route collector</div>' : ''}</td>
      <td>${statusBadge(task.status, 'task')}</td><td>${task.completed_at ? escapeHtml(new Date(task.completed_at).toLocaleString()) : '—'}</td>
      <td>${unfinished && route?.assigned_collector_id && mismatch ? `<button class="btn btn-sm btn-outline-primary me-1" data-reassign-task="${Number(task.id)}" data-collector-id="${Number(route.assigned_collector_id)}">Reassign to route collector</button>` : ''}<button class="btn btn-sm btn-outline-danger" data-delete-task="${Number(task.id)}">Delete</button></td></tr>`;
    }).join('')}</tbody></table></div>`
      : '<p class="text-muted mb-0">No collection tasks have been assigned.</p>';
    container.querySelectorAll('[data-reassign-task]').forEach(button => button.addEventListener('click', async () => {
      if (!await Utils.confirm({ title: 'Reassign task', message: 'Move this task to the route’s current collector? Any recorded start time will be cleared.', confirmText: 'Reassign task' })) return;
      try {
        await api(`/tasks/${Number(button.dataset.reassignTask)}/reassign`, 'PATCH', { collector_id: Number(button.dataset.collectorId) });
        Utils.toast('Task reassigned.', 'success');
        loadTasks();
      } catch (error) { Utils.toast(error.message, 'danger'); }
    }));
    container.querySelectorAll('[data-delete-task]').forEach(button => button.addEventListener('click', async () => {
      try {
        await api(`/tasks/${Number(button.dataset.deleteTask)}`, 'DELETE');
        Utils.toast('Task deleted.', 'success');
        loadTasks();
      } catch (error) { Utils.toast(error.message, 'danger'); }
    }));
  } catch (error) {
    container.innerHTML = `<div class="text-danger">${escapeHtml(error.message)}</div>`;
  }
}

for (const id of ['filterTaskCollector', 'filterTaskRoute', 'filterTaskDate', 'filterTaskStatus']) {
  document.getElementById(id)?.addEventListener('change', loadTasks);
}

document.getElementById('collectionTaskForm')?.addEventListener('submit', async event => {
  event.preventDefault();
  try {
    await api('/tasks', 'POST', {
      route_id: Number(document.getElementById('taskRoute').value),
      bin_id: Number(document.getElementById('taskBin').value),
      collector_id: Number(document.getElementById('taskCollector').value),
      scheduled_date: document.getElementById('taskDate').value,
      scheduled_time: document.getElementById('taskTime').value || null,
      allow_historical: document.getElementById('taskAllowHistorical').checked,
    });
    Utils.toast('Collection task assigned.', 'success');
    document.getElementById('taskAllowHistorical').checked = false;
    loadTasks();
  } catch (error) { Utils.toast(error.message, 'danger'); }
});

async function loadVehicles() {
  const container = document.getElementById('vehiclesContainer');
  if (!container) return;
  try {
    const [response, routeResponse, collectorResponse] = await Promise.all([
      api('/vehicles'), api('/routes'), api('/users?role=collector&per_page=100'),
    ]);
    const vehicles = response.data || [];
    const routes = routeResponse.data || [];
    const collectors = collectorResponse.data || [];
    for (let page = 2; page <= Number(response.last_page || 1); page++) {
      const next = await api(`/vehicles?page=${page}`);
      vehicles.push(...(next.data || []));
    }
    for (let page = 2; page <= Number(collectorResponse.last_page || 1); page++) {
      const next = await api(`/users?role=collector&per_page=100&page=${page}`);
      collectors.push(...(next.data || []));
    }
    container.innerHTML = vehicles.length ? `<div class="table-responsive"><table class="table table-custom mb-0"><thead><tr><th>Code</th><th>Plate</th><th>Type</th><th>Capacity</th><th>Route</th><th>Collector</th><th>Status</th><th></th></tr></thead><tbody>${vehicles.map(vehicle => `
      <tr><td><code>${escapeHtml(vehicle.vehicle_code)}</code></td><td>${escapeHtml(vehicle.plate_number)}</td><td>${escapeHtml(vehicle.vehicle_type)}</td>
      <td>${Number(vehicle.capacity_liters)} L</td><td><select class="form-select form-select-sm" data-vehicle-route="${Number(vehicle.id)}"><option value="">No route</option>${routes.map(route => `<option value="${Number(route.id)}" ${Number(vehicle.assigned_route_id) === Number(route.id) ? 'selected' : ''}>${escapeHtml(route.name)}</option>`).join('')}</select></td>
      <td><select class="form-select form-select-sm" data-vehicle-collector="${Number(vehicle.id)}"><option value="">No collector</option>${collectors.map(collector => `<option value="${Number(collector.id)}" ${Number(vehicle.assigned_collector_id) === Number(collector.id) ? 'selected' : ''}>${escapeHtml(collector.first_name)} ${escapeHtml(collector.last_name)}</option>`).join('')}</select></td>
      <td><select class="form-select form-select-sm" data-vehicle-status="${Number(vehicle.id)}">${['active', 'maintenance', 'retired', 'inactive'].map(status => `<option ${vehicle.status === status ? 'selected' : ''}>${status}</option>`).join('')}</select></td>
      <td><button class="btn btn-sm btn-outline-primary me-1" data-save-vehicle="${Number(vehicle.id)}">Save</button><button class="btn btn-sm btn-outline-danger" data-delete-vehicle="${Number(vehicle.id)}">Delete</button></td></tr>`).join('')}</tbody></table></div>`
      : '<p class="text-muted mb-0">No fleet vehicles registered.</p>';
    container.querySelectorAll('[data-save-vehicle]').forEach(button => {
      const actions = button.parentElement;
      for (const [label, action] of [['History', showVehicleHistory], ['Record service', recordVehicleMaintenance]]) {
        const control = document.createElement('button');
        control.className = 'btn btn-sm btn-outline-secondary me-1';
        control.textContent = label;
        control.addEventListener('click', () => action(Number(button.dataset.saveVehicle)));
        actions.insertBefore(control, button);
      }
    });
    container.querySelectorAll('[data-save-vehicle]').forEach(button => button.addEventListener('click', async () => {
      const vehicleId = Number(button.dataset.saveVehicle);
      const status = container.querySelector(`[data-vehicle-status="${vehicleId}"]`).value;
      const routeId = container.querySelector(`[data-vehicle-route="${vehicleId}"]`).value;
      const collectorId = container.querySelector(`[data-vehicle-collector="${vehicleId}"]`).value;
      try {
        await api(`/vehicles/${vehicleId}`, 'PUT', {
          status, assigned_route_id: routeId ? Number(routeId) : null,
          assigned_collector_id: collectorId ? Number(collectorId) : null,
        });
        Utils.toast('Vehicle updated.', 'success'); loadVehicles();
      }
      catch (error) { Utils.toast(error.message, 'danger'); }
    }));
    container.querySelectorAll('[data-delete-vehicle]').forEach(button => button.addEventListener('click', async () => {
      if (!await Utils.confirm({ title: 'Delete vehicle', message: 'Historical records will retain the vehicle identifier.', confirmText: 'Delete vehicle', destructive: true })) return;
      try { await api(`/vehicles/${Number(button.dataset.deleteVehicle)}`, 'DELETE'); loadVehicles(); Utils.toast('Vehicle deleted.', 'success'); }
      catch (error) { Utils.toast(error.message, 'danger'); }
    }));
  } catch (error) {
    container.innerHTML = `<div class="text-danger">${escapeHtml(error.message)}</div>`;
  }
}

async function showVehicleHistory(id) {
  try {
    const history = await api(`/vehicles/${id}/history`);
    const maintenance = (history.maintenance || []).map(record =>
      `${String(record.serviced_on).slice(0, 10)} · ${record.service_type} · ${record.description} · Odometer ${record.odometer_km ?? '—'} km · Cost ${record.cost_etb ?? '—'} ETB · Next ${String(record.next_service_on || '—').slice(0, 10)}`);
    const assignments = (history.assignments || []).map(record =>
      `${new Date(record.created_at).toLocaleString()} · ${record.event_type === 'baseline' ? 'Initial snapshot' : 'Assignment'} · Route: ${record.route_name || 'Unassigned'} · Collector: ${record.collector_name || 'Unassigned'}`);
    await Utils.dialog({
      title: 'Vehicle history',
      fields: [
        { name: 'maintenance', label: 'Maintenance', type: 'textarea', readOnly: true, value: maintenance.join('\n') || 'No maintenance recorded.' },
        { name: 'assignments', label: 'Assignments', type: 'textarea', readOnly: true, value: assignments.join('\n') || 'No assignments recorded.' },
      ],
      confirmText: 'Close', cancelText: '',
    });
  } catch (error) { Utils.toast(error.message, 'danger'); }
}

async function recordVehicleMaintenance(id) {
  const input = await Utils.dialog({
    title: 'Record vehicle maintenance',
    fields: [
      { name: 'serviced_on', label: 'Service date', type: 'date', required: true },
      { name: 'service_type', label: 'Service type', required: true, maxLength: 100 },
      { name: 'description', label: 'Work performed', type: 'textarea', required: true, maxLength: 4000 },
      { name: 'odometer_km', label: 'Odometer (km)', type: 'number' },
      { name: 'cost_etb', label: 'Cost (ETB)', type: 'number' },
      { name: 'next_service_on', label: 'Next service date', type: 'date' },
    ],
    confirmText: 'Save service',
  });
  if (!input) return;
  try {
    await api(`/vehicles/${id}/maintenance`, 'POST', {
      ...input, odometer_km: input.odometer_km === '' ? null : Number(input.odometer_km),
      cost_etb: input.cost_etb === '' ? null : Number(input.cost_etb), next_service_on: input.next_service_on || null,
    });
    Utils.toast('Maintenance recorded.', 'success');
    loadVehicles();
  } catch (error) { Utils.toast(error.message, 'danger'); }
}

document.getElementById('vehicleForm')?.addEventListener('submit', async event => {
  event.preventDefault();
  try {
    await api('/vehicles', 'POST', {
      plate_number: document.getElementById('vehiclePlate').value.trim(),
      vehicle_type: document.getElementById('vehicleType').value,
      capacity_liters: Number(document.getElementById('vehicleCapacity').value),
    });
    event.currentTarget.reset();
    document.getElementById('vehicleCapacity').value = '0';
    Utils.toast('Vehicle added.', 'success');
    loadVehicles();
  } catch (error) { Utils.toast(error.message, 'danger'); }
});

async function loadDisposal() {
  const centersEl = document.getElementById('disposalCentersContainer');
  const transfersEl = document.getElementById('wasteTransfersContainer');
  const devicesEl = document.getElementById('deviceStatusContainer');
  if (!centersEl || !transfersEl || !devicesEl) return;
  try {
    const filters = new URLSearchParams();
    const from = document.getElementById('transferFrom').value;
    const to = document.getElementById('transferTo').value;
    if (from && to && from > to) {
      document.getElementById('weightComparison').textContent = 'The end date must be on or after the start date.';
      return;
    }
    if (from) filters.set('from', from);
    if (to) filters.set('to', to);
    const [centerResponse, transferResponse, zoneResponse, deviceResponse, comparison] = await Promise.all([
      api('/disposal-centers'), api(`/waste-transfers?${filters}`), api('/zones'), api('/devices'),
      api(`/waste-transfers/weight-comparison?${filters}`),
    ]);
    const centers = centerResponse.data || [];
    const transfers = [...(transferResponse.data || [])];
    for (let page = 2; page <= Number(transferResponse.last_page || 1); page++) {
      const pageFilters = new URLSearchParams(filters);
      pageFilters.set('page', String(page));
      const response = await api(`/waste-transfers?${pageFilters}`);
      transfers.push(...(response.data || []));
    }
    const totals = comparison.data || {};
    document.getElementById('weightComparison').innerHTML = `<strong>Collected and delivered weight comparison</strong>
      <div>${Number(totals.transfer_count || 0)} transfers · Collected ${Number(totals.collected_kg || 0).toFixed(2)} kg
      · Comparable delivered ${Number(totals.comparable_delivered_kg || 0).toFixed(2)} kg
      · Difference ${Number(totals.difference_kg || 0).toFixed(2)} kg</div>
      <div class="small text-muted">Total delivered ${Number(totals.delivered_kg || 0).toFixed(2)} kg. ${Number(totals.unknown_weight_count || 0)} transfers lack a recorded collection weight.</div>`;
    const zones = zoneResponse.data || [];
    const devices = deviceResponse.data || [];
    document.getElementById('centerZone').innerHTML = '<option value="">No zone</option>' + zones.map(zone =>
      `<option value="${Number(zone.id)}">${escapeHtml(zone.name)}</option>`).join('');
    centersEl.innerHTML = centers.length ? `<div class="table-responsive"><table class="table table-custom mb-0"><thead><tr><th>Center</th><th>Address</th><th>Zone</th><th>Capacity</th><th>Status</th><th>Actions</th></tr></thead><tbody>${centers.map(center => `
      <tr><td><strong>${escapeHtml(center.name)}</strong><div class="small text-muted">${escapeHtml(center.code)}</div></td><td>${escapeHtml(center.address)}</td>
      <td>${escapeHtml(center.zone?.name || '—')}</td><td>${center.capacity_tons == null ? 'No limit' : `<div>${Number(center.total_waste_received_kg || 0).toFixed(2)} kg received</div><div class="small text-muted">${Number(center.remaining_capacity_tons || 0).toFixed(2)} t remaining · ${Number(center.capacity_utilization_percent || 0).toFixed(1)}%</div>${center.capacity_status === 'approaching' || center.capacity_status === 'exceeded' ? `<span class="badge ${center.capacity_status === 'exceeded' ? 'bg-danger' : 'bg-warning text-dark'}">Capacity ${escapeHtml(center.capacity_status)}</span>` : ''}`}</td>
      <td><select class="form-select form-select-sm" data-center-status="${Number(center.id)}"><option value="active" ${center.status === 'active' ? 'selected' : ''}>Active</option><option value="inactive" ${center.status === 'inactive' ? 'selected' : ''}>Inactive</option></select></td>
      <td><button class="btn btn-sm btn-outline-primary me-1" data-save-center="${Number(center.id)}">Save status</button><button class="btn btn-sm btn-outline-danger" data-delete-center="${Number(center.id)}">Delete</button></td></tr>`).join('')}</tbody></table></div>` : '<p class="text-muted mb-0">No disposal centers are configured.</p>';
    centersEl.querySelectorAll('[data-save-center]').forEach(button => button.addEventListener('click', async () => {
      const id = Number(button.dataset.saveCenter);
      try { await api(`/disposal-centers/${id}`, 'PUT', { status: centersEl.querySelector(`[data-center-status="${id}"]`).value }); Utils.toast('Center status updated.', 'success'); loadDisposal(); }
      catch (error) { Utils.toast(error.message, 'danger'); }
    }));
    centersEl.querySelectorAll('[data-delete-center]').forEach(button => button.addEventListener('click', async () => {
      const id = Number(button.dataset.deleteCenter);
      if (!await Utils.confirm({ title: 'Delete disposal center', message: 'Centers with delivery history must be deactivated.', confirmText: 'Delete center', destructive: true })) return;
      try { await api(`/disposal-centers/${id}`, 'DELETE'); Utils.toast('Center deleted.', 'success'); loadDisposal(); }
      catch (error) { Utils.toast(error.message, 'danger'); }
    }));
    devicesEl.innerHTML = devices.length ? `<div class="table-responsive"><table class="table table-custom mb-0"><thead><tr><th>Device / Bin</th><th>Last communication</th><th>Health</th><th>Latest fill</th><th>Readings (24h / 7d)</th><th>History</th></tr></thead><tbody>${devices.map(device => `
      <tr><td><strong>${escapeHtml(device.device_code || 'Not registered')}</strong><br><code>${escapeHtml(device.bin_code)}</code></td>
      <td>${escapeHtml(device.last_seen_at || 'Never')}</td><td><span class="badge ${device.health_status === 'healthy' ? 'bg-success' : device.health_status === 'stale' ? 'bg-warning text-dark' : device.health_status === 'offline' ? 'bg-danger' : 'bg-secondary'}">${escapeHtml(String(device.health_status || 'unknown').replace('_', ' '))}</span></td>
      <td>${device.latest_reading ? `${Number(device.latest_reading.fill_level)}% · ${escapeHtml(device.latest_reading.received_at)}` : 'No readings'}</td><td>${Number(device.readings_last_24h || 0)} / ${Number(device.readings_last_7d || 0)}</td>
      <td>${device.device_id ? `<button class="btn btn-sm btn-outline-primary" data-device-readings="${Number(device.bin_id)}">View readings</button>` : '—'}</td></tr>`).join('')}</tbody></table></div><small class="text-muted">Healthy: heartbeat within 6 hours · Stale: 6–24 hours · Offline: over 24 hours.</small>` : '<p class="text-muted mb-0">No smart bins are registered.</p>';
    devicesEl.querySelectorAll('[data-device-readings]').forEach(button => button.addEventListener('click', async () => {
      const readingsEl = document.getElementById('deviceReadingsContainer');
      readingsEl.classList.remove('d-none');
      readingsEl.textContent = 'Loading sensor history…';
      try {
        const response = await api(`/bins/${Number(button.dataset.deviceReadings)}/device-readings`);
        const readings = response.data || [];
        readingsEl.innerHTML = `<h6 class="fw-bold">Sensor history · ${escapeHtml(button.closest('tr').querySelector('code').textContent)}</h6>${readings.length ? `<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Received</th><th>Reported</th><th>Fill level</th><th>Reading ID</th></tr></thead><tbody>${readings.map(reading => `<tr><td>${escapeHtml(reading.received_at)}</td><td>${escapeHtml(reading.reported_at || '—')}</td><td>${Number(reading.fill_level)}%</td><td><code>${escapeHtml(reading.reading_id)}</code></td></tr>`).join('')}</tbody></table></div>` : '<p class="text-muted mb-0">No readings recorded.</p>'}`;
      } catch (error) { readingsEl.textContent = error.message; }
    }));
    transfersEl.innerHTML = transfers.length ? `<div class="table-responsive"><table class="table table-custom mb-0"><thead><tr><th>Delivered</th><th>Bin</th><th>Center</th><th>Collector</th><th>Delivered / collected</th><th>Variance</th><th>Notes</th></tr></thead><tbody>${transfers.map(transfer => `
      <tr><td>${escapeHtml(transfer.delivered_at || '')}</td><td>${escapeHtml(transfer.collection?.bin?.bin_code || '—')}</td>
      <td>${escapeHtml(transfer.disposal_center?.name || '—')}</td><td>${escapeHtml(transfer.collector ? `${transfer.collector.first_name} ${transfer.collector.last_name}` : '—')}</td>
      <td>${Number(transfer.weight_kg).toFixed(2)} kg${transfer.collection_weight_kg != null ? ` / ${Number(transfer.collection_weight_kg).toFixed(2)} kg` : ''}</td>
      <td>${transfer.has_weight_discrepancy ? `<span class="badge bg-warning text-dark">${I18n.t('collector.delivery.discrepancy', { difference: Number(transfer.weight_difference_kg).toFixed(2) })}</span>` : '—'}</td>
      <td>${escapeHtml(transfer.notes || '—')}</td></tr>`).join('')}</tbody></table></div>` : '<p class="text-muted mb-0">No waste deliveries have been recorded.</p>';
    const receiptHeader = transfersEl.querySelector('thead tr');
    if (receiptHeader) {
      const heading = document.createElement('th');
      heading.textContent = 'Receipt';
      receiptHeader.append(heading);
    }
    transfersEl.querySelectorAll('tbody tr').forEach((row, index) => {
      const button = document.createElement('button');
      button.className = 'btn btn-sm btn-outline-secondary';
      button.textContent = 'Print receipt';
      button.addEventListener('click', () => Utils.printTransferReceipt(transfers[index]));
      row.insertCell().append(button);
    });
  } catch (error) {
    centersEl.innerHTML = `<div class="text-danger">${escapeHtml(error.message)}</div>`;
    transfersEl.textContent = 'Unable to load delivery records.';
  }
}

for (const id of ['transferFrom', 'transferTo']) {
  document.getElementById(id)?.addEventListener('change', loadDisposal);
}
document.getElementById('transferFilterReset')?.addEventListener('click', () => {
  document.getElementById('transferFrom').value = '';
  document.getElementById('transferTo').value = '';
  loadDisposal();
});

document.getElementById('disposalCenterForm')?.addEventListener('submit', async event => {
  event.preventDefault();
  try {
    const capacity = document.getElementById('centerCapacity').value;
    await api('/disposal-centers', 'POST', {
      name: document.getElementById('centerName').value.trim(),
      code: document.getElementById('centerCode').value.trim(),
      address: document.getElementById('centerAddress').value.trim(),
      zone_id: document.getElementById('centerZone').value ? Number(document.getElementById('centerZone').value) : null,
      capacity_tons: capacity ? Number(capacity) : null,
    });
    event.currentTarget.reset();
    Utils.toast('Disposal center added.', 'success');
    loadDisposal();
  } catch (error) { Utils.toast(error.message, 'danger'); }
});

// ════════════════════════════════════════════════════════════
//  ZONES
// ════════════════════════════════════════════════════════════
async function loadZones() {
  const grid = document.getElementById('zonesGrid');
  if (!grid) return;
  grid.innerHTML = '<div class="col-12 text-center text-muted py-4"><i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…</div>';

  try {
    const res = await api('/zones');
    const zones = res.data || [];

    grid.innerHTML = zones.map(z => `
      <div class="col-md-3">
        <div class="card border-0 shadow-sm text-center p-3">
          <div class="text-success mb-2"><i class="fa-solid fa-map fa-2x"></i></div>
          <h6 class="fw-bold">${escapeHtml(z.name)}</h6>
          <small class="text-muted">${escapeHtml(z.kebele || '—')} · ${escapeHtml(z.code)}</small>
          <span class="badge ${z.status === 'active' ? 'bg-success' : 'bg-secondary'} mt-2">${escapeHtml(z.status)}</span>
          <button class="btn btn-sm btn-outline-primary mt-2" data-edit-zone="${Number(z.id)}">Edit</button>
        </div>
      </div>`).join('') || '<div class="col-12 text-muted">No zones found.</div>';
    grid.querySelectorAll('[data-edit-zone]').forEach(button => button.addEventListener('click', async () => {
      const zone = zones.find(item => Number(item.id) === Number(button.dataset.editZone));
      const input = await Utils.dialog({
        title: `Edit zone ${zone.code}`,
        fields: [
          { name: 'name', label: 'Zone name', value: zone.name, required: true, maxLength: 100 },
          { name: 'kebele', label: 'Kebele', value: zone.kebele || '', maxLength: 100 },
          {
            name: 'status', label: 'Status', type: 'select', value: zone.status,
            options: [{ value: 'active', label: 'Active' }, { value: 'inactive', label: 'Inactive' }],
          },
        ],
        confirmText: 'Save',
      });
      if (!input) return;
      try {
        await api(`/zones/${Number(zone.id)}`, 'PUT', { name: input.name, kebele: input.kebele || null, status: input.status });
        Utils.toast('Zone updated.', 'success');
        loadZones();
      } catch (error) { Utils.toast(error.message, 'danger'); }
    }));
  } catch (err) {
    grid.innerHTML = `<div class="col-12 text-danger">${escapeHtml(err.message)}</div>`;
  }
}

// ════════════════════════════════════════════════════════════
//  CITIZENS
// ════════════════════════════════════════════════════════════
async function loadCitizens(page = 1) {
  const requested = Number(page) || 1;
  citizensPageLast = requested;
  const tbody = document.getElementById('citizensTableBody');
  if (!tbody) return;
  tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted py-4"><i class="fa-solid fa-spinner fa-spin me-2"></i>Loading…</td></tr>';

  try {
    const status = document.getElementById('citizenStatusFilter')?.value || '';
    citizensStatusFilterLast = status;
    const params = new URLSearchParams({ role: 'citizen', per_page: '20', page: String(requested) });
    if (status) params.set('status', status);
    const res = await api(`/users?${params}`);
    const citizens = res.data || [];
    tbody.innerHTML = citizens.map(c => {
      const action = `<div class="d-flex gap-1"><button class="btn btn-sm btn-outline-primary" data-edit-citizen="${Number(c.id)}">Edit citizen</button>${c.status === 'pending'
        ? '<button class="btn btn-sm btn-success" data-approve-citizen="' + Number(c.id) + '" aria-label="Approve citizen account">Approve</button>'
        : ''}</div>`;
      return '<tr>' +
        '<td class="fw-semibold">' + escapeHtml(c.first_name) + ' ' + escapeHtml(c.last_name) + '</td>' +
        '<td>' + escapeHtml(c.email) + '</td>' +
        '<td>' + escapeHtml(c.phone || '—') + '</td>' +
        '<td><span class="badge bg-secondary">' + escapeHtml(c.zone?.name || '—') + '</span></td>' +
        '<td>' + escapeHtml(c.created_at?.substring(0, 10) || '—') + '</td>' +
        '<td>' + statusBadge(c.status, 'account') + '</td>' +
        '<td>' + action + '</td>' +
        '</tr>';
    }).join('') || '<tr><td colspan="7" class="text-center text-muted">No citizens found.</td></tr>';
    Utils.pagination({
      after: tbody.closest('table'),
      page: Number(res.current_page) || requested,
      lastPage: Number(res.last_page) || 1,
      onPage: next => loadCitizens(next),
    });
    tbody.querySelectorAll('[data-approve-citizen]').forEach(button => button.addEventListener('click', () => approveCitizen(Number(button.dataset.approveCitizen))));
    tbody.querySelectorAll('[data-edit-citizen]').forEach(button => button.addEventListener('click', () => editCitizenZone(Number(button.dataset.editCitizen))));
  } catch (err) {
    tbody.innerHTML = '<tr><td colspan="7" class="text-center text-danger">' + escapeHtml(err.message || 'Unable to load citizens.') + '</td></tr>';
  }
}

async function editCitizenZone(userId) {
  try {
    const [userResponse, zoneResponse] = await Promise.all([api(`/users/${userId}`), api('/zones')]);
    const user = userResponse.data;
    const zones = zoneResponse.data || [];
    const fields = [{
      name: 'zone_id', label: 'Zone', type: 'select', value: user.zone_id == null ? '' : String(user.zone_id),
      options: [{ value: '', label: 'Unassigned' }, ...zones.map(zone => ({ value: String(zone.id), label: zone.name }))],
    }];
    fields.push({
      name: 'status', label: 'Account status', type: 'select', value: user.status,
      options: (user.status === 'pending' ? ['pending', 'inactive', 'suspended'] : ['active', 'inactive', 'suspended'])
        .map(status => ({ value: status, label: status[0].toUpperCase() + status.slice(1) })),
    });
    const choice = await Utils.dialog({
      title: `Edit citizen: ${user.first_name} ${user.last_name}`,
      message: 'Assign the citizen zone and account status. Pending accounts must be approved with the Approve action.',
      fields,
      confirmText: 'Save changes',
    });
    if (!choice) return;
    if (choice.status !== user.status && choice.status !== 'active'
      && !await Utils.confirm({ title: 'Disable citizen account', message: `Set this citizen account to ${choice.status}? Existing sessions will be signed out.`, confirmText: 'Update status', destructive: true })) return;
    await api(`/users/${userId}`, 'PUT', { zone_id: choice.zone_id ? Number(choice.zone_id) : null, status: choice.status });
    Utils.toast('Citizen account updated.', 'success');
    await loadCitizens(citizensPageLast);
  } catch (error) {
    Utils.toast(error.message || 'Unable to update the citizen zone.', 'danger');
  }
}

async function approveCitizen(id) {
  if (!await Utils.confirm({ title: 'Approve citizen', message: 'This citizen will be able to sign in and use the service.', confirmText: 'Approve account' })) return;

  try {
    const result = await api('/users/' + Number(id) + '/approve', 'PATCH');
    await loadCitizens(citizensPageLast);
    const emailStatusKey = result.email_notification === 'queued'
      ? 'admin.citizen.email_queued'
      : result.email_notification === 'not_configured'
        ? 'admin.citizen.email_not_configured'
        : result.email_notification === 'sent'
          ? 'admin.citizen.email_sent'
          : result.email_notification === 'failed'
            ? 'admin.citizen.email_failed'
            : 'admin.citizen.email_unknown';
    window.alert(`${I18n.t('admin.citizen.approved')} ${I18n.t(emailStatusKey)}`);
  } catch (err) {
    window.alert(err.message || 'Unable to approve this citizen account.');
  }
}

// ════════════════════════════════════════════════════════════
//  ANALYTICS
// ════════════════════════════════════════════════════════════
let analyticsData = null;
document.getElementById('analyticsApply')?.addEventListener('click', loadAnalytics);
document.getElementById('analyticsExcel')?.addEventListener('click', exportAnalyticsXlsx);
document.getElementById('analyticsPdf')?.addEventListener('click', printAnalyticsPdf);
document.getElementById('analyticsPeriod')?.addEventListener('change', event => {
  const period = event.target.value;
  if (!period) return;
  const today = new Date();
  const year = today.getFullYear() - (period === 'previous-year' ? 1 : 0);
  const isYear = period === 'year' || period === 'previous-year';
  const month = today.getMonth() - (period === 'previous-month' ? 1 : 0);
  const start = isYear ? new Date(year, 0, 1) : new Date(today.getFullYear(), month, 1);
  const end = isYear ? new Date(year, 11, 31) : new Date(today.getFullYear(), month + 1, 0);
  document.getElementById('analyticsFrom').value = localDateInput(start);
  document.getElementById('analyticsTo').value = localDateInput(end);
  loadAnalytics();
});
['analyticsFrom', 'analyticsTo'].forEach(id => document.getElementById(id)?.addEventListener('change', () => {
  document.getElementById('analyticsPeriod').value = '';
}));
document.getElementById('activityApply')?.addEventListener('click', () => { activityLogPage = 1; loadActivityLog(); });

async function loadAnalytics() {
  analyticsData = null;
  const excelButton = document.getElementById('analyticsExcel');
  const pdfButton = document.getElementById('analyticsPdf');
  if (excelButton) excelButton.disabled = true;
  if (pdfButton) pdfButton.disabled = true;
  try {
    const from = document.getElementById('analyticsFrom');
    const to = document.getElementById('analyticsTo');
    if (from && !from.value) from.value = localDateInput(new Date(Date.now() - 29 * 86400000));
    if (to && !to.value) to.value = localDateInput(new Date());
    if (from?.value && to?.value && from.value > to.value) throw new Error('The start date must be before the end date.');
    await populateAnalyticsFilters();
    const query = new URLSearchParams({
      from: from?.value || '', to: to?.value || '',
      zone_id: document.getElementById('analyticsZone')?.value || '',
      collector_id: document.getElementById('analyticsCollector')?.value || '',
    });
    const res = await api('/analytics/admin?' + query.toString());
    analyticsData = res;
    renderAnalytics(res);
    if (excelButton) excelButton.disabled = false;
    if (pdfButton) pdfButton.disabled = false;
  } catch (err) {
    showError('section-analytics', err.errors?.from?.[0] || err.errors?.to?.[0] || err.message);
  }
}

let analyticsFiltersLoaded = false;
async function populateAnalyticsFilters() {
  if (analyticsFiltersLoaded) return;
  const zones = await api('/zones');
  const collectors = [];
  let page = 1;
  let lastPage = 1;
  do {
    const result = await api('/users?role=collector&per_page=100&page=' + page);
    collectors.push(...(result.data || []));
    lastPage = Number(result.last_page || 1);
    page++;
  } while (page <= lastPage);
  const zoneSelect = document.getElementById('analyticsZone');
  const collectorSelect = document.getElementById('analyticsCollector');
  (zones.data || []).forEach(zone => zoneSelect.add(new Option(zone.name, String(zone.id))));
  collectors.forEach(user => collectorSelect.add(new Option(`${user.first_name} ${user.last_name}`, String(user.id))));
  analyticsFiltersLoaded = true;
}

function localDateInput(date) {
  const offset = date.getTimezoneOffset() * 60000;
  return new Date(date.getTime() - offset).toISOString().slice(0, 10);
}

function renderAnalytics(data) {
  const summary = data.summary || {};
  document.getElementById('analyticsEmpty')?.classList.toggle('d-none', Number(summary.collections || 0) > 0);
  const cards = [
    ['Waste collected', `${Number(summary.collected_weight_kg || 0).toLocaleString()} kg`],
    ['Collections', Number(summary.collections || 0).toLocaleString()],
    ['Planned tasks', Number(summary.planned_tasks || 0).toLocaleString()],
    ['Completed tasks / efficiency', `${Number(summary.completed_tasks || 0).toLocaleString()} (${Number(summary.completion_rate_percent || 0)}%)`],
    ['Missed tasks', Number(summary.missed_tasks || 0).toLocaleString()],
    ['Currently full bins', Number(summary.overflow_bins || 0).toLocaleString()],
    ['Overflow reports in period', Number(summary.overflow_reports || 0).toLocaleString()],
    ['Collections without vehicle attribution', Number(summary.unattributed_vehicle_collections || 0).toLocaleString()],
  ];
  document.getElementById('analyticsSummary').innerHTML = cards.map(([label, value]) => `<div class="col-6 col-md-4 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body py-3"><div class="text-muted small">${escapeHtml(label)}</div><div class="fs-5 fw-bold">${escapeHtml(String(value))}</div></div></div></div>`).join('');
  renderAnalyticsChart('analyticsDaily', data.daily || [], 'Daily waste', 'period', 'weight_kg', '#198754');
  renderAnalyticsChart('analyticsWeekly', data.weekly || [], 'Weekly waste', 'period', 'weight_kg', '#0d6efd');
  renderAnalyticsChart('analyticsMonthly', data.monthly || [], 'Monthly waste', 'period', 'weight_kg', '#6f42c1');
  renderAnalyticsTable('analyticsZones', data.zones, [['Zone', x => x.zone], ['Collections', x => x.collections], ['Waste (kg)', x => x.weight_kg]]);
  renderAnalyticsTable('analyticsCollectors', data.collectors, [['Collector', x => `${x.first_name || ''} ${x.last_name || ''}`], ['Completed tasks', x => x.completed_tasks], ['Waste (kg)', x => x.weight_kg]]);
  renderAnalyticsTable('analyticsVehicles', data.vehicles, [['Vehicle', x => `${x.vehicle_code} · ${x.plate_number}`], ['Status', x => x.status], ['Collection route', x => x.route_name || 'Unassigned'], ['Recorded collections', x => x.collections], ['Waste (kg)', x => x.weight_kg]]);
  renderAnalyticsTable('analyticsWasteTypes', data.waste_types, [['Type', x => x.waste_type], ['Collections', x => x.collections], ['Waste (kg)', x => x.weight_kg]]);
  renderAnalyticsTable('analyticsMissed', data.missed_tasks, [['Date', x => x.scheduled_date], ['Bin', x => x.bin_code || '—'], ['Collector', x => x.collector || '—'], ['Route', x => x.route || '—']]);
  renderAnalyticsTable('analyticsOverflow', data.overflow_bins_list, [['Bin', x => x.bin_code], ['Zone', x => x.zone || '—'], ['Current fill', x => `${x.fill_level_percent}%`], ['Overflow reports in period', x => x.overflow_reports_in_period]]);
}

function renderAnalyticsTable(id, rows = [], columns) {
  const target = document.getElementById(id);
  if (!target) return;
  if (!rows?.length) { target.innerHTML = '<p class="text-muted small mb-0">No records for this period.</p>'; return; }
  target.innerHTML = `<div class="table-responsive"><table class="table table-sm align-middle mb-0"><thead><tr>${columns.map(([name]) => `<th>${escapeHtml(name)}</th>`).join('')}</tr></thead><tbody>${rows.map(row => `<tr>${columns.map(([, get]) => `<td>${escapeHtml(String(get(row) ?? '—'))}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`;
}

function renderAnalyticsChart(key, rows, label, xKey, yKey, color) {
  const canvas = document.getElementById(key + 'Chart');
  if (!canvas || typeof Chart === 'undefined') return;
  destroyChart(key);
  charts[key] = new Chart(canvas, { type: 'bar', data: { labels: rows.map(row => row[xKey]), datasets: [{ label, data: rows.map(row => Number(row[yKey] || 0)), backgroundColor: color }] }, options: { responsive: true, maintainAspectRatio: true, scales: { y: { beginAtZero: true, title: { display: true, text: 'Kilograms' } } } } });
}

function analyticsSections() {
  if (!analyticsData) return [];
  const d = analyticsData;
  return [
    ['Summary', [d.summary]], ['Daily Collection', d.daily], ['Weekly Collection', d.weekly], ['Monthly Collection', d.monthly],
    ['Zone Comparison', d.zones], ['Collector Performance', d.collectors], ['Vehicle Performance', d.vehicles],
    ['Waste Classification', d.waste_types], ['Missed Collections', d.missed_tasks], ['Overflow Bins', d.overflow_bins_list],
  ];
}

async function exportAnalyticsXlsx() {
  if (!analyticsData) return window.alert('Load analytics before exporting.');
  const { from, to, zone_id, collector_id } = analyticsData.date_range;
  const query = new URLSearchParams({
    from, to,
    zone_id: zone_id || '',
    collector_id: collector_id || '',
  });
  try {
    await Utils.downloadFile(`/analytics/admin/export.xlsx?${query.toString()}`, `smartwaste-analytics-${from}-to-${to}.xlsx`);
  } catch (error) {
    Utils.toast(error.message || 'Unable to export analytics workbook.', 'danger');
  }
}

let activityLogPage = 1;
async function loadActivityLog() {
  const container = document.getElementById('activityLogContainer');
  if (!container) return;
  container.textContent = 'Loading administrator activity…';
  const query = new URLSearchParams({
    from: document.getElementById('activityFrom')?.value || '',
    to: document.getElementById('activityTo')?.value || '',
    search: document.getElementById('activitySearch')?.value?.trim() || '',
    page: String(activityLogPage),
  });
  try {
    const response = await api(`/admin/activity?${query}`);
    const entries = response.data || [];
    container.innerHTML = entries.length ? `<div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Time</th><th>Administrator</th><th>Action</th><th>Record</th><th>Details</th></tr></thead><tbody>${entries.map(entry => `<tr><td>${escapeHtml(entry.created_at || '')}</td><td>${escapeHtml([entry.first_name, entry.last_name].filter(Boolean).join(' ') || 'Deleted user')}</td><td><code>${escapeHtml(entry.action)}</code></td><td>${escapeHtml(entry.entity_type)} ${entry.entity_id == null ? '' : `#${Number(entry.entity_id)}`}</td><td>${escapeHtml(entry.description || '—')}</td></tr>`).join('')}</tbody></table></div><div class="d-flex justify-content-between align-items-center"><small class="text-muted">Page ${Number(response.current_page || 1)} of ${Number(response.last_page || 1)} · ${Number(response.total || entries.length)} logged activities.</small><div class="btn-group btn-group-sm"><button class="btn btn-outline-secondary" data-activity-page="${Number(response.current_page || 1) - 1}" ${response.prev_page_url ? '' : 'disabled'}>Previous</button><button class="btn btn-outline-secondary" data-activity-page="${Number(response.current_page || 1) + 1}" ${response.next_page_url ? '' : 'disabled'}>Next</button></div></div>` : '<p class="text-muted mb-0">No activity matches these filters.</p>';
    container.querySelectorAll('[data-activity-page]').forEach(button => button.addEventListener('click', () => { activityLogPage = Number(button.dataset.activityPage); loadActivityLog(); }));
  } catch (error) { container.innerHTML = `<p class="text-danger mb-0">${escapeHtml(error.message)}</p>`; }
}

function printAnalyticsPdf() {
  if (!analyticsData) return window.alert('Load analytics before exporting.');
  const popup = window.open('', '_blank');
  if (!popup) return window.alert('Allow pop-ups to print or save the report as PDF.');
  popup.addEventListener('load', () => popup.print(), { once: true });
  const esc = value => escapeHtml(String(value ?? ''));
  const range = analyticsData.date_range;
  const body = analyticsSections().map(([name, rows]) => `<h2>${esc(name)}</h2>${rows?.length ? `<table><thead><tr>${Object.keys(rows[0]).map(key => `<th>${esc(key.replace(/_/g, ' '))}</th>`).join('')}</tr></thead><tbody>${rows.map(row => `<tr>${Object.values(row).map(value => `<td>${esc(value && typeof value === 'object' ? (value.bin_code || value.name || [value.first_name, value.last_name].filter(Boolean).join(' ') || '') : value)}</td>`).join('')}</tr>`).join('')}</tbody></table>` : '<p>No records for this period.</p>'}`).join('');
  popup.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>SmartWaste Analytics</title><style>body{font:13px Arial,sans-serif;margin:28px;color:#222}h1{color:#146c43}h2{font-size:17px;margin:24px 0 8px}table{width:100%;border-collapse:collapse;margin-bottom:14px}th,td{border:1px solid #bbb;padding:6px;text-align:left}th{background:#eaf3ed}@media print{body{margin:12mm}h2{break-after:avoid}table{break-inside:auto}tr{break-inside:avoid}}</style></head><body><h1>SmartWaste Analytics</h1><p>Dates: ${esc(range.from)} to ${esc(range.to)} · Zone: ${esc(range.zone || 'All zones')} · Collector: ${esc(range.collector || 'All collectors')}</p><p>Generated: ${esc(analyticsData.generated_at || new Date().toISOString())}</p>${body}</body></html>`);
  popup.document.close();
}

// ════════════════════════════════════════════════════════════
//  SCHEDULE
// ════════════════════════════════════════════════════════════
async function loadSchedule() {
  const container = document.getElementById('scheduleContainer');
  if (!container) return;
  try {
    const [scheduleRes, routeRes, zoneRes] = await Promise.all([api('/schedules'), api('/routes'), api('/zones')]);
    const schedules = scheduleRes.data || [];
    window.adminSchedules = schedules;
    const routeSelect = document.getElementById('scheduleRoute');
    const zoneSelect = document.getElementById('scheduleZone');
    if (routeSelect) routeSelect.innerHTML = (routeRes.data || []).map(r => `<option value="${r.id}">${escapeHtml(r.name)}</option>`).join('');
    if (zoneSelect) zoneSelect.innerHTML = (zoneRes.data || []).map(z => `<option value="${z.id}">${escapeHtml(z.name)}</option>`).join('');
    if (!schedules.length) { container.innerHTML = '<p class="text-muted">No pickup schedules yet. Use the form above to add one.</p>'; return; }
    container.innerHTML = `<div class="table-responsive"><table class="table table-custom"><thead><tr><th>Day</th><th>Time</th><th>Zone</th><th>Route</th><th>Collector</th><th>Actions</th></tr></thead><tbody>${schedules.map(s => `<tr><td>${escapeHtml(s.day_of_week)}</td><td>${escapeHtml(String(s.pickup_time).slice(0, 5))}</td><td>${escapeHtml(s.zone?.name || '')}</td><td>${escapeHtml(s.route?.name || '')}</td><td>${escapeHtml(s.route?.collector ? `${s.route.collector.first_name} ${s.route.collector.last_name}` : 'Unassigned')}</td><td><button class="btn btn-sm btn-outline-primary me-1" data-schedule-action="edit" data-schedule-id="${Number(s.id)}">Edit</button><button class="btn btn-sm btn-outline-danger" data-schedule-action="delete" data-schedule-id="${Number(s.id)}">Delete</button></td></tr>`).join('')}</tbody></table></div>`;
    container.querySelectorAll('[data-schedule-action]').forEach(button => button.addEventListener('click', () => {
      const id = Number(button.dataset.scheduleId);
      if (button.dataset.scheduleAction === 'edit') editSchedule(id);
      if (button.dataset.scheduleAction === 'delete') deleteSchedule(id);
    }));
  } catch (err) {
    container.innerHTML = `<div class="text-danger">${escapeHtml(err.message)}</div>`;
  }
}

document.getElementById('scheduleForm')?.addEventListener('submit', async e => {
  e.preventDefault();
  try {
    await api('/schedules', 'POST', {
      route_id: Number(document.getElementById('scheduleRoute').value),
      zone_id: Number(document.getElementById('scheduleZone').value),
      day_of_week: document.getElementById('scheduleDay').value,
      pickup_time: document.getElementById('scheduleTime').value,
    });
    e.target.reset(); loadSchedule(); Utils.toast('Schedule added.');
  } catch (err) { Utils.toast(err.message, 'danger'); }
});

async function editSchedule(id) {
  const item = (window.adminSchedules || []).find(s => s.id === id);
  if (!item) return;
  const days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
  const input = await Utils.dialog({
    title: 'Edit pickup schedule',
    fields: [
      {
        name: 'day', label: 'Pickup day', type: 'select', value: String(item.day_of_week).toLowerCase(),
        options: days.map(d => ({ value: d, label: d.charAt(0).toUpperCase() + d.slice(1) })),
      },
      { name: 'time', label: 'Pickup time', type: 'time', value: String(item.pickup_time).slice(0, 5), required: true },
    ],
    confirmText: 'Save',
  });
  if (!input) return;
  try { await api(`/schedules/${id}`, 'PUT', { day_of_week: input.day, pickup_time: input.time }); loadSchedule(); Utils.toast('Schedule updated.'); }
  catch (err) { Utils.toast(err.message, 'danger'); }
}

async function deleteSchedule(id) {
  if (!await Utils.confirm({ title: 'Delete schedule', message: 'Delete this pickup schedule?', confirmText: 'Delete schedule', destructive: true })) return;
  try { await api(`/schedules/${id}`, 'DELETE'); loadSchedule(); Utils.toast('Schedule deleted.'); }
  catch (err) { Utils.toast(err.message, 'danger'); }
}

async function loadSettings() {
  try {
    const { data } = await api('/settings');
    document.getElementById('settingSystemName').value = data.system_name;
    document.getElementById('settingAdminEmail').value = data.admin_email;
    document.getElementById('settingCity').value = data.city;
  } catch (err) { Utils.toast(err.message, 'danger'); }
}

document.getElementById('settingsForm')?.addEventListener('submit', async e => {
  e.preventDefault();
  try {
    await api('/settings', 'PUT', {
      system_name: document.getElementById('settingSystemName').value.trim(),
      admin_email: document.getElementById('settingAdminEmail').value.trim(),
      city: document.getElementById('settingCity').value.trim(),
    });
    Utils.toast('Settings saved.');
  } catch (err) { Utils.toast(err.message, 'danger'); }
});

// ════════════════════════════════════════════════════════════
//  CHARTS
// ════════════════════════════════════════════════════════════
let charts = {};

function destroyChart(id) {
  if (charts[id]) { charts[id].destroy(); delete charts[id]; }
}

function renderCollectionChart(trend = []) {
  const ctx = document.getElementById('collectionChart');
  if (!ctx) return;
  destroyChart('collection');
  charts['collection'] = new Chart(ctx, {
    type: 'line',
    data: {
      labels: trend.map(t => t.month),
      datasets: [{
        label: 'Collections', data: trend.map(t => t.total),
        borderColor: '#198754', backgroundColor: 'rgba(25,135,84,.1)',
        tension: .4, fill: true, pointBackgroundColor: '#198754'
      }]
    },
    options: { responsive: true, plugins: { legend: { display: false } } }
  });
}

function renderWasteTypeChart(types = []) {
  const ctx = document.getElementById('wasteTypeChart');
  if (!ctx) return;
  destroyChart('wasteType');
  const colors = { general: '#6c757d', recyclable: '#0d6efd', organic: '#198754', hazardous: '#dc3545' };
  charts['wasteType'] = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: types.map(t => t.waste_type),
      datasets: [{
        data: types.map(t => t.count),
        backgroundColor: types.map(t => colors[t.waste_type] || '#adb5bd'), borderWidth: 2
      }]
    },
    options: { responsive: true, plugins: { legend: { position: 'bottom' } } }
  });
}

// ════════════════════════════════════════════════════════════
//  MAP (Leaflet — loads real bins)
// ════════════════════════════════════════════════════════════
let mapInstance = null;

async function initMap() {
  const el = document.getElementById('map');
  if (!el) return;
  if (!mapInstance) {
    mapInstance = L.map('map').setView([11.085, 39.739], 14);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      attribution: '© OpenStreetMap contributors'
    }).addTo(mapInstance);
  }
  setTimeout(() => mapInstance.invalidateSize(), 0);

  try {
    const res = await api('/bins');
    const bins = res.data || [];

    bins.forEach(b => {
      if (!b.latitude || !b.longitude) return;
      const color = b.fill_level >= 85 ? '#dc3545' : b.fill_level >= 40 ? '#ffc107' : '#198754';
      const icon = L.divIcon({
        className: '',
        html: `<div style="background:${color};width:18px;height:18px;border-radius:50%;border:3px solid white;box-shadow:0 2px 6px rgba(0,0,0,.3);"></div>`,
        iconSize: [18, 18]
      });
      L.marker([b.latitude, b.longitude], { icon })
        .addTo(mapInstance)
        .bindPopup(`<b>${escapeHtml(b.bin_code)}</b><br>${escapeHtml(b.location_description)}<br>Fill: <b style="color:${color}">${escapeHtml(b.fill_level)}%</b>`);
    });
  } catch { /* map still shown, just without markers */ }
}

// ════════════════════════════════════════════════════════════
//  LOGOUT
// ════════════════════════════════════════════════════════════
document.querySelectorAll('[data-admin-logout]').forEach(link => {
  link.addEventListener('click', async e => {
    e.preventDefault();
    try { await api('/auth/logout', 'POST'); } catch { /* ignore */ }
    Utils.clearAuth();
    window.location.href = 'login.html';
  });
});

// ════════════════════════════════════════════════════════════
//  INIT
// ════════════════════════════════════════════════════════════
document.addEventListener('DOMContentLoaded', () => {
  const user = Utils.getUser();
  const nameEl = document.getElementById('adminName');
  if (nameEl && user) nameEl.textContent = user.name || user.first_name || 'Admin';
  refreshAdminNotificationCount();

  // Keep the header name in sync after the administrator edits their profile
  window.addEventListener('swk:profile-updated', event => {
    if (nameEl) nameEl.textContent = event.detail.name || event.detail.first_name || 'Admin';
  });

  // Load overview by default
  loadOverview();
});

// ── Bin filter bar ────────────────────────────────────────────────────
document.getElementById('binSearchBtn')?.addEventListener('click', () => {
  const search = document.getElementById('binSearch')?.value;
  const zone = document.getElementById('binZoneFilter')?.value;
  const status = document.getElementById('binStatusFilter')?.value;
  loadBins(zone, status, search);
});

document.getElementById('zoneForm')?.addEventListener('submit', async event => {
  event.preventDefault();
  const form = event.currentTarget;
  try {
    await api('/zones', 'POST', {
      name: document.getElementById('zoneName').value.trim(),
      code: document.getElementById('zoneCode').value.trim().toUpperCase(),
      kebele: document.getElementById('zoneKebele').value.trim() || null,
    });
    form.reset();
    Utils.toast('Zone created.', 'success');
    loadZones();
  } catch (err) {
    Utils.toast(err.message, 'danger');
  }
});

// ════════════════════════════════════════════════════════════════════════
//  RECYCLING ANALYTICS
// ════════════════════════════════════════════════════════════════════════

async function loadRecyclingAnalytics() {
  const from = document.getElementById('recyclingFrom')?.value || '';
  const to = document.getElementById('recyclingTo')?.value || '';

  // Reset summary cards to loading state.
  ['recTotalWeight', 'recDiverted', 'recSeparationRate', 'recLandfill'].forEach(id => {
    const el = document.getElementById(id);
    if (el) { el.textContent = '…'; }
  });

  const params = new URLSearchParams();
  if (from) { params.set('from', from); }
  if (to) { params.set('to', to); }
  const qs = params.toString() ? '?' + params.toString() : '';

  let data;
  try {
    data = await Utils.apiCall('/analytics/recycling' + qs);
  } catch (err) {
    Utils.toast('Could not load recycling analytics: ' + err.message, 'danger');
    return;
  }

  const sep = data.separation || {};
  const fmt = (kg) => Number(kg).toLocaleString(undefined, { minimumFractionDigits: 1, maximumFractionDigits: 1 }) + ' kg';

  // ── Summary cards ──────────────────────────────────────────────────
  const setEl = (id, val) => { const el = document.getElementById(id); if (el) { el.textContent = val; } };
  setEl('recTotalWeight', fmt(sep.total_weight_kg ?? 0));
  setEl('recDiverted', fmt(sep.diverted_weight_kg ?? 0));
  setEl('recSeparationRate', (sep.separation_rate_pct ?? 0) + '%');
  setEl('recLandfill', fmt(sep.landfill_weight_kg ?? 0));

  // ── Type table ─────────────────────────────────────────────────────
  const typeIcons = { general: '🗑️', recyclable: '♻️', organic: '🌿', hazardous: '⚠️' };
  const typeTbody = document.getElementById('recyclingTypeTable');
  if (typeTbody) {
    const rows = data.by_type || [];
    typeTbody.innerHTML = rows.length ? rows.map(r => `
      <tr>
        <td>${typeIcons[r.type] || ''} ${Utils.escapeHtml(r.type)}</td>
        <td>${Number(r.collections).toLocaleString()}</td>
        <td>${Number(r.weight_kg).toLocaleString(undefined, { minimumFractionDigits: 1 })} kg</td>
        <td>
          <div class="d-flex align-items-center gap-2">
            <div class="progress flex-grow-1" style="height:6px;">
              <div class="progress-bar bg-success" style="width:${r.share_of_weight_pct}%"></div>
            </div>
            <small>${r.share_of_weight_pct}%</small>
          </div>
        </td>
      </tr>`).join('')
      : '<tr><td colspan="4" class="text-center text-muted py-3">No collections in this period.</td></tr>';
  }

  // ── Bin inventory table ────────────────────────────────────────────
  const binTbody = document.getElementById('recyclingBinTable');
  if (binTbody) {
    const rows = data.bin_inventory || [];
    binTbody.innerHTML = rows.map(r => `
      <tr>
        <td>${typeIcons[r.type] || ''} ${Utils.escapeHtml(r.type)}</td>
        <td>${r.total_bins}</td>
        <td>${r.operational_bins}</td>
        <td>
          <div class="d-flex align-items-center gap-2">
            <div class="progress flex-grow-1" style="height:6px;">
              <div class="progress-bar ${r.avg_fill_pct >= 85 ? 'bg-danger' : r.avg_fill_pct >= 50 ? 'bg-warning' : 'bg-success'}"
                   style="width:${Math.min(100, r.avg_fill_pct)}%"></div>
            </div>
            <small>${r.avg_fill_pct}%</small>
          </div>
        </td>
      </tr>`).join('') || '<tr><td colspan="4" class="text-center text-muted">No bins.</td></tr>';
  }

  // ── Separation progress bars ───────────────────────────────────────
  const sepContainer = document.getElementById('separationBars');
  if (sepContainer) {
    const total = sep.total_weight_kg || 0;
    const bars = [
      { label: '♻️ Recyclable', key: 'recyclable_weight_kg', cls: 'bg-primary' },
      { label: '🌿 Organic', key: 'organic_weight_kg', cls: 'bg-success' },
      { label: '⚠️ Hazardous', key: 'hazardous_weight_kg', cls: 'bg-danger' },
      { label: '🗑️ General (landfill)', key: 'landfill_weight_kg', cls: 'bg-secondary' },
    ];
    sepContainer.innerHTML = bars.map(b => {
      const kg = sep[b.key] ?? 0;
      const pct = total > 0 ? Math.round(kg / total * 100) : 0;
      return `
        <div class="mb-3">
          <div class="d-flex justify-content-between small mb-1">
            <span>${b.label}</span>
            <span class="text-muted">${fmt(kg)} &nbsp; <strong>${pct}%</strong></span>
          </div>
          <div class="progress" style="height:12px;" role="progressbar"
               aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-bar ${b.cls}" style="width:${pct}%"></div>
          </div>
        </div>`;
    }).join('');
  }

  // ── Zone × type table ──────────────────────────────────────────────
  const zoneTbody = document.getElementById('recyclingZoneTable');
  if (zoneTbody) {
    const zones = data.by_zone || [];
    const types = ['general', 'recyclable', 'organic', 'hazardous'];
    zoneTbody.innerHTML = zones.length ? zones.map(z => `
      <tr>
        <td>${Utils.escapeHtml(z.zone)}</td>
        ${types.map(t => {
      const r = z.by_type?.[t];
      return `<td class="small">${r ? `${Number(r.collections).toLocaleString()} col.<br>${Number(r.weight_kg).toFixed(1)} kg` : '—'}</td>`;
    }).join('')}
      </tr>`).join('')
      : '<tr><td colspan="5" class="text-center text-muted py-3">No data.</td></tr>';
  }
}
