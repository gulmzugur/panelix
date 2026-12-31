(() => {
  'use strict';
  const config = document.getElementById('panelix-live').dataset;
  const panel = document.querySelector('[data-release-status]');
  const labels = panel ? JSON.parse(panel.dataset.labels) : {};
  const running = phase => ['verifying', 'downloading', 'backup', 'installing'].includes(phase);
  let phase = panel?.dataset.releaseStatus || '';
  let last, socket, retry, timer, pending = false, dirty = false, stopped = false;

  const test = document.querySelector('[data-notification-test]');
  test?.addEventListener('click', async () => {
    const feedback = document.querySelector('[data-notification-feedback]');
    test.disabled = true;
    try {
      const response = await fetch(test.dataset.notificationTest, {
        method: 'POST', body: new URLSearchParams({_token: test.dataset.token})
      });
      if (!response.ok || !(await response.json()).sent) throw new Error();
      feedback.textContent = feedback.dataset.ok;
      if (socket?.readyState !== 1) refresh();
    } catch {
      feedback.textContent = feedback.dataset.error;
    } finally {
      test.disabled = false;
    }
  });

  const log = document.querySelector('[data-update-entries]');
  const search = document.querySelector('[data-log-search]');
  const filter = document.querySelector('[data-log-filter]');
  function filterLog() {
    const query = search.value.trim().toLocaleLowerCase();
    let visible = 0;
    log.querySelectorAll('[data-log-level]').forEach(row => {
      row.hidden = Boolean((filter.value && filter.value !== row.dataset.logLevel) ||
        !row.textContent.toLocaleLowerCase().includes(query));
      if (!row.hidden) visible++;
    });
    const empty = log.querySelector('[data-log-empty]');
    if (empty) empty.hidden = visible > 0;
  }
  search?.addEventListener('input', filterLog);
  filter?.addEventListener('change', filterLog);

  async function reloadLog() {
    const response = await fetch(location.href, {cache: 'no-store', signal: AbortSignal.timeout(6000)});
    if (!response.ok || response.redirected) return;
    const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
    const entries = doc.querySelector('[data-update-entries]');
    if (entries && entries.innerHTML !== log.innerHTML) {
      log.replaceChildren(...entries.childNodes);
      filterLog();
    }
  }

  function update(next) {
    if (!next && next !== '') return;
    if (!panel) return;
    const busy = running(next);
    const previous = phase;
    phase = next;
    panel.dataset.releaseStatus = next;
    panel.querySelector('[data-phase]').textContent = labels[next] || '';
    for (const button of document.querySelectorAll('[data-release-review],[data-release-confirm],[data-release-check]')) {
      button.disabled = busy;
      button.setAttribute('aria-busy', String(busy));
      if (button.hasAttribute('data-release-review')) {
        button.textContent = busy ? panel.dataset.busy : button.dataset.idle;
      }
    }
    if (busy) document.querySelector('#release-confirm[open]')?.close();
    if (!log && next === 'completed' && previous !== next) location.reload();
  }

  document.querySelector('#release-confirm form')?.addEventListener('submit', event => {
    if (running(phase)) {
      event.preventDefault();
      return;
    }
    if (!event.defaultPrevented) update('verifying');
  });

  function notify(item) {
    if (location.pathname === config.inbox) {
      location.reload();
      return;
    }
    const toast = document.createElement('a');
    toast.href = item.url || config.inbox;
    toast.className = 'fixed bottom-20 right-4 z-[150] max-w-sm rounded-xl border border-line bg-surface p-4 text-ink shadow-xl md:bottom-5';
    toast.style.maxWidth = 'min(24rem, 90vw)';
    toast.style.borderLeft = '4px solid ' + (item.type === 'error' ? '#dc2626' : '#0d9488');
    toast.setAttribute('role', item.type === 'error' ? 'alert' : 'status');
    const title = document.createElement('strong');
    title.textContent = item.title;
    const detail = document.createElement('div');
    detail.textContent = item.message;
    toast.append(title, detail);
    if (item.url) {
      const go = document.createElement('span');
      go.className = 'mt-2 block text-sm font-medium text-brand';
      go.textContent = config.go + ' →';
      toast.append(go);
    }
    document.body.append(toast);
    setTimeout(() => toast.remove(), 7000);
  }

  async function refresh() {
    if (stopped) return;
    if (pending) { dirty = true; return; }
    pending = true;
    clearTimeout(timer);
    try {
      const response = await fetch(config.url, {cache: 'no-store', signal: AbortSignal.timeout(8000)});
      if (response.redirected || [401, 403].includes(response.status)) {
        stopped = true;
        socket?.close();
        return;
      }
      if (!response.ok) return;
      const data = await response.json();
      const reload = log && (running(data.release) || data.release !== phase);
      update(data.release);
      const dot = document.querySelector('[data-unread-dot]');
      if (dot) dot.hidden = !data.unread;
      if (last !== undefined && data.latest && data.latest.uuid !== last && data.unread) notify(data.latest);
      last = data.latest?.uuid || null;
      if (reload) await reloadLog();
    } catch {
      // The panel may restart during an upgrade. Keep the last confirmed state.
    } finally {
      pending = false;
      const delay = running(phase) ? 2500 : socket?.readyState === 1 ? 60000 : 12000;
      if (!stopped) timer = setTimeout(refresh, dirty ? 100 : delay);
      dirty = false;
    }
  }

  function reconnect() {
    clearTimeout(retry);
    if (!stopped) retry = setTimeout(connect, 15000);
  }

  async function connect() {
    if (stopped || !window.WebSocket) return;
    try {
      const response = await fetch(config.ticket, {
        method: 'POST', body: new URLSearchParams({_token: config.csrf}), cache: 'no-store'
      });
      if (!response.ok || response.redirected) return;
      const {token} = await response.json();
      if (stopped || !token) return;
      const url = new URL('/terminal-ws', location.href);
      url.protocol = location.protocol === 'https:' ? 'wss:' : 'ws:';
      url.searchParams.set('token', token);
      socket = new WebSocket(url);
      socket.onmessage = event => { if (event.data === 'refresh') refresh(); };
      socket.onclose = reconnect;
    } catch { reconnect(); }
  }

  window.addEventListener('pagehide', () => {
    stopped = true;
    clearTimeout(timer);
    clearTimeout(retry);
    socket?.close();
  });
  window.addEventListener('pageshow', event => {
    if (event.persisted) { stopped = false; refresh(); connect(); }
  });
  refresh();
  connect();
})();
