// Everything here is an extra. All pages work without JavaScript.
(() => {
  // Move notes in the tree by dragging with a mouse or a finger, or with arrow keys on the handle.
  function movable(tree, keepOpen) {
    const li = el => el?.closest('.tree li');
    const row = item => item.querySelector(':scope > a');
    const parentOf = item => li(item.parentElement);
    const nextOf = item => item.nextElementSibling;
    const firstChild = item => item.querySelector(':scope > details > ul > li');

    // where: 'in' = under target, 'before' / 'after' = beside it, 'end' = last at the top level
    const submit = (item, target, where) => {
      let parent = null, next = null, how = where;
      if (where === 'in') parent = target;
      if (where === 'before') { parent = parentOf(target); next = target; }
      if (where === 'after') {
        parent = parentOf(target);
        next = nextOf(target);
        how = next ? 'before' : 'end';
      }
      if (next === item) return;
      if (parent) keepOpen(parent.dataset.uid);
      const form = document.createElement('form');
      form.method = 'post';
      form.action = `${tree.dataset.move}${item.dataset.uid}/move`;
      const back = document.querySelector('.switch [name=back]').value;
      const data = { _csrf: document.querySelector('[name=_csrf]').value, parent: parent?.dataset.uid ?? '', next: next?.dataset.uid ?? '', where: how, back };
      for (const [name, value] of Object.entries(data)) {
        const input = document.createElement('input');
        Object.assign(input, { type: 'hidden', name, value });
        form.append(input);
      }
      document.body.append(form);
      try {
        const contents = document.getElementById('contents').checked;
        sessionStorage.setItem('moved', JSON.stringify({ y: scrollY, contents, uid: item.dataset.uid, focus: document.activeElement?.className === 'handle' }));
      } catch { /* storage is off */ }
      form.submit();
    };

    tree.classList.add('movable');
    tree.querySelectorAll('li').forEach(item => {
      const handle = document.createElement('button');
      handle.type = 'button';
      handle.className = 'handle';
      handle.setAttribute('aria-label', `Move ${row(item).textContent.trim()}. Drag it, or use the arrow keys.`);
      row(item).after(handle);
      handle.addEventListener('keydown', e => {
        const prev = item.previousElementSibling, next = nextOf(item), parent = parentOf(item);
        if (e.key === 'ArrowUp' && prev) submit(item, prev, 'before');
        else if (e.key === 'ArrowDown' && next) submit(item, next, 'after');
        else if (e.key === 'ArrowLeft' && parent) submit(item, parent, 'after');
        else if (e.key === 'ArrowRight' && prev) submit(item, prev, 'in');
        else if (!e.key.startsWith('Arrow')) return;
        e.preventDefault();
      });
    });

    // After a move the page reloads. Put everything back where it was.
    try {
      const moved = JSON.parse(sessionStorage.getItem('moved'));
      sessionStorage.removeItem('moved');
      if (moved) {
        document.getElementById('contents').checked = moved.contents;
        scrollTo(0, moved.y);
        if (moved.focus) tree.querySelector(`li[data-uid="${moved.uid}"] > .handle`)?.focus({ preventScroll: true });
      }
    } catch { /* storage is off */ }

    let drag = null;
    const clear = () => tree.querySelectorAll('.drop-in, .drop-before, .drop-after').forEach(el => el.classList.remove('drop-in', 'drop-before', 'drop-after'));
    const aim = () => {
      clear();
      drag.target = null;
      const box = tree.getBoundingClientRect();
      if (drag.y > box.bottom && drag.x < box.right) {
        const last = tree.querySelector(':scope > ul > li:last-child');
        if (last !== drag.item) { drag.target = last; drag.where = 'after'; }
      } else {
        const over = li(document.elementFromPoint(drag.x, drag.y));
        if (over && tree.contains(over) && !drag.item.contains(over)) {
          const r = row(over).getBoundingClientRect();
          const part = (drag.y - r.top) / r.height;
          drag.target = over;
          drag.where = part < 0.28 ? 'before' : part > 0.72 ? 'after' : 'in';
          const branch = over.querySelector(':scope > details');
          if (drag.where === 'after' && branch?.open) {
            drag.target = firstChild(over);
            drag.where = 'before';
            if (drag.target === drag.item) drag.target = null;
          }
          if (drag.where !== 'in' || drag.hover !== over) {
            clearTimeout(drag.timer);
            drag.hover = drag.where === 'in' ? over : null;
            if (drag.hover && branch && !branch.open) drag.timer = setTimeout(() => { branch.open = true; }, 700);
          }
        }
      }
      if (drag.target) row(drag.target).classList.add(`drop-${drag.where}`);
    };
    const stop = drop => {
      const d = drag;
      drag = null;
      if (!d?.active) return;
      clearInterval(d.scroll);
      clearTimeout(d.timer);
      clear();
      d.item.classList.remove('dragging');
      document.body.classList.remove('is-dragging');
      // Letting go of the mouse over a link must not also open it.
      const swallow = e => { e.preventDefault(); e.stopPropagation(); };
      addEventListener('click', swallow, true);
      setTimeout(() => removeEventListener('click', swallow, true), 0);
      if (drop && d.target) submit(d.item, d.target, d.where);
    };
    tree.addEventListener('dragstart', e => e.preventDefault());
    tree.addEventListener('pointerdown', e => {
      const from = e.target.closest('.handle, li > a');
      // A finger on the title scrolls the page as usual; only the handle drags.
      if (!from || e.button !== 0 || (e.pointerType !== 'mouse' && !from.matches('.handle'))) return;
      drag = { item: li(from), from, id: e.pointerId, x0: e.clientX, y0: e.clientY, active: false };
    });
    addEventListener('pointermove', e => {
      if (!drag || e.pointerId !== drag.id) return;
      drag.x = e.clientX;
      drag.y = e.clientY;
      if (!drag.active) {
        if (Math.hypot(drag.x - drag.x0, drag.y - drag.y0) < 6) return;
        drag.active = true;
        drag.from.setPointerCapture(drag.id);
        drag.item.classList.add('dragging');
        document.body.classList.add('is-dragging');
        drag.scroll = setInterval(() => {
          const step = drag.y < 50 ? -12 : drag.y > innerHeight - 50 ? 12 : 0;
          if (step) { scrollBy(0, step); aim(); }
        }, 16);
      }
      aim();
    });
    addEventListener('pointerup', e => { if (e.pointerId === drag?.id) stop(true); });
    addEventListener('pointercancel', e => { if (e.pointerId === drag?.id) stop(false); });
    addEventListener('keydown', e => { if (e.key === 'Escape') stop(false); });
  }

  document.querySelectorAll('[data-select]').forEach(el => el.addEventListener('focus', () => el.select()));

  // Only one reveal menu open at a time; Escape closes it.
  const menus = document.querySelectorAll('details.reveal');
  menus.forEach(d => d.addEventListener('toggle', () => {
    if (d.open) menus.forEach(o => { if (o !== d) o.open = false; });
  }));
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape') menus.forEach(d => { d.open = false; });
  });

  // Send a picture. One that is too large for the server is made smaller first.
  const shrink = async (file, max) => {
    if (file.size <= max || file.type === 'image/gif') return file;
    const bitmap = await createImageBitmap(file);
    for (let side = 4096; side >= 1024; side *= 0.75) {
      const scale = Math.min(1, side / Math.max(bitmap.width, bitmap.height));
      const canvas = document.createElement('canvas');
      canvas.width = Math.round(bitmap.width * scale);
      canvas.height = Math.round(bitmap.height * scale);
      const pen = canvas.getContext('2d');
      pen.fillStyle = '#fff';
      pen.fillRect(0, 0, canvas.width, canvas.height);
      pen.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
      const blob = await new Promise(done => { canvas.toBlob(done, 'image/jpeg', 0.88); });
      if (blob && blob.size <= max) return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' });
    }
    return file;
  };

  const uploadForm = document.querySelector('form.upload');
  uploadForm?.addEventListener('submit', async e => {
    const input = uploadForm.elements.image;
    const file = input.files[0];
    if (!file || file.size <= +uploadForm.dataset.max) return;
    e.preventDefault();
    try {
      const smaller = new DataTransfer();
      smaller.items.add(await shrink(file, +uploadForm.dataset.max));
      input.files = smaller.files;
    } catch { /* the server explains what is wrong */ }
    uploadForm.submit();
  });

  // New campaign: writing a world name selects "A new world", and the name is only needed then.
  const worldName = document.querySelector('.choices [name=world_name]');
  if (worldName) {
    const radios = document.querySelectorAll('.choices [name=world_id]');
    const update = () => { worldName.required = radios[0].checked; };
    worldName.addEventListener('input', () => { radios[0].checked = true; update(); });
    radios.forEach(r => r.addEventListener('change', () => {
      update();
      if (radios[0].checked) worldName.focus();
    }));
    update();
  }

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
        save();
      });
    });
    const save = () => {
      try { localStorage.setItem(key, JSON.stringify(saved)); } catch { /* storage is off */ }
    };
    // Not beside an open editor: moving a note changes files, and the page has to reload.
    if (tree.dataset.move && !document.querySelector('form.editor')) {
      movable(tree, uid => { saved[uid] = 1; save(); });
    }
  }

  const form = document.querySelector('form.editor');
  if (!form) return;
  const area = form.querySelector('#body');
  let dirty = false;
  form.addEventListener('input', () => { dirty = true; });
  form.addEventListener('submit', e => {
    if (visual && !pull()) { e.preventDefault(); return; }
    dirty = false;
  });
  window.addEventListener('beforeunload', e => { if (dirty) e.preventDefault(); });

  // The visual editor stands in for the text box, which always holds the Markdown that is saved.
  let visual = null;
  const status = area.closest('.field').querySelector('.upload-status');
  /** Fills the text box from the visual editor. False if that could show something hidden. */
  const pull = () => {
    const { text, safe } = visual.read();
    if (safe) area.value = text;
    else status.textContent = 'Not saved, because the text of a secret could have ended up outside it. Look for a line with only “:::” in the boxes with Markdown, and remove it.';
    return safe;
  };
  let names = null; // titles and pictures to suggest, fetched when first needed
  const known = () => (names ??= fetch(form.dataset.names).then(r => (r.ok ? r.json() : {})).catch(() => ({})));

  // Brackets and quotes come in pairs. The rules are the same in both editors.
  const PAIRS = { '(': ')', '[': ']', '{': '}', '"': '"', '`': '`' };
  const count = (text, c) => text.split(c).length - 1;
  const pairs = {
    /** What closes the character just written, or null when it should stand alone. */
    closing(c, before, after) {
      const close = PAIRS[c];
      if (!close || (after && !/^[\s)\]}"'`.,:;!?|]/.test(after))) return null;
      return close === c && (/[\p{L}\p{N}]$/u.test(before) || before.endsWith(c)) ? null : close;
    },
    wraps: c => PAIRS[c] ?? null,
    /** Whether the character is there already, closing what was opened on this line. */
    skips(c, before, after) {
      if (!after.startsWith(c) || !Object.values(PAIRS).includes(c)) return false;
      const open = Object.keys(PAIRS).find(k => PAIRS[k] === c), line = before + after;
      return open === c ? count(before, c) % 2 === 1 : count(line, open) <= count(line, c);
    },
    empty: (before, after) => before !== '' && PAIRS[before.at(-1)] === after[0],
  };
  area.addEventListener('beforeinput', e => {
    if (e.isComposing || !e.cancelable) return;
    const s = area.selectionStart, end = area.selectionEnd, v = area.value;
    const before = v.slice(v.lastIndexOf('\n', s - 1) + 1, s), after = v.slice(end).split('\n', 1)[0];
    // Written this way, the browser's own undo still works.
    const write = (text, from, to, caret, until = caret) => {
      e.preventDefault();
      area.setSelectionRange(from, to);
      if (!document.execCommand(text ? 'insertText' : 'delete', false, text)) area.setRangeText(text, from, to, 'end');
      area.setSelectionRange(caret, until);
      area.dispatchEvent(new Event('input', { bubbles: true }));
    };
    if (e.inputType === 'deleteContentBackward' && s === end && pairs.empty(before, after)) return write('', s - 1, s + 1, s - 1);
    if (e.inputType !== 'insertText' || e.data?.length !== 1) return;
    if (s !== end) {
      if (pairs.wraps(e.data)) write(e.data + v.slice(s, end) + pairs.wraps(e.data), s, end, s + 1, end + 1);
      return;
    }
    if (pairs.skips(e.data, before, after)) {
      e.preventDefault();
      area.setSelectionRange(s + 1, s + 1);
      area.dispatchEvent(new Event('input', { bubbles: true }));
      return;
    }
    const close = pairs.closing(e.data, before, after);
    if (close) write(e.data + close, s, s, s + 1);
  });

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
      if (visual && !pull()) return;
      for (const name of ['body', 'properties', 'tags']) {
        const field = form.elements[name], text = field.value.trim();
        if (text === '' || Object.values(starters).some(s => s[name].trim() === text)) field.value = starters[type.value][name];
      }
      if (visual && visual.read().text !== area.value) visual.write(area.value);
      if (!scopeChosen) scope.value = starters[type.value].scope;
    });
  }

  form.querySelectorAll('[data-wrap]').forEach(wrap => {
    wrap.hidden = false;
    wrap.addEventListener('mousedown', e => e.preventDefault()); // keeps the selection
    wrap.addEventListener('click', () => {
      if (visual) {
        if (wrap.dataset.wrap === 'hint') visual.makeHint(); else visual.makeSecret();
        return;
      }
      const s = area.selectionStart, e = area.selectionEnd, v = area.value;
      if (wrap.dataset.wrap === 'hint') {
        insert(`{{${v.slice(s, e)}}}`, s, e);
        if (s === e) area.setSelectionRange(s + 2, s + 2);
        return;
      }
      const before = s > 0 && v[s - 1] !== '\n' ? '\n\n' : '';
      const after = v[e] !== undefined && v[e] !== '\n' ? '\n' : '';
      insert(`${before}:::secret \n${v.slice(s, e)}\n:::\n${after}`, s, e);
      const at = s + before.length + ':::secret '.length;
      area.setSelectionRange(at, at);
    });
  });

  let addImages = null, showPlacement = () => {};
  if (form.dataset.images) noteFields();
  visualEditor();

  function noteFields() {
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
    showPlacement();
  });

  // Add pictures with the button, by pasting, or by dropping them on the text.
  const picker = form.querySelector('[data-add-image]');
  picker.hidden = false;
  // Returns the picture's name, or null after explaining what went wrong.
  const upload = async (file, status) => {
    status.textContent = `Adding ${file.name}…`;
    try {
      const data = new FormData();
      data.set('_csrf', form.elements._csrf.value);
      data.set('scope', form.elements.scope.value);
      data.set('json', '1');
      data.set('image', await shrink(file, +form.dataset.max));
      const answer = await (await fetch(form.dataset.images, { method: 'POST', body: data })).json();
      status.textContent = answer.message;
      names = null;
      return answer.name;
    } catch {
      status.textContent = `${file.name} could not be added. Check your connection and that you are still logged in.`;
      return null;
    }
  };
  addImages = async files => {
    for (const file of files) {
      const name = await upload(file, status);
      if (!name) return;
      if (visual) { await visual.addPicture(name); continue; }
      const at = area.selectionStart;
      const gap = at > 0 && area.value[at - 1] !== '\n' ? '\n\n' : '';
      insert(`${gap}![[${name}]]\n`, at, area.selectionEnd);
    }
  };
  const pictures = list => [...(list?.files ?? [])].filter(f => f.type.startsWith('image/'));
  picker.querySelector('input').addEventListener('change', e => {
    addImages([...e.target.files]);
    e.target.value = '';
  });
  area.addEventListener('paste', e => {
    const files = pictures(e.clipboardData);
    if (files.length && !e.clipboardData.getData('text/plain')) { e.preventDefault(); addImages(files); }
  });
  area.addEventListener('dragover', e => { if (e.dataTransfer.types.includes('Files')) e.preventDefault(); });
  area.addEventListener('drop', e => {
    const files = pictures(e.dataTransfer);
    if (files.length) { e.preventDefault(); addImages(files); }
  });

  // Place the picture whose code the cursor is in, or that was just added on the line above.
  const placement = form.querySelector('.placement');
  const pictureAt = () => {
    const v = area.value, at = area.selectionStart;
    let start = v.lastIndexOf('\n', at - 1) + 1;
    let end = (v + '\n').indexOf('\n', at);
    if (start === end && start > 0) {
      end = start - 1;
      start = v.lastIndexOf('\n', end - 1) + 1;
    }
    const codes = [...v.slice(start, end).matchAll(/!\[\[[^\[\]|#]+\.(?:jpe?g|png|gif|webp)((?:\|[^\[\]|]*)*)\]\]/gi)];
    const code = codes.find(m => start + m.index <= at && at <= start + m.index + m[0].length) ?? codes[0];
    if (!code) return null;
    const options = code[1].split('|').slice(1);
    const place = options.find(o => /^\s*(left|right|cent(er|re))\s*$/i.test(o));
    return { from: start + code.index, code: code[0], options, place };
  };
  showPlacement = () => {
    const chosen = visual?.placement() ?? null;
    const picture = area.hidden ? null : pictureAt();
    placement.hidden = !picture && chosen === null;
    const now = chosen ?? picture?.place?.trim().toLowerCase().replace('centre', 'center');
    placement.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', b.dataset.place === now));
  };
  placement.addEventListener('click', e => {
    const button = e.target.closest('button');
    if (button && visual) { visual.place(button.getAttribute('aria-pressed') === 'true' ? '' : button.dataset.place); return; }
    const picture = button && pictureAt();
    if (!picture) return;
    const options = picture.options.filter(o => o !== picture.place);
    if (button.getAttribute('aria-pressed') !== 'true') options.unshift(button.dataset.place);
    const [name] = picture.code.slice(3, -2).split('|');
    insert(`![[${[name, ...options].join('|')}]]`, picture.from, picture.from + picture.code.length);
    area.setSelectionRange(area.selectionStart - 2, area.selectionStart - 2);
    showPlacement();
  });
  ['input', 'click', 'keyup', 'focus'].forEach(name => area.addEventListener(name, showPlacement));

  // Some fields are only for some types, such as the picture of a map.
  const mapField = form.querySelector('[data-only=map]');
  const mapPicker = mapField.querySelector('[data-add-map]');
  const showFields = () => {
    const type = form.elements.type.value;
    form.querySelectorAll('[data-only]').forEach(f => { f.hidden = f.dataset.only !== type; });
    form.querySelectorAll('[data-fields]').forEach(f => { f.hidden = f.disabled = f.dataset.fields !== type; });
    form.querySelectorAll('[data-not]').forEach(f => { f.hidden = f.dataset.not === type; });
  };
  form.elements.type.addEventListener('change', () => {
    showFields();
    const type = form.elements.type.value;
    const dates = form.querySelector('.date-fields');
    if (type === 'event' || type === 'session') dates.open = true;
    // A new session starts on the campaign's current date.
    if (type === 'session' && form.dataset.starters && dates.dataset.today && form.elements.first_day.value + form.elements.first_year.value === '') {
      Object.entries(JSON.parse(dates.dataset.today)).forEach(([name, value]) => { form.elements[name].value = value; });
    }
  });
  showFields();
  mapPicker.hidden = false;
  mapPicker.querySelector('input').addEventListener('change', async e => {
    const [file] = e.target.files;
    e.target.value = '';
    const name = file && await upload(file, mapField.querySelector('.upload-status'));
    if (!name) return;
    const select = form.elements.image;
    select.add(new Option(name, name));
    select.value = name;
    select.dispatchEvent(new Event('input', { bubbles: true }));
  });

  }

  function visualEditor() {
    const toggle = form.querySelector('[data-visual-toggle]'), preview = form.querySelector('[data-toggle-preview]');
    const helps = [form.querySelector('[data-markdown-help]'), form.querySelector('[data-visual-help]')];
    const show = on => {
      toggle.setAttribute('aria-pressed', on);
      area.hidden = on;
      if (preview) preview.hidden = on;
      if (helps[1]) [helps[0].hidden, helps[1].hidden] = [on, !on];
      showPlacement();
    };
    const open = async () => {
      toggle.disabled = true;
      try {
        const { mount } = await import(form.dataset.editor);
        if (area.hidden) preview?.click(); // back from the preview
        visual = mount({ place: area, text: area.value, label: 'Text', names: known, pairs, addImages, changed: () => { dirty = true; }, moved: () => showPlacement() });
        show(true);
        return true;
      } catch (e) {
        console.error(e);
        status.textContent = 'The visual editor could not be loaded. You can write Markdown instead.';
        return false;
      } finally {
        toggle.disabled = false;
      }
    };
    const close = () => {
      const { text, safe } = visual.read();
      area.value = text;
      status.textContent = safe ? '' : 'Check the secrets before you save: a line with only “:::” may end one too early.';
      visual.remove();
      visual = null;
      show(false);
    };
    toggle.hidden = false;
    toggle.addEventListener('click', async () => {
      if (visual) close(); else if (!await open()) return;
      (visual ?? area).focus();
      const data = new FormData();
      data.set('_csrf', form.elements._csrf.value);
      data.set('visual', visual ? '1' : '0');
      fetch(form.dataset.choice, { method: 'POST', body: data }).catch(() => {}); // only a preference
    });
    if ('visual' in form.dataset) open();
  }

  // Suggest note titles after [[ and pictures after ![[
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
  const wantsImage = () => /!\[\[[^\[\]|#\n]*$/.test(area.value.slice(0, area.selectionStart));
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
    const { images, notes } = await known();
    const all = (wantsImage() ? images : notes) ?? [];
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

// Your own picture is cut to a small square here, and that of a campaign or world made smaller, so a large photo never has to be sent.
(() => {
  const form = document.querySelector('form[data-square], form[data-shrink]');
  form?.addEventListener('submit', async e => {
    const file = form.elements.image.files[0];
    if (!file || e.submitter?.value === 'remove') return;
    e.preventDefault();
    try {
      const photo = await createImageBitmap(file);
      const most = +form.dataset.shrink || 256;
      const square = 'square' in form.dataset;
      const [w, h] = square ? Array(2).fill(Math.min(photo.width, photo.height)) : [photo.width, photo.height];
      const scale = square ? most / w : Math.min(1, most / Math.max(w, h));
      const canvas = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(w * scale)), height: Math.max(1, Math.round(h * scale)) });
      const pen = canvas.getContext('2d');
      pen.imageSmoothingQuality = 'high';
      pen.drawImage(photo, (photo.width - w) / 2, (photo.height - h) / 2, w, h, 0, 0, canvas.width, canvas.height);
      const small = await new Promise(done => canvas.toBlob(done, 'image/webp', .88));
      const files = new DataTransfer();
      files.items.add(new File([small], 'picture'));
      form.elements.image.files = files.files;
    } catch { /* The server explains what is wrong with it. */ }
    form.submit();
  });
})();

// Missing links: tick everything or nothing.
document.querySelectorAll('[data-tick]').forEach(button => {
  button.hidden = false;
  button.addEventListener('click', () => button.form.querySelectorAll('[name="link[]"]').forEach(box => { box.checked = button.dataset.tick !== ''; }));
});

// Standard tags are added to and removed from the list of tags with a click.
document.querySelectorAll('.tag-field').forEach(field => {
  const input = field.querySelector('input'), buttons = [...field.querySelectorAll('button')];
  const tags = () => input.value.split(',').map(t => t.trim().replace(/^#+/, '')).filter(Boolean);
  const is = button => tag => tag.toLowerCase() === button.textContent;
  const show = () => buttons.forEach(b => b.setAttribute('aria-pressed', tags().some(is(b))));
  buttons.forEach(b => b.addEventListener('click', () => {
    const now = tags(), rest = now.filter(t => !is(b)(t));
    input.value = (rest.length < now.length ? rest : [...now, b.textContent]).join(', ');
    input.dispatchEvent(new Event('input', { bubbles: true }));
  }));
  // A new type may also bring the tags of its template.
  ['input', 'change'].forEach(what => input.form.addEventListener(what, show));
  field.querySelectorAll('[data-for]').forEach(c => { c.hidden = false; });
  show();
});

// Opponents of an encounter: names to choose from, and always an empty row.
document.querySelectorAll('.foe-rows').forEach(rows => {
  const names = () => [...rows.querySelectorAll('[name="foe[]"]')];
  rows.addEventListener('focusin', async () => {
    try {
      const { opponents } = await (await fetch(rows.dataset.names || rows.closest('form').dataset.names)).json();
      rows.querySelector('datalist').append(...opponents.map(n => new Option(n, n)));
    } catch { /* The names can still be written. */ }
  }, { once: true });
  if (names().length) rows.addEventListener('input', () => {
    const last = names().at(-1);
    if (last.value.trim() === '') return;
    const row = last.closest('.foe-row'), next = row.cloneNode(true);
    next.querySelectorAll('input').forEach(i => { i.value = ''; });
    row.after(next);
  });
});

document.querySelectorAll('[data-print]').forEach(button => {
  button.hidden = false;
  button.addEventListener('click', () => window.print());
});

// The turn order on the players' screens. It asks only while the page is in view.
document.querySelectorAll('[data-live]').forEach(live => {
  const say = document.querySelector('[data-say]'), title = document.title;
  const mark = () => { document.title = live.querySelector('[data-mine]') ? `Your turn | ${title}` : title; };
  let asking = false;
  const ask = async () => {
    if (document.hidden || asking) return;
    asking = true;
    try {
      const answer = await fetch(`${live.dataset.live}?have=${live.dataset.key}`);
      if (answer.redirected || answer.status === 404) { location.reload(); return; }
      if (answer.status === 200) {
        live.innerHTML = await answer.text();
        live.dataset.key = answer.headers.get('X-Order');
        say.textContent = live.querySelector('.fight-now')?.textContent ?? '';
        mark();
      }
    } catch { /* It asks again soon. */ }
    asking = false;
  };
  mark();
  setInterval(ask, 4000);
  document.addEventListener('visibilitychange', ask);
});

// Times are sent in UTC. People read them in their own.
document.querySelectorAll('time[datetime$=Z]').forEach(t => {
  t.textContent = new Date(t.dateTime).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
});

// The to-do list beside the page. It changes on its own, so what is being written on the page stays.
document.querySelectorAll('.todo').forEach(panel => {
  const beside = matchMedia('(min-width: 75.01rem)');
  if (!beside.matches) panel.open = false; // there it would cover the page
  panel.classList.add('is-ready');
  let open = panel.open;
  const send = async data => {
    data.set('panel', '1');
    const r = await fetch(panel.querySelector('form').action, { method: 'POST', body: data });
    if (!r.ok || r.redirected) throw new Error();
    return r.text();
  };
  panel.addEventListener('toggle', () => {
    if (panel.open === open) return;
    open = panel.open;
    if (!beside.matches) return;
    const data = new FormData(panel.querySelector('form'));
    data.set('open', open ? '1' : '0');
    send(data).catch(() => {}); // only a preference
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && panel.contains(document.activeElement)) { panel.open = false; panel.querySelector('summary').focus(); }
  });
  let busy = false;
  panel.addEventListener('submit', async e => {
    e.preventDefault();
    if (busy) return;
    busy = true;
    const data = new FormData(e.target, e.submitter), list = data.get('list'), key = e.submitter?.name, item = e.submitter?.value;
    const field = name => [...panel.querySelectorAll('form')].find(f => f.elements.list.value === name)?.elements.text;
    try {
      const answer = await send(data);
      const kept = [...panel.querySelectorAll('form')].map(f => [f.elements.list.value, f.elements.text.value]);
      panel.innerHTML = answer;
      const failed = !panel.querySelector('.error').hidden;
      kept.forEach(([name, text]) => { if ((name !== list || key || failed) && field(name)) field(name).value = text; });
      const again = name => [...panel.querySelectorAll(`button[name="${name}"]`)].find(b => b.value === item);
      const fold = ['up', 'down'].includes(key) || (key === 'save' && failed) ? again(key)?.closest('details') : null;
      if (fold) fold.open = true;
      if (key === 'save' && failed) fold.querySelector('input').value = data.get(`body[${item}]`);
      (fold ? again(key) : key === 'save' ? again('save')?.closest('details').querySelector('summary') : ['done', 'undone'].includes(key) ? [...panel.querySelectorAll('.tick')].find(b => b.value === item) : field(list))?.focus();
    } catch {
      const error = panel.querySelector('.error');
      error.textContent = 'That was not saved. Check your connection and that you are still logged in.';
      error.hidden = false;
    }
    busy = false;
  });
  panel.addEventListener('keydown', e => {
    if (e.key !== 'Enter' || !e.target.matches('.todo-edit input')) return;
    e.preventDefault(); // otherwise it would press the first button of the form
    e.target.form.requestSubmit(e.target.closest('details').querySelector('[name=save]'));
  });
  // Dragging with a mouse or a finger. “Move up” and “Move down” do the same with a keyboard.
  panel.addEventListener('pointerdown', e => {
    const item = e.target.closest('.todo-grip')?.closest('li');
    if (!item || busy || e.button) return;
    e.preventDefault();
    const all = [...item.parentElement.children].filter(li => li.querySelector('.todo-grip')), others = all.filter(li => li !== item), from = all.indexOf(item);
    let at = from;
    // The others move around it, since the browser lets go of an element that is moved in the page.
    const put = n => { at = n; item.before(...others.slice(0, n)); item.after(...others.slice(n)); };
    e.target.setPointerCapture(e.pointerId);
    item.classList.add('is-moving');
    const move = m => {
      const before = others.findIndex(li => { const r = li.getBoundingClientRect(); return m.clientY < r.top + r.height / 2; }), n = before < 0 ? others.length : before;
      if (n !== at) put(n);
    };
    const stop = async u => {
      e.target.removeEventListener('pointermove', move);
      e.target.removeEventListener('pointerup', stop);
      e.target.removeEventListener('pointercancel', stop);
      item.classList.remove('is-moving');
      if (u.type !== 'pointerup') put(from);
      if (at === from) return;
      const data = new FormData(item.closest('form'));
      data.set('move', item.querySelector('[name=save]').value);
      data.set('before', others[at]?.querySelector('[name=save]').value ?? 'last');
      busy = true;
      try { await send(data); } catch {
        put(from);
        const error = panel.querySelector('.error');
        error.textContent = 'That was not saved. Check your connection and that you are still logged in.';
        error.hidden = false;
      }
      busy = false;
    };
    e.target.addEventListener('pointermove', move);
    e.target.addEventListener('pointerup', stop);
    e.target.addEventListener('pointercancel', stop);
  });
});

// Rolling again changes only the form, so the page does not jump.
document.querySelectorAll('[data-random]').forEach(form => {
  let busy = false, plain = false;
  form.addEventListener('submit', async e => {
    const by = e.submitter;
    if (by?.name !== 'roll' || plain) return; // saving opens the note
    e.preventDefault();
    if (busy) return;
    busy = true;
    try {
      const r = await fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form, by) }); // form.action is a button here
      const fresh = r.redirected ? null : new DOMParser().parseFromString(await r.text(), 'text/html').querySelector('[data-random]');
      if (!fresh) throw new Error();
      const open = [...form.querySelectorAll('details')].map(d => d.open), at = document.activeElement?.id;
      form.innerHTML = fresh.innerHTML;
      form.querySelectorAll('details').forEach((d, i) => { d.open = open[i] ?? d.open; });
      (by.value === 'none' ? at && document.getElementById(at) : form.querySelector(`button[name=roll][value="${by.value}"]`))?.focus();
    } catch {
      plain = true; // the browser sends it, with everything that is typed
      form.requestSubmit(by);
    }
    busy = false;
  });
});

// A theme is shown as soon as it is chosen, and kept once it is saved.
document.querySelector('[data-themes]')?.addEventListener('change', e => {
  const old = document.querySelectorAll('link[data-theme]'), css = e.target.dataset.css, done = () => old.forEach(l => l.remove());
  if (!css) return done();
  const link = Object.assign(document.createElement('link'), { rel: 'stylesheet', href: css });
  link.dataset.theme = '';
  link.onload = done;
  document.head.append(link);
});

// The theme editor: the server works out all colours from the chosen ones, and two samples show them.
(() => {
  const form = document.querySelector('[data-theme-editor]');
  if (!form) return;
  const looks = [...document.querySelectorAll('[data-look]')], warn = document.querySelector('[data-warnings]');
  let picture = looks[0].dataset.picture ?? '', fresh = '', wait, turn = 0;
  const show = async () => {
    const mine = ++turn, data = new FormData(form), src = fresh || (form.elements.remove?.checked ? '' : picture);
    data.delete('image');
    data.set('has_picture', src ? '1' : '0');
    const r = await fetch(form.dataset.themeEditor, { method: 'POST', body: data }).catch(() => null);
    if (!r?.ok || mine !== turn) return; // a later change is on its way
    const { values, warnings } = await r.json();
    for (const look of looks) {
      look.hidden = !['both', look.dataset.look].includes(form.elements.mode.value);
      const el = look.querySelector('.look');
      for (const [k, v] of Object.entries(values)) el.style.setProperty(`--${k}`, k === 'page-image' ? v.replace('PICTURE', src).replace(' fixed', '') : v);
    }
    const list = document.createElement('ul');
    list.append(...warnings.map(w => Object.assign(document.createElement('li'), { textContent: w })));
    const title = document.createElement('p');
    title.append(Object.assign(document.createElement('strong'), { textContent: 'Hard to read' }));
    warn.replaceChildren(...(warnings.length ? [title, list] : []));
  };
  const soon = () => { clearTimeout(wait); wait = setTimeout(show, 120); };
  form.addEventListener('input', soon);
  form.elements.image.addEventListener('change', async () => {
    const file = form.elements.image.files[0];
    fresh = '';
    try { // made small, since browsers refuse very long values in a style
      const photo = await createImageBitmap(file), scale = Math.min(1, 900 / Math.max(photo.width, photo.height));
      const canvas = Object.assign(document.createElement('canvas'), { width: Math.max(1, Math.round(photo.width * scale)), height: Math.max(1, Math.round(photo.height * scale)) });
      canvas.getContext('2d').drawImage(photo, 0, 0, canvas.width, canvas.height);
      fresh = canvas.toDataURL('image/webp', .8);
    } catch { /* No file, or not a picture. The server explains when it is saved. */ }
    soon();
  });
  const fonts = Object.assign(document.createElement('link'), { rel: 'stylesheet', href: form.dataset.fonts });
  document.head.append(fonts);
  show();
})();
