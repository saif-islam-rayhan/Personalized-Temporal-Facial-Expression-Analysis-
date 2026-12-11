// PTFEA pipeline scene: a three.js animation of how the system works.
//   video frame -> 3D face landmarks -> emotion features -> personal baseline
//   -> live deviation curve -> Transient / Persistent / Recurrent.
// One module drives the landing hero, the card modals, the login panel and the
// admin banner (layouts: full | banner | portrait).

import * as THREE from './vendor/three.module.min.js';

export const LOOP = 14; // seconds per run
const CAL = 3.5; // calibration window (personal baseline)
const CLASSIFY_AT = 12;
const TAU = 0.36; // threshold in deviation units
const N = 300; // curve samples

const smooth = (a, b, x) => { const t = Math.min(1, Math.max(0, (x - a) / (b - a))); return t * t * (3 - 2 * t); };
const bump = (t, a, b, r = 0.55) => smooth(a, a + r, t) * (1 - smooth(b - r, b, t));
const wobble = (t, s = 0) => 0.025 * Math.sin(t * 5.1 + s) + 0.018 * Math.sin(t * 11.7 + s * 2) + 0.012 * Math.sin(t * 23.3 + s);

export const PATTERNS = {
  transient: {
    label: 'Transient', color: '#338ced', seq: ['Neutral', 'Happy', 'Neutral'],
    note: 'A short burst that came back to this person’s own normal.',
    expr: (t) => 0.92 * bump(t, 4.6, 7.4),
  },
  persistent: {
    label: 'Persistent', color: '#e76624', seq: ['Neutral', 'Happy', 'Happy …'],
    note: 'The change started and stayed away from baseline.',
    expr: (t) => 0.86 * smooth(4.6, 5.4, t),
  },
  recurrent: {
    label: 'Recurrent', color: '#00a888', seq: ['Neutral', 'Happy', 'Neutral', 'Happy'],
    note: 'Left baseline, came back, then left again.',
    expr: (t) => 0.9 * bump(t, 4.4, 6.3) + 0.82 * bump(t, 8.0, 10.2),
  },
  stable: {
    label: 'BaselineStable', color: '#8fa3b8', seq: ['Neutral'],
    note: 'No lasting departure from the personal baseline.',
    expr: (t) => 0.08 * Math.max(0, Math.sin(t * 0.9)),
  },
};

export const STAGES = [
  { key: 'video', n: '01', title: 'Video in', text: 'Frames of one person, sampled over time.', until: 1.1 },
  { key: 'face', n: '02', title: 'Face track', text: 'MediaPipe finds the face and 478 landmarks every frame.', until: 2.1 },
  { key: 'features', n: '03', title: 'Features', text: 'Fine-tuned ResNet18 turns each face into 7 emotion logits.', until: 2.9 },
  { key: 'baseline', n: '04', title: 'Personal baseline', text: 'The calm opening window becomes this person’s own normal (μ, σ).', until: CAL + 0.6 },
  { key: 'deviation', n: '05', title: 'Deviation', text: 'Distance from the baseline, frame by frame. Above τ = an episode.', until: CLASSIFY_AT },
  { key: 'classify', n: '06', title: 'T / P / R', text: 'Magnitude, duration, stability and return decide the class.', until: LOOP + 1 },
];

const LAYOUTS = {
  full: { headScale: 1.15, video: [-5.6, 0.1], head: [-2.5, 0.2], bars: [-0.05, -1.05], plot: [2.3, -1.25, 5.2, 3.2], show: { video: true, bars: true, flow: true, grid: true } },
  banner: { headScale: 1, head: [-3.1, 0.05], plot: [-1.2, -1.0, 6.2, 2.2], show: { video: false, bars: false, flow: true, grid: false } },
  portrait: { headScale: 0.78, head: [0, 0.35], plot: [-2.1, -3.2, 4.0, 1.5], show: { video: false, bars: false, flow: true, grid: true } },
};
const FOCUS = {
  full: { all: [0.85, 0.15, 13.6], video: [-5.6, 0.1, 5.2], face: [-2.5, 0.1, 5.0], features: [0.85, -0.2, 5.0], baseline: [4.2, -0.3, 6.4], deviation: [4.8, -0.1, 7.6], classify: [3.2, 0, 10.5] },
  banner: { all: [-0.35, 0.05, 7.2] },
  portrait: { all: [0, -0.35, 12.4] },
};

function hexToRGB(hex) { const c = new THREE.Color(hex); return [c.r, c.g, c.b]; }

function glowTexture() {
  const c = document.createElement('canvas'); c.width = c.height = 64;
  const g = c.getContext('2d');
  const r = g.createRadialGradient(32, 32, 0, 32, 32, 32);
  r.addColorStop(0, 'rgba(255,255,255,1)'); r.addColorStop(0.25, 'rgba(255,255,255,.55)'); r.addColorStop(1, 'rgba(255,255,255,0)');
  g.fillStyle = r; g.fillRect(0, 0, 64, 64);
  const t = new THREE.CanvasTexture(c); t.colorSpace = THREE.SRGBColorSpace; return t;
}

