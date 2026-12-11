/* PTFEA admin: shell, palette, tables, forms and small SVG charts (no dependencies). */
(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const csrf = $('meta[name="csrf-token"]')?.content;
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // ---------- sidebar ----------
  const root = document.documentElement;
  $('#collapse')?.addEventListener('click', () => {
    root.classList.toggle('side-mini');
    localStorage.setItem('ptfea.sidebar', root.classList.contains('side-mini') ? 'mini' : 'full');
  });
  $('#burger')?.addEventListener('click', () => root.classList.add('side-open'));
  $('#scrim')?.addEventListener('click', () => root.classList.remove('side-open'));

  // ---------- user menu ----------
  const userBtn = $('#userBtn'), userMenu = $('#userMenu');
  userBtn?.addEventListener('click', (e) => { e.stopPropagation(); const o = userMenu.classList.toggle('open'); userBtn.setAttribute('aria-expanded', o); });
  document.addEventListener('click', (e) => { if (userMenu && !userMenu.contains(e.target)) { userMenu.classList.remove('open'); userBtn?.setAttribute('aria-expanded', 'false'); } });

  // ---------- toasts ----------
  function toast(msg, kind = 'ok') {
    const box = $('#toasts'); if (!box) return;
    const t = document.createElement('div');
    t.className = 'a-toast ' + kind; t.innerHTML = `<span>${esc(msg)}</span>`;
    box.appendChild(t); setTimeout(() => dismiss(t), 4200);
  }
  const dismiss = (t) => { t.classList.add('hide'); setTimeout(() => t.remove(), 350); };
  $$('#toasts .a-toast').forEach((t) => setTimeout(() => dismiss(t), 5200));
  window.ptfeaToast = toast;

  // ---------- command palette ----------
  const pal = $('#palette'), palQ = $('#palQ'), palList = $('#palList');
  let palItems = [], palIdx = 0, palTimer;
  function renderPal(results) {
    const q = palQ.value.trim().toLowerCase();
    const pages = (window.PTFEA?.pages || []).filter((p) => !q || p.title.toLowerCase().includes(q));
    palItems = [...results.map((r) => ({ ...r, kind: 'Analyses' })), ...pages.map((p) => ({ ...p, meta: 'Page', kind: 'Pages' }))];
    palIdx = 0;
    let html = '', last = '';
    palItems.forEach((it, i) => {
      if (it.kind !== last) { html += `<li class="h">${it.kind}</li>`; last = it.kind; }
      html += `<li><a href="${esc(it.url)}" data-i="${i}" class="${i === 0 ? 'on' : ''}"><span>${esc(it.title)}</span><small>${esc(it.meta || '')}</small></a></li>`;
    });
    palList.innerHTML = html || '<li class="h">No matches</li>';
  }
  async function searchPal() {
    try {
      const r = await fetch(window.PTFEA.searchUrl + '?q=' + encodeURIComponent(palQ.value), { headers: { Accept: 'application/json' } });
      renderPal(r.ok ? await r.json() : []);
    } catch { renderPal([]); }
  }
  function openPal() { if (!pal) return; pal.showModal(); palQ.value = ''; searchPal(); setTimeout(() => palQ.focus(), 10); }
  $('#openPalette')?.addEventListener('click', openPal);
  document.addEventListener('keydown', (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); pal?.open ? pal.close() : openPal(); }
    if (e.key === '/' && !/input|textarea|select/i.test(document.activeElement?.tagName || '')) { e.preventDefault(); openPal(); }
  });
  palQ?.addEventListener('input', () => { clearTimeout(palTimer); palTimer = setTimeout(searchPal, 140); });
  palQ?.addEventListener('keydown', (e) => {
    const links = $$('a[data-i]', palList); if (!links.length) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault(); palIdx = (palIdx + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length;
      links.forEach((l, i) => l.classList.toggle('on', i === palIdx)); links[palIdx].scrollIntoView({ block: 'nearest' });
    }
    if (e.key === 'Enter') { e.preventDefault(); location.href = links[palIdx].href; }
  });
  pal?.addEventListener('click', (e) => { if (e.target === pal) pal.close(); });

  // ---------- confirm + busy overlay ----------
  document.addEventListener('submit', (e) => {
    const f = e.target;
    if (f.dataset.confirm && !confirm(f.dataset.confirm)) { e.preventDefault(); return; }
    if (f.dataset.busy !== undefined) {
      const b = $('#busy'); if (b) { $('#busyMsg', b).textContent = f.dataset.busy || 'Running the PTFEA pipeline…'; b.classList.add('on'); }
    }
  });

  // ---------- table selection + bulk ----------
  const all = $('#selAll'), bulk = $('#bulkBar');
  const boxes = () => $$('input[name="ids[]"]');
  function syncBulk() {
    const n = boxes().filter((b) => b.checked).length;
    if (bulk) { bulk.classList.toggle('on', n > 0); $('#bulkN', bulk).textContent = n + ' selected'; }
    boxes().forEach((b) => b.closest('tr')?.classList.toggle('sel', b.checked));
    if (all) { all.checked = n > 0 && n === boxes().length; all.indeterminate = n > 0 && n < boxes().length; }
  }
  all?.addEventListener('change', () => { boxes().forEach((b) => (b.checked = all.checked)); syncBulk(); });
  document.addEventListener('change', (e) => { if (e.target.matches('input[name="ids[]"]')) syncBulk(); });
  $('#bulkClear')?.addEventListener('click', () => { boxes().forEach((b) => (b.checked = false)); syncBulk(); });

  // ---------- star toggle (AJAX) ----------
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-star]'); if (!btn) return;
    e.preventDefault();
    const on = !btn.classList.contains('on');
    btn.classList.toggle('on', on);
    try {
      const r = await fetch(btn.dataset.star, { method: 'PATCH', headers: { 'X-CSRF-TOKEN': csrf, 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ is_starred: on }) });
      if (!r.ok) throw new Error(); toast(on ? 'Starred' : 'Star removed');
    } catch { btn.classList.toggle('on', !on); toast('Could not save star', 'err'); }
  });

  // ---------- dropzone ----------
  $$('.drop').forEach((d) => {
    const input = $('input[type=file]', d), name = $('.fname', d), vid = $('video', d);
    ['dragenter', 'dragover'].forEach((ev) => d.addEventListener(ev, (e) => { e.preventDefault(); d.classList.add('over'); }));
    ['dragleave', 'drop'].forEach((ev) => d.addEventListener(ev, () => d.classList.remove('over')));
    d.addEventListener('drop', (e) => { e.preventDefault(); if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; input.dispatchEvent(new Event('change')); } });
    input.addEventListener('change', () => {
      const f = input.files[0]; if (!f) return;
      name.textContent = `${f.name} · ${(f.size / 1048576).toFixed(1)} MB`;
      if (vid) { vid.src = URL.createObjectURL(f); vid.style.display = 'block'; }
    });
  });

  // ---------- copy buttons ----------
  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-copy]'); if (!b) return;
    navigator.clipboard?.writeText(b.dataset.copy).then(() => toast('Copied'));
  });

  // =====================================================================
  // charts
  // =====================================================================
  const NS = 'http://www.w3.org/2000/svg';
  const el = (tag, attrs = {}, parent) => { const n = document.createElementNS(NS, tag); for (const k in attrs) n.setAttribute(k, attrs[k]); parent?.appendChild(n); return n; };
  const niceMax = (v) => { if (v <= 0) return 1; const p = Math.pow(10, Math.floor(Math.log10(v))); const n = v / p; return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p; };
  function tipFor(box) { let t = $('.chart-tip', box); if (!t) { t = document.createElement('div'); t.className = 'chart-tip'; box.appendChild(t); } return t; }
  function placeTip(box, tip, x, y) {
    const bw = box.clientWidth; tip.classList.add('on');
    const tw = tip.offsetWidth; tip.style.left = Math.min(Math.max(0, x + 14), bw - tw) + 'px'; tip.style.top = Math.max(0, y - tip.offsetHeight - 10) + 'px';
  }
  // rect with rounded top corners only (4px data end, flat on the baseline)
  const topRound = (x, y, w, h, r = 4) => { r = Math.min(r, w / 2, h); return `M${x},${y + h}V${y + r}Q${x},${y} ${x + r},${y}H${x + w - r}Q${x + w},${y} ${x + w},${y + r}V${y + h}Z`; };

  function stackBars(box, d) {
    const W = box.clientWidth, H = +box.dataset.h || 240, m = { t: 10, r: 8, b: 26, l: 30 };
    box.innerHTML = ''; const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, height: H, role: 'img', 'aria-label': box.dataset.label || 'bar chart' }, box);
    const n = d.labels.length, totals = d.labels.map((_, i) => d.series.reduce((s, se) => s + (se.values[i] || 0), 0));
    const max = niceMax(Math.max(1, ...totals)), iw = W - m.l - m.r, ih = H - m.t - m.b, bw = iw / n, barW = Math.max(4, Math.min(28, bw * 0.62));
    const y = (v) => m.t + ih - (v / max) * ih;
    const g = el('g', { class: 'grid' }, svg), ax = el('g', { class: 'axis' }, svg);
    const ticks = max <= 4 ? max : 4;
    for (let k = 0; k <= ticks; k++) { const v = (max / ticks) * k; el('line', { x1: m.l, x2: W - m.r, y1: y(v), y2: y(v) }, g); el('text', { x: m.l - 8, y: y(v) + 4, 'text-anchor': 'end' }, ax).textContent = Math.round(v); }
    const hl = el('rect', { class: 'hl', y: m.t, height: ih, width: bw, x: m.l, rx: 6, visibility: 'hidden' }, svg);
    d.labels.forEach((lab, i) => {
      const cx = m.l + bw * i + bw / 2; let acc = 0;
      d.series.forEach((se, si) => {
        const v = se.values[i] || 0; if (!v) return;
        const y0 = y(acc), y1 = y(acc + v), top = si === d.series.length - 1 || d.series.slice(si + 1).every((s2) => !(s2.values[i] || 0));
        const h = Math.max(0, y0 - y1 - (acc > 0 ? 2 : 0)); // 2px surface gap between stacked fills
        el('path', { d: top ? topRound(cx - barW / 2, y1, barW, h) : `M${cx - barW / 2},${y1}h${barW}v${h}h${-barW}Z`, fill: se.color }, svg);
        acc += v;
      });
      if (i % Math.ceil(n / 7) === 0 || i === n - 1) el('text', { x: cx, y: H - 6, 'text-anchor': 'middle', class: 'ax' }, svg).textContent = lab;
    });
    const tip = tipFor(box);
    const hit = el('rect', { class: 'hit', x: m.l, y: m.t, width: iw, height: ih }, svg);
    hit.addEventListener('mousemove', (e) => {
      const r = svg.getBoundingClientRect(), x = (e.clientX - r.left) * (W / r.width), i = Math.max(0, Math.min(n - 1, Math.floor((x - m.l) / bw)));
      hl.setAttribute('x', m.l + bw * i); hl.setAttribute('visibility', 'visible');
      tip.innerHTML = `<b>${esc(d.labels[i])}</b>` + d.series.map((se) => `<div class="r"><span><i class="sw" style="background:${se.color}"></i>${esc(se.name)}</span><strong>${se.values[i] || 0}</strong></div>`).join('') + `<div class="r"><span>Total</span><strong>${totals[i]}</strong></div>`;
      placeTip(box, tip, e.clientX - box.getBoundingClientRect().left, e.clientY - box.getBoundingClientRect().top);
    });
    hit.addEventListener('mouseleave', () => { tip.classList.remove('on'); hl.setAttribute('visibility', 'hidden'); });
  }

  function lineChart(box, d) {
    const W = box.clientWidth, H = +box.dataset.h || 240, m = { t: 12, r: 78, b: 26, l: 40 };
    box.innerHTML = ''; const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, height: H, role: 'img', 'aria-label': box.dataset.label || 'line chart' }, box);
    const n = d.x.length, iw = W - m.l - m.r, ih = H - m.t - m.b;
    const lo = d.min ?? 0, hi = d.max ?? 1;
    const X = (i) => m.l + (n === 1 ? iw / 2 : (i / (n - 1)) * iw), Y = (v) => m.t + ih - ((v - lo) / (hi - lo)) * ih;
    const fmt = d.pct ? (v) => (v * 100).toFixed(1) + '%' : (v) => (+v).toFixed(2);
    const g = el('g', { class: 'grid' }, svg), ax = el('g', { class: 'axis' }, svg);
    for (let k = 0; k <= 4; k++) { const v = lo + ((hi - lo) / 4) * k; el('line', { x1: m.l, x2: m.l + iw, y1: Y(v), y2: Y(v) }, g); el('text', { x: m.l - 8, y: Y(v) + 4, 'text-anchor': 'end' }, ax).textContent = d.pct ? Math.round(v * 100) + '%' : v.toFixed(1); }
    d.x.forEach((lab, i) => { if (i % Math.ceil(n / 8) === 0 || i === n - 1) el('text', { x: X(i), y: H - 6, 'text-anchor': 'middle', class: 'ax' }, svg).textContent = lab; });
    if (d.ref) { el('line', { x1: m.l, x2: m.l + iw, y1: Y(d.ref.v), y2: Y(d.ref.v), stroke: '#e7d7b8', 'stroke-dasharray': '4 4', opacity: .6 }, svg); el('text', { x: m.l + 6, y: Y(d.ref.v) - 6, class: 'ax' }, svg).textContent = d.ref.label; }
    const ends = [];
    d.series.forEach((se) => {
      const pts = se.values.map((v, i) => (v == null ? null : [X(i), Y(v)])).filter(Boolean);
      el('path', { d: 'M' + pts.map((p) => p.join(',')).join('L'), fill: 'none', stroke: se.color, 'stroke-width': 2, 'stroke-linejoin': 'round', 'stroke-linecap': 'round' }, svg);
      const last = pts[pts.length - 1]; if (last) { el('circle', { cx: last[0], cy: last[1], r: 4, fill: se.color, stroke: '#0e1f2e', 'stroke-width': 2 }, svg); ends.push({ y: last[1], se, v: se.values[se.values.length - 1] }); }
    });
    ends.sort((a, b) => a.y - b.y); for (let i = 1; i < ends.length; i++) if (ends[i].y - ends[i - 1].y < 14) ends[i].y = ends[i - 1].y + 14;
    ends.forEach((e) => { const t = el('text', { x: m.l + iw + 10, y: e.y + 4, fill: '#e8f2f7', 'font-size': 11, 'font-weight': 600 }, svg); t.textContent = `${e.se.name} ${fmt(e.v)}`; });
    const cross = el('line', { y1: m.t, y2: m.t + ih, stroke: 'rgba(255,255,255,.25)', x1: m.l, x2: m.l, visibility: 'hidden' }, svg);
    const dots = d.series.map((se) => el('circle', { r: 4.5, fill: se.color, stroke: '#0e1f2e', 'stroke-width': 2, cx: m.l, cy: m.t, visibility: 'hidden' }, svg));
    const tip = tipFor(box), hit = el('rect', { class: 'hit', x: m.l, y: m.t, width: iw, height: ih }, svg);
    hit.addEventListener('mousemove', (e) => {
      const r = svg.getBoundingClientRect(), x = (e.clientX - r.left) * (W / r.width), i = Math.max(0, Math.min(n - 1, Math.round(((x - m.l) / iw) * (n - 1))));
      cross.setAttribute('x1', X(i)); cross.setAttribute('x2', X(i)); cross.setAttribute('visibility', 'visible');
      d.series.forEach((se, k) => { const v = se.values[i]; dots[k].setAttribute('visibility', v == null ? 'hidden' : 'visible'); if (v != null) { dots[k].setAttribute('cx', X(i)); dots[k].setAttribute('cy', Y(v)); } });
      tip.innerHTML = `<b>${esc(d.xLabel || '')} ${esc(d.x[i])}</b>` + d.series.map((se) => `<div class="r"><span><i class="sw" style="background:${se.color}"></i>${esc(se.name)}</span><strong>${se.values[i] == null ? '—' : fmt(se.values[i])}</strong></div>`).join('');
      placeTip(box, tip, e.clientX - box.getBoundingClientRect().left, e.clientY - box.getBoundingClientRect().top);
    });
    hit.addEventListener('mouseleave', () => { tip.classList.remove('on'); cross.setAttribute('visibility', 'hidden'); dots.forEach((c) => c.setAttribute('visibility', 'hidden')); });
  }

  // Episode timeline for one analysis: calibration window, episodes (height = peak deviation), return markers.
  function timeline(box, d) {
    const W = box.clientWidth, H = +box.dataset.h || 220, m = { t: 22, r: 14, b: 30, l: 44 };
    box.innerHTML = ''; const svg = el('svg', { viewBox: `0 0 ${W} ${H}`, height: H, role: 'img', 'aria-label': 'Episode timeline' }, box);
    const iw = W - m.l - m.r, ih = H - m.t - m.b, T = Math.max(d.duration, 0.1);
    const maxP = niceMax(Math.max(d.tau || 0, ...d.segments.map((s) => s.peak || 0), 1));
    const X = (s) => m.l + (s / T) * iw, Y = (v) => m.t + ih - (v / maxP) * ih;
    const g = el('g', { class: 'grid' }, svg), ax = el('g', { class: 'axis' }, svg);
    for (let k = 0; k <= 4; k++) { const v = (maxP / 4) * k; el('line', { x1: m.l, x2: m.l + iw, y1: Y(v), y2: Y(v) }, g); el('text', { x: m.l - 8, y: Y(v) + 4, 'text-anchor': 'end' }, ax).textContent = +v.toFixed(1); }
    const step = T > 30 ? 5 : T > 12 ? 2 : 1;
    for (let s = 0; s <= T + 1e-6; s += step) el('text', { x: X(s), y: H - 8, 'text-anchor': 'middle', class: 'ax' }, svg).textContent = s + 's';
    if (d.cal) {
      el('rect', { x: X(d.cal[0]), y: m.t, width: Math.max(0, X(d.cal[1]) - X(d.cal[0])), height: ih, fill: 'rgba(46,196,182,.08)', stroke: 'rgba(46,196,182,.35)', 'stroke-dasharray': '3 3' }, svg);
      el('text', { x: X(d.cal[0]) + 6, y: m.t - 8, class: 'ax', fill: '#2ec4b6' }, svg).textContent = 'personal baseline window';
    }
    if (d.tau != null) { el('line', { x1: m.l, x2: m.l + iw, y1: Y(d.tau), y2: Y(d.tau), stroke: '#e7d7b8', 'stroke-dasharray': '5 4', opacity: .8 }, svg); el('text', { x: m.l + 6, y: Y(d.tau) - 5, class: 'ax', fill: '#e7d7b8' }, svg).textContent = 'τ ' + (+d.tau).toFixed(2); }
    el('line', { x1: m.l, x2: m.l + iw, y1: m.t + ih, y2: m.t + ih, stroke: 'rgba(214,232,242,.25)' }, svg);
    const tip = tipFor(box);
    d.segments.forEach((s, i) => {
      const x0 = X(s.start), w = Math.max(3, X(s.end) - x0), y1 = Y(s.peak);
      const p = el('path', { d: topRound(x0, y1, w, m.t + ih - y1), fill: d.color, opacity: .9, style: 'cursor:pointer' }, svg);
      el('rect', { x: x0, y: Y(s.mean), width: w, height: 2, fill: '#fff', opacity: .55 }, svg);
      if (s.returned) el('text', { x: x0 + w + 3, y: m.t + ih - 4, class: 'ax', fill: '#6fdc86' }, svg).textContent = '↩';
      el('text', { x: x0 + w / 2, y: y1 - 6, 'text-anchor': 'middle', class: 'ax' }, svg).textContent = '#' + (i + 1);
      const show = (e) => {
        p.setAttribute('opacity', 1);
        tip.innerHTML = `<b>Episode ${i + 1}</b><div class="r"><span>Time</span><strong>${s.start.toFixed(1)}–${s.end.toFixed(1)}s</strong></div><div class="r"><span>Duration</span><strong>${(s.end - s.start).toFixed(1)}s</strong></div><div class="r"><span>Peak</span><strong>${s.peak.toFixed(2)}</strong></div><div class="r"><span>Mean</span><strong>${s.mean.toFixed(2)}</strong></div><div class="r"><span>Returned</span><strong>${s.returned ? 'yes' : 'no'}</strong></div>`;
        placeTip(box, tip, e.clientX - box.getBoundingClientRect().left, e.clientY - box.getBoundingClientRect().top);
      };
      p.addEventListener('mousemove', show); p.addEventListener('mouseleave', () => { p.setAttribute('opacity', .9); tip.classList.remove('on'); });
    });
    if (!d.segments.length) el('text', { x: m.l + iw / 2, y: m.t + ih / 2, 'text-anchor': 'middle', class: 'ax' }, svg).textContent = 'No episode crossed τ — the face stayed at its baseline';
  }

  const KINDS = { stack: stackBars, line: lineChart, timeline };
  function drawAll() {
    $$('[data-chart]').forEach((box) => {
      try { KINDS[box.dataset.chart]?.(box, JSON.parse(box.dataset.values)); } catch (err) { console.warn('chart', err); }
    });
  }
  drawAll();
  let rt; window.addEventListener('resize', () => { clearTimeout(rt); rt = setTimeout(drawAll, 150); });

  // count-up for KPI numbers
  if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
    $$('[data-count]').forEach((n) => {
      const target = parseFloat(n.dataset.count), dec = +(n.dataset.dec || 0), suf = n.dataset.suf || ''; if (!isFinite(target)) return;
      const t0 = performance.now();
      const step = (now) => { const k = Math.min(1, (now - t0) / 900); n.textContent = (target * (1 - Math.pow(1 - k, 3))).toFixed(dec) + suf; if (k < 1) requestAnimationFrame(step); };
      requestAnimationFrame(step);
    });
  }
})();
