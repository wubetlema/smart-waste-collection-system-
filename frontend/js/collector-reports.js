// Collector history, report pages, and route display enhancements.
(() => {
  const escape = value => Utils.escapeHtml(String(value ?? ''));
  const today = () => new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Africa/Addis_Ababa', year: 'numeric', month: '2-digit', day: '2-digit',
  }).formatToParts(new Date()).reduce((parts, part) => {
    if (part.type !== 'literal') parts[part.type] = part.value;
    return parts;
  }, {});
  const dateToday = () => {
    const d = today();
    return `${d.year}-${d.month}-${d.day}`;
  };
  const formatTime = value => {
    if (!value) return '—';
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString('en-GB', {
      timeZone: 'Africa/Addis_Ababa', year: 'numeric', month: 'short', day: '2-digit',
      hour: '2-digit', minute: '2-digit', second: '2-digit',
    });
  };
  function pager(container, page, last, change) {
    container.replaceChildren();
    if (last <= 1) return;
    const label = document.createElement('span');
    label.className = 'small text-muted';
    label.textContent = `Page ${page} of ${last}`;
    container.append(label);
    for (const [text, target] of [['Previous', page - 1], ['Next', page + 1]]) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'btn btn-sm btn-outline-secondary ms-2';
      button.textContent = text;
      button.disabled = target < 1 || target > last;
      button.addEventListener('click', () => change(target));
      container.append(button);
    }
  }
  const historySection = document.getElementById('section-history');
  const controls = document.createElement('div');
  controls.className = 'd-flex flex-wrap align-items-end gap-2 mb-3';
  controls.innerHTML = `<label class="small">From<input id="historyFrom" type="date" class="form-control form-control-sm"></label>
    <label class="small">To<input id="historyTo" type="date" class="form-control form-control-sm"></label>
    <button type="button" class="btn btn-sm btn-success" id="historyApply">Apply dates</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" id="historyClear">Clear</button>
    <label class="small">Summary date<input id="summaryDate" type="date" class="form-control form-control-sm"></label>
    <button type="button" class="btn btn-sm btn-outline-secondary" id="historyPrint">Print daily summary</button>`;
  historySection.querySelector('h5').after(controls);
  document.getElementById('summaryDate').value = dateToday();
  const historyPager = document.createElement('div');
  historyPager.className = 'mt-2';
  historySection.append(historyPager);
  historySection.querySelector('thead tr').innerHTML = '<th>Collection date and time</th><th>Scheduled date</th><th>Bin</th><th>Location</th><th>Fill at collection</th><th>Weight (kg)</th><th>Notes</th>';
  window.loadHistory = async function (page = 1) {
    const body = document.getElementById('historyTableBody');
    const from = document.getElementById('historyFrom').value;
    const to = document.getElementById('historyTo').value;
    historyPager.replaceChildren();
    if (from && to && from > to) {
      body.innerHTML = '<tr><td colspan="7" class="text-danger">The end date must be on or after the start date.</td></tr>';
      return;
    }
    body.innerHTML = '<tr><td colspan="7">Loading…</td></tr>';
    try {
      const query = new URLSearchParams({ from, to, page: String(page) });
      const result = await Utils.apiCall('/collector/history?' + query);
      body.innerHTML = (result.data || []).map(c => `<tr>
        <td>${escape(formatTime(c.collected_at))}</td><td>${escape(c.task?.scheduled_date?.slice(0, 10) || '—')}</td>
        <td><code>${escape(c.bin?.bin_code || '—')}</code></td><td>${escape(c.bin?.location_description || '—')}</td>
        <td>${c.fill_level_at_collection == null ? '—' : escape(c.fill_level_at_collection) + '%'}</td>
        <td>${escape(c.waste_weight_kg ?? '—')}</td><td>${escape(c.notes || '—')}</td></tr>`).join('')
        || '<tr><td colspan="7" class="text-muted text-center">No collections match these dates.</td></tr>';
      pager(historyPager, Number(result.current_page), Number(result.last_page), window.loadHistory);
    } catch (error) {
      body.innerHTML = `<tr><td colspan="7" class="text-danger">${escape(error.message)}</td></tr>`;
    }
  };
  document.getElementById('historyApply').addEventListener('click', () => window.loadHistory());
  document.getElementById('historyClear').addEventListener('click', () => {
    document.getElementById('historyFrom').value = '';
    document.getElementById('historyTo').value = '';
    window.loadHistory();
  });
  document.getElementById('historyPrint').addEventListener('click', async () => {
    const day = document.getElementById('summaryDate').value;
    if (!day) return Utils.toast('Choose a summary date.', 'warning');
    const popup = window.open('', '_blank');
    if (!popup) return Utils.toast('Allow pop-ups to print the summary.', 'warning');
    popup.document.body.textContent = 'Loading daily summary…';
    try {
      const rows = [];
      let last = 1;
      for (let page = 1; page <= last; page++) {
        const query = new URLSearchParams({ from: day, to: day, page: String(page) });
        const result = await Utils.apiCall('/collector/history?' + query);
        rows.push(...(result.data || []));
        last = Number(result.last_page || 1);
      }
      const weight = rows.reduce((sum, row) => sum + Number(row.waste_weight_kg || 0), 0);
      popup.document.open();
      popup.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>Daily collection summary</title>
        <style>body{font:14px Arial;margin:24px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #aaa;padding:6px;text-align:left}tr{break-inside:avoid}</style>
        </head><body><h1>Daily collection summary</h1><p>Date: ${escape(day)}</p>
        <p>Collector: ${escape([collectorUser?.first_name, collectorUser?.last_name].filter(Boolean).join(' '))}</p>
        <p>Collections: ${rows.length} · Total recorded weight: ${weight.toFixed(2)} kg</p>
        ${rows.length ? `<table><thead><tr><th>Time</th><th>Scheduled date</th><th>Bin</th><th>Weight (kg)</th></tr></thead><tbody>${rows.map(row =>
          `<tr><td>${escape(formatTime(row.collected_at))}</td><td>${escape(row.task?.scheduled_date?.slice(0, 10) || '—')}</td><td>${escape(row.bin?.bin_code || '—')}</td><td>${escape(row.waste_weight_kg ?? '—')}</td></tr>`).join('')}</tbody></table>` : '<p>No collections recorded for this date.</p>'}
        </body></html>`);
      popup.document.close();
      popup.focus();
      popup.print();
    } catch (error) {
      popup.document.body.textContent = 'Unable to load daily summary: ' + error.message;
    }
  });

  const originalTasks = window.renderCachedTasks;
  window.renderCachedTasks = function (container, tasks, offline) {
    originalTasks(container, tasks, offline);
    container.querySelectorAll('tbody tr').forEach((row, index) => {
      const task = tasks[index];
      if (!task || !['assigned', 'pending', 'in_progress'].includes(task.status)) return;
      const day = String(task.scheduled_date || '').slice(0, 10);
      if (day && day < dateToday()) {
        const badge = document.createElement('span');
        badge.className = 'badge bg-danger ms-2';
        badge.textContent = 'Overdue';
        row.cells[4]?.append(badge);
      }
    });
  };

  const originalMap = window.initCollectorMap;
  window.initCollectorMap = function (bins) {
    const map = document.getElementById('collectorMap');
    let warning = document.getElementById('collectorMapWarning');
    if (!warning) {
      warning = document.createElement('p');
      warning.id = 'collectorMapWarning';
      warning.className = 'alert alert-warning small mt-2 d-none';
      warning.setAttribute('role', 'status');
      map.after(warning);
    }
    const valid = bins.filter(bin => bin.latitude != null && bin.longitude != null &&
      String(bin.latitude).trim() !== '' && String(bin.longitude).trim() !== '' &&
      Number.isFinite(Number(bin.latitude)) && Number.isFinite(Number(bin.longitude)) &&
      Math.abs(Number(bin.latitude)) <= 90 && Math.abs(Number(bin.longitude)) <= 180);
    const missing = bins.length - valid.length;
    warning.classList.toggle('d-none', missing === 0);
    warning.textContent = `${missing} bin(s) cannot be shown because coordinates are missing or invalid. They remain available in the checklist.`;
    originalMap(valid.map(bin => ({ ...bin, latitude: String(bin.latitude), longitude: String(bin.longitude) })));
    if (valid.length && collectorMap) {
      collectorMap.fitBounds(valid.map(bin => [Number(bin.latitude), Number(bin.longitude)]), { padding: [25, 25], maxZoom: 16 });
    }
  };

  const originalRoute = window.renderCollectorRoute;
  window.renderCollectorRoute = function (snapshot, route) {
    originalRoute(snapshot, route);
    const warning = document.getElementById('collectorMapWarning');
    if (!route && warning) warning.classList.add('d-none');
    if (!route) {
      document.getElementById('routeProgress').style.width = '0%';
      document.getElementById('routeProgressText').textContent = 'No assigned route';
      document.getElementById('routeProgressBar').setAttribute('aria-valuenow', '0');
    }
  };

  const originalChecklist = window.loadChecklist;
  window.loadChecklist = async function () {
    await originalChecklist();
    if (!navigator.onLine) return;
    try {
      const snapshot = await fetchCollectorDashboard();
      if (!(snapshot.routes || (snapshot.route ? [snapshot.route] : [])).length) {
        const container = document.getElementById('checklistContainer');
        container.innerHTML = '<div class="alert alert-warning" role="status">No route is assigned to you. Contact your administrator to receive a route.</div>';
      }
    } catch { /* Keep the existing checklist and its connection message. */ }
  };

  const originalCollect = window.confirmCollect;
  window.confirmCollect = async function () {
    await originalCollect();
    const alert = document.getElementById('collectAlert');
    if (alert.classList.contains('alert-danger')) {
      alert.append(document.createTextNode(' Check the route and task status, then retry. If the connection dropped, check the offline queue before submitting again.'));
    }
  };

  const reports = document.getElementById('assignedReportsContainer');
  const reportPager = document.createElement('div');
  reportPager.className = 'mb-3';
  reports.after(reportPager);
  window.loadAssignedReports = async function (page = 1) {
    reports.textContent = 'Loading assigned reports…';
    reportPager.replaceChildren();
    try {
      const result = await Utils.apiCall(`/collector/reports?per_page=20&page=${page}`);
      reports.innerHTML = (result.data || []).map(report => {
        const ref = 'RPT-' + String(report.id).padStart(3, '0');
        return `<article class="card border-0 shadow-sm mb-3"><div class="card-body">
          <code class="text-success">${ref}</code> <span class="badge bg-primary">${escape(report.status)}</span>
          <span class="badge bg-light text-dark border">${escape(report.priority)}</span>
          <h6 class="mt-2">${escape(String(report.issue_type || '').replace(/_/g, ' '))}</h6>
          <p class="small text-muted">${escape(report.location_description)} · ${escape(formatTime(report.created_at))}</p>
          <p>${escape(report.description)}</p>
          ${report.has_photo ? `<button class="btn btn-sm btn-outline-secondary" data-photo="${Number(report.id)}">View photograph</button><div class="d-none mt-2" data-panel="${Number(report.id)}"><img class="img-fluid" alt="Report photograph"></div>` : ''}
          ${report.status === 'in_progress' ? `<div class="mt-2"><button class="btn btn-sm btn-success" data-resolve="${Number(report.id)}">Resolve report</button>
          <button class="btn btn-sm btn-outline-danger" data-reject="${Number(report.id)}">Reject report</button></div>` : ''}
          </div></article>`;
      }).join('') || '<p class="alert alert-info">No assigned reports.</p>';
      reports.querySelectorAll('[data-resolve]').forEach(button => button.onclick = () => resolveAssignedReport(Number(button.dataset.resolve)));
      reports.querySelectorAll('[data-reject]').forEach(button => button.onclick = () => rejectAssignedReport(Number(button.dataset.reject)));
      reports.querySelectorAll('[data-photo]').forEach(button => button.onclick = async () => {
        const panel = reports.querySelector(`[data-panel="${button.dataset.photo}"]`);
        const show = panel.classList.contains('d-none');
        panel.classList.toggle('d-none', !show);
        button.textContent = show ? 'Hide photograph' : 'View photograph';
        if (show && !panel.dataset.loaded) {
          try {
            if (!panel.querySelector('img')) {
              const image = document.createElement('img');
              image.className = 'img-fluid';
              image.alt = 'Report photograph';
              panel.replaceChildren(image);
            }
            const loaded = await Utils.loadReportPhoto(Number(button.dataset.photo), panel.querySelector('img'));
            if (loaded) panel.dataset.loaded = 'true';
          } catch (error) { Utils.toast(error.message || 'Unable to load photograph.', 'danger'); }
        }
      });
      pager(reportPager, Number(result.current_page), Number(result.last_page), window.loadAssignedReports);
    } catch (error) { reports.textContent = error.message || 'Unable to load reports.'; }
  };

  let deliveryPager;
  window.loadWasteDeliveries = async function (page = 1) {
    const container = document.getElementById('myDeliveriesContainer');
    deliveryPager?.remove();
    deliveryPager = document.createElement('div');
    deliveryPager.className = 'mt-2';
    container.after(deliveryPager);
    container.textContent = 'Loading deliveries…';
    try {
      const [eligible, centers, transfers] = await Promise.all([
        Utils.apiCall('/collector/eligible-collections?page=1'),
        Utils.apiCall('/disposal-centers'),
        Utils.apiCall('/collector/transfers?page=' + page),
      ]);
      const collections = [...(eligible.data || [])];
      for (let p = 2; p <= Number(eligible.last_page || 1); p++) {
        const next = await Utils.apiCall('/collector/eligible-collections?page=' + p);
        collections.push(...(next.data || []));
      }
      const collectionSelect = document.getElementById('deliveryCollection');
      const centerSelect = document.getElementById('deliveryCenter');
      collectionSelect.innerHTML = '<option value="">Select an undelivered collection</option>' + collections.map(c =>
        `<option value="${Number(c.id)}" data-weight="${Number(c.waste_weight_kg || 0)}">${escape(c.bin?.bin_code || 'Bin')} · ${escape(formatTime(c.collected_at))}</option>`).join('');
      centerSelect.innerHTML = '<option value="">Select a disposal center</option>' + (centers.data || []).map(c =>
        `<option value="${Number(c.id)}">${escape(c.name)} — ${escape(c.address)}</option>`).join('');
      document.querySelector('#wasteDeliveryForm button[type="submit"]').disabled = !collections.length || !(centers.data || []).length;
      const formAlert = document.getElementById('deliveryFormAlert');
      const message = !collections.length ? 'No undelivered collections are available.' :
        !(centers.data || []).length ? 'No active disposal centers are configured. Contact your administrator.' : '';
      formAlert.className = message ? 'alert alert-warning mt-3 mb-0' : 'alert d-none mt-3 mb-0';
      formAlert.textContent = message;
      const rows = transfers.data || [];
      container.innerHTML = rows.length ? `<div class="table-responsive"><table class="table table-custom mb-0">
        <thead><tr><th>Delivered</th><th>Bin</th><th>Destination</th><th>Delivered / collected</th><th>Variance</th><th>Notes</th><th>Receipt</th></tr></thead>
        <tbody>${rows.map((t, index) => `<tr><td>${escape(formatTime(t.delivered_at))}</td>
        <td>${escape(t.collection?.bin?.bin_code || '—')}</td><td>${escape(t.disposal_center?.name || '—')}</td>
        <td>${Number(t.weight_kg).toFixed(2)} kg / ${t.collection_weight_kg == null ? '—' : Number(t.collection_weight_kg).toFixed(2) + ' kg'}</td>
        <td>${t.has_weight_discrepancy ? escape(I18n.t('collector.delivery.discrepancy', { difference: Number(t.weight_difference_kg).toFixed(2) })) : '—'}</td>
        <td>${escape(t.notes || '—')}</td><td><button type="button" class="btn btn-sm btn-outline-secondary" data-receipt="${index}">Print receipt</button></td></tr>`).join('')}</tbody></table></div>`
        : '<p class="text-muted mb-0">No deliveries recorded yet.</p>';
      container.querySelectorAll('[data-receipt]').forEach(button => button.onclick = () => Utils.printTransferReceipt(rows[Number(button.dataset.receipt)]));
      pager(deliveryPager, Number(transfers.current_page), Number(transfers.last_page), window.loadWasteDeliveries);
    } catch (error) { container.textContent = error.message || 'Unable to load deliveries.'; }
  };
})();
