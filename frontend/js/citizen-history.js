(() => {
  const escape = value => Utils.escapeHtml(String(value ?? ''));
  const timestamp = value => {
    const date = new Date(value);
    return value && !Number.isNaN(date.getTime()) ? date.toLocaleString(undefined, {
      timeZone: 'Africa/Addis_Ababa', dateStyle: 'medium', timeStyle: 'short',
    }) : 'Time unavailable';
  };
  const statusLabel = status => {
    const key = 'report.status.' + status;
    const label = I18n.t(key);
    return label === key ? String(status || '').replace(/_/g, ' ') : label;
  };
  function paginateWrapper(container, current, last, change) {
    Utils.pagination({ after: container, page: current, lastPage: last, onPage: change });
  }
  const reportContainer = document.getElementById('myReportsContainer');
  const reportPages = document.createElement('div');
  reportPages.className = 'mt-3';
  reportContainer.after(reportPages);
  window.loadMyReports = async function (page = 1) {
    const filters = new URLSearchParams({ per_page: '20', page: String(page) });
    for (const [key, id] of Object.entries({
      status: 'reportFilter', priority: 'reportPriorityFilter', from: 'reportFromFilter', to: 'reportToFilter',
    })) {
      const value = document.getElementById(id).value;
      if (value) filters.set(key, value);
    }
    reportPages.replaceChildren();
    if (filters.has('from') && filters.has('to') && filters.get('from') > filters.get('to')) {
      reportContainer.textContent = 'The end date must be on or after the start date.';
      return;
    }
    reportContainer.textContent = 'Loading reports…';
    try {
      const result = await Utils.apiCall('/reports?' + filters);
      reportContainer.innerHTML = (result.data || []).map(report => {
        const ref = 'RPT-' + String(report.id).padStart(3, '0');
        const staff = report.assigned_staff;
        const assigned = staff ? [staff.first_name, staff.last_name].filter(Boolean).join(' ') : 'Not yet assigned';
        return `<article class="card border-0 shadow-sm mb-3"><div class="card-body">
          <div class="d-flex justify-content-between align-items-start gap-2">
          <div><code class="text-success">${ref}</code> <span class="badge bg-primary">${escape(statusLabel(report.status))}</span>
          <h6 class="mt-2 mb-1">${escape(I18n.t('report.type.' + report.issue_type))}</h6></div>
          <button type="button" class="btn btn-sm btn-outline-success" data-citizen-report="${Number(report.id)}">View details</button></div>
          <p class="small text-muted mb-1">${escape(report.location_description)} · ${escape(timestamp(report.created_at))}</p>
          <p class="small mb-0">Collector: ${escape(assigned)}</p>
          </div></article>`;
      }).join('') || '<p class="alert alert-info">No reports match these filters.</p>';
      reportContainer.querySelectorAll('[data-citizen-report]').forEach(button =>
        button.addEventListener('click', () => window.viewReportDetail(Number(button.dataset.citizenReport))));
      paginateWrapper(reportPages, Number(result.current_page), Number(result.last_page), window.loadMyReports);
    } catch (error) { reportContainer.textContent = error.message || 'Unable to load reports.'; }
  };
  // Existing listeners are registered before this script loads.
  for (const id of ['reportFilter', 'reportPriorityFilter', 'reportFromFilter', 'reportToFilter']) {
    document.getElementById(id).addEventListener('change', event => {
      event.stopImmediatePropagation();
      window.loadMyReports();
    }, true);
  }

  const photoDialog = document.createElement('dialog');
  photoDialog.className = 'border rounded shadow p-3';
  photoDialog.style.maxWidth = '95vw';
  photoDialog.innerHTML = '<div class="d-flex justify-content-end mb-2"><button type="button" class="btn btn-sm btn-outline-secondary">Close</button></div><img class="img-fluid" style="max-height:80vh;object-fit:contain" alt="Report photograph">';
  document.getElementById('reportDetailModal').append(photoDialog);
  let ownedPhoto = null;
  photoDialog.querySelector('button').addEventListener('click', () => photoDialog.close());
  photoDialog.addEventListener('close', () => {
    if (ownedPhoto) Utils.releaseReportPhoto(ownedPhoto);
    ownedPhoto = null;
    photoDialog.querySelector('img').removeAttribute('src');
  });
  const originalDetail = window.viewReportDetail;
  let detailRequest = 0;
  window.viewReportDetail = async function (id) {
    const request = ++detailRequest;
    await originalDetail(id);
    if (request !== detailRequest) return;
    const body = document.getElementById('reportDetailBody');
    const timeline = document.createElement('section');
    timeline.className = 'mt-4';
    timeline.innerHTML = '<h6>Status timeline</h6><p class="text-muted small">Loading history…</p>';
    body.append(timeline);
    const photo = body.querySelector('#reportDetailPhoto');
    if (photo) {
      const enlarge = document.createElement('button');
      enlarge.type = 'button';
      enlarge.className = 'btn btn-sm btn-outline-secondary mt-2';
      enlarge.textContent = 'View larger photograph';
      photo.parentElement.after(enlarge);
      enlarge.addEventListener('click', async () => {
        const large = photoDialog.querySelector('img');
        if (photo.src && photo.dataset.photoObjectUrl) large.src = photo.src;
        else {
          ownedPhoto = document.createElement('img');
          const loaded = await Utils.loadReportPhoto(id, ownedPhoto);
          if (!loaded) return Utils.toast('Photograph unavailable.', 'warning');
          large.src = ownedPhoto.src;
        }
        photoDialog.showModal();
      });
    }
    try {
      const [history, detail] = await Promise.all([
        Utils.apiCall(`/reports/${id}/updates`), Utils.apiCall(`/reports/${id}`),
      ]);
      if (request !== detailRequest) return;
      const entries = [{ new_status: 'pending', created_at: detail.data.created_at, notes: 'Report submitted' },
      ...[...(history.data || [])].reverse()];
      timeline.innerHTML = `<h6>Status timeline</h6><ol class="list-group list-group-numbered">${entries.map(entry =>
        `<li class="list-group-item"><strong>${escape(statusLabel(entry.new_status))}</strong>
        <div class="small text-muted">${escape(timestamp(entry.created_at))}</div>
        ${entry.notes ? `<div class="small">${escape(entry.notes)}</div>` : ''}</li>`).join('')}</ol>`;
    } catch (error) {
      timeline.innerHTML = `<h6>Status timeline</h6><p class="text-danger small">${escape(error.message || 'History unavailable.')}</p>`;
    }
  };

  const notices = document.getElementById('citizenNotificationHistory');
  const noticePages = document.getElementById('citizenNotificationPages');
  async function loadNotifications(page = 1) {
    notices.textContent = 'Loading notifications…';
    noticePages.replaceChildren();
    try {
      const result = await Utils.apiCall('/notifications?history=1&page=' + page);
      notices.innerHTML = (result.data || []).map(item => `<article class="card border-0 shadow-sm mb-2"><div class="card-body">
        <div class="d-flex justify-content-between"><strong>${escape(item.title)}</strong>
        <span class="badge ${item.read_at ? 'bg-secondary' : 'bg-success'}">${item.read_at ? 'Read' : 'Unread'}</span></div>
        <p class="mb-1">${escape(item.message)}</p><small class="text-muted">${escape(timestamp(item.created_at))}</small>
        ${item.read_at ? '' : `<div><button type="button" class="btn btn-sm btn-outline-success mt-2" data-read="${Number(item.id)}">Mark read</button></div>`}
        </div></article>`).join('') || '<p class="alert alert-info">You have no notifications yet.</p>';
      notices.querySelectorAll('[data-read]').forEach(button => button.addEventListener('click', async () => {
        try {
          await Utils.apiCall(`/notifications/${button.dataset.read}/read`, 'PATCH');
          await loadNotifications(page);
        } catch (error) { Utils.toast(error.message || 'Unable to update notification.', 'danger'); }
      }));
      paginate(noticePages, Number(result.current_page), Number(result.last_page), loadNotifications);
    } catch (error) { notices.textContent = error.message || 'Unable to load notifications.'; }
  }
  document.querySelector('[data-section="notifications"]').addEventListener('click', () => loadNotifications());
  const originalSchedule = window.loadSchedule;
  window.loadSchedule = async function () {
    const grid = document.getElementById('fullScheduleGrid');
    try {
      const dashboard = await Utils.apiCall('/dashboard/citizen');
      if (!dashboard.zone) {
        grid.innerHTML = '<p class="alert alert-warning">You have not been assigned a zone. Contact your administrator to receive a pickup schedule.</p>';
        return;
      }
      await originalSchedule();
      if (!grid.children.length || grid.textContent.includes('No pickup schedule')) {
        grid.innerHTML = '<p class="alert alert-info">No pickup schedule is available for your zone yet. Check again later or contact your administrator.</p>';
      }
    } catch (error) { grid.textContent = error.message || 'Unable to load the pickup schedule.'; }
  };
  const originalHome = window.loadHome;
  window.loadHome = async function () {
    await originalHome();
    try {
      const dashboard = await Utils.apiCall('/dashboard/citizen');
      document.getElementById('citizenZone').textContent = dashboard.zone?.name || 'Zone not assigned';
      if (!dashboard.zone) {
        document.getElementById('nextPickup').textContent = 'Zone not assigned';
        document.getElementById('nextPickupZone').textContent = 'Contact your administrator.';
        document.getElementById('weekScheduleStrip').textContent = 'A zone is required to show your pickup schedule.';
      } else if (!dashboard.next_pickup) {
        document.getElementById('nextPickup').textContent = 'No pickup schedule yet';
        document.getElementById('nextPickupZone').textContent = 'Check again later or contact your administrator.';
      }
    } catch { /* Preserve the existing dashboard message. */ }
  };
})();
