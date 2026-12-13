(() => {
  'use strict';

  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
  const group = $('meta[name="docs-group"]')?.content || 'global';
  const version = $('meta[name="docs-spec-version"]')?.content || '';
  const defaultApp = $('meta[name="docs-app-default"]')?.content || group;
  const content = $('[data-docs-content]');
  const nav = $('[data-endpoint-nav]');
  const sidebar = $('[data-endpoint-sidebar]');
  const sidebarToggle = $('[data-sidebar-toggle]');
  const sidebarBackdrop = $('[data-sidebar-backdrop]');
  const search = $('[data-endpoint-search]');
  const serverSelect = $('[data-server-select]');
  const authApp = $('[data-auth-app]');
  const authToken = $('[data-auth-token]');
  const authJwt = $('[data-auth-jwt]');
  const saveHeadersButton = $('[data-save-headers]');
  const clearHeadersButton = $('[data-clear-headers]');
  const docsBase = $('meta[name="docs-base"]')?.content || './';
  const countTargets = $$('[data-endpoint-count]');
  const methods = ['get', 'post', 'put', 'patch', 'delete', 'options', 'head'];
  const state = { spec: null, operations: [], visible: [], activeId: null };
  const lenis = typeof window.Lenis === 'function'
    ? new window.Lenis({ autoRaf: true, anchors: true, allowNestedScroll: true, stopInertiaOnNavigate: true })
    : null;

  if (lenis) {
    const syncScrollLock = () => {
      const locked = document.body.classList.contains('docs-sidebar-open')
        || (document.body.classList.contains('docs-control-nav-open')
          && window.matchMedia('(max-width: 900px)').matches);
      if (locked) lenis.stop();
      else lenis.start();
    };
    new MutationObserver(syncScrollLock).observe(document.body, {
      attributes: true,
      attributeFilter: ['class'],
    });
    syncScrollLock();
  }

  const closeSidebar = () => {
    sidebar?.classList.remove('is-open');
    sidebarToggle?.setAttribute('aria-expanded', 'false');
    if (sidebarBackdrop) sidebarBackdrop.hidden = true;
    document.body.classList.remove('docs-sidebar-open');
  };

  const openSidebar = () => {
    sidebar?.classList.add('is-open');
    sidebarToggle?.setAttribute('aria-expanded', 'true');
    if (sidebarBackdrop) sidebarBackdrop.hidden = false;
    document.body.classList.add('docs-sidebar-open');
  };

  const escapeHtml = (value) => String(value ?? '')
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')
    .replaceAll("'", '&#039;');

  const methodClass = (method) => `method-${method.toLowerCase()}`;
  const operationId = (method, path) => `${method}-${path}`.replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '').toLowerCase();
  const operationLabel = (operation) => operation.summary || operation.operationId || 'Endpoint';
  const operationDescription = (operation) => operation.description || '';
  const securityNames = (operation) => [...new Set((operation.security || []).flatMap((item) => Object.keys(item || {})))];
  const headerDefinitions = { appCode: 'App', appTokenAuth: 'X-App-Token', bearerAuth: 'Authorization' };
  const eyeIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/></svg>';
  const eyeOffIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 3 18 18"/><path d="M10.6 6.2A10.8 10.8 0 0 1 12 6c6.1 0 9.5 6 9.5 6a16 16 0 0 1-3.1 3.8"/><path d="M6.6 6.6C4 8.2 2.5 12 2.5 12s3.5 6 9.5 6a10.6 10.6 0 0 0 3-.4"/></svg>';

  const maskedValue = (value) => {
    const text = String(value || '').trim();
    if (!text) return 'belum diisi';
    if (text.length < 8) return 'terisi';
    return `${text.slice(0, 4)}...${text.slice(-3)}`;
  };

  const updateHeaderPreviews = () => {
    $$('[data-header-preview]').forEach((preview) => {
      preview.querySelectorAll('[data-header-value]').forEach((valueNode) => {
        const name = valueNode.dataset.headerValue;
        const source = name === 'App' ? authApp : name === 'X-App-Token' ? authToken : authJwt;
        valueNode.textContent = maskedValue(source?.value);
      });
    });
  };

  const loadStoredHeaders = () => {
    try {
      const stored = JSON.parse(sessionStorage.getItem('bkk_api_docs_headers') || '{}');
      if (stored.app && authApp) authApp.value = stored.app;
      if (stored.token && authToken) authToken.value = stored.token;
      if (stored.jwt && authJwt) authJwt.value = stored.jwt;
    } catch (_) { /* session storage is optional */ }
    try {
      const pending = JSON.parse(sessionStorage.getItem('bkk_api_docs_prefill') || 'null');
      if (
        pending
        && typeof pending.app === 'string'
        && pending.app.trim() !== ''
        && typeof pending.token === 'string'
        && pending.token.trim() !== ''
      ) {
        if (authApp) authApp.value = pending.app;
        if (authToken) authToken.value = pending.token;
        sessionStorage.setItem('bkk_api_docs_headers', JSON.stringify({
          app: pending.app,
          token: pending.token,
          jwt: authJwt?.value || '',
        }));
      }
      sessionStorage.removeItem('bkk_api_docs_prefill');
    } catch (_) { /* one-time credential transfer is optional */ }
  };

  const saveHeaders = () => {
    try {
      sessionStorage.setItem('bkk_api_docs_headers', JSON.stringify({ app: authApp?.value || '', token: authToken?.value || '', jwt: authJwt?.value || '' }));
      if (saveHeadersButton) {
        saveHeadersButton.textContent = 'Tersimpan di sesi';
        window.setTimeout(() => { saveHeadersButton.textContent = 'Simpan header'; }, 1400);
      }
    } catch (_) { /* request tetap berjalan jika storage diblokir */ }
  };

  const clearHeaders = () => {
    try { sessionStorage.removeItem('bkk_api_docs_headers'); } catch (_) { /* optional */ }
    if (authToken) authToken.value = '';
    if (authJwt) authJwt.value = '';
    updateHeaderPreviews();
  };

  if (typeof BroadcastChannel === 'function') {
    const credentialsChannel = new BroadcastChannel('bkk-api-docs-headers');
    credentialsChannel.addEventListener('message', (event) => {
      const credentials = event.data;
      if (
        !credentials
        || credentials.type !== 'prefill'
        || typeof credentials.app !== 'string'
        || typeof credentials.token !== 'string'
        || credentials.app.trim() === ''
        || credentials.token.trim() === ''
      ) return;

      if (authApp) authApp.value = credentials.app;
      if (authToken) authToken.value = credentials.token;
      saveHeaders();
      updateHeaderPreviews();
    });
  }

  const exampleForSchema = (schema = {}, propertyName = '') => {
    if (schema.example !== undefined) return schema.example;
    if (schema.default !== undefined) return schema.default;
    if (schema.enum?.length) return schema.enum[0];
    if (schema.type === 'integer' || schema.type === 'number') return 0;
    if (schema.type === 'boolean') return false;
    if (schema.type === 'array') return [];
    if (schema.type === 'object') return {};
    if (/password|token|secret/i.test(propertyName)) return '';
    return '';
  };

  const formatJson = (value) => {
    if (typeof value === 'string') {
      try { return JSON.stringify(JSON.parse(value), null, 2); } catch (_) { return value; }
    }
    return JSON.stringify(value, null, 2);
  };

  const tableValue = (value) => {
    if (value === null) return 'null';
    if (value === undefined) return '';
    return typeof value === 'object' ? JSON.stringify(value) : String(value);
  };

  const appendResponseTable = (container, title, headers, rows) => {
    const section = document.createElement('section');
    section.className = 'response-table-section';
    if (title) {
      const heading = document.createElement('h4');
      heading.textContent = title;
      section.appendChild(heading);
    }

    const wrapper = document.createElement('div');
    wrapper.className = 'response-table-scroll';
    const table = document.createElement('table');
    table.className = 'response-table';
    const head = document.createElement('thead');
    const headerRow = document.createElement('tr');
    headers.forEach((header) => {
      const cell = document.createElement('th');
      cell.textContent = header;
      headerRow.appendChild(cell);
    });
    head.appendChild(headerRow);
    table.appendChild(head);

    const body = document.createElement('tbody');
    const fragment = document.createDocumentFragment();
    rows.forEach((row) => {
      const tr = document.createElement('tr');
      row.forEach((value) => {
        const cell = document.createElement('td');
        cell.textContent = tableValue(value);
        tr.appendChild(cell);
      });
      fragment.appendChild(tr);
    });
    body.appendChild(fragment);
    table.appendChild(body);
    wrapper.appendChild(table);
    section.appendChild(wrapper);
    container.appendChild(section);
  };

  const appendObjectTable = (container, title, value) => {
    const entries = Object.entries(value || {});
    appendResponseTable(container, title, ['Field', 'Nilai'], entries);
  };

  const appendListTable = (container, title, values) => {
    if (!values.length) {
      const empty = document.createElement('p');
      empty.className = 'response-empty';
      empty.textContent = `${title}: tidak ada data.`;
      container.appendChild(empty);
      return;
    }

    const columns = [...new Set(values.flatMap((row) => (
      row && typeof row === 'object' && !Array.isArray(row) ? Object.keys(row) : ['value']
    )))];
    const rows = values.map((row) => columns.map((column) => (
      row && typeof row === 'object' && !Array.isArray(row) ? row[column] : row
    )));
    appendResponseTable(container, `${title} (${values.length} baris)`, columns, rows);
  };

  const renderResponseTable = (container, payload, contentType, rawText) => {
    container.replaceChildren();
    if (!contentType.includes('json')) {
      appendObjectTable(container, 'Response', { content_type: contentType || 'unknown', body: rawText });
      return;
    }

    if (!payload || typeof payload !== 'object') {
      appendObjectTable(container, 'Response', { body: payload ?? rawText });
      return;
    }

    if (Array.isArray(payload)) {
      appendListTable(container, 'data', payload);
      return;
    }

    if (Object.prototype.hasOwnProperty.call(payload, 'status') || Object.prototype.hasOwnProperty.call(payload, 'message')) {
      appendObjectTable(container, 'Response', { status: payload.status, message: payload.message });
      if (Array.isArray(payload.data)) appendListTable(container, 'data', payload.data);
      else if (payload.data && typeof payload.data === 'object') appendObjectTable(container, 'data', payload.data);
      else if (payload.data !== null && payload.data !== undefined) appendObjectTable(container, 'data', { value: payload.data });
      else {
        const empty = document.createElement('p');
        empty.className = 'response-empty';
        empty.textContent = 'data kosong.';
        container.appendChild(empty);
      }
      if (payload.meta && typeof payload.meta === 'object') appendObjectTable(container, 'meta', payload.meta);
      return;
    }

    appendObjectTable(container, 'Response', payload);
  };

  const setResponseView = (card, view) => {
    const table = $('[data-response-table]', card);
    const output = $('[data-response-output]', card);
    $$('[data-response-view]', card).forEach((button) => {
      const selected = button.dataset.responseView === view;
      button.classList.toggle('is-active', selected);
      button.setAttribute('aria-pressed', String(selected));
    });
    if (table) table.hidden = view !== 'table';
    if (output) output.hidden = view !== 'json';
  };

  const setResponsePerformance = (card, totalMilliseconds, serverMilliseconds) => {
    const message = $('[data-response-performance]', card);
    if (!message) return;

    if (Number.isFinite(serverMilliseconds)) {
      if (serverMilliseconds >= 1000) {
        message.className = 'response-performance is-slow';
        message.textContent = `Waktu server tinggi (${serverMilliseconds.toFixed(1)} ms). Jika konsisten di beberapa hit, endpoint ini mungkin belum optimal dan masih bisa dioptimalkan.`;
      } else if (serverMilliseconds >= 500) {
        message.className = 'response-performance is-watch';
        message.textContent = `Proses server ${serverMilliseconds.toFixed(1)} ms. Pantau beberapa hit; jika konsisten, cek query dan proses backend.`;
      } else if (totalMilliseconds >= 2000) {
        message.className = 'response-performance is-network';
        message.textContent = `Server merespons dalam ${serverMilliseconds.toFixed(1)} ms, tetapi waktu total ${totalMilliseconds.toFixed(1)} ms. Cek jaringan atau ukuran response.`;
      } else {
        message.className = 'response-performance is-fast';
        message.textContent = `Tidak ada indikasi proses server lambat pada hit ini (${serverMilliseconds.toFixed(1)} ms). Bandingkan beberapa hit untuk baseline.`;
      }
      return;
    }

    message.className = 'response-performance is-unknown';
    message.textContent = `Waktu total ${totalMilliseconds.toFixed(1)} ms mencakup jaringan dan transfer data. Waktu server tidak tersedia, jadi performa backend belum bisa dinilai.`;
  };

  const copyText = async (value, button) => {
    const original = button.textContent;
    let copied = false;
    if (navigator.clipboard && window.isSecureContext) {
      try {
        await navigator.clipboard.writeText(value);
        copied = true;
      } catch (_) { /* fallback for denied clipboard permission */ }
    }
    if (!copied) {
      const textarea = document.createElement('textarea');
      textarea.value = value;
      textarea.setAttribute('readonly', '');
      textarea.style.position = 'fixed';
      textarea.style.left = '-9999px';
      textarea.style.top = '0';
      document.body.appendChild(textarea);
      textarea.focus({ preventScroll: true });
      textarea.select();
      textarea.setSelectionRange(0, textarea.value.length);
      try {
        copied = document.execCommand('copy');
      } catch (_) {
        copied = false;
      } finally {
        textarea.remove();
      }
    }
    button.textContent = copied ? 'Tersalin' : 'Gagal menyalin';
    window.setTimeout(() => { button.textContent = original; }, 1600);
  };

  const updateCount = (value) => {
    countTargets.forEach((target) => {
      target.textContent = target.classList.contains('docs-chip') ? `${value} endpoint` : `${value} endpoint`;
    });
  };

  const renderServers = () => {
    if (!serverSelect) return;
    const servers = Array.isArray(state.spec?.servers) && state.spec.servers.length
      ? state.spec.servers
      : [{ url: window.location.origin, description: 'Current origin' }];
    serverSelect.innerHTML = servers.map((server, index) => `<option value="${escapeHtml(server.url)}">${escapeHtml(server.description || server.url || `Server ${index + 1}`)}</option>`).join('');
    const currentOrigin = window.location.origin.replace(/\/$/, '');
    const currentServer = servers.find((server) => String(server.url || '').replace(/\/$/, '') === currentOrigin);
    const local = servers.find((server) => /localhost|127\.0\.0\.1/i.test(server.url || ''));
    if (currentServer) serverSelect.value = currentServer.url;
    else if (local) serverSelect.value = local.url;
  };

  const renderNav = () => {
    const groups = new Map();
    state.visible.forEach((operation) => {
      const tag = operation.operation.tags?.[0] || 'General';
      if (!groups.has(tag)) groups.set(tag, []);
      groups.get(tag).push(operation);
    });
    if (!groups.size) {
      nav.innerHTML = '<div class="empty-state">Endpoint tidak ditemukan.</div>';
      return;
    }
    nav.innerHTML = [...groups.entries()].map(([tag, operations]) => `
      <div class="endpoint-group">
        <div class="endpoint-group-title">${escapeHtml(tag)}</div>
        ${operations.map((item) => `<button class="endpoint-link ${state.activeId === item.id ? 'is-active' : ''}" type="button" data-scroll-to="${escapeHtml(item.id)}"><span class="method-mini ${methodClass(item.method)}">${escapeHtml(item.method)}</span><code>${escapeHtml(item.path)}</code></button>`).join('')}
      </div>
    `).join('');
  };

  const schemaFields = (operation) => {
    const fields = [];
    (operation.operation.parameters || []).forEach((parameter) => {
      fields.push({
        name: parameter.name,
        location: parameter.in,
        required: Boolean(parameter.required),
        description: parameter.description || '',
        schema: parameter.schema || {},
        example: parameter.example ?? exampleForSchema(parameter.schema || {}, parameter.name),
      });
    });
    const body = operation.operation.requestBody?.content?.['application/json'];
    const schema = body?.schema || {};
    Object.entries(schema.properties || {}).forEach(([name, fieldSchema]) => {
      fields.push({
        name,
        location: 'body',
        required: (schema.required || []).includes(name),
        description: fieldSchema.description || '',
        schema: fieldSchema,
        example: fieldSchema.example ?? exampleForSchema(fieldSchema, name),
      });
    });
    return fields;
  };

  const renderField = (field, cardId) => {
    const isSecret = /password|token|secret/i.test(field.name);
    const isLong = /token|secret/i.test(field.name) || String(field.example || '').length > 80;
    const fieldId = `field-${cardId}-${field.location}-${field.name}`;
    const inputType = field.schema.type === 'number' || field.schema.type === 'integer' ? 'number' : 'text';
    const valueType = escapeHtml(field.schema.type || 'string');
    const value = typeof field.example === 'object' ? JSON.stringify(field.example) : String(field.example ?? '');
    const safeName = escapeHtml(field.name);
    const safeId = escapeHtml(fieldId);
    const attrs = `id="${safeId}" name="${safeName}" data-location="${escapeHtml(field.location)}" data-value-type="${valueType}"`;
    const enumOptions = Array.isArray(field.schema.enum) ? field.schema.enum : [];
    const minLength = Number.isInteger(field.schema.minLength) ? ` minlength="${field.schema.minLength}"` : '';
    const maxLength = Number.isInteger(field.schema.maxLength) ? ` maxlength="${field.schema.maxLength}"` : '';
    const control = enumOptions.length
      ? `<select ${attrs} ${field.required ? 'required' : ''}>${enumOptions.map((option) => `<option value="${escapeHtml(option)}">${escapeHtml(option)}</option>`).join('')}</select>`
      : isSecret
        ? `<div class="secret-control"><input ${attrs} type="password" value="${/token|secret/i.test(field.name) ? '' : escapeHtml(value)}" placeholder="${escapeHtml(/token|secret/i.test(field.name) ? value : field.example ? '' : field.name)}" autocomplete="off"${minLength}${maxLength} ${field.required ? 'required' : ''}><button class="secret-toggle" type="button" data-secret-toggle data-secret-label="${safeName}" aria-controls="${safeId}" aria-label="Tampilkan ${safeName}" title="Tampilkan ${safeName}" aria-pressed="false">${eyeIcon}</button></div>`
        : isLong
          ? `<textarea ${attrs} placeholder="${escapeHtml(value)}"${minLength}${maxLength} ${field.required ? 'required' : ''}></textarea>`
          : `<input ${attrs} type="${inputType}" value="${escapeHtml(value)}" placeholder="${escapeHtml(field.example ? '' : field.name)}"${minLength}${maxLength} ${field.required ? 'required' : ''}>`;
    return `<div class="field ${field.location === 'body' && isLong ? 'field-full' : ''}"><label for="${safeId}"><span>${safeName}${field.required ? ' *' : ''}<small>${escapeHtml(field.location)}</small></span></label>${control}${field.description ? `<small>${escapeHtml(field.description)}</small>` : ''}</div>`;
  };

  const renderSecurity = (operation) => {
    const names = securityNames(operation.operation);
    if (!names.length) return '<span class="security-pill">Public</span>';
    const labels = { appTokenAuth: 'X-App-Token', appCode: 'App', bearerAuth: 'Bearer JWT' };
    return names.map((name) => `<span class="security-pill">${escapeHtml(labels[name] || name)}</span>`).join('');
  };

  const renderHeaders = (operation) => {
    const names = securityNames(operation.operation);
    const headers = [...new Set(names.map((name) => headerDefinitions[name]).filter(Boolean))];
    if (!headers.length) return '';
    return `<div class="header-preview" data-header-preview><span class="header-preview-label">Header yang dikirim</span>${headers.map((headerName) => `<span class="header-chip"><code>${escapeHtml(headerName)}</code><b data-header-value="${escapeHtml(headerName)}">belum diisi</b></span>`).join('')}</div>`;
  };

  const renderResponses = (operation) => {
    const responses = operation.operation.responses || {};
    return Object.keys(responses).map((code) => `<span class="response-code">${escapeHtml(code)} ${escapeHtml(responses[code]?.description || '')}</span>`).join('');
  };

  const renderOperation = (item) => {
    const fields = schemaFields(item);
    const hasBody = fields.some((field) => field.location === 'body');
    const formFields = fields.length ? `<div class="field-grid">${fields.map((field) => renderField(field, item.id)).join('')}</div>` : '<p class="operation-description">Endpoint ini tidak memerlukan parameter tambahan.</p>';
    return `
      <article class="operation-card" id="${escapeHtml(item.id)}" data-operation-card="${escapeHtml(item.id)}">
        <header class="operation-header">
          <div class="operation-heading">
            <div class="operation-line"><span class="method-badge ${methodClass(item.method)}">${escapeHtml(item.method)}</span><code>${escapeHtml(item.path)}</code></div>
            <h3>${escapeHtml(operationLabel(item.operation))}</h3>
            ${operationDescription(item.operation) ? `<p class="operation-description">${escapeHtml(operationDescription(item.operation))}</p>` : ''}
          </div>
          <div class="operation-actions"><button class="button-subtle" type="button" data-copy-endpoint>Salin endpoint</button></div>
        </header>
        <div class="operation-body">
          <div class="security-row">${renderSecurity(item)}</div>
          ${renderHeaders(item)}
          <div class="request-layout">
            <form class="request-form" data-request-form data-method="${escapeHtml(item.method)}" data-path="${escapeHtml(item.path)}" data-has-body="${hasBody ? '1' : '0'}">
              ${formFields}
              <div class="request-actions">
                <button class="run-button" type="submit">Jalankan request</button>
                ${hasBody ? '<button class="button-subtle" type="button" data-copy-request-body>Salin req.body</button>' : ''}
              </div>
            </form>
            <section class="response-panel" aria-live="polite">
              <div class="response-heading"><strong>Response</strong><div class="response-actions"><span class="response-status" data-response-status>Belum dijalankan</span><button class="button-subtle" type="button" data-copy-response disabled>Salin response</button></div></div>
              <div class="response-timing"><span data-response-duration>Waktu total: —</span><span data-response-server-time>Waktu server: —</span></div>
              <p class="response-performance" data-response-performance>Jalankan request untuk mengukur waktu response.</p>
              <div class="response-view-controls" role="group" aria-label="Tampilan response">
                <button class="response-view-button" type="button" data-response-view="table" aria-pressed="false" disabled>Tabel</button>
                <button class="response-view-button is-active" type="button" data-response-view="json" aria-pressed="true" disabled>JSON</button>
              </div>
              <div class="response-view response-table-view" data-response-table hidden><p class="response-empty">Alihkan ke Tabel untuk melihat data terstruktur.</p></div>
              <pre class="response-output response-view" data-response-output>Tekan Jalankan request untuk melihat hasil.</pre>
            </section>
          </div>
          <div class="responses-summary"><span class="section-kicker">RESPONSE CODES</span>${renderResponses(item)}</div>
        </div>
      </article>
    `;
  };

  const renderContent = () => {
    if (!state.visible.length) {
      content.innerHTML = '<div class="empty-state">Tidak ada endpoint yang cocok dengan pencarian.</div>';
      return;
    }
    content.innerHTML = state.visible.map(renderOperation).join('');
    state.activeId = state.visible[0].id;
    renderNav();
  };

  const collectRequest = (form) => {
    const query = new URLSearchParams();
    const body = {};
    const path = {};
    $$('[name][data-location]', form).forEach((input) => {
      if (!input.value) return;
      const value = ['id_peg', 'app'].includes(input.name) ? input.value.trim() : input.value;
      if (input.dataset.location === 'query') query.set(input.name, value);
      if (input.dataset.location === 'path') path[input.name] = value.trim();
      if (input.dataset.location === 'body') {
        if (input.dataset.valueType === 'number' || input.dataset.valueType === 'integer') {
          body[input.name] = Number(value);
        } else if (input.dataset.valueType === 'boolean') {
          body[input.name] = value === 'true';
        } else if (input.dataset.valueType === 'object' || input.dataset.valueType === 'array') {
          try { body[input.name] = JSON.parse(value); } catch (_) { body[input.name] = value; }
        } else {
          body[input.name] = value;
        }
      }
    });
    return { query, body, path };
  };

  const requestTarget = (form) => {
    const method = form.dataset.method.toUpperCase();
    const { query, body, path: pathValues } = collectRequest(form);
    let missingPathParameter = '';
    const resolvedPath = form.dataset.path.replace(/\{([A-Za-z][A-Za-z0-9_]*)\}/g, (placeholder, name) => {
      const value = pathValues[name];
      if (value === undefined || value === '') {
        if (!missingPathParameter) missingPathParameter = name;
        return placeholder;
      }
      return encodeURIComponent(value);
    });
    const base = String(serverSelect?.value || window.location.origin).replace(/\/$/, '');
    const url = `${base}${resolvedPath}${query.toString() ? `?${query.toString()}` : ''}`;
    return { method, url, body, missingPathParameter };
  };

  const executeRequest = async (form) => {
    const { method, url, body, missingPathParameter } = requestTarget(form);
    if (missingPathParameter) {
      const card = form.closest('.operation-card');
      const output = $('[data-response-output]', card);
      const status = $('[data-response-status]', card);
      const table = $('[data-response-table]', card);
      const message = `Parameter path '${missingPathParameter}' wajib diisi.`;
      output.textContent = message;
      card.dataset.responseJson = message;
      renderResponseTable(table, { error: message }, 'application/json', message);
      setResponseView(card, 'json');
      $('[data-response-duration]', card).textContent = 'Waktu total: —';
      $('[data-response-server-time]', card).textContent = 'Waktu server: —';
      const performanceMessage = $('[data-response-performance]', card);
      performanceMessage.className = 'response-performance is-unknown';
      performanceMessage.textContent = 'Request belum dikirim karena parameter path belum diisi.';
      status.textContent = '400 Bad Request';
      status.className = 'response-status is-error';
      $('[data-copy-response]', card).disabled = false;
      $$('[data-response-view]', card).forEach((viewButton) => { viewButton.disabled = false; });
      return;
    }
    const headers = { Accept: 'application/json' };
    const app = String(authApp?.value || '').trim();
    const token = String(authToken?.value || '').trim();
    const jwt = String(authJwt?.value || '').trim();
    if (app) headers.App = app;
    if (token) headers['X-App-Token'] = token;
    if (jwt) headers.Authorization = `Bearer ${jwt}`;
    if (form.dataset.hasBody === '1') {
      headers['Content-Type'] = 'application/json';
    }
    const button = $('button[type="submit"]', form);
    const card = form.closest('.operation-card');
    const output = $('[data-response-output]', card);
    const table = $('[data-response-table]', card);
    const status = $('[data-response-status]', card);
    const copyResponseButton = $('[data-copy-response]', card);
    const viewButtons = $$('[data-response-view]', card);
    const duration = $('[data-response-duration]', card);
    const serverDuration = $('[data-response-server-time]', card);
    const startedAt = performance.now();
    button.disabled = true;
    button.textContent = 'Menjalankan...';
    copyResponseButton.disabled = true;
    viewButtons.forEach((viewButton) => { viewButton.disabled = true; });
    setResponseView(card, 'json');
    status.textContent = 'Loading';
    status.className = 'response-status';
    duration.textContent = 'Waktu total: mengukur...';
    serverDuration.textContent = 'Waktu server: menunggu response...';
    const performanceMessage = $('[data-response-performance]', card);
    performanceMessage.className = 'response-performance is-unknown';
    performanceMessage.textContent = 'Mengukur waktu response...';
    try {
      const response = await fetch(url, { method, headers, body: form.dataset.hasBody === '1' ? JSON.stringify(body) : undefined, credentials: 'same-origin' });
      const contentType = response.headers.get('Content-Type') || '';
      let text;
      let payload;
      if (contentType.toLowerCase().includes('json') || contentType.toLowerCase().startsWith('text/')) {
        text = await response.text();
        try { payload = JSON.parse(text); } catch (_) { payload = text; }
      } else {
        const blob = await response.blob();
        text = `Response biner: ${blob.size} byte (${contentType || 'content type tidak tersedia'}).`;
        payload = null;
      }
      const elapsedMilliseconds = performance.now() - startedAt;
      const serverTimeHeader = response.headers.get('X-Response-Time-Ms');
      const serverMillisecondsValue = serverTimeHeader === null ? null : Number(serverTimeHeader);
      const serverMilliseconds = Number.isFinite(serverMillisecondsValue) ? serverMillisecondsValue : null;
      output.textContent = formatJson(text);
      card.dataset.responseJson = output.textContent;
      renderResponseTable(table, payload, contentType.toLowerCase(), text);
      setResponseView(card, 'json');
      duration.textContent = `Waktu total: ${elapsedMilliseconds.toFixed(1)} ms`;
      serverDuration.textContent = serverMilliseconds === null
        ? 'Waktu server: tidak tersedia'
        : `Waktu server: ${Number(serverMilliseconds).toFixed(1)} ms`;
      setResponsePerformance(card, elapsedMilliseconds, serverMilliseconds);
      status.textContent = `${response.status} ${response.statusText}`;
      status.className = `response-status ${response.ok ? 'is-success' : 'is-error'}`;
      copyResponseButton.disabled = false;
      viewButtons.forEach((viewButton) => { viewButton.disabled = false; });
    } catch (error) {
      output.textContent = error.message || 'Request gagal dijalankan.';
      card.dataset.responseJson = output.textContent;
      renderResponseTable(table, { error: output.textContent }, 'application/json', output.textContent);
      setResponseView(card, 'json');
      const elapsedMilliseconds = performance.now() - startedAt;
      duration.textContent = `Waktu total: ${elapsedMilliseconds.toFixed(1)} ms`;
      serverDuration.textContent = 'Waktu server: tidak tersedia';
      setResponsePerformance(card, elapsedMilliseconds, null);
      status.textContent = 'Network error';
      status.className = 'response-status is-error';
      copyResponseButton.disabled = false;
      viewButtons.forEach((viewButton) => { viewButton.disabled = false; });
    } finally {
      button.disabled = false;
      button.textContent = 'Jalankan request';
    }
  };

  const filterOperations = (value) => {
    const query = value.trim().toLowerCase();
    state.visible = state.operations.filter((item) => !query || `${item.path} ${operationLabel(item.operation)} ${(item.operation.tags || []).join(' ')}`.toLowerCase().includes(query));
    renderContent();
    updateCount(state.visible.length);
  };

  document.addEventListener('click', (event) => {
    const secretToggle = event.target.closest('[data-secret-toggle]');
    if (secretToggle) {
      const input = document.getElementById(secretToggle.getAttribute('aria-controls'));
      if (input) {
        const reveal = input.type === 'password';
        const label = secretToggle.dataset.secretLabel || 'nilai sensitif';
        input.type = reveal ? 'text' : 'password';
        secretToggle.innerHTML = reveal ? eyeOffIcon : eyeIcon;
        secretToggle.setAttribute('aria-label', `${reveal ? 'Sembunyikan' : 'Tampilkan'} ${label}`);
        secretToggle.title = `${reveal ? 'Sembunyikan' : 'Tampilkan'} ${label}`;
        secretToggle.setAttribute('aria-pressed', String(reveal));
      }
      return;
    }
    const scrollButton = event.target.closest('[data-scroll-to]');
    if (scrollButton) {
      const target = document.getElementById(scrollButton.dataset.scrollTo);
      if (target) {
        state.activeId = scrollButton.dataset.scrollTo;
        renderNav();
        closeSidebar();
        window.requestAnimationFrame(() => {
          if (lenis) lenis.scrollTo(target);
          else target.scrollIntoView({
            behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
            block: 'start',
          });
        });
      }
      return;
    }
    if (event.target.closest('[data-sidebar-toggle]')) {
      if (sidebar?.classList.contains('is-open')) closeSidebar();
      else openSidebar();
      return;
    }
    if (event.target.closest('[data-sidebar-close]') || event.target.closest('[data-sidebar-backdrop]')) {
      closeSidebar();
      return;
    }
    const endpointCopyButton = event.target.closest('[data-copy-endpoint]');
    if (endpointCopyButton) {
      const form = endpointCopyButton.closest('.operation-card')?.querySelector('[data-request-form]');
      if (form) {
        const { url } = requestTarget(form);
        copyText(url, endpointCopyButton);
      }
      return;
    }
    const requestBodyCopyButton = event.target.closest('[data-copy-request-body]');
    if (requestBodyCopyButton) {
      const form = requestBodyCopyButton.closest('[data-request-form]');
      if (form) {
        const { body } = collectRequest(form);
        copyText(JSON.stringify(body, null, 2), requestBodyCopyButton);
      }
      return;
    }
    const responseCopyButton = event.target.closest('[data-copy-response]');
    if (responseCopyButton && !responseCopyButton.disabled) {
      const card = responseCopyButton.closest('.operation-card');
      const output = $('[data-response-output]', card);
      if (output) copyText(card.dataset.responseJson || output.textContent, responseCopyButton);
      return;
    }
    const responseViewButton = event.target.closest('[data-response-view]');
    if (responseViewButton && !responseViewButton.disabled) {
      setResponseView(responseViewButton.closest('.operation-card'), responseViewButton.dataset.responseView);
    }
  });

  document.addEventListener('submit', (event) => {
    if (event.target.matches('[data-request-form]')) {
      event.preventDefault();
      executeRequest(event.target);
    }
  });

  search?.addEventListener('input', () => filterOperations(search.value));
  window.addEventListener('resize', () => {
    if (lenis) {
      const locked = document.body.classList.contains('docs-sidebar-open')
        || (document.body.classList.contains('docs-control-nav-open')
          && window.matchMedia('(max-width: 900px)').matches);
      if (locked) lenis.stop();
      else lenis.start();
    }
    if (window.innerWidth > 680) closeSidebar();
  });
  [authApp, authToken, authJwt].forEach((input) => input?.addEventListener('input', updateHeaderPreviews));
  saveHeadersButton?.addEventListener('click', saveHeaders);
  clearHeadersButton?.addEventListener('click', clearHeaders);

  const loadSpec = async () => {
    try {
      const response = await fetch(`${docsBase}/openapi/${encodeURIComponent(group)}`, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Docs-Version': version } });
      if (!response.ok) throw new Error(`Kontrak API tidak dapat dimuat (${response.status}).`);
      state.spec = await response.json();
      state.operations = Object.entries(state.spec.paths || {}).flatMap(([path, pathItem]) => methods.filter((method) => pathItem?.[method]).map((method) => ({ id: operationId(method, path), path, method: method.toUpperCase(), operation: pathItem[method] })));
      state.visible = state.operations;
      authApp.value = defaultApp;
      loadStoredHeaders();
      renderServers();
      renderContent();
      updateHeaderPreviews();
      updateCount(state.operations.length);
    } catch (error) {
      content.innerHTML = `<div class="docs-error">${escapeHtml(error.message || 'Dokumentasi gagal dimuat.')}</div>`;
      updateCount(0);
    }
  };

  loadSpec();
})();
