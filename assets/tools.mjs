// Page „Werkzeuge“ of consent_kit (REDAXO 6 backend), next to consent-scan.mjs of the core:
//  - maps the default output of the scanner (table/alert) to the components of the core (rex-table, rex-alert)
//  - writes the found NAMES (never values) into the form „Vorschläge übernehmen“; the server matches them again
//    (Scanner::report) and only then offers to create services or add items – nothing is taken from the browser as is.

for (const root of document.querySelectorAll('[data-consent-scan]')) {
  const out = root.querySelector('[data-consent-scan-result]');
  const form = document.getElementById(root.dataset.suggestForm || '');
  const field = form?.querySelector('input[name="found"]');

  const restyle = () => {
    for (const t of out.querySelectorAll('table.table:not(.rex-table)')) t.classList.add('rex-table');
    for (const a of out.querySelectorAll('.alert')) {
      const variant = [...a.classList].find((c) => c.startsWith('alert-'))?.slice(6) || 'info';
      a.className = 'rex-alert';
      a.dataset.variant = variant;
    }
  };
  if (out) new MutationObserver(restyle).observe(out, { childList: true, subtree: true });

  root.addEventListener('consentkit:scan', (ev) => {
    if (!form || !field) return;
    const d = ev.detail || {};
    const s = d.suggestions || {};
    field.value = JSON.stringify({
      page: d.page || '',
      entries: (d.entries || []).map((e) => ({ name: e.name, type: e.type, days: e.measured ?? null })),
      hosts: (d.hosts || []).map((h) => ({ host: h.host, kind: h.kind })),
    });
    form.hidden = !((s.new_services || []).length + (s.missing_items || []).length + (s.inactive || []).length);
  });
}
