// Zooming, moving and pin editing. Without this file the map is a plain picture with links on it.
(() => {
  const map = document.querySelector('.map');
  const box = map.closest('.map-box');
  const stage = map.querySelector('.stage');
  const pins = [...map.querySelectorAll('.pin')];
  const ratio = +map.dataset.ratio;
  const key = `map:${map.dataset.uid}`;
  const dialog = document.querySelector('.pin-dialog');
  const status = document.querySelector('.map-status');
  const editButton = box.querySelector('[data-edit]');
  let editing = false;
  let W = 0, H = 0, fit = 0;
  // The middle of the view as a share of the picture, and the zoom, where 1 shows the whole map.
  let view = { x: 0.5, y: 0.5, zoom: 1 };

  map.style.setProperty('--ratio', ratio);
  map.classList.add('is-live');
  box.querySelector('.map-tools').hidden = false;

  const labels = pins.map(pin => {
    const { width, height } = pin.querySelector('text').getBBox();
    return { pin, holder: pin.querySelector('svg'), width, height };
  });
  // When labels would cover each other, only the first is shown until you point at the pin.
  const tidyLabels = () => {
    const taken = [];
    const w = fit * view.zoom, h = w / ratio;
    const chosen = l => l.pin.id === location.hash.slice(1);
    for (const l of labels.toSorted((a, b) => chosen(b) - chosen(a))) {
      const x = parseFloat(l.holder.getAttribute('x')) / 100 * w, y = parseFloat(l.holder.getAttribute('y')) / 100 * h;
      const area = [x - l.width / 2, y, x + l.width / 2, y + l.height];
      const clash = taken.some(t => area[0] < t[2] && area[2] > t[0] && area[1] < t[3] && area[3] > t[1]);
      l.pin.classList.toggle('is-crowded', clash);
      if (!clash) taken.push(area);
    }
  };

  const remember = () => {
    try { sessionStorage.setItem(key, JSON.stringify({ ...view, editing })); } catch { /* storage is off */ }
  };
  const maxZoom = () => Math.max(4, 3 * map.dataset.width / fit);
  const draw = () => {
    view.zoom = Math.min(maxZoom(), Math.max(1, view.zoom));
    const w = fit * view.zoom, h = w / ratio;
    const place = (share, size, room) => {
      if (size <= room) { return [0.5, (room - size) / 2]; }
      const pad = 48; // so pins at the edge can be reached
      const at = Math.min(pad, Math.max(room - size - pad, room / 2 - share * size));
      return [(room / 2 - at) / size, at];
    };
    let left, top;
    [view.x, left] = place(view.x, w, W);
    [view.y, top] = place(view.y, h, H);
    stage.style.width = `${w}px`;
    stage.style.transform = `translate(${left}px, ${top}px)`;
    map.classList.toggle('is-zoomed', view.zoom > 1.001);
    tidyLabels();
    remember();
  };
  const measure = () => {
    W = map.clientWidth;
    H = map.clientHeight;
    fit = Math.min(W, H * ratio);
    if (fit > 0) draw();
  };
  // Zoom so that the point at (px, py) in the frame stays where it is.
  const zoomAt = (px, py, factor) => {
    const before = fit * view.zoom;
    const after = fit * Math.min(maxZoom(), Math.max(1, view.zoom * factor));
    const dx = px - W / 2, dy = py - H / 2;
    view.x += dx / before - dx / after;
    view.y += (dy / before - dy / after) * ratio;
    view.zoom = after / fit;
    draw();
  };
  const pan = (dx, dy) => {
    const w = fit * view.zoom;
    view.x -= dx / w;
    view.y -= dy / w * ratio;
    draw();
  };
  const inFrame = e => {
    const r = map.getBoundingClientRect();
    return [e.clientX - r.left - map.clientLeft, e.clientY - r.top - map.clientTop];
  };
  const onPicture = e => {
    const r = stage.getBoundingClientRect();
    const share = (v, from, size) => Math.round((v - from) / size * 10000) / 100;
    return [share(e.clientX, r.left, r.width), share(e.clientY, r.top, r.height)];
  };

  // ---- Pins ----
  const say = text => { if (status) status.textContent = text; };
  const help = 'Click the map to add a pin, or click a pin to change it.';
  const setEditing = on => {
    editing = on;
    editButton.setAttribute('aria-pressed', on);
    editButton.textContent = on ? 'Done' : 'Edit pins';
    map.classList.toggle('is-editing', on);
    // While editing, pins are not links. Otherwise a long press would open the browser's link menu.
    pins.forEach(pin => {
      if (on) {
        if (pin.hasAttribute('href')) pin.dataset.href = pin.getAttribute('href');
        pin.removeAttribute('href');
        pin.setAttribute('tabindex', '0');
        pin.setAttribute('role', 'button');
      } else {
        if (pin.dataset.href) pin.setAttribute('href', pin.dataset.href);
        pin.removeAttribute('tabindex');
        pin.removeAttribute('role');
      }
    });
    say(on ? help : '');
    remember();
  };
  const openDialog = (pin, x, y) => {
    const form = dialog.querySelector('form');
    const { note, label } = form.elements;
    const base = form.dataset.action + (pin ? `/${pin.dataset.id}` : '');
    form.action = base;
    form.elements.x.value = x;
    form.elements.y.value = y;
    label.value = pin ? pin.dataset.label : '';
    const keep = note.querySelector('[value=keep]');
    keep.hidden = keep.disabled = pin?.dataset.note !== 'keep';
    keep.textContent = `Not written yet: ${pin?.dataset.name}`;
    note.value = pin ? pin.dataset.note : '';
    const to = pin?.dataset.to ?? 'open';
    form.elements.who.value = to === 'open' ? 'open' : 'chosen';
    form.querySelectorAll('[name="to[]"]').forEach(box => { box.checked = to.split(',').includes(box.value); });
    dialog.querySelector('h2').textContent = pin ? 'Change pin' : 'New pin';
    const remove = dialog.querySelector('[data-remove]');
    remove.hidden = !pin;
    remove.formAction = `${base}/delete`;
    dialog.showModal();
  };
  const placeOf = pin => ['x', 'y'].map(a => parseFloat(pin.querySelector('svg').getAttribute(a)));
  const setPlace = (pin, [x, y]) => {
    const holder = pin.querySelector('svg');
    holder.setAttribute('x', `${Math.min(100, Math.max(0, x))}%`);
    holder.setAttribute('y', `${Math.min(100, Math.max(0, y))}%`);
  };
  const offerUndo = (pin, from) => {
    const undo = document.createElement('button');
    undo.type = 'button';
    undo.className = 'second';
    undo.textContent = 'Undo';
    undo.addEventListener('click', () => {
      const now = placeOf(pin);
      setPlace(pin, from);
      saveMove(pin, now, true);
    });
    status.replaceChildren(`Moved “${pin.querySelector('text').textContent}”. `, undo);
  };
  const saveMove = async (pin, from, undone = false) => {
    const [x, y] = placeOf(pin);
    const form = dialog.querySelector('form');
    const data = new FormData();
    data.set('_csrf', form.elements._csrf.value);
    data.set('x', x);
    data.set('y', y);
    say('Moving the pin…');
    try {
      const r = await fetch(`${form.dataset.action}/${pin.dataset.id}`, { method: 'POST', body: data });
      if (r.status !== 204) throw new Error(r.status === 422 ? await r.text() : '');
      if (undone) say('Moved back.'); else offerUndo(pin, from);
    } catch (err) {
      setPlace(pin, from);
      say(err.message && !(err instanceof TypeError) ? err.message : 'The pin could not be moved. Check your connection and that you are still logged in.');
    }
    tidyLabels();
  };
  if (editButton) {
    map.classList.add('can-edit');
    // Ticking a name means you want to choose.
    dialog.querySelectorAll('[name="to[]"]').forEach(box => box.addEventListener('change', () => { box.form.elements.who.value = 'chosen'; }));
    editButton.addEventListener('click', () => setEditing(!editing));
    dialog.querySelector('[data-cancel]').addEventListener('click', () => dialog.close());
  }

  // ---- Mouse, fingers, wheel and keys ----
  const pointers = new Map();
  let moved = false, held = null, start = null;
  map.addEventListener('dragstart', e => e.preventDefault());
  map.addEventListener('contextmenu', e => { if (editing || held) e.preventDefault(); });
  // Some browsers scroll the page under a dragged pin unless this is stopped too.
  map.addEventListener('touchmove', e => { if (held && e.cancelable) e.preventDefault(); }, { passive: false });
  map.addEventListener('keydown', e => {
    const pin = editing && (e.key === 'Enter' || e.key === ' ') ? e.target.closest('.pin') : null;
    if (!pin) return;
    e.preventDefault();
    openDialog(pin, ...placeOf(pin));
  });
  map.addEventListener('pointerdown', e => {
    if (e.button !== 0) return;
    if (pointers.size === 0) {
      moved = false;
      const pin = dialog ? e.target.closest('.pin') : null; // game masters can always drag pins
      const [x, y] = onPicture(e);
      held = pin && { pin, from: placeOf(pin), grip: placeOf(pin).map((v, i) => v - [x, y][i]) };
      start = [e.clientX, e.clientY];
    } else if (held) { // a second finger means zooming, not moving the pin
      setPlace(held.pin, held.from);
      held = null;
    }
    pointers.set(e.pointerId, [e.clientX, e.clientY]);
  });
  window.addEventListener('pointermove', e => {
    const last = pointers.get(e.pointerId);
    if (!last) return;
    if (!moved) {
      if (pointers.size === 1 && Math.hypot(e.clientX - start[0], e.clientY - start[1]) < 6) return;
      moved = true;
    }
    const now = [e.clientX, e.clientY];
    if (held) {
      setPlace(held.pin, onPicture(e).map((v, i) => Math.round((v + held.grip[i]) * 100) / 100));
    } else if (pointers.size === 1) {
      pan(now[0] - last[0], now[1] - last[1]);
    } else {
      const other = [...pointers].find(([id]) => id !== e.pointerId)[1];
      const spread = p => Math.max(20, Math.hypot(p[0] - other[0], p[1] - other[1]));
      const [mx, my] = inFrame({ clientX: (now[0] + other[0]) / 2, clientY: (now[1] + other[1]) / 2 });
      pan((now[0] - last[0]) / 2, (now[1] - last[1]) / 2);
      zoomAt(mx, my, spread(now) / spread(last));
    }
    pointers.set(e.pointerId, now);
  });
  const release = e => {
    if (!pointers.delete(e.pointerId) || pointers.size > 0) return;
    if (held && moved) {
      if (e.type === 'pointerup') saveMove(held.pin, held.from);
      else setPlace(held.pin, held.from);
    }
    held = null;
  };
  window.addEventListener('pointerup', release);
  window.addEventListener('pointercancel', release);
  map.addEventListener('click', e => {
    const pin = e.target.closest('.pin');
    const dragged = moved && e.detail > 0; // detail is 0 when a key did it
    moved = false;
    if (dragged) { e.preventDefault(); return; }
    if (!editing) return;
    e.preventDefault();
    const [x, y] = pin ? placeOf(pin) : onPicture(e);
    if (x >= 0 && x <= 100 && y >= 0 && y <= 100) openDialog(pin, x, y);
  }, true);
  map.addEventListener('dblclick', e => {
    if (!editing && !e.target.closest('.pin')) zoomAt(...inFrame(e), 2);
  });
  map.addEventListener('wheel', e => {
    // Let the page scroll when there is nothing left to zoom out.
    if (e.deltaY === 0 || (e.deltaY > 0 && view.zoom <= 1.001 && !e.ctrlKey)) return;
    e.preventDefault();
    const pixels = e.deltaY * (e.deltaMode === 1 ? 33 : 1);
    zoomAt(...inFrame(e), Math.exp(-Math.max(-150, Math.min(150, pixels)) / (e.ctrlKey ? 100 : 400)));
  }, { passive: false });
  box.querySelectorAll('[data-zoom]').forEach(b => b.addEventListener('click', () => {
    if (b.dataset.zoom === 'fit') { view = { x: 0.5, y: 0.5, zoom: 1 }; draw(); } else zoomAt(W / 2, H / 2, b.dataset.zoom === 'in' ? 1.6 : 1 / 1.6);
  }));
  // Bring a pin into view when the keyboard reaches it.
  pins.forEach(pin => pin.addEventListener('focus', () => {
    if (!pin.matches(':focus-visible') || view.zoom <= 1.001) return;
    const [x, y] = placeOf(pin);
    view.x = x / 100;
    view.y = y / 100;
    draw();
  }));

  const full = box.querySelector('[data-full]');
  full.hidden = !document.fullscreenEnabled;
  full.addEventListener('click', () => {
    if (document.fullscreenElement) document.exitFullscreen(); else box.requestFullscreen();
  });
  document.addEventListener('fullscreenchange', () => { full.textContent = document.fullscreenElement ? 'Leave full screen' : 'Full screen'; });

  try {
    const { editing: wasEditing, ...saved } = JSON.parse(sessionStorage.getItem(key)) ?? {};
    if (['x', 'y', 'zoom'].every(k => Number.isFinite(saved[k]))) view = saved;
    if (wasEditing && editButton) setEditing(true);
  } catch { /* storage is off */ }
  // A link such as #p1a2b3c shows one pin.
  const showChosen = () => {
    const pin = pins.find(p => p.id === location.hash.slice(1));
    pins.forEach(p => p.classList.toggle('is-chosen', p === pin));
    if (!pin) return;
    pin.parentNode.append(pin); // on top of its neighbours
    const [x, y] = placeOf(pin);
    view = { x: x / 100, y: y / 100, zoom: Math.max(2, view.zoom) };
    if (fit > 0) draw();
    // The browser scrolls to the pin itself, which can leave most of the map out of sight.
    const showMap = () => box.scrollIntoView({ block: 'center' });
    if (document.readyState === 'complete') showMap(); else window.addEventListener('load', showMap, { once: true });
  };
  window.addEventListener('hashchange', showChosen);
  showChosen();
  new ResizeObserver(measure).observe(map);
  measure();
})();
