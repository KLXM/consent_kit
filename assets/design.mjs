// Page „Gestaltung“ of consent_kit (REDAXO 6 backend), next to consent.js of the core:
//  - colour picker next to every colour text field (both directions); empty text field = value of the website, the
//    picker then shows the derived value; „Website-Wert“ empties the field again. Without JavaScript only the text fields.
//  - live preview: the real <consent-kit preview> of the core; every input sets the --ck-* / --ck-dark-* variables on the
//    preview elements (CSSOM, no style attribute), switches for view (banner/settings), light/dark and layout
//  - contrast check (WCAG 2.2 AA, same formula as Color::contrast) and the CSS block follow the inputs

const d = document;
const form = d.querySelector('form[data-ck-design]');

if (form) {
  const $$ = (s, r = d) => [...r.querySelectorAll(s)];
  const hex = (v) => (/^#[0-9a-f]{6}$/i.test(v.trim()) ? v.trim().toUpperCase() : null);
  const fields = $$('input[data-ck-var]', form);
  const stage = d.querySelector('[data-ck-stage]');
  const hosts = () => (stage ? $$('consent-kit, consent-embed', stage) : []);

  // ------------------------------------------------------------ colour pickers
  const pickers = new Map();
  for (const text of fields.filter((f) => f.hasAttribute('data-ck-color'))) {
    const wrap = d.createElement('span');
    wrap.className = 'rex-input-group-text';
    const pick = d.createElement('input');
    pick.type = 'color';
    pick.setAttribute('aria-label', text.dataset.ckPickerLabel || '');
    pick.value = (hex(text.value) || hex(text.dataset.ckDerived) || '#000000').toLowerCase();
    wrap.append(pick);
    text.before(wrap);

    const actions = d.createElement('span');
    actions.className = 'rex-input-group-actions';
    const clear = d.createElement('button');
    clear.type = 'button';
    clear.className = 'rex-button';
    clear.title = text.dataset.ckClearTitle || '';
    clear.setAttribute('aria-label', (text.dataset.ckClearLabel || '') + ': ' + (text.getAttribute('aria-label') || ''));
    const icon = d.createElement('i');
    icon.className = 'rex-icon rex-icon-clear';
    icon.setAttribute('aria-hidden', 'true');
    const label = d.createElement('span');
    label.className = 'rex-u-visually-hidden';
    label.textContent = text.dataset.ckClearLabel || '';
    clear.append(icon, label);
    actions.append(clear);
    text.after(actions);

    const syncClear = () => { clear.disabled = text.value === ''; };
    pick.addEventListener('input', () => { text.value = pick.value.toUpperCase(); syncClear(); update(); });
    text.addEventListener('input', () => {
      const v = hex(text.value) || (text.value === '' ? hex(text.dataset.ckDerived) : null);
      if (v) pick.value = v.toLowerCase();
      syncClear();
    });
    clear.addEventListener('click', () => {
      text.value = '';
      pick.value = (hex(text.dataset.ckDerived) || '#000000').toLowerCase();
      syncClear();
      update();
      text.focus();
    });
    syncClear();
    pickers.set(text, pick);
  }

  // ------------------------------------------------------------ effective values (empty = value of the website)
  const value = (f) => {
    if (f.dataset.ckUnit !== undefined) {
      const n = parseFloat(f.value);
      if (f.value === '' || Number.isNaN(n)) return parseFloat(f.dataset.ckDerived);
      return Math.min(parseFloat(f.max), Math.max(parseFloat(f.min), n));
    }
    return hex(f.value) || (f.value === '' ? hex(f.dataset.ckDerived) : (pickers.get(f)?.value.toUpperCase() || hex(f.dataset.ckDerived)));
  };
  const values = () => Object.fromEntries(fields.map((f) => [f.dataset.ckKey, value(f)]));

  const lum = (h) => {
    const c = [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16) / 255).map((x) => (x <= 0.03928 ? x / 12.92 : ((x + 0.055) / 1.055) ** 2.4));
    return 0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2];
  };
  const ratio = (a, b) => { const x = lum(a), y = lum(b); return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05); };
  const nf = (n) => n.toFixed(2).replace('.', ',');
  const num = (n) => String(Math.round(n * 1000) / 1000);

  const update = () => {
    const vals = values();
    // preview: variables on the host elements (they win over :host rules of the stylesheet)
    for (const f of fields) {
      const v = vals[f.dataset.ckKey];
      const css = f.dataset.ckUnit !== undefined ? (Number.isFinite(v) ? num(v) + f.dataset.ckUnit : '') : v || '';
      for (const h of hosts()) css ? h.style.setProperty(f.dataset.ckVar, css) : h.style.removeProperty(f.dataset.ckVar);
    }
    // contrast check
    for (const tr of $$('tr[data-ck-fg]')) {
      const fg = vals[tr.dataset.ckFg], bg = vals[tr.dataset.ckBg];
      if (!fg || !bg) continue;
      const r = ratio(fg, bg), ok = r >= parseFloat(tr.dataset.ckMin);
      const pair = tr.querySelector('[data-ck-pair]');
      if (pair) {
        const codes = pair.querySelectorAll('code');
        if (codes.length === 2) { codes[0].textContent = fg; codes[1].textContent = bg; }
      }
      const cell = tr.querySelector('[data-ck-ratio]');
      if (cell) cell.textContent = nf(r) + ' : 1';
      const res = tr.querySelector('[data-ck-result]');
      const badge = res?.querySelector('.rex-badge');
      if (badge) {
        badge.dataset.variant = ok ? 'success' : 'danger';
        badge.textContent = ok ? res.dataset.ok : res.dataset.fail;
      }
    }
    // CSS for the own stylesheet (colours, as on the server)
    const code = d.querySelector('code[data-ck-css]');
    if (code) {
      const lines = fields.filter((f) => f.dataset.ckUnit === undefined).map((f) => '  ' + f.dataset.ckVar + ': ' + vals[f.dataset.ckKey] + ';');
      // DOM order = order of the server: per colour light, then dark
      code.textContent = 'consent-kit, consent-embed {\n' + lines.join('\n') + '\n}';
    }
  };
  form.addEventListener('input', update);

  // ------------------------------------------------------------ preview: view, light/dark, layout
  const box = d.querySelector('[data-ck-preview]');
  if (box && stage) {
    box.hidden = false;
    d.querySelector('[data-ck-preview-nojs]')?.remove();
    const kit = () => stage.querySelector('consent-kit');
    let view = 'banner';
    const reopen = () => customElements.whenDefined('consent-kit').then(() => kit()?.open(view));
    const press = (attr, btn) => { for (const b of $$('[' + attr + ']', box)) b.setAttribute('aria-pressed', String(b === btn)); };
    box.addEventListener('click', (e) => {
      const b = e.target.closest('button');
      if (!b) return;
      if (b.dataset.ckPreviewView) { view = b.dataset.ckPreviewView; press('data-ck-preview-view', b); reopen(); }
      if (b.dataset.ckPreviewTheme) { for (const h of hosts()) h.setAttribute('theme', b.dataset.ckPreviewTheme); press('data-ck-preview-theme', b); }
      if (b.dataset.ckPreviewLayout) { kit()?.setAttribute('layout', b.dataset.ckPreviewLayout); press('data-ck-preview-layout', b); reopen(); }
    });
    // consent.js opens the banner itself in the preview; keep the chosen view after a click in the preview
    d.addEventListener('consentkit:change', () => setTimeout(reopen));
    customElements.whenDefined('consent-kit').then(() => { update(); setTimeout(reopen, 50); });
  }
  update();
}