let LABEL_K = 0.0062;
function label(text, { size = 26, color = '#9bb4c4', weight = 600 } = {}) {
  const c = document.createElement('canvas');
  const g = c.getContext('2d');
  g.font = `${weight} ${size}px Figtree, system-ui, sans-serif`;
  const w = Math.ceil(g.measureText(text).width) + 12;
  c.width = w; c.height = size + 14;
  g.font = `${weight} ${size}px Figtree, system-ui, sans-serif`;
  g.fillStyle = color; g.textBaseline = 'middle'; g.fillText(text, 6, c.height / 2);
  const tex = new THREE.CanvasTexture(c); tex.colorSpace = THREE.SRGBColorSpace;
  const s = new THREE.Sprite(new THREE.SpriteMaterial({ map: tex, transparent: true, depthWrite: false }));
  const k = LABEL_K; s.scale.set(c.width * k, c.height * k, 1);
  return s;
}

// ---------- face point cloud ----------
function buildHead() {
  const base = []; const group = []; // group: 0 skin, 1 eye, 2 brow, 3 mouth, 4 nose, 5 jaw
  const add = (x, y, z, g) => { base.push(x, y, z); group.push(g); };
  const rx = 0.92, ry = 1.22, rz = 0.95;
  // surface (front-weighted)
  for (let i = 0; i < 1500; i++) {
    const u = Math.random() * 2 - 1, th = Math.random() * Math.PI * 2;
    let x = Math.sqrt(1 - u * u) * Math.cos(th), y = u, z = Math.sqrt(1 - u * u) * Math.sin(th);
    if (z < -0.2 && Math.random() < 0.7) continue;
    const chin = y < -0.35 ? 1 - 0.35 * smooth(-0.35, -1, y) : 1; // narrower jaw
    add(x * rx * chin, y * ry, z * rz, 0);
  }
  const front = (x, y) => rz * Math.sqrt(Math.max(0, 1 - (x / rx) ** 2 - (y / ry) ** 2)) + 0.02;
  for (const sx of [-1, 1]) {
    for (let i = 0; i < 26; i++) { const a = (i / 26) * Math.PI * 2; const x = sx * 0.34 + 0.13 * Math.cos(a), y = 0.22 + 0.055 * Math.sin(a); add(x, y, front(x, y), 1); }
    for (let i = 0; i < 6; i++) { const x = sx * 0.34 + (Math.random() - 0.5) * 0.04, y = 0.22 + (Math.random() - 0.5) * 0.04; add(x, y, front(x, y) + 0.01, 1); }
    for (let i = 0; i < 18; i++) { const f = i / 17; const x = sx * (0.16 + 0.34 * f), y = 0.44 + 0.07 * Math.sin(f * Math.PI); add(x, y, front(x, y), 2); }
  }
  for (let i = 0; i < 16; i++) { const f = i / 15; const y = 0.15 - 0.42 * f; add(0.0, y, front(0, y) + 0.05 * f, 4); }
  for (let i = 0; i < 9; i++) { const x = -0.12 + 0.24 * (i / 8); add(x, -0.28, front(x, -0.28) + 0.03, 4); }
  for (let i = 0; i < 44; i++) { // mouth: upper + lower lip
    const f = (i % 22) / 21; const x = -0.3 + 0.6 * f; const lip = i < 22 ? 1 : -1;
    add(x, -0.56 + lip * 0.03 * Math.sin(f * Math.PI), front(x, -0.56), 3);
  }
  for (let i = 0; i < 40; i++) { const a = Math.PI * (1.08 + 0.84 * (i / 39)); const x = 0.86 * Math.cos(a) * 0.95, y = -0.25 + 0.98 * Math.sin(a) * 0.9; add(x, y, front(x * 0.98, Math.max(y, -1.1)) * 0.6, 5); }
  return { base: new Float32Array(base), group: new Uint8Array(group) };
}

// ---------- the video "camera frame": a stylised face drawn on a canvas ----------
function drawFrame(g, e, t, color) {
  const W = 256;
  const bg = g.createLinearGradient(0, 0, 0, W); bg.addColorStop(0, '#0d2335'); bg.addColorStop(1, '#081420');
  g.fillStyle = bg; g.fillRect(0, 0, W, W);
  g.strokeStyle = 'rgba(155,180,196,.25)'; g.lineWidth = 2; g.strokeRect(6, 6, W - 12, W - 12);
  // corner brackets
  g.strokeStyle = color; g.lineWidth = 3;
  for (const [x, y, dx, dy] of [[14, 14, 1, 1], [242, 14, -1, 1], [14, 242, 1, -1], [242, 242, -1, -1]]) {
    g.beginPath(); g.moveTo(x, y + dy * 22); g.lineTo(x, y); g.lineTo(x + dx * 22, y); g.stroke();
  }
  // head + shoulders
  g.fillStyle = '#2b4a5f'; g.beginPath(); g.ellipse(128, 262, 92, 60, 0, Math.PI, 0); g.fill();
  g.fillStyle = '#d9c2a0'; g.beginPath(); g.ellipse(128, 118, 56, 70, 0, 0, Math.PI * 2); g.fill();
  g.fillStyle = '#3a2a22'; g.beginPath(); g.ellipse(128, 70, 60, 34, 0, Math.PI, 0); g.fill();
  // eyes + brows
  const blink = (t % 3.7) < 0.12 ? 0.15 : 1;
  g.fillStyle = '#1c2630';
  for (const sx of [-1, 1]) {
    g.beginPath(); g.ellipse(128 + sx * 21, 108 - e * 2, 6, 6 * blink * (1 - 0.25 * e), 0, 0, Math.PI * 2); g.fill();
    g.strokeStyle = '#3a2a22'; g.lineWidth = 4; g.beginPath(); g.moveTo(128 + sx * 10, 93 - e * 5); g.quadraticCurveTo(128 + sx * 22, 87 - e * 7, 128 + sx * 33, 93 - e * 3); g.stroke();
  }
  // mouth: flat -> smile
  g.strokeStyle = '#8a3b3b'; g.lineWidth = 5; g.lineCap = 'round';
  g.beginPath(); g.moveTo(108 - e * 6, 152 - e * 6); g.quadraticCurveTo(128, 152 + e * 22, 148 + e * 6, 152 - e * 6); g.stroke();
  if (e > 0.45) { g.fillStyle = 'rgba(255,255,255,.85)'; g.beginPath(); g.moveTo(112, 150); g.quadraticCurveTo(128, 150 + e * 14, 144, 150); g.closePath(); g.fill(); }
  // REC + time
  g.fillStyle = (t % 1) < 0.6 ? '#f07167' : 'rgba(240,113,103,.3)'; g.beginPath(); g.arc(24, 232, 5, 0, Math.PI * 2); g.fill();
  g.fillStyle = '#9bb4c4'; g.font = '600 14px Figtree, sans-serif'; g.fillText('REC  ' + t.toFixed(1) + 's', 34, 237);
}

