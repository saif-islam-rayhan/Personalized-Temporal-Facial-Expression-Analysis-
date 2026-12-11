/* PTFEA live camera: webcam -> live engine (127.0.0.1) -> overlay, emotion bars, deviation chart, class.
   On stop the recording is uploaded to Laravel and analyzed by the normal offline pipeline. */
(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  // ---------- upload / live tabs ----------
  const tabs = $$('.mode-tabs [data-mode]');
  tabs.forEach((b) => b.addEventListener('click', () => {
    tabs.forEach((x) => x.setAttribute('aria-selected', x === b ? 'true' : 'false'));
    $$('[data-mode-panel]').forEach((p) => { p.hidden = p.dataset.modePanel !== b.dataset.mode; });
    const url = new URL(location.href);
    url.pathname = url.pathname.replace(/\/admin\/(live|analyses\/create)$/, b.dataset.mode === 'live' ? '/admin/live' : '/admin/analyses/create');
    history.replaceState(null, '', url);
    if (b.dataset.mode === 'live') requestAnimationFrame(drawChart);
  }));

  const root = $('[data-live]');
  if (!root) return;

  const ENGINE = root.dataset.engine, TOKEN = root.dataset.token;
  const csrf = $('meta[name="csrf-token"]')?.content;
  const COLORS = { Transient: '#338ced', Persistent: '#e76624', Recurrent: '#00a888', BaselineStable: '#8fa3b8' };
  const FPS = 10, SEND_W = 480, ANALYZE_MS = 500;

  const video = $('video', root), overlay = $('.live-overlay', root), chart = $('.live-chart', root);
  const ui = {
    chip: $('.engine-chip', root), badge: $('.live-badge', root), cal: $('.live-cal', root),
    empty: $('.live-empty', root), noface: $('.live-noface', root), start: $('[data-live-start]', root),
    stop: $('[data-live-stop]', root), done: $('.live-done', root), err: $('[data-live-error]', root),
    pill: $('[data-class]', root), stab: $('[data-stab]', root), base: $('[data-base]', root),
  };

  let stream = null, sid = null, recorder = null, chunks = [], running = false, t0 = 0;
  let lastAnalyze = 0, analysis = null, lastFrame = null, blob = null, timer = null;
  const grab = document.createElement('canvas');

  // ---------- helpers ----------
  const api = (path, opts = {}) => fetch(ENGINE + path, {
    ...opts, headers: { 'X-PTFEA-Live': TOKEN, ...(opts.headers || {}) },
  });
  const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
  const fmtTime = (s) => `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
  const toast = (m, k) => (window.ptfeaToast ? window.ptfeaToast(m, k) : null);

  function engineState(state, text) {
    ui.chip.dataset.engineState = state;
    $('span', ui.chip).textContent = text;
  }
  function showError(msg) {
    ui.err.hidden = !msg;
    ui.err.classList.toggle('err', !!msg);
    $('div', ui.err).innerHTML = msg || '';
  }

  async function healthy() {
    try { const r = await api('/health', { signal: AbortSignal.timeout(1500) }); return r.ok; } catch { return false; }
  }

  async function ensureEngine() {
    if (await healthy()) { engineState('ready', 'Engine ready'); return true; }
    engineState('starting', 'Starting engine…');
    try {
      const r = await fetch(root.dataset.startUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' } });
      const j = await r.json();
      if (!j.ok) throw new Error(j.message || 'engine offline');
    } catch (e) {
      engineState('offline', 'Engine offline');
      showError('The live engine could not start. Run it in a terminal:<br><code>cd ~/ptfea &amp;&amp; PYTHONPATH=. .venv/bin/python scripts/live_server.py</code>');
      return false;
    }
    for (let i = 0; i < 60; i++) {           // torch + MediaPipe load in ~5-15 s
      await sleep(700);
      if (await healthy()) { engineState('ready', 'Engine ready'); return true; }
    }
    engineState('offline', 'Engine offline');
    showError('The live engine did not answer. See <code>backend/storage/logs/live-engine.log</code>.');
    return false;
  }

  // ---------- start / stop ----------
  async function start() {
    showError('');
    ui.done.hidden = true;
    ui.start.disabled = true;
    try {
      stream = await navigator.mediaDevices.getUserMedia({ video: { width: { ideal: 640 }, height: { ideal: 480 }, facingMode: 'user' }, audio: false });
    } catch (e) {
      ui.start.disabled = false;
      showError(e.name === 'NotAllowedError'
        ? '<b>The browser has blocked the camera for this site.</b> Click the icon left of the address (ⓘ), set <b>Camera → Allow</b>, then reload the page (F5) and press Start again. You can also remove this site from the blocked list in <code>chrome://settings/content/camera</code>.'
        : e.name === 'NotReadableError'
          ? 'The camera is busy: another app (Zoom, Meet, another tab) is using it. Close that app and press Start again.'
          : e.name === 'NotFoundError'
            ? 'No camera was found on this computer.'
            : 'No camera could be opened: ' + e.message);
      return;
    }
    video.srcObject = stream;
    await video.play().catch(() => {});
    ui.empty.hidden = true;

    if (!(await ensureEngine())) { stopTracks(); ui.empty.hidden = false; ui.start.disabled = false; return; }

    const backend = $('input[name="live_backend"]:checked', root).value;
    const bs = parseFloat($('#liveBs').value);
    const r = await api('/sessions', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ backend, baseline_seconds: bs, baseline_mode: $('input[name="live_mode"]:checked', root).value }) });
    if (!r.ok) { showError('Could not open a live session (' + r.status + ').'); stopTracks(); ui.start.disabled = false; return; }
    sid = (await r.json()).id;

    chunks = []; blob = null;
    const mime = ['video/webm;codecs=vp9', 'video/webm;codecs=vp8', 'video/webm'].find((m) => window.MediaRecorder?.isTypeSupported(m));
    if (mime) {
      recorder = new MediaRecorder(stream, { mimeType: mime, videoBitsPerSecond: 2_500_000 });
      recorder.ondataavailable = (e) => { if (e.data.size) chunks.push(e.data); };
      recorder.start(1000);
    }

    analysis = null; lastFrame = null;
    running = true; t0 = performance.now(); lastAnalyze = 0;
    $$('.live-controls input', root).forEach((i) => { i.disabled = true; });
    ui.start.hidden = true; ui.start.disabled = false; ui.stop.hidden = false;
    ui.badge.hidden = false; ui.cal.hidden = false;
    setPhase('calibrating');
    resetReadouts();
    timer = setInterval(() => { $('.tm', ui.badge).textContent = fmtTime((performance.now() - t0) / 1000); }, 250);
    loop();
  }

  async function loop() {
    while (running) {
      const tick = performance.now();
      await sendFrame();
      const wait = 1000 / FPS - (performance.now() - tick);
      if (wait > 0) await sleep(wait);
    }
  }

  async function sendFrame() {
    if (!video.videoWidth) return;
    const w = SEND_W, h = Math.round(video.videoHeight * (SEND_W / video.videoWidth));
    grab.width = w; grab.height = h;
    grab.getContext('2d').drawImage(video, 0, 0, w, h);
    const jpg = await new Promise((r) => grab.toBlob(r, 'image/jpeg', 0.82));
    const ts = Math.round(performance.now() - t0);
    const doAnalyze = ts - lastAnalyze >= ANALYZE_MS;
    if (doAnalyze) lastAnalyze = ts;
    let res;
    try {
      res = await api(`/sessions/${sid}/frame?ts=${ts}&analyze=${doAnalyze ? 1 : 0}`, { method: 'POST', headers: { 'Content-Type': 'image/jpeg' }, body: jpg });
    } catch {
      engineState('offline', 'Engine lost'); showError('Lost the connection to the live engine.'); return stop();
    }
    if (!res.ok) {
      if (res.status === 409) { toast('Session limit reached, stopping', 'warn'); return stop(); }
      if (res.status === 404) { showError('The live session expired. Press Start again.'); return stop(); }
      return;
    }
    const f = await res.json();
    lastFrame = f;
    if (!running) return;
    drawOverlay(f);
    if (f.probs) setEmotions(f.probs);
    ui.noface.hidden = !!f.face;
    if (f.analysis) applyAnalysis(f.analysis);
  }

  async function stop() {
    if (!running) return;
    running = false;
    clearInterval(timer);
    ui.stop.hidden = true; ui.start.hidden = false;
    $$('.live-controls input', root).forEach((i) => { i.disabled = false; });
    const elapsed = (performance.now() - t0) / 1000;

    if (recorder && recorder.state !== 'inactive') {
      await new Promise((r) => { recorder.onstop = r; recorder.stop(); });
      blob = new Blob(chunks, { type: recorder.mimeType || 'video/webm' });
    }
    if (sid) {
      try { const r = await api(`/sessions/${sid}`); if (r.ok) applyAnalysis(await r.json()); } catch {}
      api(`/sessions/${sid}`, { method: 'DELETE' }).catch(() => {});
      sid = null;
    }
    stopTracks();
    overlay.getContext('2d').clearRect(0, 0, overlay.width, overlay.height);
    ui.badge.hidden = true; ui.cal.hidden = true; ui.noface.hidden = true;
    ui.empty.hidden = false;
    $('strong', ui.empty).textContent = 'Recording stopped';
    $('small', ui.empty).textContent = 'Save it for the full analysis, or press Start for a new take.';

    const cls = analysis?.phase === 'monitoring' ? analysis.class : null;
    $('[data-done-title]', ui.done).textContent = cls ? `Live result: ${cls}` : 'Recording finished';
    $('[data-done-sub]', ui.done).textContent = `${fmtTime(elapsed)} recorded` + (cls ? ` · ${analysis.aggregates.K} episode(s) · baseline ${analysis.emotion?.baseline_emotion || '—'}` : ' · too short for a result (needs the baseline window + a few seconds)');
    const dl = $('[data-live-download]', ui.done);
    if (blob) { dl.href = URL.createObjectURL(blob); dl.hidden = false; } else { dl.hidden = true; }
    $('[data-live-save]', ui.done).disabled = !blob;
    ui.done.hidden = false;
  }

  function stopTracks() {
    stream?.getTracks().forEach((t) => t.stop());
    stream = null; video.srcObject = null;
  }

  async function save() {
    if (!blob) return;
    const fd = new FormData();
    const stamp = new Date().toISOString().slice(0, 16).replace(/[-:T]/g, '');
    fd.append('video', blob, `live-camera-${stamp}.webm`);
    fd.append('feature_backend', $('input[name="live_backend"]:checked', root).value);
    fd.append('baseline_mode', $('input[name="live_mode"]:checked', root).value);
    fd.append('baseline_seconds', $('#liveBs').value);
    fd.append('smooth', 'moving_average');
    fd.append('source', 'camera');
    if (analysis?.class) fd.append('notes', `Live camera session. Live result: ${analysis.class}, ${analysis.aggregates.K} episode(s).`);
    const busy = $('#busy');
    if (busy) { $('#busyMsg', busy).textContent = 'Running the full PTFEA pipeline on your recording…'; busy.classList.add('on'); }
    try {
      const r = await fetch(root.dataset.storeUrl, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': csrf } });
      if (!r.ok) throw new Error('HTTP ' + r.status);
      // success redirects to /admin/analyses/{uuid}; anything else means the upload was rejected
      if (!/\/admin\/analyses\/[0-9a-f-]{36}$/.test(new URL(r.url).pathname)) {
        throw new Error('the server rejected the recording (' + (blob.size / 1048576).toFixed(1) + ' MB). Start the app with backend/serve.sh so uploads up to 100 MB are allowed.');
      }
      location.href = r.url;
    } catch (e) {
      busy?.classList.remove('on');
      showError('Saving failed: ' + e.message);
    }
  }

  function discard() {
    blob = null; chunks = []; analysis = null;
    ui.done.hidden = true;
    $('strong', ui.empty).textContent = 'Camera is off';
    $('small', ui.empty).textContent = 'Press Start. The browser asks for camera permission once.';
    resetReadouts(); drawChart();
  }

  // ---------- rendering ----------
  function setPhase(p) {
    ui.badge.dataset.phase = p;
    $('.ph', ui.badge).textContent = p === 'monitoring' ? 'Live · monitoring' : 'Calibrating';
  }

  function resetReadouts() {
    ui.pill.textContent = '—'; ui.pill.style.removeProperty('--c');
    ui.stab.textContent = 'Waiting for the baseline';
    ui.base.textContent = '—';
    $$('[data-r]', root).forEach((n) => { n.textContent = '—'; });
    setEmotions({});
  }

  function setEmotions(p) {
    $$('.live-emo .row', root).forEach((row) => {
      const v = p[row.dataset.emo] || 0;
      $('i', row).style.width = (v * 100).toFixed(1) + '%';
      $('b', row).textContent = Math.round(v * 100) + '%';
      row.classList.toggle('top', v > 0 && v === Math.max(...Object.values(p)));
    });
  }

  function applyAnalysis(a) {
    analysis = a;
    if (a.phase === 'calibrating') {
      setPhase('calibrating');
      ui.cal.hidden = !running;
      $('.bar i', ui.cal).style.width = (a.progress * 100).toFixed(0) + '%';
      $('b', ui.cal).textContent = Math.max(0, a.baseline_seconds - a.elapsed).toFixed(1);
    } else if (a.phase === 'monitoring') {
      setPhase('monitoring');
      ui.cal.hidden = true;
      ui.pill.textContent = a.class;
      ui.pill.style.setProperty('--c', COLORS[a.class] || '#8fa3b8');
      ui.stab.textContent = (a.stability ? a.stability + ' · ' : '') + `τ ${a.tau.toFixed(2)} · ${a.fps.toFixed(1)} fps`;
      const g = a.aggregates || {};
      $('[data-r="M_peak"]', root).textContent = (g.M_peak ?? 0).toFixed(2);
      $('[data-r="D_max"]', root).textContent = (g.D_max ?? 0).toFixed(1) + 's';
      $('[data-r="K"]', root).textContent = g.K ?? 0;
      $('[data-r="N_return"]', root).textContent = `${g.N_return ?? 0} / ${g.K ?? 0}`;
      const be = a.emotion?.baseline_emotion;
      ui.base.textContent = be ? `${be} (${Math.round((a.emotion.baseline_confidence || 0) * 100)}%)` : '—';
    }
    drawChart();
  }

  function drawOverlay(f) {
    const r = video.getBoundingClientRect(), dpr = devicePixelRatio || 1;
    if (overlay.width !== Math.round(r.width * dpr)) { overlay.width = Math.round(r.width * dpr); overlay.height = Math.round(r.height * dpr); }
    const c = overlay.getContext('2d'), W = overlay.width, H = overlay.height;
    c.clearRect(0, 0, W, H);
    if (!f.face) return;
    // video uses object-fit: cover -> map normalized coords into the visible box
    const vw = video.videoWidth, vh = video.videoHeight, s = Math.max(W / vw, H / vh);
    const ox = (W - vw * s) / 2, oy = (H - vh * s) / 2;
    const X = (x) => ox + x * vw * s, Y = (y) => oy + y * vh * s;
    c.fillStyle = 'rgba(46,196,182,.75)';
    const pts = f.points, rad = 1.1 * dpr;
    for (let i = 0; i < pts.length; i += 2) { c.beginPath(); c.arc(X(pts[i]), Y(pts[i + 1]), rad, 0, 6.283); c.fill(); }
    const [x0, y0, x1, y1] = f.box, L = 18 * dpr;
    const col = analysis?.phase === 'monitoring' ? (COLORS[analysis.class] || '#2ec4b6') : '#2ec4b6';
    c.strokeStyle = col; c.lineWidth = 2.5 * dpr; c.lineCap = 'round';
    [[X(x0), Y(y0), 1, 1], [X(x1), Y(y0), -1, 1], [X(x0), Y(y1), 1, -1], [X(x1), Y(y1), -1, -1]].forEach(([x, y, dx, dy]) => {
      c.beginPath(); c.moveTo(x + dx * L, y); c.lineTo(x, y); c.lineTo(x, y + dy * L); c.stroke();
    });
  }

  function niceMax(v) {
    const p = Math.pow(10, Math.floor(Math.log10(v))), n = v / p;
    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 2.5 ? 2.5 : n <= 5 ? 5 : 10) * p;
  }

  let hoverX = null;
  function drawChart() {
    const wrap = chart.parentElement, dpr = devicePixelRatio || 1;
    const Wc = wrap.clientWidth - 2, Hc = 220;
    if (!Wc) return;
    chart.style.width = Wc + 'px'; chart.style.height = Hc + 'px';
    chart.width = Wc * dpr; chart.height = Hc * dpr;
    const c = chart.getContext('2d'); c.setTransform(dpr, 0, 0, dpr, 0, 0);
    const m = { t: 14, r: 14, b: 26, l: 40 }, iw = Wc - m.l - m.r, ih = Hc - m.t - m.b;
    const a = analysis, bs = parseFloat($('#liveBs').value);
    const ser = a?.series, n = ser?.t?.length || 0;
    const T = Math.max(bs + 6, n ? ser.t[n - 1] : (a?.elapsed || 0), 10);
    const dmax = n ? Math.max(...ser.d.filter((v) => v != null), 0) : 0;
    const maxY = niceMax(Math.max(dmax, a?.tau || 0, 1) * 1.1);
    const X = (s) => m.l + (s / T) * iw, Y = (v) => m.t + ih - (Math.min(v, maxY) / maxY) * ih;

    c.font = '11px Inter, system-ui, sans-serif'; c.fillStyle = '#8ea7b8'; c.strokeStyle = 'rgba(214,232,242,.09)'; c.lineWidth = 1;
    for (let k = 0; k <= 4; k++) {
      const v = (maxY / 4) * k, y = Math.round(Y(v)) + 0.5;
      c.beginPath(); c.moveTo(m.l, y); c.lineTo(m.l + iw, y); c.stroke();
      c.textAlign = 'right'; c.fillText(+v.toFixed(1), m.l - 8, y + 4);
    }
    const step = T > 120 ? 20 : T > 60 ? 10 : T > 25 ? 5 : 2;
    c.textAlign = 'center';
    for (let s = 0; s <= T; s += step) c.fillText(s + 's', X(s), Hc - 8);

    // baseline window (teal), grows during calibration
    const calEnd = a?.baseline?.end_s ?? Math.min(bs, a?.elapsed || 0);
    const calStart = a?.baseline?.start_s ?? 0;
    if (calEnd > calStart) {
      c.fillStyle = 'rgba(46,196,182,.08)'; c.fillRect(X(calStart), m.t, X(calEnd) - X(calStart), ih);
      c.strokeStyle = 'rgba(46,196,182,.4)'; c.setLineDash([3, 3]); c.strokeRect(X(calStart) + 0.5, m.t + 0.5, X(calEnd) - X(calStart), ih); c.setLineDash([]);
      c.fillStyle = '#2ec4b6'; c.textAlign = 'left'; c.fillText('baseline', X(calStart) + 6, m.t + 13);
    }
    if (!n) {
      c.fillStyle = '#8ea7b8'; c.textAlign = 'center';
      c.fillText(running ? 'Learning your baseline… the curve starts after the window' : 'Press Start to see your deviation curve live', m.l + iw / 2, m.t + ih / 2);
      return;
    }
    const col = COLORS[a.class] || '#e76624';
    // episodes: fill under the curve where elevated
    c.fillStyle = col + '55';
    for (let i = 1; i < n; i++) {
      if (!ser.elevated[i] || ser.d[i] == null || ser.d[i - 1] == null) continue;
      c.beginPath(); c.moveTo(X(ser.t[i - 1]), Y(0)); c.lineTo(X(ser.t[i - 1]), Y(ser.d[i - 1])); c.lineTo(X(ser.t[i]), Y(ser.d[i])); c.lineTo(X(ser.t[i]), Y(0)); c.closePath(); c.fill();
    }
    // tau
    c.strokeStyle = '#e7d7b8'; c.globalAlpha = 0.85; c.setLineDash([5, 4]);
    c.beginPath(); c.moveTo(m.l, Y(a.tau)); c.lineTo(m.l + iw, Y(a.tau)); c.stroke(); c.setLineDash([]); c.globalAlpha = 1;
    c.fillStyle = '#e7d7b8'; c.textAlign = 'right'; c.fillText('τ ' + a.tau.toFixed(2), m.l + iw - 4, Y(a.tau) - 5);
    // deviation line
    c.strokeStyle = '#e8f2f7'; c.lineWidth = 2; c.lineJoin = 'round';
    c.beginPath(); let pen = false;
    for (let i = 0; i < n; i++) {
      const v = ser.d[i]; if (v == null) { pen = false; continue; }
      pen ? c.lineTo(X(ser.t[i]), Y(v)) : c.moveTo(X(ser.t[i]), Y(v)); pen = true;
    }
    c.stroke();
    // head dot
    const li = n - 1;
    if (ser.d[li] != null) {
      c.fillStyle = ser.elevated[li] ? col : '#e8f2f7';
      c.beginPath(); c.arc(X(ser.t[li]), Y(ser.d[li]), 4.5, 0, 6.283); c.fill();
      c.strokeStyle = '#0e1f2e'; c.lineWidth = 2; c.stroke();
    }
    // hover crosshair + readout
    if (hoverX != null && hoverX >= m.l && hoverX <= m.l + iw) {
      const ts = ((hoverX - m.l) / iw) * T;
      let j = 0; while (j < n - 1 && ser.t[j] < ts) j++;
      if (ser.d[j] != null) {
        c.strokeStyle = 'rgba(214,232,242,.35)'; c.lineWidth = 1;
        c.beginPath(); c.moveTo(X(ser.t[j]), m.t); c.lineTo(X(ser.t[j]), m.t + ih); c.stroke();
        c.fillStyle = '#e8f2f7'; c.beginPath(); c.arc(X(ser.t[j]), Y(ser.d[j]), 4, 0, 6.283); c.fill();
        const label = `${ser.t[j].toFixed(1)}s · d ${ser.d[j].toFixed(2)}${ser.elevated[j] ? ' · above τ' : ''}`;
        c.font = '12px Inter, system-ui, sans-serif';
        const tw = c.measureText(label).width + 16, bx = Math.min(Math.max(X(ser.t[j]) - tw / 2, m.l), m.l + iw - tw);
        c.fillStyle = 'rgba(10,23,36,.95)'; c.strokeStyle = 'rgba(214,232,242,.16)';
        c.beginPath(); c.roundRect(bx, m.t + 2, tw, 24, 6); c.fill(); c.stroke();
        c.fillStyle = '#e8f2f7'; c.textAlign = 'left'; c.fillText(label, bx + 8, m.t + 18);
      }
    }
  }
  chart.addEventListener('mousemove', (e) => { hoverX = e.clientX - chart.getBoundingClientRect().left; drawChart(); });
  chart.addEventListener('mouseleave', () => { hoverX = null; drawChart(); });
  window.addEventListener('resize', () => drawChart());

  ui.start.addEventListener('click', start);
  ui.stop.addEventListener('click', stop);
  $('[data-live-save]', root).addEventListener('click', save);
  $('[data-live-discard]', root).addEventListener('click', discard);
  $('#liveBs').addEventListener('input', () => { if (!running) drawChart(); });
  window.addEventListener('beforeunload', () => { if (sid) api(`/sessions/${sid}`, { method: 'DELETE', keepalive: true }).catch(() => {}); stopTracks(); });

  drawChart();
  healthy().then((ok) => engineState(ok ? 'ready' : 'idle', ok ? 'Engine ready' : 'Engine starts on Start'));
})();
