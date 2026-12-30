
(function () {
  'use strict';

  const terminal = document.getElementById('px-terminal');
  const WS_URL_OVERRIDE = terminal.dataset.url;
  const WS_TOKEN = terminal.dataset.token;
  terminal.removeAttribute('data-token');


  var term = null, ws = null;
  var manualClose = false;
  var badge = document.getElementById('px-term-badge');
  var badgeLabel = document.getElementById('px-term-badge-label');
  var dot = document.getElementById('px-term-dot');
  var statusEl = document.getElementById('px-term-status');
  var sizeEl = document.getElementById('px-term-size');
  var hostEl = document.getElementById('px-terminal');

  function setBadge(state) {
    if (badge) badge.className = 'badge ' + (state === 'up' ? 'badge-success' : state === 'down' ? 'badge-danger' : 'badge-neutral');
    if (badgeLabel) badgeLabel.textContent = state === 'up' ? pxT('Bağlı') : state === 'down' ? pxT('Kopuk') : pxT('Bağlanıyor');
    if (dot) dot.className = 'status-dot !w-1.5 !h-1.5 !shadow-none ' + (state === 'up' ? 'ok' : state === 'down' ? 'bad' : 'warn');
    if (statusEl) statusEl.textContent = state === 'up' ? pxT('WebSocket bağlı') : state === 'down' ? pxT('Bağlantı kesildi') : state === 'page-load' ? pxT('xterm.js yüklenemedi') : state === 'forbidden' ? pxT('Yetki yok (admin gerekli)') : pxT('WebSocket bağlanıyor');
  }

  function termCols() {
    if (!hostEl) return 120;
    return Math.max(40, Math.floor((hostEl.clientWidth - 24) / 7.2));
  }

  function termRows() {
    if (!hostEl) return 32;
    return Math.max(16, Math.floor((hostEl.clientHeight - 24) / 17));
  }

  function wsUrl() {
    var url = WS_URL_OVERRIDE || (location.protocol === 'https:' ? 'wss://' : 'ws://') + location.host + '/terminal-ws';
    return url + '?token=' + encodeURIComponent(WS_TOKEN || '');
  }

  function connect() {
    if (!window.Terminal) {
      setBadge('page-load');
      return;
    }

    if (!WS_TOKEN) {
      setBadge('forbidden');
      hostEl.textContent = pxT('Terminal için yönetici oturumu gereklidir.');
      return;
    }


    if (ws && (ws.readyState === 0 || ws.readyState === 1)) {
      return;
    }

    if (!term) {
      term = new Terminal({
        fontFamily: '"Geist Mono", ui-monospace, monospace',
        fontSize: 13,
        lineHeight: 1.25,
        cols: termCols(),
        rows: termRows(),
        cursorBlink: true,
        theme: {
          background: '#0D1526',
          foreground: '#C3CBDC',
          cursor: '#3B82F6',
          selectionBackground: 'rgba(59,130,246,.3)',
          brightBlack: '#BDCCE3', black: '#0D1526', red: '#F04438', green: '#12B76A', yellow: '#F79009',
          blue: '#3B82F6', magenta: '#8B5CF6', cyan: '#38BDF8', white: '#E7ECF5',
        },
      });
      term.open(hostEl);
      term.onData(function (d) {
        if (ws && ws.readyState === 1) ws.send(d);
      });
    }

    setBadge('connecting');
    manualClose = false;

    var sock = new WebSocket(wsUrl());
    sock.binaryType = 'arraybuffer';
    ws = sock;

    sock.onopen = function () {
      if (ws !== sock) return;
      sock.__opened = true;

      setBadge('up');
      sock.send(JSON.stringify({ type: 'resize', cols: termCols(), rows: termRows() }));
      if (sizeEl) sizeEl.textContent = termCols() + '×' + termRows();
    };

    sock.onmessage = function (e) {
      if (ws !== sock) return;
      // Binary frame: TextDecoder geçersiz UTF-8'i replacement char'a düşürür
      term.write(typeof e.data === 'string' ? e.data : new TextDecoder().decode(e.data));
    };

    sock.onclose = function (ev) {
      if (ws !== sock) return;
      ws = null;
      setBadge('down');

      if (manualClose) return;

      // Hiç açılamadı (401/403): token süresi/kullanımı bitmiş olabilir —
      // otomatik deneme anlamsız, kullanıcıya sayfa yenileme söyle.
      if (!sock.__opened) {
        term.writeln('\x1b[90m['+pxT('Bağlantı reddedildi — token süresi/kullanımı dolmuş olabilir, sayfayı yenileyin')+']\x1b[0m\r\n');
        return;
      }



      term.writeln('\x1b[90m\r\n['+pxT('bağlantı kapandı — Yeniden Bağlan ile tekrar deneyin')+']\x1b[0m');
    };

    sock.onerror = function () {
      if (ws !== sock) return;
      setBadge('down');
    };
  }

  var reconnectBtn = document.getElementById('px-term-reconnect');
  if (reconnectBtn) reconnectBtn.addEventListener('click', function () {



    if (ws) {
      manualClose = true;
      try { ws.close(); } catch (e) {}
    }

    location.reload();
  });

  window.addEventListener('resize', function () {
    if (!ws || ws.readyState !== 1 || !term) return;
    var c = termCols(), r = termRows();
    if (c !== term.cols || Math.min(50, r) !== term.rows) {
      term.resize(c, Math.min(50, r));
      ws.send(JSON.stringify({ type: 'resize', cols: c, rows: Math.min(50, r) }));
      if (sizeEl) sizeEl.textContent = c + '×' + Math.min(50, r);
    }
  });

  window.addEventListener('pagehide', () => {
    manualClose = true;

    ws?.close();
    term?.dispose();
  });
  connect();
})();
