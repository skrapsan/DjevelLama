// Everything here is an extra. All pages work without JavaScript.
(() => {
  document.querySelectorAll('[data-select]').forEach(el => el.addEventListener('focus', () => el.select()));

  // Only one reveal menu open at a time; Escape closes it.
  const menus = document.querySelectorAll('details.reveal');
  menus.forEach(d => d.addEventListener('toggle', () => {
    if (d.open) menus.forEach(o => { if (o !== d) o.open = false; });
  }));
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') menus.forEach(d => { d.open = false; });
  });

  // Remember which branches of the note tree are open. The path to the current note always is.
  const tree = document.querySelector('.tree');
  if (tree) {
    const key = `tree:${tree.dataset.campaign}`;
    let saved = {};
    try { saved = JSON.parse(localStorage.getItem(key)) || {}; } catch { /* storage is off */ }
    tree.querySelectorAll('details').forEach(d => {
      if (saved[d.dataset.uid]) d.open = true;
      d.querySelector('summary').addEventListener('click', () => {
        if (d.open) delete saved[d.dataset.uid]; else saved[d.dataset.uid] = 1;
        try { localStorage.setItem(key, JSON.stringify(saved)); } catch { /* storage is off */ }
      });
    });
  }

  const form = document.querySelector('form.editor');
  if (!form) return;
  const area = form.querySelector('#body');
  let dirty = false;
  form.addEventListener('input', () => { dirty = true; });
  form.addEventListener('submit', () => { dirty = false; });
  window.addEventListener('beforeunload', e => { if (dirty) e.preventDefault(); });

  const insert = (text, start, end) => {
    area.focus();
    area.setRangeText(text, start, end, 'end');
    area.dispatchEvent(new Event('input', { bubbles: true }));
  };

  // On a new note, changing the type also changes the starting text, unless you have written something.
  if (form.dataset.starters) {
    const starters = JSON.parse(form.dataset.starters);
    const { type, scope } = form.elements;
    let scopeChosen = form.elements.parent.value !== '';
    scope.addEventListener('change', () => { scopeChosen = true; });
    type.addEventListener('change', () => {
      const text = area.value.trim();
      if (text === '' || Object.values(starters).some(s => s.template.trim() === text)) area.value = starters[type.value].template;
      if (!scopeChosen) scope.value = starters[type.value].scope;
    });
  }

  const wrap = form.querySelector('[data-wrap]');
  wrap.hidden = false;
  wrap.addEventListener('click', () => {
    const s = area.selectionStart, e = area.selectionEnd, v = area.value;
    const before = s > 0 && v[s - 1] !== '\n' ? '\n\n' : '';
    const after = v[e] !== undefined && v[e] !== '\n' ? '\n' : '';
    insert(`${before}:::secret \n${v.slice(s, e)}\n:::\n${after}`, s, e);
    const at = s + before.length + ':::secret '.length;
    area.setSelectionRange(at, at);
  });

  const toggle = form.querySelector('[data-toggle-preview]');
  const preview = form.querySelector('.preview');
  toggle.hidden = false;
  toggle.addEventListener('click', async () => {
    const show = preview.hidden;
    if (show) {
      const data = new FormData();
      data.set('_csrf', form.elements._csrf.value);
      data.set('body', area.value);
      try {
        const r = await fetch(form.dataset.preview, { method: 'POST', body: data });
        if (!r.ok) throw new Error();
        preview.innerHTML = await r.text();
      } catch {
        preview.textContent = 'The preview could not be loaded. Your text is safe; try again.';
      }
    }
    preview.hidden = !show;
    area.hidden = show;
    toggle.setAttribute('aria-pressed', show);
    toggle.textContent = show ? 'Write' : 'Preview';
  });

  // Suggest note titles after [[
  let names = null;
  const list = document.createElement('ul');
  list.className = 'suggest';
  list.hidden = true;
  list.setAttribute('aria-label', 'Notes to link to');
  area.after(list);
  let picks = [], active = 0;

  const query = () => {
    const m = area.value.slice(0, area.selectionStart).match(/\[\[([^\[\]|#\n]*)$/);
    return m ? m[1] : null;
  };
  const draw = () => {
    list.replaceChildren(...picks.map((name, i) => {
      const li = document.createElement('li');
      li.textContent = name;
      if (i === active) li.className = 'active';
      li.addEventListener('mousedown', e => { e.preventDefault(); choose(i); });
      return li;
    }));
    list.hidden = picks.length === 0;
  };
  const choose = i => {
    const q = query();
    if (q === null) return;
    const end = area.selectionStart;
    const closed = area.value.slice(end, end + 2) === ']]' ? 2 : 0;
    insert(`${picks[i]}]]`, end - q.length, end + closed);
    picks = [];
    draw();
  };
  area.addEventListener('input', async () => {
    if (query() === null) { picks = []; draw(); return; }
    names ??= fetch(form.dataset.names).then(r => (r.ok ? r.json() : [])).catch(() => []);
    const all = await names;
    const q = query();
    const needle = (q ?? '').trim().toLowerCase();
    picks = q === null ? [] : all.filter(n => n.toLowerCase().includes(needle))
      .sort((a, b) => b.toLowerCase().startsWith(needle) - a.toLowerCase().startsWith(needle)).slice(0, 8);
    active = 0;
    draw();
  });
  area.addEventListener('keydown', e => {
    if (list.hidden) return;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      active = (active + (e.key === 'ArrowDown' ? 1 : picks.length - 1)) % picks.length;
      draw();
    } else if (e.key === 'Enter' || e.key === 'Tab') {
      choose(active);
    } else if (e.key === 'Escape') {
      picks = [];
      draw();
    } else return;
    e.preventDefault();
  });
  area.addEventListener('blur', () => { list.hidden = true; });
})();