// Card views: each pipeline step (and the class cards) shows only its own part of the scene
// with its own animation. 'all' is the full pipeline used by the hero.
const VIEWS = {
  all: { show: { video: 1, head: 1, bars: 1, plot: 1 }, flow: 'all' },
  pattern: { show: { head: 1, plot: 1 }, flow: 'headPlot', cam: [1.7, 0.45, 10.6] },
  video: { show: { video: 1 }, flow: 'none', loop: [0, 8], cam: [-6.0, 0.15, 4.4] },
  face: { show: { head: 1 }, flow: 'none', loop: [0, 6.5], cam: [-2.5, 0.05, 6.4] },
  features: { show: { head: 1, bars: 1 }, flow: 'headBars', loop: [0, 11], cam: [-0.95, -0.15, 6.1] },
  baseline: { show: { plot: 1 }, flow: 'none', loop: [0, CAL + 2.6], cam: [4.4, 0.75, 7.4] },
  deviation: { show: { plot: 1 }, flow: 'none', loop: [CAL - 0.4, LOOP], cam: [4.9, 0.75, 7.8] },
  classify: { show: { plot: 1 }, flow: 'none', loop: [CAL, LOOP], cam: [4.9, 0.75, 7.8], cyclePatterns: true },
};
const FEATURE_SEQ = [[0, 'Neutral'], [1, 'Happy'], [2, 'Sad'], [3, 'Angry'], [6, 'Surprise']]; // indexes into EMO

