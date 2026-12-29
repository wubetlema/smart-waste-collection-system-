/* ============================================
   SmartWaste Kombolcha - Main JS
   ============================================ */

// ===== API BASE URL =====
const defaultApiBase = ['localhost', '127.0.0.1'].includes(location.hostname)
  ? 'http://localhost:8000/api'
  : `${location.origin}/api`;
const API_BASE = (document.querySelector('meta[name="api-base"]')?.content || defaultApiBase).replace(/\/$/, '');

// ===== NAVBAR SCROLL EFFECT =====
window.addEventListener('scroll', () => {
  const nav = document.getElementById('mainNav');
  if (nav) {
    if (window.scrollY > 50) nav.classList.add('scrolled');
    else nav.classList.remove('scrolled');
  }
});

// ===== LOAD REAL STATS FROM API =====
async function loadPublicStats() {
  // Hero mini counters — show dashes until loaded
  const heroIds = { binCount: 'total_bins', collectorCount: 'active_collectors', citizenCount: 'registered_citizens' };
  Object.values(heroIds).forEach(id => {
    const el = document.getElementById(Object.keys(heroIds).find(k => heroIds[k] === id));
    if (el) el.textContent = '—';
  });

  try {
    const data = await Utils.apiCall('/stats');

    // Update hero counters
    animateCount('binCount', data.total_bins);
    animateCount('collectorCount', data.active_collectors);
    animateCount('citizenCount', data.registered_citizens);

    // Update stats section
    animateCount('stat-bins', data.total_bins);
    animateCount('stat-collectors', data.active_collectors);
    animateCount('stat-citizens', data.registered_citizens);
    animateCount('stat-zones', data.zones_covered);

  } catch (err) {
    // API not reachable — show a neutral message, never show fake numbers
    ['binCount', 'collectorCount', 'citizenCount',
      'stat-bins', 'stat-collectors', 'stat-citizens', 'stat-zones'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.textContent = '—';
      });
    const note = document.getElementById('statsNote');
    if (note) note.textContent = err.message;
  }
}

// ===== COUNTER ANIMATION (animates from 0 to a real value) =====
function animateCount(elementId, target) {
  const el = document.getElementById(elementId);
  if (!el || typeof target !== 'number') return;
  const duration = 1200;
  const steps = 40;
  const increment = target / steps;
  let current = 0;
  const timer = setInterval(() => {
    current += increment;
    if (current >= target) {
      el.textContent = target.toLocaleString();
      clearInterval(timer);
    } else {
      el.textContent = Math.floor(current).toLocaleString();
    }
  }, duration / steps);
}

// ===== INTERSECTION OBSERVER =====
const observer = new IntersectionObserver((entries) => {
  entries.forEach(entry => {
    if (entry.isIntersecting) {
      entry.target.classList.add('fade-in');
    }
  });
}, { threshold: 0.1 });

document.querySelectorAll('section').forEach(s => observer.observe(s));

// ===== CONTACT FORM =====
const contactForm = document.getElementById('contactForm');
if (contactForm) {
  contactForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = contactForm.querySelector('button[type=submit]');
    const nameVal = document.getElementById('contactName').value.trim();
    const emailVal = document.getElementById('contactEmail').value.trim();
    const subjectVal = document.getElementById('contactSubject').value.trim();
    const msgVal = document.getElementById('contactMessage').value.trim();
    btn.disabled = true;
    contactForm.setAttribute('aria-busy', 'true');
    btn.dataset.defaultLabel ||= btn.textContent.trim();
    btn.textContent = 'Sending…';
    try {
      await Utils.apiCall('/contact', 'POST', {
        name: nameVal,
        email: emailVal,
        subject: subjectVal || 'Website contact',
        message: msgVal,
      });
      contactForm.reset();
      Utils.toast('Your message has been sent.', 'success');
    } catch (error) {
      Utils.toast(error.message, 'danger');
    } finally {
      btn.disabled = false;
      btn.innerHTML = '<i class="fa-solid fa-paper-plane me-2" aria-hidden="true"></i>' + btn.dataset.defaultLabel;
      contactForm.removeAttribute('aria-busy');
    }
  });
}

