(() => {
  'use strict';

  const body = document.body;
  const isAuthenticated = body.dataset.authenticated === 'true';
  const page = body.dataset.page || 'registry';
  const state = { csrf: '', applications: [], applicationQuery: '', applicationStatus: 'all', dashboard: null, editingId: null, restoringApplicationId: null, users: [], editingUserId: null, employeeResults: [], selectedEmployee: null };
  const $ = (selector) => document.querySelector(selector);
  const actionIcons = {
    edit: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m4 16-.8 4.8L8 20l11.5-11.5a2.1 2.1 0 0 0-3-3L5 17zM14.5 7.5l2 2"/></svg>',
    copy: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 0 0-1-1H5a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h3"/></svg>',
    rotate: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 11a8 8 0 0 0-14.8-3L3 11M3 5v6h6M4 13a8 8 0 0 0 14.8 3L21 13m0 6v-6h-6"/></svg>',
  };

  const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

  const formatNumber = (value) => new Intl.NumberFormat('id-ID').format(Number(value || 0));

  const parseWibDate = (value) => {
    const normalized = String(value).trim().replace(' ', 'T');
    return new Date(/(?:Z|[+-]\d{2}:?\d{2})$/i.test(normalized) ? normalized : `${normalized}+07:00`);
  };
  const wibDateTimeFormat = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
    timeZone: 'Asia/Jakarta',
  });
  const wibDayFormat = new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    timeZone: 'Asia/Jakarta',
  });

  const formatDate = (value, fallback = 'Belum ada hit') => {
    if (!value) return fallback;
    const date = parseWibDate(value);
    if (Number.isNaN(date.getTime())) return String(value);
    return `${wibDateTimeFormat.format(date)} WIB`;
  };

  const formatDay = (value) => {
    const date = parseWibDate(`${value}T00:00:00`);
    if (Number.isNaN(date.getTime())) return value;
    return wibDayFormat.format(date);
  };

  const showMessage = (message, tone = 'error') => {
    const notice = $('#global-notice');
    if (!notice) return;
    notice.textContent = message;
    notice.dataset.tone = tone;
    notice.hidden = false;
    window.setTimeout(() => { notice.hidden = true; }, 5000);
  };

  const copyText = async (text) => {
    if (navigator.clipboard && window.isSecureContext) {
      try {
        await navigator.clipboard.writeText(text);
        return;
      } catch {
        // Fall back when browser clipboard permissions reject the async API.
      }
    }

    const textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', '');
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.focus();
    textarea.select();

    try {
      if (!document.execCommand('copy')) throw new Error('Clipboard tidak tersedia.');
    } finally {
      textarea.remove();
    }
  };

  const stageDocsCredentials = (appCode, token) => {
    const app = String(appCode || '').trim();
    const value = String(token || '').trim();
    if (!app || !value) return false;
    try {
      sessionStorage.setItem('bkk_api_docs_prefill', JSON.stringify({ app, token: value }));
      return true;
    } catch {
      return false;
    }
  };

  const stageCurrentTokenForDocs = () => stageDocsCredentials(
    $('#token-app-code')?.textContent,
    $('#new-token')?.textContent,
  );

  const request = async (action, options = {}) => {
    const { query, ...fetchOptions } = options;
    const route = (() => {
      if (action === 'dashboard') return `api/dashboard/${encodeURIComponent(String(query?.page || 'registry'))}`;
      if (action === 'employee-search') return `api/employee-search/${encodeURIComponent(String(query?.q || ''))}`;
      if (action === 'users') return 'api/users';
      if (action === 'login') return 'api/login';
      if (action === 'logout') return 'api/logout';
      if (action === 'create') return 'api/applications';
      if (action === 'update') return 'api/applications/update';
      if (action === 'rotate') return 'api/applications/rotate';
      if (action === 'reveal') return 'api/applications/reveal';
      if (action === 'restore-token') return 'api/applications/restore-token';
      if (action === 'user-create') return 'api/users/create';
      if (action === 'user-update') return 'api/users/update';
      return `api/${encodeURIComponent(action)}`;
    })();
    const headers = {
      Accept: 'application/json',
      ...(fetchOptions.body ? { 'Content-Type': 'application/json' } : {}),
      ...(state.csrf ? { 'X-CSRF-Token': state.csrf } : {}),
      ...(fetchOptions.headers || {}),
    };
    const response = await fetch(route, {
      credentials: 'same-origin',
      ...fetchOptions,
      headers,
    });
    const payload = await response.json().catch(() => ({ message: 'Response server tidak valid.' }));
    if (!response.ok) {
      if (response.status === 401) window.location.reload();
      const error = new Error(payload.message || 'Permintaan gagal.');
      error.status = response.status;
      throw error;
    }
    return payload;
  };

  const renderMetrics = (summary) => {
    const target = $('#metrics');
    if (!target || !summary || summary.total_applications === undefined) return;
    const metrics = page === 'overview'
      ? [
        ['Aplikasi terdaftar', summary.total_applications, 'Semua registry yang tersimpan', 'neutral'],
        ['Aplikasi aktif', summary.active_applications, 'Aktif dan belum kedaluwarsa', 'success'],
        ['Perlu perhatian', summary.inactive_applications, 'Nonaktif atau kedaluwarsa', 'warning'],
        ['Hit hari ini', summary.hits_today, 'Request dengan app token valid', 'info'],
      ]
      : [
        ['Aplikasi terdaftar', summary.total_applications, 'Semua registry yang tersimpan', 'neutral'],
        ['Aplikasi aktif', summary.active_applications, 'Aktif dan belum kedaluwarsa', 'success'],
        ['Hit hari ini', summary.hits_today, 'Request dengan app token valid', 'info'],
      ];
    target.innerHTML = metrics.map(([label, value, note]) => `
      <article class="metric-card">
        <p>${escapeHtml(label)}</p>
        <strong>${escapeHtml(formatNumber(value))}</strong>
        <span>${escapeHtml(note)}</span>
      </article>
    `).join('');
  };

  const statusLabel = { active: 'Aktif', inactive: 'Nonaktif', expired: 'Kedaluwarsa' };

  const renderApplications = (applications) => {
    const target = $('#applications-body');
    if (!target) return;
    const canManage = body.dataset.canManage === 'true';
    const query = state.applicationQuery.trim().toLowerCase();
    const filtered = applications.filter((application) => {
      const matchesQuery = !query || `${application.app_name} ${application.app_code}`.toLowerCase().includes(query);
      const matchesStatus = state.applicationStatus === 'all' || application.status === state.applicationStatus;
      return matchesQuery && matchesStatus;
    });
    const resultCount = $('#application-result-count');
    if (resultCount) resultCount.textContent = `${formatNumber(filtered.length)} dari ${formatNumber(applications.length)} aplikasi`;
    if (!filtered.length) {
      target.innerHTML = applications.length
        ? '<tr><td colspan="6" class="table-state">Tidak ada aplikasi yang cocok dengan filter saat ini.</td></tr>'
        : '<tr><td colspan="6" class="table-state">Belum ada aplikasi. Tambahkan registry pertama untuk mulai memakai SSO.</td></tr>';
      return;
    }

    target.innerHTML = filtered.map((application) => `
      <tr>
        <th scope="row">
          <span class="app-name">${escapeHtml(application.app_name)}</span>
          <span class="app-code">${escapeHtml(application.app_code)}</span>
        </th>
        <td><span class="status status-${escapeHtml(application.status)}">${escapeHtml(statusLabel[application.status] || application.status)}</span></td>
        <td>${escapeHtml(formatDate(application.expires_at, 'Tidak dibatasi'))}</td>
        <td><strong>${escapeHtml(formatNumber(application.hits_7d))}</strong></td>
        <td>${escapeHtml(formatDate(application.last_used_at))}</td>
        <td class="row-actions">${canManage ? `
          <button class="table-action" data-action="edit" data-id="${escapeHtml(application.id)}" type="button" title="Edit aplikasi" aria-label="Edit aplikasi">${actionIcons.edit}</button>
          <button class="table-action" data-action="copy-token" data-id="${escapeHtml(application.id)}" type="button" title="${application.token_copy_available ? 'Salin token' : 'Pulihkan token aktif lalu salin'}" aria-label="${application.token_copy_available ? 'Salin token' : 'Pulihkan dan salin token'}">${actionIcons.copy}</button>
          <button class="table-action" data-action="rotate" data-id="${escapeHtml(application.id)}" type="button" title="Rotasi token" aria-label="Rotasi token">${actionIcons.rotate}</button>
        ` : '<span class="field-help">Read only</span>'}</td>
      </tr>
    `).join('');
  };

  const bindApplicationFilter = () => {
    const wrapper = $('.application-filter');
    const trigger = $('#application-status-trigger');
    const menu = $('#application-status-menu');
    const nativeSelect = $('#application-status-filter');
    const label = $('#application-status-label');
    if (!wrapper || !trigger || !menu || !nativeSelect || !label) return;

    const closeMenu = () => {
      menu.hidden = true;
      trigger.setAttribute('aria-expanded', 'false');
    };

    trigger.addEventListener('click', (event) => {
      event.stopPropagation();
      const isOpen = !menu.hidden;
      menu.hidden = isOpen;
      trigger.setAttribute('aria-expanded', String(!isOpen));
    });

    menu.addEventListener('click', (event) => {
      const option = event.target.closest('button[data-status]');
      if (!option) return;
      const value = option.dataset.status || 'all';
      nativeSelect.value = value;
      state.applicationStatus = value;
      label.textContent = option.textContent.trim();
      menu.querySelectorAll('button[data-status]').forEach((item) => {
        item.setAttribute('aria-selected', String(item === option));
      });
      closeMenu();
      renderApplications(state.applications);
    });

    document.addEventListener('click', (event) => {
      if (!wrapper.contains(event.target)) closeMenu();
    });

    trigger.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') closeMenu();
    });
  };

  const renderRecentHits = (hits) => {
    const target = $('#recent-hits');
    if (!target) return;
    if (!hits.length) {
      target.innerHTML = '<p class="table-state">Belum ada hit tercatat. Request valid akan muncul di sini.</p>';
      return;
    }

    target.innerHTML = hits.map((hit) => `
      <article class="activity-item">
        <div class="activity-topline">
          <strong>${escapeHtml(hit.app_code)}</strong>
          <span class="status status-${hit.status_code >= 400 ? 'inactive' : 'active'}">${escapeHtml(hit.status_code)}</span>
        </div>
        <code>${escapeHtml(hit.request_method)} ${escapeHtml(hit.request_path)}</code>
        <time datetime="${escapeHtml(hit.created_at)}">${escapeHtml(formatDate(hit.created_at))}</time>
      </article>
    `).join('');
  };

  const renderDailyHits = (daily) => {
    const target = $('#daily-hits');
    if (!target) return;
    if (!daily.length) {
      target.innerHTML = '<p class="table-state">Belum ada data hit untuk direkap.</p>';
      return;
    }

    const maximum = Math.max(...daily.map((item) => Number(item.hits || 0)), 1);
    target.innerHTML = daily.map((item) => {
      const hits = Number(item.hits || 0);
      const failures = Number(item.failures || 0);
      return `
        <div class="daily-row">
          <span class="daily-date">${escapeHtml(formatDay(item.day))}</span>
          <progress class="daily-bar" max="${maximum}" value="${hits}" aria-label="${escapeHtml(`${hits} hit, ${failures} error pada ${item.day}`)}">${hits}</progress>
          <span class="daily-value">${escapeHtml(formatNumber(hits))}</span>
          <span class="daily-error">${escapeHtml(formatNumber(failures))} error</span>
        </div>
      `;
    }).join('');
  };

  const loadDashboard = async () => {
    try {
      const payload = await request('dashboard', { query: { page } });
      state.dashboard = payload.data || {};
      state.csrf = payload.data?.csrf_token || state.csrf;
      state.applications = payload.data?.applications || [];
      if (payload.data?.summary) renderMetrics(payload.data.summary);
      if (Array.isArray(payload.data?.applications)) renderApplications(state.applications);
      if (Array.isArray(payload.data?.recent_hits)) renderRecentHits(payload.data.recent_hits);
      if (Array.isArray(payload.data?.summary?.daily_hits)) renderDailyHits(payload.data.summary.daily_hits);
    } catch (error) {
      showMessage(error.message);
      if ($('#applications-body')) $('#applications-body').innerHTML = '<tr><td colspan="6" class="table-state">Data gagal dimuat. Periksa koneksi database lalu coba muat ulang.</td></tr>';
    }
  };

  const openApplicationDialog = (application = null) => {
    state.editingId = application ? Number(application.id) : null;
    $('#application-dialog-title').textContent = application ? 'Edit aplikasi' : 'Tambah aplikasi';
    $('#application-code').value = application?.app_code || '';
    $('#application-code').disabled = Boolean(application);
    $('#application-name').value = application?.app_name || '';
    $('#application-expiry').value = application?.expires_at ? String(application.expires_at).replace(' ', 'T').slice(0, 16) : '';
    $('#application-active').checked = application ? Boolean(application.is_active) : true;
    updateApplicationCodeHint();
    $('#application-error').hidden = true;
    $('#application-dialog').showModal();
    window.setTimeout(() => $('#application-name').focus(), 0);
  };

  const duplicateApplication = () => {
    const code = $('#application-code')?.value.trim().toLowerCase();
    if (!code) return null;
    return state.applications.find((application) => (
      application.app_code.toLowerCase() === code
      && Number(application.id) !== Number(state.editingId || 0)
    )) || null;
  };

  const updateApplicationCodeHint = () => {
    const target = $('#application-duplicate-note');
    if (!target) return;
    const duplicate = duplicateApplication();
    target.textContent = duplicate
      ? `Kode ${duplicate.app_code} sudah terdaftar sebagai ${duplicate.app_name}. Gunakan kode lain atau edit registry yang ada.`
      : '';
    target.hidden = !duplicate;
  };

  const closeDialog = (dialog) => {
    if (dialog?.open) dialog.close();
  };

  const requestConfirmation = ({ title, message, confirmLabel = 'Lanjutkan' }) => new Promise((resolve) => {
    const dialog = $('#confirm-dialog');
    const form = $('#confirm-form');
    const action = $('#confirm-action');
    if (!dialog || !form || !action) {
      resolve(false);
      return;
    }

    let settled = false;
    const settle = (value) => {
      if (settled) return;
      settled = true;
      dialog.removeEventListener('close', onClose);
      resolve(value);
    };
    const onClose = () => settle(dialog.returnValue === 'confirm');

    $('#confirm-dialog-title').textContent = title;
    $('#confirm-dialog-message').textContent = message;
    action.textContent = confirmLabel;
    dialog.returnValue = 'cancel';
    dialog.addEventListener('close', onClose);
    dialog.showModal();
    window.setTimeout(() => action.focus(), 0);
  });

  const bindDismissibleUi = () => {
    const closeDetailsExcept = (except = null) => {
      document.querySelectorAll('details[open]').forEach((details) => {
        if (details !== except) details.removeAttribute('open');
      });
    };

    document.addEventListener('click', (event) => {
      const clickedDetails = event.target.closest?.('details') || null;
      closeDetailsExcept(clickedDetails);

      const dialog = event.target.closest?.('dialog') || null;
      if (dialog && event.target === dialog) closeDialog(dialog);
    });

    document.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape') return;
      closeDetailsExcept();
      document.querySelectorAll('dialog[open]').forEach((dialog) => closeDialog(dialog));
    });

    document.querySelectorAll('dialog').forEach((dialog) => {
      dialog.addEventListener('click', (event) => {
        if (event.target === dialog) closeDialog(dialog);
      });
    });
  };

  const clearTokenDialog = () => {
    $('#token-app-name').textContent = '';
    $('#token-app-code').textContent = '';
    $('#credential-snippet').textContent = '';
    $('#new-token').textContent = '';
    $('#token-storage-note').textContent = '';
  };

  const showToken = (data) => {
    const token = String(data?.token || '');
    const application = data?.application || {};
    const appCode = String(application.app_code || '');
    const appName = String(application.app_name || appCode);
    const credentialSnippet = `App: ${appCode}\nX-App-Token: ${token}`;
    $('#token-app-name').textContent = appName;
    $('#token-app-code').textContent = appCode;
    $('#credential-snippet').textContent = credentialSnippet;
    $('#new-token').textContent = token;
    $('#token-storage-note').textContent = data?.token_saved === false
      ? 'Vault belum siap. Salin token dari dialog ini sekarang; token tidak bisa diambil ulang setelah dialog ditutup.'
      : 'Token tersimpan di vault dan dapat disalin kembali dari tabel Registry.';
    $('#token-error').hidden = true;
    $('#token-dialog').showModal();
    window.setTimeout(() => $('#done-token').focus(), 0);
  };

  const saveApplication = async () => {
    const errorTarget = $('#application-error');
    errorTarget.hidden = true;
    if (duplicateApplication()) {
      errorTarget.textContent = 'Kode aplikasi sudah terdaftar. Periksa registry atau gunakan kode lain.';
      errorTarget.hidden = false;
      return;
    }
    const payload = {
      app_code: $('#application-code').value.trim(),
      app_name: $('#application-name').value.trim(),
      expires_at: $('#application-expiry').value,
      is_active: $('#application-active').checked,
    };
    const action = state.editingId ? 'update' : 'create';
    if (state.editingId) payload.id = state.editingId;

    try {
      const response = await request(action, { method: 'POST', body: JSON.stringify(payload) });
      closeDialog($('#application-dialog'));
      if (response.data?.token) showToken(response.data);
      showMessage(
        response.data?.token_saved === false
          ? 'Token dibuat. Salin dari dialog sekarang; vault belum siap untuk penyalinan ulang.'
          : response.message,
        'success',
      );
      await loadDashboard();
    } catch (error) {
      errorTarget.textContent = error.message;
      errorTarget.hidden = false;
    }
  };

  const rotateApplication = async (id) => {
    const application = state.applications.find((item) => Number(item.id) === Number(id));
    if (!application) return;
    const confirmed = await requestConfirmation({
      title: `Rotasi token ${application.app_code}`,
      message: 'Token lama akan langsung tidak berlaku. Aplikasi pemanggil harus segera memakai token baru.',
      confirmLabel: 'Rotasi token',
    });
    if (!confirmed) return;

    try {
      const response = await request('rotate', { method: 'POST', body: JSON.stringify({ id: Number(id) }) });
      showToken(response.data);
      showMessage(
        response.data?.token_saved === false
          ? 'Token baru aktif. Vault belum siap; perbarui aplikasi pemanggil dengan token dari dialog sekarang.'
          : response.message,
        'success',
      );
      await loadDashboard();
    } catch (error) {
      showMessage(error.message);
    }
  };

  const copyApplicationToken = async (id) => {
    const application = state.applications.find((item) => Number(item.id) === Number(id));
    if (!application) return;
    if (!application.token_copy_available) {
      openRestoreTokenDialog(application);
      return;
    }

    try {
      let response;
      for (let attempt = 0; attempt < 2; attempt += 1) {
        try {
          response = await request('reveal', {
            method: 'POST',
            body: JSON.stringify({ id: Number(id) }),
          });
          break;
        } catch (error) {
          const transient = !error.status || error.status >= 500;
          if (!transient || attempt === 1) throw error;
          await new Promise((resolve) => window.setTimeout(resolve, 250));
        }
      }
      const token = String(response.data?.token || '');
      if (!token) throw new Error('Server tidak mengembalikan token.');
      const docsPrefilled = stageDocsCredentials(application.app_code, token);
      try {
        await copyText(token);
      } catch {
        showToken({ ...response.data, token_saved: true });
        $('#token-error').textContent = 'Salin otomatis ditolak browser. Token tetap tersedia di dialog ini; klik Salin token atau pilih teks lalu salin manual.';
        $('#token-error').hidden = false;
        return;
      }
      showMessage(
        docsPrefilled
          ? `Token ${application.app_code} tersalin; App dan token siap dipakai di docs.`
          : `Token ${application.app_code} tersalin, tetapi sesi browser tidak bisa menyiapkan docs otomatis.`,
        'success',
      );
    } catch (error) {
      const vaultRecoveryAvailable = error.status === 422 && error.message.includes('Token belum tersimpan di vault');
      const keyRecoveryAvailable = error.status === 503 && error.message.includes('Kunci untuk token tersimpan tidak tersedia');
      if (vaultRecoveryAvailable || keyRecoveryAvailable) {
        openRestoreTokenDialog(application);
        return;
      }
      showMessage(error.message || 'Token tidak dapat disalin.');
    }
  };

  const openRestoreTokenDialog = (application) => {
    state.restoringApplicationId = Number(application.id);
    $('#restore-token-app-name').textContent = application.app_name || application.app_code;
    $('#restore-token-app-code').textContent = application.app_code;
    $('#restore-token-value').value = '';
    $('#restore-token-error').hidden = true;
    $('#restore-token-error').textContent = '';
    $('#save-restore-token').disabled = false;
    $('#restore-token-dialog').showModal();
    window.setTimeout(() => $('#restore-token-value').focus(), 0);
  };

  const clearRestoreTokenDialog = () => {
    $('#restore-token-value').value = '';
    $('#restore-token-app-name').textContent = '';
    $('#restore-token-app-code').textContent = '';
    $('#restore-token-error').textContent = '';
    $('#restore-token-error').hidden = true;
    state.restoringApplicationId = null;
  };

  const restoreApplicationToken = async (event) => {
    event.preventDefault();
    const id = state.restoringApplicationId;
    const token = $('#restore-token-value').value;
    const errorTarget = $('#restore-token-error');
    const submit = $('#save-restore-token');
    errorTarget.hidden = true;
    if (!id || !token) {
      errorTarget.textContent = 'Masukkan token aktif aplikasi.';
      errorTarget.hidden = false;
      return;
    }

    submit.disabled = true;
    try {
      const response = await request('restore-token', {
        method: 'POST',
        body: JSON.stringify({ id, token }),
      });
      const data = response.data || {};
      const application = data.application || state.applications.find((item) => Number(item.id) === id);
      const copiedToken = String(data.token || token);
      const docsPrefilled = stageDocsCredentials(application?.app_code, copiedToken);
      const storedApplication = state.applications.find((item) => Number(item.id) === id);
      if (storedApplication) {
        storedApplication.token_copy_available = true;
        renderApplications(state.applications);
      }
      closeDialog($('#restore-token-dialog'));
      try {
        await copyText(copiedToken);
        showMessage(
          docsPrefilled
            ? `Token ${application?.app_code || ''} tersimpan dan tersalin; App dan token siap dipakai di docs.`
            : 'Token aktif tersimpan di vault dan tersalin.',
          'success',
        );
      } catch {
        showToken({ application, token: copiedToken, token_saved: true });
        $('#token-error').textContent = 'Token sudah tersimpan di vault, tetapi clipboard browser menolak salinan otomatis. Salin dari dialog ini.';
        $('#token-error').hidden = false;
      }
    } catch (error) {
      errorTarget.textContent = error.message || 'Token tidak dapat disimpan ke vault.';
      errorTarget.hidden = false;
      submit.disabled = false;
    }
  };

  const copyToken = async () => {
    const token = $('#new-token').textContent;
    stageCurrentTokenForDocs();
    try {
      await copyText(token);
      $('#copy-token-label').textContent = 'Tersalin';
      window.setTimeout(() => { $('#copy-token-label').textContent = 'Salin token'; }, 1800);
    } catch (error) {
      $('#token-error').textContent = 'Clipboard tidak tersedia. Blok token lalu salin manual.';
      $('#token-error').hidden = false;
    }
  };

  const copyCredentials = async () => {
    const credentials = $('#credential-snippet').textContent;
    stageCurrentTokenForDocs();
    try {
      await copyText(credentials);
      $('#copy-credentials').textContent = 'Header tersalin';
      window.setTimeout(() => { $('#copy-credentials').textContent = 'Salin header'; }, 1800);
    } catch (error) {
      $('#token-error').textContent = 'Clipboard tidak tersedia. Blok header lalu salin manual.';
      $('#token-error').hidden = false;
    }
  };

  const copyDeveloperCredentials = async () => {
    const appCode = $('#token-app-code').textContent.trim();
    const token = $('#new-token').textContent.trim();
    stageDocsCredentials(appCode, token);
    const credentials = `# Bank API BKK - simpan di secret environment aplikasi\nSSO_APP=${appCode}\nSSO_APP_TOKEN=${token}\n\n# Header setiap request\nApp: ${appCode}\nX-App-Token: ${token}`;
    try {
      await copyText(credentials);
      $('#copy-developer').textContent = 'Paket tersalin';
      window.setTimeout(() => { $('#copy-developer').textContent = 'Salin untuk developer'; }, 1800);
    } catch (error) {
      $('#token-error').textContent = 'Clipboard tidak tersedia. Salin paket konfigurasi secara manual.';
      $('#token-error').hidden = false;
    }
  };

  const login = () => {
    const form = $('#login-form');
    if (!form) return;
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      const errorTarget = $('#login-error');
      errorTarget.hidden = true;
      try {
        const response = await request('login', {
          method: 'POST',
          body: JSON.stringify({
            username: $('#admin-username').value.trim(),
            password: $('#admin-password').value,
          }),
        });
        state.csrf = response.data?.csrf_token || response.csrf_token || '';
        window.location.reload();
      } catch (error) {
        errorTarget.textContent = error.message;
        errorTarget.hidden = false;
      }
    });
  };

  const bindPasswordToggle = () => {
    const password = $('#admin-password');
    const toggle = $('#password-toggle');
    if (!password || !toggle) return;

    toggle.addEventListener('click', () => {
      const isVisible = password.type === 'text';
      password.type = isVisible ? 'password' : 'text';
      toggle.setAttribute('aria-pressed', String(!isVisible));
      toggle.setAttribute('aria-label', isVisible ? 'Tampilkan password' : 'Sembunyikan password');
      toggle.classList.toggle('is-visible', !isVisible);
    });
  };

  const renderUsers = (users) => {
    const target = $('#users-body');
    if (!target) return;
    if (!users.length) {
      target.innerHTML = '<tr><td colspan="6" class="table-state">Belum ada user.</td></tr>';
      return;
    }
    target.innerHTML = users.map((user) => `
      <tr>
        <th scope="row"><span class="app-name">${escapeHtml(user.full_name)}</span><span class="app-code">${escapeHtml(user.username)}${user.email ? ` · ${escapeHtml(user.email)}` : ''}</span></th>
        <td><code>${escapeHtml(user.role_code)}</code></td>
        <td>${escapeHtml(formatNumber(user.permissions.length))} permission${user.employee_id ? ` <span class="app-code">· ${escapeHtml(user.employee_id)}</span>` : ''}</td>
        <td><span class="status status-${user.is_active ? 'active' : 'inactive'}">${user.is_active ? 'Aktif' : 'Nonaktif'}</span></td>
        <td>${escapeHtml(formatDate(user.last_login_at, 'Belum pernah'))}</td>
        <td class="row-actions"><button class="table-action" data-user-action="edit" data-id="${escapeHtml(user.id)}" type="button" title="Edit user" aria-label="Edit user">${actionIcons.edit}</button></td>
      </tr>
    `).join('');
  };

  const renderEmployeeResults = (employees) => {
    const target = $('#employee-results');
    if (!target) return;
    if (!employees.length) {
      target.innerHTML = '<p class="table-state">Pegawai tidak ditemukan. Coba nama yang lebih singkat atau ID pegawai yang tepat.</p>';
      return;
    }
    target.innerHTML = employees.map((employee) => `
      <button class="employee-result" type="button" data-employee-id="${escapeHtml(employee.employee_id)}">
        <strong>${escapeHtml(employee.full_name)}</strong>
        <span>${escapeHtml(employee.employee_id)}${employee.job_position ? ` · ${escapeHtml(employee.job_position)}` : ''}${employee.kode ? ` · Kantor ${escapeHtml(employee.kode)}` : ''}</span>
      </button>
    `).join('');
  };

  const renderSelectedEmployee = () => {
    const target = $('#employee-selected');
    const employee = state.selectedEmployee;
    if (!target) return;
    target.textContent = employee
      ? `Pegawai dipilih: ${employee.full_name} (${employee.employee_id})`
      : '';
    target.hidden = !employee;
  };

  const updateUserSourceUi = () => {
    const source = document.querySelector('input[name="user-source"]:checked')?.value || 'employee';
    const isEmployee = source === 'employee';
    const panel = $('#employee-search-panel');
    if (panel) panel.hidden = !isEmployee;
    const username = $('#user-username');
    const fullName = $('#user-full-name');
    if (username) username.readOnly = isEmployee;
    if (fullName) fullName.readOnly = isEmployee;
    if (!isEmployee) {
      state.selectedEmployee = null;
      state.employeeResults = [];
      $('#user-employee-id').value = '';
      $('#employee-results').innerHTML = '';
      renderSelectedEmployee();
    }
  };

  const selectEmployee = (employee) => {
    state.selectedEmployee = employee;
    $('#user-employee-id').value = employee.employee_id;
    $('#user-username').value = employee.employee_id.toLowerCase();
    $('#user-full-name').value = employee.full_name;
    renderSelectedEmployee();
    updateUserSourceUi();
  };

  const searchEmployees = async () => {
    const query = $('#user-employee-query').value.trim();
    const target = $('#employee-results');
    if (query.length < 2) {
      target.innerHTML = '<p class="field-error" role="alert">Isi minimal 2 karakter untuk mencari pegawai.</p>';
      return;
    }
    target.innerHTML = '<p class="table-state">Mencari pegawai…</p>';
    try {
      const payload = await request('employee-search', { query: { q: query } });
      state.employeeResults = payload.data?.employees || [];
      renderEmployeeResults(state.employeeResults);
    } catch (error) {
      target.innerHTML = `<p class="field-error" role="alert">${escapeHtml(error.message)}</p>`;
    }
  };

  const openUserDialog = (user = null) => {
    state.editingUserId = user ? Number(user.id) : null;
    state.selectedEmployee = user?.employee_id ? {
      employee_id: user.employee_id,
      full_name: user.full_name,
    } : null;
    state.employeeResults = [];
    $('#user-dialog-title').textContent = user ? 'Edit user' : 'Tambah user';
    $('#user-id').value = user?.id || '';
    $('#user-employee-id').value = user?.employee_id || '';
    $('#user-employee-query').value = '';
    $('#user-username').value = user?.username || '';
    $('#user-username').disabled = Boolean(user);
    $('#user-full-name').value = user?.full_name || '';
    $('#user-email').value = user?.email || '';
    $('#user-role').value = user?.role_code || 'operator';
    $('#user-password').value = '';
    $('#user-password').required = !user;
    $('#user-active').checked = user ? Boolean(user.is_active) : true;
    document.querySelectorAll('input[name="user-source"]').forEach((input) => {
      input.checked = input.value === (user?.employee_id ? 'employee' : (user ? 'external' : 'employee'));
    });
    renderSelectedEmployee();
    updateUserSourceUi();
    document.querySelectorAll('#user-dialog input[data-permission]').forEach((input) => {
      input.checked = Boolean(user?.permissions?.includes(input.value));
    });
    $('#user-error').hidden = true;
    $('#user-dialog').showModal();
    window.setTimeout(() => (user?.employee_id ? $('#user-password') : $('#user-employee-query'))?.focus(), 0);
  };

  const saveUser = async () => {
    const errorTarget = $('#user-error');
    errorTarget.hidden = true;
    const payload = {
      username: $('#user-username').value.trim(),
      employee_id: $('#user-employee-id').value.trim() || null,
      full_name: $('#user-full-name').value.trim(),
      email: $('#user-email').value.trim(),
      password: $('#user-password').value,
      role_code: $('#user-role').value.trim(),
      is_active: $('#user-active').checked,
      permissions: Array.from(document.querySelectorAll('#user-dialog input[data-permission]:checked')).map((input) => input.value),
    };
    if (state.editingUserId) payload.id = state.editingUserId;
    if (document.querySelector('input[name="user-source"]:checked')?.value === 'employee' && !payload.employee_id) {
      errorTarget.textContent = 'Cari dan pilih pegawai internal terlebih dahulu.';
      errorTarget.hidden = false;
      return;
    }
    try {
      const action = state.editingUserId ? 'user-update' : 'user-create';
      const response = await request(action, { method: 'POST', body: JSON.stringify(payload) });
      closeDialog($('#user-dialog'));
      showMessage(response.message, 'success');
      await loadUsers();
    } catch (error) {
      errorTarget.textContent = error.message;
      errorTarget.hidden = false;
    }
  };

  const loadUsers = async () => {
    try {
      const payload = await request('users');
      state.csrf = payload.data.csrf_token || state.csrf;
      state.users = payload.data.users || [];
      renderUsers(state.users);
    } catch (error) {
      showMessage(error.message);
    }
  };

  const bindLogout = () => {
    $('#logout-button')?.addEventListener('click', async () => {
      try {
        await request('logout', { method: 'POST' });
        window.location.reload();
      } catch (error) {
        showMessage(error.message);
      }
    });
  };

  const bindMobileNavigation = () => {
    const sidebar = $('#mobile-sidebar');
    const toggle = $('#mobile-nav-toggle');
    const backdrop = $('#mobile-nav-backdrop');
    if (!sidebar || !toggle || !backdrop) return;

    const media = window.matchMedia('(max-width: 640px)');
    const setOpen = (open, restoreFocus = false) => {
      const visible = media.matches && open;
      body.classList.toggle('mobile-nav-open', visible);
      sidebar.inert = media.matches && !visible;
      sidebar.setAttribute('aria-hidden', String(media.matches && !visible));
      backdrop.hidden = !visible;
      toggle.setAttribute('aria-expanded', String(visible));
      toggle.setAttribute('aria-label', visible ? 'Tutup navigasi' : 'Buka navigasi');
      if (restoreFocus) toggle.focus();
    };

    toggle.addEventListener('click', () => setOpen(!body.classList.contains('mobile-nav-open')));
    backdrop.addEventListener('click', () => setOpen(false, true));
    sidebar.querySelector('.main-nav')?.addEventListener('click', (event) => {
      if (event.target.closest('a')) setOpen(false);
    });
    document.addEventListener('keydown', (event) => {
      if (event.key === 'Escape' && body.classList.contains('mobile-nav-open')) setOpen(false, true);
    });
    media.addEventListener('change', () => setOpen(false));
    setOpen(false);
  };

  if (!isAuthenticated) {
    bindPasswordToggle();
    login();
    return;
  }

  bindMobileNavigation();
  bindDismissibleUi();

  if (page.startsWith('docs-')) return;

  bindLogout();

  if (page === 'forbidden') return;

  if (page === 'rbac') {
    $('#create-user-button')?.addEventListener('click', () => openUserDialog());
    $('#save-user')?.addEventListener('click', saveUser);
    $('#search-employee-button')?.addEventListener('click', searchEmployees);
    $('#user-employee-query')?.addEventListener('keydown', (event) => {
      if (event.key === 'Enter') {
        event.preventDefault();
        searchEmployees();
      }
    });
    document.querySelectorAll('input[name="user-source"]').forEach((input) => {
      input.addEventListener('change', updateUserSourceUi);
    });
    $('#employee-results')?.addEventListener('click', (event) => {
      const button = event.target.closest('button[data-employee-id]');
      if (!button) return;
      const employee = state.employeeResults.find((item) => String(item.employee_id) === button.dataset.employeeId);
      if (employee) selectEmployee(employee);
    });
    $('#users-body')?.addEventListener('click', (event) => {
      const button = event.target.closest('button[data-user-action]');
      if (!button) return;
      const user = state.users.find((item) => Number(item.id) === Number(button.dataset.id));
      if (button.dataset.userAction === 'edit') openUserDialog(user);
    });
    loadUsers();
    return;
  }

  $('#create-button')?.addEventListener('click', () => openApplicationDialog());
  bindApplicationFilter();
  $('#application-search')?.addEventListener('input', (event) => {
    state.applicationQuery = event.target.value;
    renderApplications(state.applications);
  });
  $('#application-status-filter')?.addEventListener('change', (event) => {
    state.applicationStatus = event.target.value;
    renderApplications(state.applications);
  });
  $('#application-code')?.addEventListener('input', updateApplicationCodeHint);
  $('#save-application').addEventListener('click', saveApplication);
  $('#close-token').addEventListener('click', () => closeDialog($('#token-dialog')));
  $('#done-token').addEventListener('click', () => closeDialog($('#token-dialog')));
  $('#copy-token').addEventListener('click', copyToken);
  $('#copy-credentials').addEventListener('click', copyCredentials);
  $('#copy-developer').addEventListener('click', copyDeveloperCredentials);
  $('#token-dialog').addEventListener('close', clearTokenDialog);
  $('#restore-token-form').addEventListener('submit', restoreApplicationToken);
  $('#close-restore-token').addEventListener('click', () => closeDialog($('#restore-token-dialog')));
  $('#cancel-restore-token').addEventListener('click', () => closeDialog($('#restore-token-dialog')));
  $('#restore-token-dialog').addEventListener('close', clearRestoreTokenDialog);
  $('#applications-body')?.addEventListener('click', (event) => {
    const button = event.target.closest('button[data-action]');
    if (!button) return;
    const application = state.applications.find((item) => Number(item.id) === Number(button.dataset.id));
    if (button.dataset.action === 'edit') openApplicationDialog(application);
    if (button.dataset.action === 'copy-token') {
      if (button.disabled) return;
      button.disabled = true;
      copyApplicationToken(button.dataset.id).finally(() => { button.disabled = false; });
    }
    if (button.dataset.action === 'rotate') rotateApplication(button.dataset.id);
  });

  loadDashboard();
})();
