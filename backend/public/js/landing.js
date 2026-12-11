import { createScene } from './ptfea-scene.js';

// ---------- hero ----------
const heroEl = document.getElementById('heroScene');
let hero = null;
try { const narrow = window.matchMedia('(max-width: 900px)').matches;
  hero = createScene(heroEl, narrow ? { layout: 'portrait' } : { layout: 'full', offsetLeft: 0.36, offsetMinWidth: 1000 }); } catch (e) { heroEl.classList.add('scene-fallback'); console.warn(e); }

const heroBtns = document.querySelectorAll('[data-hero-pattern]');
const markHero = (k) => heroBtns.forEach((b) => b.classList.toggle('on', b.dataset.heroPattern === k));
heroBtns.forEach((b) => b.addEventListener('click', () => { hero?.setPattern(b.dataset.heroPattern); }));
hero?.on('pattern', markHero);

// ---------- card -> 3D modal ----------
const modal = document.getElementById('sceneModal');
const holder = document.getElementById('modalScene');
const mTitle = document.getElementById('sceneModalTitle');
const mText = document.getElementById('sceneModalText');
const mBtns = modal.querySelectorAll('[data-modal-pattern]');
let modalScene = null;

function openScene({ pattern, focus, title, text }) {
  mTitle.textContent = title; mText.textContent = text;
  modal.showModal();
  hero?.pause(true);
  modalScene?.dispose();
  const p = pattern || hero?.pattern || 'transient';
  // step cards open that step's own view; class cards open the face + timeline view of the pattern
  const view = focus || (pattern ? 'pattern' : 'all');
  modalScene = createScene(holder, { layout: 'full', pattern: p, cycle: view === 'classify', view, focus: view });
  mBtns.forEach((b) => b.classList.toggle('on', b.dataset.modalPattern === p));
  modalScene.on('pattern', (k) => mBtns.forEach((b) => b.classList.toggle('on', b.dataset.modalPattern === k)));
}
function closeScene() { modalScene?.dispose(); modalScene = null; hero?.pause(false); }

document.querySelectorAll('[data-open-scene]').forEach((card) => {
  card.addEventListener('click', () => openScene({ pattern: card.dataset.pattern, focus: card.dataset.focus, title: card.dataset.title, text: card.dataset.text }));
});
mBtns.forEach((b) => b.addEventListener('click', () => modalScene?.setPattern(b.dataset.modalPattern)));
modal.querySelector('[data-close]').addEventListener('click', () => modal.close());
modal.addEventListener('close', closeScene);
modal.addEventListener('click', (e) => { if (e.target === modal) modal.close(); });

// ---------- reveal + counters ----------
const io = new IntersectionObserver((entries) => {
  entries.forEach((en) => {
    if (!en.isIntersecting) return;
    en.target.classList.add('in');
    io.unobserve(en.target);
  });
}, { threshold: 0.15 });
document.querySelectorAll('.reveal, .x-bars, .x-num').forEach((el) => io.observe(el));

const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const countIO = new IntersectionObserver((entries) => {
  entries.forEach((en) => {
    if (!en.isIntersecting) return;
    countIO.unobserve(en.target);
    const target = parseFloat(en.target.dataset.count);
    if (!isFinite(target) || reduce) return;
    const t0 = performance.now();
    const step = (now) => {
      const k = Math.min(1, (now - t0) / 1200);
      en.target.textContent = (target * (1 - Math.pow(1 - k, 3))).toFixed(1);
      if (k < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  });
}, { threshold: 0.5 });
document.querySelectorAll('[data-count]').forEach((el) => countIO.observe(el));