// ===== SMOOTH SCROLL =====
document.querySelectorAll('a[href^="#"]').forEach(anchor => {
  anchor.addEventListener('click', function (e) {
    const href = this.getAttribute('href');
    e.preventDefault();
    // A bare "#" is not a valid selector (querySelector would throw); treat it as "scroll to top".
    if (href === '#') {
      window.scrollTo({ top: 0, behavior: 'smooth' });
      return;
    }
    const target = document.querySelector(href);
    if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
});

// ===== INIT =====
document.addEventListener('DOMContentLoaded', () => {
  if (document.getElementById('binCount') || document.getElementById('stat-bins')) {
    loadPublicStats();
  }
});

// ===== UTILITY FUNCTIONS =====
const Utils = {
  /**
   * Accessible replacement for window.prompt(): a Bootstrap modal with one or more fields.
   * Resolves with { fieldName: value } (trimmed) when confirmed, or null when cancelled/dismissed.
   * Every piece of text is inserted with textContent / attributes (never innerHTML), so values
   * that come from the API cannot inject markup.
   *
   * fields: [{ name, label, type: 'text'|'textarea'|'select'|'time'|..., value, required,
   *            maxLength, placeholder, readOnly, options: [{ value, label }] }]
   */
  dialog({ title, message = '', fields = [], confirmText = 'OK', cancelText = 'Cancel' }) {
    return new Promise(resolve => {
      const h = (tag, props = {}, ...kids) => {
        const node = document.createElement(tag);
        for (const [key, val] of Object.entries(props)) {
          if (key === 'text') node.textContent = val;
          else if (val !== false && val != null) node.setAttribute(key, val === true ? '' : val);
        }
        kids.flat().forEach(kid => node.append(kid));
        return node;
      };

      const uid = `dlg${Date.now()}${Math.floor(Math.random() * 1e6)}`;
      const controls = fields.map((field, index) => {
        const id = `${uid}-${index}`;
        let control;
        if (field.type === 'select') {
          control = h('select', { class: 'form-select', id });
          (field.options || []).forEach(option => {
            const opt = h('option', { value: String(option.value), text: option.label });
            if (String(option.value) === String(field.value ?? '')) opt.selected = true;
            control.append(opt);
          });
        } else if (field.type === 'textarea') {
          control = h('textarea', { class: 'form-control', id, rows: 4, maxlength: field.maxLength, placeholder: field.placeholder, readonly: !!field.readOnly });
          control.value = field.value ?? '';
        } else {
          control = h('input', {
            class: 'form-control', id, type: field.type || 'text',
            maxlength: field.maxLength, placeholder: field.placeholder, readonly: !!field.readOnly,
            autocomplete: field.autocomplete,
          });
          control.value = field.value ?? '';
        }
        if (field.readOnly) control.addEventListener('focus', () => control.select());
        return { field, control, id };
      });

      const confirmBtn = h('button', { type: 'button', class: 'btn btn-success', text: confirmText });
      const cancelBtn = cancelText
        ? h('button', { type: 'button', class: 'btn btn-outline-secondary', 'data-bs-dismiss': 'modal', text: cancelText })
        : null;
      const titleId = `${uid}-title`;

      const root = h('div', { class: 'modal fade', tabindex: '-1', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': titleId },
        h('div', { class: 'modal-dialog modal-dialog-centered' },
          h('div', { class: 'modal-content' },
            h('div', { class: 'modal-header' },
              h('h5', { class: 'modal-title', id: titleId, text: title }),
              h('button', { type: 'button', class: 'btn-close', 'data-bs-dismiss': 'modal', 'aria-label': 'Close' })),
            h('div', { class: 'modal-body' },
              message ? h('p', { class: 'mb-3', text: message }) : [],
              controls.map(({ field, control, id }) => h('div', { class: 'mb-3' },
                h('label', { class: 'form-label', for: id, text: field.label }),
                control,
                h('div', { class: 'invalid-feedback', text: `${field.label} is required.` })))),
            h('div', { class: 'modal-footer' }, cancelBtn ?? [], confirmBtn))));

      const modal = new bootstrap.Modal(root);
      let confirmed = false;

      const submit = () => {
        let firstInvalid = null;
        controls.forEach(({ field, control }) => {
          const invalid = !!field.required && !control.value.trim();
          control.classList.toggle('is-invalid', invalid);
          if (invalid && !firstInvalid) firstInvalid = control;
        });
        if (firstInvalid) { firstInvalid.focus(); return; }
        confirmed = true;
        modal.hide();
      };

      confirmBtn.addEventListener('click', submit);
      root.addEventListener('keydown', e => {
        if (e.key === 'Enter' && !['TEXTAREA', 'BUTTON'].includes(e.target.tagName)) { e.preventDefault(); submit(); }
      });
      root.addEventListener('shown.bs.modal', () => (controls[0]?.control ?? confirmBtn).focus());
      root.addEventListener('hidden.bs.modal', () => {
        // Passwords are returned exactly as typed (leading/trailing spaces can be part of a password).
        const values = Object.fromEntries(controls.map(({ field, control }) => [field.name, field.type === 'password' ? control.value : control.value.trim()]));
        modal.dispose();
        root.remove();
        resolve(confirmed ? values : null);
      });

      document.body.append(root);
      modal.show();
    });
  },

  printTransferReceipt(transfer) {
    const receipt = window.open('', '_blank', 'width=700,height=800');
    if (!receipt) { this.toast('Allow pop-ups to print the receipt.', 'warning'); return; }
    const doc = receipt.document;
    doc.title = `Transfer receipt ${transfer.id}`;
    const heading = doc.createElement('h1');
    heading.textContent = 'Waste transfer receipt';
    doc.body.append(heading);
    const rows = [
      ['Receipt', `WT-${transfer.id}`], ['Delivered', transfer.delivered_at],
      ['Bin', transfer.collection?.bin?.bin_code], ['Center', transfer.disposal_center?.name],
      ['Collector', transfer.collector ? `${transfer.collector.first_name} ${transfer.collector.last_name}` : null],
      ['Collected weight (kg)', transfer.collection_weight_kg ?? transfer.collection?.waste_weight_kg],
      ['Delivered weight (kg)', transfer.weight_kg], ['Notes', transfer.notes],
    ];
    for (const [label, value] of rows) {
      const line = doc.createElement('p');
      line.textContent = `${label}: ${value ?? '—'}`;
      doc.body.append(line);
    }
    receipt.focus();
    receipt.print();
  },

  async confirm({ title = 'Please confirm', message, confirmText = 'Continue', destructive = false }) {
    const root = document.createElement('div');
    root.className = 'modal fade';
    root.tabIndex = -1;
    root.setAttribute('role', 'dialog');
    root.setAttribute('aria-modal', 'true');
    const dialog = document.createElement('div');
    dialog.className = 'modal-dialog modal-dialog-centered';
    const content = document.createElement('div');
    content.className = 'modal-content';
    const header = document.createElement('div'); header.className = 'modal-header';
    const heading = document.createElement('h5'); heading.className = 'modal-title'; heading.id = `confirm-title-${Date.now()}`; heading.textContent = title;
    root.setAttribute('aria-labelledby', heading.id);
    const close = document.createElement('button'); close.type = 'button'; close.className = 'btn-close'; close.setAttribute('data-bs-dismiss', 'modal'); close.setAttribute('aria-label', 'Close');
    header.append(heading, close);
    const body = document.createElement('div'); body.className = 'modal-body'; body.textContent = message;
    const footer = document.createElement('div'); footer.className = 'modal-footer';
    const cancel = document.createElement('button'); cancel.type = 'button'; cancel.className = 'btn btn-outline-secondary'; cancel.setAttribute('data-bs-dismiss', 'modal'); cancel.textContent = 'Cancel';
    const proceed = document.createElement('button'); proceed.type = 'button'; proceed.className = `btn ${destructive ? 'btn-danger' : 'btn-success'}`; proceed.textContent = confirmText;
    footer.append(cancel, proceed); content.append(header, body, footer); dialog.append(content); root.append(dialog); document.body.append(root);
    const modal = new bootstrap.Modal(root); let accepted = false;
    proceed.addEventListener('click', () => { accepted = true; modal.hide(); });
    return new Promise(resolve => {
      root.addEventListener('hidden.bs.modal', () => { modal.dispose(); root.remove(); resolve(accepted); }, { once: true });
      root.addEventListener('shown.bs.modal', () => proceed.focus(), { once: true });
      modal.show();
    });
  },

  /** Edit own name and phone (zone and role stay administrator-controlled). */
  async editProfile() {
    const current = this.getUser();
    if (!current) return;

    const input = await this.dialog({
      title: 'Edit profile',
      fields: [
        { name: 'first_name', label: 'First name', value: current.first_name || '', required: true, maxLength: 100, autocomplete: 'given-name' },
        { name: 'last_name', label: 'Last name', value: current.last_name || '', required: true, maxLength: 100, autocomplete: 'family-name' },
        { name: 'phone', label: 'Phone (+2519… or 09…)', value: current.phone || '', maxLength: 20, placeholder: '+251 9XX XXX XXX', type: 'tel', autocomplete: 'tel' },
      ],
      confirmText: 'Save',
    });
    if (!input) return;

    try {
      const res = await this.apiCall('/auth/profile', 'PUT', {
        first_name: input.first_name,
        last_name: input.last_name,
        phone: input.phone || null,
      });
      this.setUser(res.user, !!localStorage.getItem('swk_user'));
      window.dispatchEvent(new CustomEvent('swk:profile-updated', { detail: res.user }));
      this.toast('Profile updated.');
    } catch (err) {
      this.toast(err.message, 'danger');
    }
  },

  /** Change own password. Other devices are signed out by the server. */
  async changePassword() {
    let message = 'Use at least 8 characters with letters and numbers. Other devices will be signed out.';
    for (; ;) {
      const input = await this.dialog({
        title: 'Change password',
        message,
        fields: [
          { name: 'current_password', label: 'Current password', type: 'password', required: true, autocomplete: 'current-password' },
          { name: 'password', label: 'New password', type: 'password', required: true, autocomplete: 'new-password' },
          { name: 'password_confirmation', label: 'Confirm new password', type: 'password', required: true, autocomplete: 'new-password' },
        ],
        confirmText: 'Change password',
      });
      if (!input) return;

      if (input.password !== input.password_confirmation) {
        message = 'The new passwords do not match. Please try again.';
        continue;
      }

      try {
        await this.apiCall('/auth/password', 'PUT', input);
        this.toast('Password changed. Other devices have been signed out.');
        return;
      } catch (err) {
        // Show the reason (wrong current password, too weak…) and let the user try again.
        message = err.message;
      }
    }
  },

  /**
   * Report photos are private: they are only served by GET /reports/{id}/photo to authorised
   * users. An <img src> cannot send the bearer token, so fetch the bytes and show a blob URL.
   */
  async loadReportPhoto(reportId, imgEl) {
    try {
      const res = await fetch(`${API_BASE}/reports/${encodeURIComponent(reportId)}/photo`, {
        headers: { 'Authorization': `Bearer ${this.getToken()}`, 'Accept': 'image/*' },
      });
      if (!res.ok) throw new Error('Photo unavailable');
      if (imgEl.dataset.photoObjectUrl) URL.revokeObjectURL(imgEl.dataset.photoObjectUrl);
      const objectUrl = URL.createObjectURL(await res.blob());
      imgEl.dataset.photoObjectUrl = objectUrl;
      imgEl.src = objectUrl;
      return true;
    } catch {
      if (imgEl.dataset.photoObjectUrl) URL.revokeObjectURL(imgEl.dataset.photoObjectUrl);
      delete imgEl.dataset.photoObjectUrl;
      const note = document.createElement('small');
      note.className = 'text-muted';
      note.textContent = typeof I18n !== 'undefined' ? I18n.t('report.photo.unavailable') : 'Photo unavailable';
      imgEl.replaceWith(note);
      return false;
    }
  },

  releaseReportPhoto(imgEl) {
    if (!imgEl) return;
    if (imgEl.dataset.photoObjectUrl) URL.revokeObjectURL(imgEl.dataset.photoObjectUrl);
    delete imgEl.dataset.photoObjectUrl;
    imgEl.removeAttribute('src');
  },

  escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, character => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[character]));
  },

  // Show toast notification
  toast(message, type = 'success') {
    const toastEl = document.createElement('div');
    // Sanitize message to prevent XSS via toast content
    const safe = document.createElement('span');
    safe.textContent = message;
    toastEl.className = `toast align-items-center text-white bg-${type} border-0 show position-fixed bottom-0 end-0 m-3`;
    toastEl.style.zIndex = '9999';
    toastEl.innerHTML = `
      <div class="d-flex">
        <div class="toast-body"></div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" aria-label="Close"></button>
      </div>`;
    toastEl.querySelector('.toast-body').textContent = message;
    toastEl.querySelector('.btn-close').addEventListener('click', () => toastEl.remove());
    document.body.appendChild(toastEl);
    setTimeout(() => toastEl.remove(), 4000);
  },

  /**
   * Render localized pagination controls after `after` for a Laravel paginator
   * payload. `onPage(page)` is invoked with the requested page number.
   */
  pagination({ after, page, lastPage, onPage }) {
    if (! (after instanceof Element) || typeof onPage !== 'function') return;
    const parent = after.parentElement;
    if (!parent) return;
    parent.querySelectorAll(':scope > .swk-pagination').forEach(node => node.remove());
    const currentPage = Math.max(Number(page) || 1, 1);
    const totalPages = Math.max(Number(lastPage) || 1, 1);
    if (totalPages <= 1) return;

    const label = (key, fallback) => (typeof I18n !== 'undefined' ? I18n.t(key) : fallback);
    const nav = document.createElement('nav');
    nav.className = 'swk-pagination d-flex align-items-center justify-content-center gap-2 mt-3';
    nav.setAttribute('aria-label', label('pagination.aria', 'Pagination'));

    const info = document.createElement('small');
    info.className = 'text-muted';
    info.textContent = label('pagination.page_info', 'Page {page} of {last}')
      .replace('{page}', String(currentPage)).replace('{last}', String(totalPages));

    const step = (key, fallback, target, disabled) => {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'btn btn-sm btn-outline-secondary';
      button.textContent = label(key, fallback);
      button.disabled = disabled;
      button.addEventListener('click', () => onPage(target));
      return button;
    };

    nav.append(
      info,
      step('pagination.previous', 'Previous', currentPage - 1, currentPage <= 1),
      step('pagination.next', 'Next', currentPage + 1, currentPage >= totalPages),
    );
    after.after(nav);
  },

  // Format date
  formatDate(dateStr) {
    return new Date(dateStr).toLocaleDateString('en-ET', {
      year: 'numeric', month: 'short', day: 'numeric'
    });
  },

  // API authentication uses Sanctum bearer tokens. The API does not authenticate
  // from browser cookies; tokens are capped at eight hours server-side.

  _memToken: null,

  getToken() {
    if (this._memToken) return this._memToken;
    // sessionStorage first (non-persistent), then localStorage (remember me)
    const t = sessionStorage.getItem('swk_token') || localStorage.getItem('swk_token');
    if (t) this._memToken = t;
    return t;
  },

  /**
   * Store the token.
   *
   * @param {string}  token    - Bearer token from the login response.
   * @param {boolean} remember - true  → localStorage  (survives browser restart)
   *                             false → sessionStorage (cleared when tab closes)
   *
   */
  setToken(token, remember = false) {   // default is false — sessionStorage
    this._memToken = token;
    if (remember) {
      localStorage.setItem('swk_token', token);
      sessionStorage.removeItem('swk_token');
    } else {
      sessionStorage.setItem('swk_token', token);
      localStorage.removeItem('swk_token');
    }
  },

  // Get user info — only non-sensitive metadata (name, role, zone).
  // Never store the token or password here.
  getUser() {
    const raw = sessionStorage.getItem('swk_user') || localStorage.getItem('swk_user');
    if (!raw) return null;
    try {
      return JSON.parse(raw);
    } catch {
      return null;
    }
  },

  // Store user metadata only (no credentials).
  // Uses same persistence tier as the token.
  setUser(user, remember = false) {
    // Store only the fields the UI needs; never email, phone, or other PII
    const safe = {
      id: user.id,
      name: user.name,
      role: user.role,
      zone: user.zone,
      // first_name kept for display purposes in dashboard headers
      first_name: user.first_name,
      last_name: user.last_name,
    };
    const val = JSON.stringify(safe);
    if (remember) {
      localStorage.setItem('swk_user', val);
      sessionStorage.removeItem('swk_user');
    } else {
      sessionStorage.setItem('swk_user', val);
      localStorage.removeItem('swk_user');
    }
  },

  // Clear all auth data — called on logout and on 401 responses.
  clearAuth() {
    this._memToken = null;
    ['swk_token', 'swk_user'].forEach(k => {
      localStorage.removeItem(k);
      sessionStorage.removeItem(k);
    });
  },

  /**
   * API call helper.
   *
   * Requests authenticate with the Authorization bearer header. On 401, stored
   * auth data is cleared so an expired token cannot be reused.
   */
  async apiCall(endpoint, method = 'GET', data = null) {
    const headers = {
      'Content-Type': 'application/json',
      'Accept': 'application/json',
    };

    const token = this.getToken();
    if (token) headers['Authorization'] = `Bearer ${token}`;

    const options = {
      method,
      headers,
    };
    if (data !== null && data !== undefined) {
      if (data instanceof FormData) {
        delete headers['Content-Type'];
        options.body = data;
      } else {
        options.body = JSON.stringify(data);
      }
    }

    let res;
    let responseText;
    try {
      res = await fetch(`${API_BASE}${endpoint}`, options);
      responseText = await res.text();
    } catch {
      const err = new Error('Cannot connect to SmartWaste. Check your internet connection and try again.');
      err.kind = 'network';
      throw err;
    }

    let json = null;
    if (responseText) {
      try { json = JSON.parse(responseText); } catch { json = null; }
    }

    if (!res.ok) {
      let kind = 'request';
      let message = 'The request could not be completed. Please try again.';
      if (res.status === 401) {
        kind = 'authentication';
        message = 'Your session has expired. Please sign in again.';
      } else if (res.status === 403) {
        kind = 'authorization';
        message = endpoint.includes('/auth/login')
          ? 'Your account is awaiting administrator approval or is inactive.'
          : (json?.message || 'You do not have permission to perform this action.');
      } else if (res.status === 422) {
        kind = 'validation';
        const firstError = Object.values(json?.errors || {}).flat().find(value => typeof value === 'string');
        // Business-rule rejections ("route is not active", "no registered zone"…) carry no field errors,
        // only a message — show it instead of a generic text.
        message = firstError || json?.message || 'Please review the information and correct any invalid fields.';
      } else if (res.status === 409) {
        kind = 'conflict';
        message = json?.message || 'This action conflicts with the current state. Refresh and try again.';
      } else if (res.status === 404) {
        kind = 'not_found';
        message = 'The requested item could not be found.';
      } else if (res.status === 429) {
        kind = 'rate_limit';
        message = 'Too many requests. Wait a moment and try again.';
      } else if (res.status >= 500) {
        kind = 'server';
        message = json?.message || 'The server could not complete your request. Try again later.';
      }

      const err = new Error(message);
      err.status = res.status;
      err.kind = kind;
      err.code = json?.code || null;
      err.details = json?.capacity || json || null;
      err.errors = json?.errors || null;
      err.retryAfter = res.headers.get('Retry-After');

      if (res.status === 401) {
        this.clearAuth();
        // Failed sign-in or registration should be shown on that form, not redirected.
        if (!endpoint.includes('/auth/login') && !endpoint.includes('/auth/register')
          && !window.location.pathname.endsWith('login.html')) {
          window.location.href = 'login.html';
        }
      }

      throw err;
    }

    return json;
  },

  async downloadFile(endpoint, filename) {
    const headers = { Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/json' };
    const token = this.getToken();
    if (token) headers.Authorization = `Bearer ${token}`;
    let response;
    try {
      response = await fetch(`${API_BASE}${endpoint}`, { headers });
    } catch {
      throw new Error('Cannot connect to SmartWaste. Check your internet connection and try again.');
    }
    if (!response.ok) {
      let body = {};
      try { body = await response.json(); } catch { /* use fallback below */ }
      if (response.status === 401) {
        this.clearAuth();
        if (!window.location.pathname.endsWith('login.html')) window.location.href = 'login.html';
      }
      const message = body.message || body.errors && Object.values(body.errors).flat()[0]
        || `The download failed (HTTP ${response.status}).`;
      throw new Error(message);
    }
    const blob = await response.blob();
    const objectUrl = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = objectUrl;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
  }
};

window.Utils = Utils;

// Any element with data-profile-edit / data-password-change opens the matching dialog (works for
// elements added later too, so each dashboard only needs the markup).
document.addEventListener('click', event => {
  const edit = event.target.closest('[data-profile-edit]');
  if (edit) { event.preventDefault(); Utils.editProfile(); return; }
  const password = event.target.closest('[data-password-change]');
  if (password) { event.preventDefault(); Utils.changePassword(); }
});

// Register the app shell on every page that loads the shared application code.
if ('serviceWorker' in navigator && window.isSecureContext && document.currentScript?.src) {
  const workerUrl = new URL('../sw.js', document.currentScript.src);
  const scope = new URL('../', document.currentScript.src).href;
  const startUpdates = async () => {
    try {
      const registration = await navigator.serviceWorker.register(workerUrl, { scope });
      let hadController = Boolean(navigator.serviceWorker.controller);
      let reloadRequested = false;
      let banner;
      const showUpdate = (alreadyActive = false) => {
        if (banner) return;
        banner = document.createElement('div');
        banner.className = 'swk-update-banner';
        banner.setAttribute('role', 'status');
        const message = document.createElement('span');
        message.textContent = typeof I18n !== 'undefined'
          ? I18n.t('update.banner_message')
          : 'A new SmartWaste version is available. Save your work before updating.';
        const update = document.createElement('button');
        update.type = 'button';
        update.className = 'btn btn-light btn-sm';
        update.textContent = typeof I18n !== 'undefined' ? I18n.t('update.now') : 'Update now';
        update.addEventListener('click', () => {
          if (alreadyActive || !registration.waiting) {
            window.location.reload();
            return;
          }
          reloadRequested = true;
          update.disabled = true;
          update.textContent = typeof I18n !== 'undefined' ? I18n.t('update.updating') : 'Updating…';
          registration.waiting.postMessage({ type: 'ACTIVATE_UPDATE' });
        });
        const later = document.createElement('button');
        later.type = 'button';
        later.className = 'btn btn-outline-light btn-sm';
        later.textContent = typeof I18n !== 'undefined' ? I18n.t('update.later') : 'Later';
        later.addEventListener('click', () => { banner.remove(); banner = null; });
        banner.append(message, update, later);
        document.body.append(banner);
      };
      if (registration.waiting && hadController) showUpdate();
      registration.addEventListener('updatefound', () => {
        const worker = registration.installing;
        worker?.addEventListener('statechange', () => {
          if (worker.state === 'installed' && navigator.serviceWorker.controller) showUpdate();
        });
      });
      navigator.serviceWorker.addEventListener('controllerchange', () => {
        if (reloadRequested) {
          window.location.reload();
        } else if (hadController) {
          showUpdate(true);
        }
        hadController = true;
      });
      let lastCheck = 0;
      const check = () => {
        if (!navigator.onLine || Date.now() - lastCheck < 300000) return;
        lastCheck = Date.now();
        registration.update().catch(() => { });
      };
      window.addEventListener('online', check);
      document.addEventListener('visibilitychange', () => { if (!document.hidden) check(); });
    } catch (error) {
      console.warn('Offline application installation is unavailable.', error);
    }
  };
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', startUpdates, { once: true });
  else startUpdates();
}
