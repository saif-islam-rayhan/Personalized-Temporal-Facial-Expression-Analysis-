// Settings: live brand preview, click-to-upload logo, unsaved-changes guard.
(() => {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  // character counters + live text preview
  $$('[data-count-for]').forEach((c) => {
    const inp = document.getElementById(c.dataset.countFor);
    const upd = () => { c.textContent = `${inp.value.length}/${inp.maxLength}`; };
    inp.addEventListener('input', upd); upd();
  });
  $$('[data-preview]').forEach((inp) => {
    const key = inp.dataset.preview;
    const fallback = key === 'name' ? 'PTFEA' : '';
    inp.addEventListener('input', () => {
      $$(`[data-text="${key}"]`).forEach((el) => { el.textContent = inp.value.trim() || fallback; });
      if (key === 'name') $$('.pv-side .a-brand-t').forEach((el) => el.classList.toggle('is-long', inp.value.trim().length > 14));
    });
  });

  // image pickers: preview the chosen file everywhere it will appear
  const targets = { logo: ['logo', 'logoPv', 'logoPv2'], favicon: ['favicon', 'faviconPv'] };
  const setImg = (kind, url) => {
    targets[kind].forEach((t) => $$(`[data-img="${t}"]`).forEach((el) => {
      if (url) { el.style.backgroundImage = `url("${url}")`; el.innerHTML = ''; }
    }));
    // the favicon falls back to the logo when it has no image of its own
    if (kind === 'logo' && url && !$('[data-img="favicon"]').style.backgroundImage) {
      $$('[data-img="faviconPv"]').forEach((el) => { el.style.backgroundImage = `url("${url}")`; });
    }
  };
  $$('[data-image-input]').forEach((inp) => {
    const kind = inp.dataset.imageInput;
    const drop = inp.closest('.logo-drop');
    inp.addEventListener('change', () => {
      const f = inp.files[0];
      if (!f) return;
      const max = kind === 'logo' ? 2 : 0.5;
      if (f.size > max * 1048576) {
        window.ptfeaToast?.(`That file is ${(f.size / 1048576).toFixed(1)} MB; the ${kind} limit is ${max >= 1 ? max + ' MB' : '512 KB'}.`, 'err');
        inp.value = ''; return;
      }
      setImg(kind, URL.createObjectURL(f));
      $(`[data-remove="${kind}"]`).value = '0';
      const b = $('.logo-cta b', drop); if (b) b.textContent = f.name.length > 22 ? f.name.slice(0, 20) + '…' : f.name;
      $(`[data-remove-btn="${kind}"]`).hidden = false;
    });
    ['dragenter', 'dragover'].forEach((ev) => drop.addEventListener(ev, (e) => { e.preventDefault(); drop.classList.add('drag'); }));
    ['dragleave', 'drop'].forEach((ev) => drop.addEventListener(ev, () => drop.classList.remove('drag')));
    drop.addEventListener('drop', (e) => {
      e.preventDefault();
      if (e.dataTransfer.files.length) { inp.files = e.dataTransfer.files; inp.dispatchEvent(new Event('change', { bubbles: true })); }
    });
  });
  $$('[data-remove-btn]').forEach((btn) => btn.addEventListener('click', () => {
    const kind = btn.dataset.removeBtn;
    $(`[data-remove="${kind}"]`).value = '1';
    $(`[data-image-input="${kind}"]`).value = '';
    targets[kind].forEach((t) => $$(`[data-img="${t}"]`).forEach((el) => {
      el.style.backgroundImage = '';
      if (t === 'logo' || t === 'logoPv') el.innerHTML = '<span class="a-logo"></span>';
      if (t === 'logoPv2') el.innerHTML = '<span class="a-logo"></span>';
    }));
    btn.hidden = true;
    btn.closest('form')?.dispatchEvent(new Event('input', { bubbles: true }));
  }));

  // unsaved-changes guard
  $$('form[data-dirty-guard]').forEach((form) => {
    let dirty = false, submitting = false;
    const mark = () => { dirty = true; form.classList.add('is-dirty'); };
    form.addEventListener('input', mark);
    form.addEventListener('change', mark);
    form.addEventListener('submit', () => { submitting = true; });
    window.addEventListener('beforeunload', (e) => { if (dirty && !submitting) { e.preventDefault(); e.returnValue = ''; } });
    $$('a', form).forEach((a) => a.addEventListener('click', () => { dirty = false; }));
  });
})();