export function createScene(container, opts = {}) {
  const layoutName = opts.layout || 'full';
  const L = LAYOUTS[layoutName];
  LABEL_K = layoutName === 'full' ? 0.0062 : 0.0046;
  const reduce = !opts.ignoreReduce && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  let patternKey = opts.pattern || 'transient';
  const cycle = opts.cycle ?? !opts.pattern; // hero cycles T -> P -> R
  const order = ['transient', 'persistent', 'recurrent'];
  let focusKey = opts.focus || 'all';
  let viewKey = layoutName === 'full' && VIEWS[opts.view || opts.focus] ? (opts.view || opts.focus) : 'all';

  const renderer = new THREE.WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'high-performance' });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.outputColorSpace = THREE.SRGBColorSpace;
  renderer.domElement.className = 'ptfea-canvas';
  container.appendChild(renderer.domElement);

  const scene = new THREE.Scene();
  const camera = new THREE.PerspectiveCamera(38, 1, 0.1, 100);
  const world = new THREE.Group(); scene.add(world);
  const glow = glowTexture();
  const disposables = [glow];
  const track = (o) => { disposables.push(o); return o; };

  // ---------- grid floor ----------
  if (L.show.grid) {
    const grid = new THREE.GridHelper(40, 60, 0x2ec4b6, 0x1d3a4d);
    grid.position.y = layoutName === 'portrait' ? -3.6 : -2.4;
    grid.material.transparent = true; grid.material.opacity = 0.16; grid.material.depthWrite = false;
    world.add(grid); track(grid.geometry); track(grid.material);
  }

  const gVideo = new THREE.Group(), gHead = new THREE.Group(), gBars = new THREE.Group();
  world.add(gVideo, gHead, gBars);

  // ---------- video frame stack ----------
  let frameCtx, frameTex, frames = [];
  if (L.show.video) {
    const c = document.createElement('canvas'); c.width = c.height = 256;
    frameCtx = c.getContext('2d');
    frameTex = track(new THREE.CanvasTexture(c)); frameTex.colorSpace = THREE.SRGBColorSpace;
    for (let i = 0; i < 4; i++) {
      const m = track(new THREE.MeshBasicMaterial({ map: frameTex, transparent: true, opacity: i === 0 ? 1 : 0.22 - i * 0.05, depthWrite: i === 0 }));
      const p = new THREE.Mesh(track(new THREE.PlaneGeometry(2.1, 2.1)), m);
      p.position.set(L.video[0] - i * 0.28, L.video[1] + i * 0.05, -i * 0.42);
      p.rotation.y = 0.32;
      gVideo.add(p); frames.push(p);
    }
    const t1 = label('camera frames', { size: 24 }); t1.position.set(L.video[0], L.video[1] - 1.4, 0); gVideo.add(t1);
  }

  // ---------- face point cloud ----------
  const head = buildHead();
  const hp = new Float32Array(head.base);
  const hc = new Float32Array(head.base.length);
  const headGeo = track(new THREE.BufferGeometry());
  headGeo.setAttribute('position', new THREE.BufferAttribute(hp, 3));
  headGeo.setAttribute('color', new THREE.BufferAttribute(hc, 3));
  const headMat = track(new THREE.PointsMaterial({ size: 0.045, vertexColors: true, transparent: true, opacity: 0.95, map: glow, depthWrite: false, blending: THREE.AdditiveBlending, sizeAttenuation: true }));
  const headPts = new THREE.Points(headGeo, headMat);
  const headGroup = new THREE.Group(); headGroup.add(headPts);
  headGroup.position.set(L.head[0], L.head[1], 0);
  headGroup.scale.setScalar(L.headScale || 1);
  gHead.add(headGroup);
  // scan ring
  const ring = new THREE.Mesh(track(new THREE.TorusGeometry(1.08, 0.008, 8, 90)), track(new THREE.MeshBasicMaterial({ color: 0x2ec4b6, transparent: true, opacity: 0.8 })));
  ring.rotation.x = Math.PI / 2; headGroup.add(ring);
  const halo = new THREE.Mesh(track(new THREE.TorusGeometry(1.5, 0.006, 8, 120)), track(new THREE.MeshBasicMaterial({ color: 0xe7d7b8, transparent: true, opacity: 0.25 })));
  halo.rotation.x = 1.25; headGroup.add(halo);
  const halo2 = halo.clone(); halo2.rotation.set(1.9, 0.5, 0); halo2.scale.setScalar(1.12); headGroup.add(halo2);
  if (layoutName === 'full') { const t2 = label('478 landmarks', { size: 24 }); t2.position.set(L.head[0], L.head[1] - 1.75, 0); gHead.add(t2); }

  // ---------- emotion feature bars ----------
  const EMO = ['Neu', 'Hap', 'Sad', 'Ang', 'Fea', 'Dis', 'Sur'];
  const bars = [];
  if (L.show.bars) {
    EMO.forEach((name, i) => {
      const mat = track(new THREE.MeshBasicMaterial({ color: i === 1 ? 0xe7d7b8 : 0x2ec4b6, transparent: true, opacity: 0.85 }));
      const b = new THREE.Mesh(track(new THREE.BoxGeometry(0.16, 1, 0.16)), mat);
      b.position.set(L.bars[0] + i * 0.3, L.bars[1], 0);
      gBars.add(b); bars.push(b);
      const l = label(name, { size: 17 }); l.position.set(L.bars[0] + i * 0.3, L.bars[1] - 0.2, 0.1); gBars.add(l);
    });
    const t3 = label('emotion logits', { size: 24 }); t3.position.set(L.bars[0] + 0.9, L.bars[1] - 0.55, 0); gBars.add(t3);
  }

  // ---------- deviation plot ----------
  const [px, py, PW, PH] = L.plot;
  const plot = new THREE.Group(); world.add(plot);
  const lineMat = track(new THREE.LineBasicMaterial({ color: 0x9bb4c4, transparent: true, opacity: 0.45 }));
  const axis = new THREE.Line(track(new THREE.BufferGeometry().setFromPoints([new THREE.Vector3(px, py + PH, 0), new THREE.Vector3(px, py, 0), new THREE.Vector3(px + PW, py, 0)])), lineMat);
  plot.add(axis);
  const tauY = py + TAU * PH;
  const tauGeo = track(new THREE.BufferGeometry().setFromPoints([new THREE.Vector3(px, tauY, 0), new THREE.Vector3(px + PW, tauY, 0)]));
  const tauLine = new THREE.Line(tauGeo, track(new THREE.LineDashedMaterial({ color: 0xe7d7b8, dashSize: 0.09, gapSize: 0.07, transparent: true, opacity: 0.8 })));
  tauLine.computeLineDistances(); plot.add(tauLine);
  const band = new THREE.Mesh(track(new THREE.PlaneGeometry(PW, 0.15 * PH)), track(new THREE.MeshBasicMaterial({ color: 0xe7d7b8, transparent: true, opacity: 0, depthWrite: false })));
  band.position.set(px + PW / 2, py + 0.075 * PH, -0.01); plot.add(band);
  const calW = (CAL / LOOP) * PW;
  const cal = new THREE.Mesh(track(new THREE.PlaneGeometry(calW, PH)), track(new THREE.MeshBasicMaterial({ color: 0x2ec4b6, transparent: true, opacity: 0.0, depthWrite: false })));
  cal.position.set(px + calW / 2, py + PH / 2, -0.02); plot.add(cal);
  const labTau = label('τ', { size: 22, color: '#e7d7b8' }); labTau.position.set(px + PW + 0.15, tauY, 0); plot.add(labTau);
  const labBase = label('baseline window', { size: 20, color: '#2ec4b6' }); labBase.position.set(px + calW / 2, py + PH + 0.16, 0); plot.add(labBase);
  const labY = label('deviation from own normal', { size: 20 }); labY.position.set(px + 1.0, py + PH + 0.42, 0); plot.add(labY);
  const labX = label('time →', { size: 20 }); labX.position.set(px + PW - 0.3, py - 0.22, 0); plot.add(labX);

  // ribbon (curve) + fill under curve
  const rib = new Float32Array(N * 2 * 3), ribC = new Float32Array(N * 2 * 4);
  const fil = new Float32Array(N * 2 * 3), filC = new Float32Array(N * 2 * 4);
  const idx = [];
  for (let i = 0; i < N - 1; i++) { const a = 2 * i; idx.push(a, a + 2, a + 1, a + 1, a + 2, a + 3); }
  const ribGeo = track(new THREE.BufferGeometry());
  ribGeo.setAttribute('position', new THREE.BufferAttribute(rib, 3)); ribGeo.setAttribute('color', new THREE.BufferAttribute(ribC, 4)); ribGeo.setIndex(idx);
  const filGeo = track(new THREE.BufferGeometry());
  filGeo.setAttribute('position', new THREE.BufferAttribute(fil, 3)); filGeo.setAttribute('color', new THREE.BufferAttribute(filC, 4)); filGeo.setIndex(idx);
  const ribMesh = new THREE.Mesh(ribGeo, track(new THREE.MeshBasicMaterial({ vertexColors: true, transparent: true, side: THREE.DoubleSide, depthWrite: false })));
  const filMesh = new THREE.Mesh(filGeo, track(new THREE.MeshBasicMaterial({ vertexColors: true, transparent: true, side: THREE.DoubleSide, depthWrite: false })));
  filMesh.position.z = -0.005;
  plot.add(filMesh); plot.add(ribMesh);
  const head2 = new THREE.Sprite(track(new THREE.SpriteMaterial({ map: glow, color: 0xffffff, transparent: true, depthWrite: false, blending: THREE.AdditiveBlending })));
  head2.scale.set(0.42, 0.42, 1); plot.add(head2);
  const playGeo = track(new THREE.BufferGeometry().setFromPoints([new THREE.Vector3(0, py, 0), new THREE.Vector3(0, py + PH, 0)]));
  const playhead = new THREE.Line(playGeo, track(new THREE.LineBasicMaterial({ color: 0xffffff, transparent: true, opacity: 0.18 })));
  plot.add(playhead);

  let d = new Float32Array(N);
  function computeCurve() {
    const P = PATTERNS[patternKey];
    const seed = order.indexOf(patternKey) + 1;
    for (let i = 0; i < N; i++) {
      const t = (i / (N - 1)) * LOOP;
      d[i] = Math.max(0, 0.06 + 0.78 * P.expr(t) + wobble(t, seed));
    }
    const cc = hexToRGB(P.color), sand = hexToRGB('#e7d7b8'), cool = hexToRGB('#9bc4cf');
    for (let i = 0; i < N; i++) {
      const x = px + (i / (N - 1)) * PW, y = py + d[i] * PH, t = (i / (N - 1)) * LOOP;
      const w = 0.028;
      rib.set([x, y - w, 0, x, y + w, 0], i * 6);
      fil.set([x, py, 0, x, y, 0], i * 6);
      const above = d[i] > TAU, inCal = t < CAL;
      const c = above ? cc : inCal ? sand : cool;
      ribC.set([...c, 1, ...c, 1], i * 8);
      filC.set([...cc, 0, ...cc, above ? 0.32 : 0.0], i * 8);
    }
    ribGeo.attributes.position.needsUpdate = ribGeo.attributes.color.needsUpdate = true;
    filGeo.attributes.position.needsUpdate = filGeo.attributes.color.needsUpdate = true;
    head2.material.color.set(P.color);
  }
  computeCurve();

  // ---------- data-flow particles ----------
  const FLOWN = L.show.flow ? 140 : 0;
  const fp = new Float32Array(FLOWN * 3), fseed = new Float32Array(FLOWN * 3);
  for (let i = 0; i < FLOWN; i++) { fseed[i * 3] = Math.random(); fseed[i * 3 + 1] = Math.random() - 0.5; fseed[i * 3 + 2] = Math.floor(Math.random() * (L.show.bars ? 3 : 1)); }
  const flowGeo = track(new THREE.BufferGeometry()); flowGeo.setAttribute('position', new THREE.BufferAttribute(fp, 3));
  const flow = new THREE.Points(flowGeo, track(new THREE.PointsMaterial({ size: 0.07, map: glow, color: 0x2ec4b6, transparent: true, opacity: 0.85, depthWrite: false, blending: THREE.AdditiveBlending })));
  world.add(flow);

  function applyView() {
    const v = VIEWS[viewKey];
    gVideo.visible = !!v.show.video; gHead.visible = !!v.show.head; gBars.visible = !!v.show.bars; plot.visible = !!v.show.plot;
    flow.visible = v.flow !== 'none' && FLOWN > 0;
    if (viewKey !== 'face') headGeo.setDrawRange(0, Infinity);
    if (hud) hud.dataset.view = viewKey;
  }

  // ---------- HUD ----------
  const hud = opts.hud === false ? null : document.createElement('div');
  if (hud) {
    hud.className = 'ptfea-hud hud-' + layoutName;
    hud.innerHTML = `
      ${layoutName === 'full' ? `<ol class="hud-stages">${STAGES.map((s) => `<li data-k="${s.key}"><span>${s.n}</span>${s.title}</li>`).join('')}</ol>
      <p class="hud-caption"></p>` : ''}
      <div class="hud-read">
        <div><small>Magnitude</small><b data-r="mag">0.0σ</b></div>
        <div><small>Duration</small><b data-r="dur">0.0s</b></div>
        <div><small>Episodes K</small><b data-r="k">0</b></div>
        <div><small>Returned</small><b data-r="ret">—</b></div>
      </div>
      <div class="hud-class"><span class="hud-dot"></span><span data-r="cls">Learning baseline…</span><em data-r="seq"></em></div>`;
    container.appendChild(hud);
  }
  applyView();
  const R = (k) => hud && hud.querySelector(`[data-r="${k}"]`);

  // ---------- camera ----------
  const camT = new THREE.Vector3(), camP = new THREE.Vector3();
  function focusVec() {
    const aspect = effAspect || camera.aspect || 1.6;
    const vc = VIEWS[viewKey].cam;
    if (vc) return [vc[0], vc[1], vc[2] * (aspect < 1.7 ? Math.min(2.4, 1.7 / Math.max(aspect, 0.5)) : 1)];
    const f = (FOCUS[layoutName][focusKey] || FOCUS[layoutName].all);
    let dist = f[2];
    if (focusKey === 'all' && layoutName === 'full' && aspect < 1.5) dist *= Math.min(2.1, 1.5 / Math.max(aspect, 0.55));
    if (layoutName === 'portrait' && aspect > 0.9) dist *= 0.85;
    if (layoutName === 'portrait' && aspect < 0.75) dist *= 0.75 / Math.max(aspect, 0.4);
    if (layoutName === 'banner' && aspect < 2.4) dist *= Math.min(3, 2.4 / aspect);
    return [f[0], f[1], dist];
  }
  function snapCamera() { const [x, y, z] = focusVec(); camT.set(x, y, 0); camP.set(x, y + 0.5, z); camera.position.copy(camP); camera.lookAt(camT); }

  // opts.offsetLeft: fraction of the width covered by page copy; the scene is framed in the rest.
  let effAspect = 0;
  function resize() {
    const w = container.clientWidth || 1, h = container.clientHeight || 1;
    renderer.setSize(w, h, false);
    camera.aspect = w / h;
    const off = (opts.offsetLeft && w > (opts.offsetMinWidth || 1000)) ? opts.offsetLeft : 0;
    effAspect = (w * (1 - off)) / h;
    camera.filmOffset = -(off / 2) * camera.getFilmWidth();
    camera.updateProjectionMatrix();
    container.style.setProperty('--hud-left', (off * 100) + '%');
  }
  const ro = new ResizeObserver(resize); ro.observe(container); resize(); snapCamera();

  const mouse = { x: 0, y: 0 };
  const onMove = (e) => { const r = container.getBoundingClientRect(); mouse.x = ((e.clientX - r.left) / r.width - 0.5) * 2; mouse.y = ((e.clientY - r.top) / r.height - 0.5) * 2; };
  container.addEventListener('pointermove', onMove);

  // ---------- frame update ----------
  let pinned = STAGES.some((s) => s.key === viewKey) ? viewKey : null; // card views keep their own stage lit
  let t = reduce ? 13 : (opts.startAt ?? Number(new URLSearchParams(location.search).get('scene_t') || 0)), last = performance.now(), running = true, visible = true, raf = 0, lastStage = '', lastCls = '';
  const listeners = { pattern: [], stage: [] };

  function readouts(i) {
    let peak = 0, dur = 0, k = 0, above = false, ended = false;
    const start = Math.floor((CAL / LOOP) * (N - 1));
    for (let j = start; j <= i; j++) {
      peak = Math.max(peak, d[j]);
      const a = d[j] > TAU;
      if (a) dur += LOOP / (N - 1);
      if (a && !above) { k++; ended = false; }
      if (!a && above) ended = true;
      above = a;
    }
    return { peak, dur, k, returned: k > 0 && ended && !above, end: above };
  }
  function classify(r) {
    if (r.k === 0) return 'stable';
    if (r.k >= 2) return 'recurrent';
    return r.end ? 'persistent' : 'transient';
  }

  function update(dt) {
    const V = VIEWS[viewKey];
    const [lo, hi] = V.loop || [0, LOOP];
    t = Math.max(lo, t + dt);
    if (t > hi) {
      t = lo; lastCls = '';
      if (cycle || V.cyclePatterns) { patternKey = order[(order.indexOf(patternKey) + 1) % order.length]; computeCurve(); listeners.pattern.forEach((f) => f(patternKey)); }
    }
    const P = PATTERNS[patternKey];
    const time = performance.now() / 1000;
    // features view: the face moves through several emotions, the bars follow
    const fIdx = Math.floor(t / 2.2) % FEATURE_SEQ.length;
    const fEmo = FEATURE_SEQ[fIdx];
    const fIn = smooth(fIdx * 2.2, fIdx * 2.2 + 0.6, t) * (1 - smooth(fIdx * 2.2 + 1.7, fIdx * 2.2 + 2.2, t));
    const e = viewKey === 'features' ? fIn * ({ Happy: 0.95, Surprise: 0.6, Angry: 0.35, Sad: 0.2 }[fEmo[1]] || 0)
      : viewKey === 'face' ? 0.85 * bump(t, 3.6, 5.8) : P.expr(t);

    // video frame
    if (frameCtx && gVideo.visible) {
      drawFrame(frameCtx, e, t, P.color); frameTex.needsUpdate = true;
      if (viewKey === 'video') {
        // conveyor: frames slide back one by one, a new frame arrives at the front
        const ph = (time * 0.9) % 1;
        frames.forEach((f, i) => {
          const k = (i + ph) % frames.length;
          f.position.set(L.video[0] - k * 0.42, L.video[1] + k * 0.06, -k * 0.62);
          f.material.opacity = k < 0.35 ? k / 0.35 : Math.max(0.05, 1 - (k - 0.35) * 0.32);
        });
      } else frames.forEach((f, i) => { f.position.y = L.video[1] + i * 0.05 + Math.sin(time * 1.3 + i) * 0.03; });
    }

    // face landmarks follow the expression
    const b = head.base;
    for (let i = 0; i < head.group.length; i++) {
      const g = head.group[i]; let x = b[i * 3], y = b[i * 3 + 1], z = b[i * 3 + 2];
      if (g === 3) { const f = (x + 0.3) / 0.6; const curve = Math.sin(f * Math.PI); x *= 1 + 0.18 * e; y += e * (0.13 * (1 - curve) - 0.06 * curve) ; }
      if (g === 2) y += 0.06 * e;
      if (g === 1) y *= 1 - 0.0 * e, y -= 0.015 * e;
      if (g === 5) y -= 0.03 * e;
      hp[i * 3] = x; hp[i * 3 + 1] = y; hp[i * 3 + 2] = z;
      const scanY = ((t * 0.9) % 2.6) - 1.3;
      const lit = Math.max(0, 1 - Math.abs(y - scanY) * 6) * (t < 2.4 || viewKey === 'face' ? 1 : 0.25);
      let c;
      if (g === 0) c = [0.12 + lit * 0.5, 0.45 + lit * 0.4, 0.5 + lit * 0.4];
      else if (g === 3 || g === 2) { const cc = hexToRGB(P.color); const m = 0.35 + 0.65 * e; c = [0.95 * (1 - m) + cc[0] * m, 0.85 * (1 - m) + cc[1] * m, 0.72 * (1 - m) + cc[2] * m]; }
      else c = [0.9, 0.84, 0.72];
      hc[i * 3] = c[0]; hc[i * 3 + 1] = c[1]; hc[i * 3 + 2] = c[2];
    }
    headGeo.attributes.position.needsUpdate = headGeo.attributes.color.needsUpdate = true;
    const nPts = head.group.length;
    const shown = viewKey === 'face' ? Math.max(1, Math.floor(smooth(0.2, 3.0, t) * nPts)) : nPts;
    if (viewKey === 'face') headGeo.setDrawRange(0, shown);
    headPts.rotation.y = Math.sin(time * 0.35) * 0.35 + mouse.x * 0.25;
    headPts.rotation.x = mouse.y * 0.12;
    ring.position.y = ((t * 0.9) % 2.6) - 1.3;
    ring.material.opacity = t < 2.4 || viewKey === 'face' ? 0.85 : 0.18;
    halo.rotation.z = time * 0.25; halo2.rotation.z = -time * 0.18;

    // emotion bars
    bars.forEach((bar, i) => {
      const n = 0.5 + 0.5 * Math.sin(time * 2.3 + i * 1.7);
      let v;
      if (viewKey === 'features') {
        const active = fEmo[0], neutralBack = 1 - fIn;
        v = i === active ? 0.25 + 1.15 * (active === 0 ? 1 : fIn) : i === 0 ? 0.12 + 0.9 * neutralBack : 0.1 + 0.12 * n;
        bar.scale.y += (Math.max(0.05, v) - bar.scale.y) * 0.18;
        bar.material.color.set(i === active && fIn > 0.3 ? '#e7d7b8' : '#2ec4b6');
      } else {
        v = i === 0 ? 1.15 - 0.95 * e : i === 1 ? 0.12 + 1.25 * e : 0.12 + 0.16 * n;
        bar.scale.y = Math.max(0.05, v);
        if (i === 1) bar.material.color.set(e > 0.4 ? P.color : '#e7d7b8');
        else if (i !== 0) bar.material.color.set('#2ec4b6');
      }
      bar.position.y = L.bars[1] + bar.scale.y / 2 + 0.05;
    });

    // plot
    const i = Math.max(0, Math.min(N - 1, Math.floor((t / LOOP) * (N - 1))));
    ribGeo.setDrawRange(0, i * 6); filGeo.setDrawRange(0, i * 6);
    const cx = px + (i / (N - 1)) * PW, cy = py + d[i] * PH;
    head2.position.set(cx, cy, 0.02);
    playhead.position.x = cx;
    if (viewKey === 'baseline') {
      const pb = smooth(0.3, CAL, t);
      band.scale.y = Math.max(0.02, pb); band.material.opacity = 0.12 + 0.3 * pb;
    } else { band.scale.y = 1; band.material.opacity = 0.2 * smooth(CAL - 0.3, CAL + 0.4, t); }
    cal.material.opacity = t < CAL ? 0.07 + 0.04 * Math.sin(time * 4) : 0.035;
    labBase.material.opacity = 0.4 + 0.6 * (t < CAL + 0.8 ? 1 : 0.6);

    // particles
    for (let k = 0; k < FLOWN; k++) {
      const s = fseed[k * 3], j = fseed[k * 3 + 1], seg = fseed[k * 3 + 2];
      const p = (s + time * (0.35 + s * 0.25)) % 1;
      let a, bb;
      const fm = VIEWS[viewKey].flow;
      if (fm === 'headBars') { a = [L.head[0] + 0.9, L.head[1]]; bb = [L.bars[0] + 0.9, L.bars[1] + 0.6]; }
      else if (fm === 'headPlot' || !L.show.bars) { a = [L.head[0] + 0.9, L.head[1]]; bb = [cx, cy]; }
      else if (seg === 0) { a = [L.video[0] + 1.0, L.video[1]]; bb = [L.head[0] - 0.9, L.head[1]]; }
      else if (seg === 1) { a = [L.head[0] + 0.9, L.head[1]]; bb = [L.bars[0], L.bars[1] + 0.6]; }
      else { a = [L.bars[0] + 1.9, L.bars[1] + 0.6]; bb = [cx, cy]; }
      const arc = Math.sin(p * Math.PI) * (0.35 + j * 0.6);
      fp[k * 3] = a[0] + (bb[0] - a[0]) * p; fp[k * 3 + 1] = a[1] + (bb[1] - a[1]) * p + arc; fp[k * 3 + 2] = j * 0.6 * Math.sin(p * Math.PI);
    }
    if (FLOWN) flowGeo.attributes.position.needsUpdate = true;
    flow.material.color.set(t > CAL ? P.color : '#2ec4b6');

    // camera ease
    const [fx, fy, fz] = focusVec();
    camT.lerp(new THREE.Vector3(fx, fy, 0), 0.05);
    camP.lerp(new THREE.Vector3(fx + mouse.x * 0.5 + Math.sin(time * 0.12) * 0.35, fy + 0.45 - mouse.y * 0.3, fz), 0.05);
    camera.position.copy(camP); camera.lookAt(camT);

    // HUD
    const stage = (pinned && STAGES.find((s) => s.key === pinned)) || STAGES.find((s) => t < s.until) || STAGES[STAGES.length - 1];
    if (stage.key !== lastStage) {
      lastStage = stage.key; listeners.stage.forEach((f) => f(stage.key));
      if (hud) {
        hud.querySelectorAll('.hud-stages li').forEach((li) => li.classList.toggle('on', li.dataset.k === stage.key));
        const cap = hud.querySelector('.hud-caption'); if (cap) cap.textContent = viewKey === 'pattern' ? P.note : stage.text;
      }
    }
    if (hud) {
      const r = readouts(i);
      R('mag').textContent = (r.peak * 9).toFixed(1) + 'σ';
      R('dur').textContent = r.dur.toFixed(1) + 's';
      R('k').textContent = String(r.k);
      R('ret').textContent = r.k === 0 ? '—' : r.returned ? 'yes' : 'not yet';
      let cls;
      if (viewKey === 'video') cls = `Frame ${String(Math.floor(t * 15)).padStart(4, '0')} · 15 fps · one face`;
      else if (viewKey === 'face') cls = `Landmarks ${Math.round((shown / nPts) * 478)} / 478`;
      else if (viewKey === 'features') cls = `Top emotion: ${fIn > 0.3 || fEmo[0] === 0 ? fEmo[1] : 'Neutral'}`;
      else if (viewKey === 'baseline') cls = t < CAL ? `Learning μ, σ … ${Math.round(smooth(0.3, CAL, t) * 100)}%` : 'Baseline locked: μ ± σ';
      else if (t < CAL) cls = 'Learning personal baseline…';
      else if (t < CLASSIFY_AT) cls = r.k ? 'Episode ' + r.k + ' above τ…' : 'At baseline — watching';
      else cls = PATTERNS[classify(r)].label;
      if (cls !== lastCls) {
        lastCls = cls; R('cls').textContent = cls;
        const done = t >= CLASSIFY_AT && ['all', 'pattern', 'deviation', 'classify'].includes(viewKey);
        hud.querySelector('.hud-class').classList.toggle('final', done);
        hud.querySelector('.hud-class').style.setProperty('--cls', done ? PATTERNS[classify(r)].color : '#2ec4b6');
        R('seq').textContent = done ? PATTERNS[patternKey].seq.join(' → ') : '';
      }
    }
  }

  function frame(now) {
    raf = requestAnimationFrame(frame);
    const dt = Math.min(0.05, Math.max(0, (now - last) / 1000)); last = Math.max(last, now);
    if (!visible) return;
    if (running && !reduce) update(dt);
    renderer.render(scene, camera);
  }
  if (reduce) update(0);
  raf = requestAnimationFrame(frame);

  const io = new IntersectionObserver(([en]) => { visible = en.isIntersecting; last = performance.now(); }, { threshold: 0.01 });
  io.observe(container);

  return {
    setPattern(key, { restart = true } = {}) {
      if (!PATTERNS[key]) return; patternKey = key; computeCurve(); if (restart) t = 0; lastCls = '';
      listeners.pattern.forEach((f) => f(key));
      if (reduce) update(0);
    },
    setFocus(key) {
      focusKey = FOCUS[layoutName][key] ? key : 'all';
      viewKey = layoutName === 'full' && VIEWS[key] ? key : 'all';
      pinned = STAGES.some((s) => s.key === key) ? key : null;
      lastStage = ''; lastCls = '';
      t = (VIEWS[viewKey].loop || [0])[0];
      applyView();
    },
    setView(key) { this.setFocus(key); },
    restart() { t = 0; },
    pause(p = true) { running = !p; },
    get pattern() { return patternKey; },
    get three() { return { scene, camera, renderer }; },
    on(ev, f) { listeners[ev]?.push(f); },
    dispose() {
      cancelAnimationFrame(raf); ro.disconnect(); io.disconnect();
      container.removeEventListener('pointermove', onMove);
      world.traverse((o) => { if (o.isSprite) { o.material.map?.dispose(); o.material.dispose(); } });
      disposables.forEach((x) => x.dispose && x.dispose());
      renderer.dispose(); renderer.domElement.remove(); hud?.remove();
    },
  };
}

// Auto-mount: <div data-ptfea-scene data-layout="full" data-pattern="transient" data-hud="false">
export function mountAll(root = document) {
  const out = [];
  root.querySelectorAll('[data-ptfea-scene]:not([data-mounted])').forEach((el) => {
    el.dataset.mounted = '1';
    try {
      out.push(createScene(el, { layout: el.dataset.layout || 'full', pattern: el.dataset.pattern || undefined, hud: el.dataset.hud !== 'false', focus: el.dataset.focus || 'all' }));
    } catch (err) {
      el.classList.add('scene-fallback'); console.warn('PTFEA scene unavailable:', err);
    }
  });
  return out;
}
