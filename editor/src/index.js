// The visual editor. assets/app.js loads it when someone turns it on.
import { baseKeymap, chainCommands, exitCode, lift, setBlockType, toggleMark, wrapIn } from 'prosemirror-commands';
import { dropCursor } from 'prosemirror-dropcursor';
import { gapCursor } from 'prosemirror-gapcursor';
import { closeHistory, history, redo, undo } from 'prosemirror-history';
import { InputRule, inputRules, textblockTypeInputRule, wrappingInputRule } from 'prosemirror-inputrules';
import { keymap } from 'prosemirror-keymap';
import { Fragment, Slice } from 'prosemirror-model';
import { liftListItem, sinkListItem, splitListItem, wrapInList } from 'prosemirror-schema-list';
import { EditorState, NodeSelection, Plugin, Selection, TextSelection } from 'prosemirror-state';
import { ReplaceAroundStep } from 'prosemirror-transform';
import { Decoration, DecorationSet, EditorView } from 'prosemirror-view';
import { BOX, PICTURE, render, Source, WIKI } from './markdown.js';
import { schema } from './schema.js';

const { nodes: N, marks: M } = schema;
const HINT = /\{\{[^{}]+\}\}/g;
const PLACE = /^\s*(left|right|cent(?:er|re))\s*$/i;

const el = (tag, props = {}, ...children) => {
  const e = Object.assign(document.createElement(tag), props);
  e.append(...children);
  return e;
};
const button = (label, run, props = {}) => {
  const b = el('button', { type: 'button', className: 'second', ...props }, ...[label].flat());
  b.addEventListener('mousedown', e => e.preventDefault()); // keeps the selection
  b.addEventListener('click', run);
  return b;
};

// ---- Keeping secrets apart from the text around them ----

/** Where the innermost secret or table cell around a position starts, or -1. */
const box = $pos => {
  for (let d = $pos.depth; d > 0; d--) if ([N.secret, N.table_cell].includes($pos.node(d).type)) return $pos.before(d);
  return -1;
};
const crosses = ({ $from, $to }) => box($from) !== box($to);

/** Whether a change would join text across the edge of a secret, or take text out of one. Only changes to a whole secret, and undo, may. */
function breaksOut(tr) {
  return tr.steps.some((step, i) => {
    if (step.from === undefined) return false;
    const doc = tr.docs[i], at = pos => box(doc.resolve(pos));
    return at(step.from) !== at(step.to) || (step instanceof ReplaceAroundStep && at(step.gapFrom) !== at(step.from));
  });
}

/** Removes the selected text piece by piece, so what remains stays on its own side. */
function deleteAcross(state) {
  const { tr } = state, { from, to } = state.selection, pieces = [];
  state.doc.nodesBetween(from, to, (n, pos) => {
    if (n.isTextblock) pieces.push([Math.max(from, pos + 1), Math.min(to, pos + 1 + n.content.size)]);
    else if (n.type === N.raw && pos >= from && pos + n.nodeSize <= to) pieces.push([pos, pos + n.nodeSize]);
  });
  for (const [a, b] of pieces.reverse()) if (b > a) tr.delete(a, b);
  return tr.setSelection(Selection.near(tr.doc.resolve(tr.mapping.map(from, -1))));
}

// ---- [[Links]] and ![[pictures]] typed as text ----

/** Turns codes into links and pictures, except the one the cursor is in. */
function convert(state, everything) {
  const { from, to } = state.selection, found = [];
  state.doc.descendants((n, pos, parent) => {
    if (!n.isText || !n.text.includes(']]') || n.marks.some(m => m.type === M.code)) return;
    for (const m of n.text.matchAll(new RegExp(`${PICTURE.source}|${WIKI.source}`, 'gi'))) {
      const a = pos + m.index, b = a + m[0].length;
      if (!everything && from < b && to > a) continue;
      found.push([a, b, (m[1] ? N.picture.create({ name: m[1], options: m[2] }) : N.wiki.create({ src: m[0] })).mark(n.marks)]);
    }
  });
  if (!found.length) return null;
  const { tr } = state;
  for (const [a, b, node] of found.reverse()) tr.replaceWith(a, b, node);
  return tr;
}

const hints = doc => {
  const found = [];
  doc.descendants((n, pos) => {
    if (!n.isTextblock) return;
    for (const m of n.textBetween(0, n.content.size, undefined, '\ufffc').matchAll(HINT)) found.push([pos + 1 + m.index, pos + 1 + m.index + m[0].length]);
    return false;
  });
  return found;
};

const markRule = (regex, type) => new InputRule(regex, (state, m, start, end) => {
  const from = start + m[0].indexOf(m[1]);
  return state.tr.delete(from, end).insertText(m[2], from).addMark(from, from + m[2].length, type.create()).removeStoredMark(type);
});

/** The site allows no style attributes, so bold and italic made with them become elements. */
function withoutStyles(html) {
  const doc = new DOMParser().parseFromString(html.replace(/<[^>]+>/g, tag => tag.replace(/\sstyle=/gi, ' data-style=')), 'text/html');
  doc.querySelectorAll('[data-style]').forEach(e => {
    const css = e.dataset.style;
    delete e.dataset.style;
    if (e.localName === 'b' && /font-weight:\s*(normal|400)/i.test(css)) { e.replaceWith(...e.childNodes); return; }
    if (e.localName !== 'span') return;
    for (const [is, tag] of [[/font-weight:\s*(bold|[6-9]00)/i, 'strong'], [/font-style:\s*italic/i, 'em']]) {
      if (is.test(css)) { const inner = el(tag); inner.append(...e.childNodes); e.append(inner); }
    }
  });
  return doc.body.innerHTML;
}

/**
 * @param {object} o
 * @param {HTMLElement} o.place where to put the editor
 * @param {string} o.text
 * @param {string} o.label
 * @param {() => Promise<{notes?: string[], images?: string[], pictures?: Object<string,string>}>} o.names
 * @param {() => void} o.changed
 * @param {() => void} o.moved the cursor or the selection moved
 * @param {?(files: File[]) => void} o.addImages
 * @param {?object} o.pairs which brackets and quotes come in pairs, from assets/app.js
 */
export function mount(o) {
  let source, view, start, original, pictures = {}, linkWords = '';
  const depthAt = $pos => { let n = 0; for (let d = $pos.depth; d > 0; d--) n += $pos.node(d).type === N.secret; return n; };
  const run = command => () => { command(view.state, view.dispatch, view); view.focus(); };

  // ---- Suggestions after [[ ----
  const list = el('ul', { className: 'suggest', hidden: true });
  list.setAttribute('aria-label', 'Notes to link to');
  let picks = [], active = 0;
  const query = state => {
    const { $from, empty } = state.selection;
    if (!empty || !$from.parent.isTextblock) return null;
    const m = $from.parent.textBetween(0, $from.parentOffset, undefined, '\ufffc').match(/(!?)\[\[([^\[\]|#\n\ufffc]*)$/);
    return m && { picture: m[1] === '!', text: m[2], from: $from.pos - m[0].length };
  };
  const draw = () => {
    list.replaceChildren(...picks.map((p, i) => {
      const li = el('li', { className: i === active ? 'active' : '', textContent: p.fresh ? `New note: ${p.name}` : p.name });
      li.addEventListener('mousedown', e => { e.preventDefault(); choose(i); });
      return li;
    }));
    list.hidden = !picks.length;
    if (!picks.length) return;
    const at = view.coordsAtPos(view.state.selection.from), r = root.getBoundingClientRect();
    list.style.top = `${at.bottom - r.top + 6}px`;
    list.style.right = 'auto';
    list.style.left = `${Math.max(0, Math.min(at.left - r.left, r.width - list.offsetWidth))}px`;
  };
  const choose = i => {
    const { state } = view, q = query(state), { $from } = state.selection;
    if (!q || !picks[i]) return;
    const rest = $from.parent.textBetween($from.parentOffset, $from.parent.content.size, undefined, '\ufffc').match(/^[^\[\]\n\ufffc|]*((?:\|[^\[\]\n\ufffc]*)?)\]\]/);
    const { name } = picks[i];
    const words = rest?.[1] || (linkWords && linkWords.toLowerCase() !== name.toLowerCase() ? `|${linkWords}` : '');
    const node = q.picture ? N.picture.create({ name, options: words }) : N.wiki.create({ src: `[[${name}${words}]]` });
    picks = [];
    linkWords = '';
    view.dispatch(state.tr.replaceWith(q.from, $from.pos + (rest?.[0].length ?? 0), node.mark($from.marks())));
    draw();
    view.focus();
  };
  const suggest = async () => {
    if (!query(view.state)) { picks = []; linkWords = ''; draw(); return; }
    const known = await o.names();
    const q = view.docView && query(view.state);
    if (!q) return;
    const needle = q.text.trim().toLowerCase();
    picks = ((q.picture ? known.images : known.notes) ?? []).filter(n => n.toLowerCase().includes(needle))
      .sort((a, b) => b.toLowerCase().startsWith(needle) - a.toLowerCase().startsWith(needle)).slice(0, 8).map(name => ({ name }));
    if (!q.picture && needle && !picks.some(p => p.name.toLowerCase() === needle)) picks.push({ name: q.text.trim(), fresh: true });
    active = 0;
    draw();
  };

  // ---- Showing pictures, secrets, tables and Markdown the editor cannot show in another way ----
  const nodeViews = {
    picture(node) {
      const dom = el('span', { className: 've-picture' });
      const url = pictures[node.attrs.name.split('/').at(-1).replace(/\s+/g, ' ').trim().toLowerCase()];
      let width = 0, place = '', alt = '';
      for (const x of node.attrs.options.split('|')) {
        if (/^\s*\d{1,4}(x\d+)?\s*$/.test(x)) width = parseInt(x, 10);
        else if (PLACE.test(x)) place = x.trim().toLowerCase().replace('centre', 'center');
        else if (x.trim()) alt = x.trim();
      }
      if (url) {
        const img = el('img', { src: url, alt: alt || 'Picture' });
        if (width) img.width = width;
        dom.append(img);
      } else dom.append(el('strong', { textContent: `Missing picture: ${node.attrs.name}` }));
      if (place) dom.classList.add('picture', `is-${place}`);
      return { dom };
    },
    secret(node, v, getPos) {
      const title = n => n.attrs.open.replace(/^[^:]*:+\s*secret/i, '').replace(/\{#[^}]*\}\s*$/, '').trim();
      const input = el('input', { value: title(node), placeholder: 'What is it about?' });
      input.setAttribute('aria-label', 'Title of the secret');
      input.addEventListener('input', () => {
        const now = v.state.doc.nodeAt(getPos()), key = now.attrs.open.match(/\{#[^}]*\}\s*$/)?.[0] ?? '';
        const open = `${now.attrs.open.match(/^[^:]*:+\s*secret/i)[0]} ${input.value.replace(/[{}]/g, '')}${key ? ` ${key}` : ''}`;
        v.dispatch(v.state.tr.setNodeMarkup(getPos(), null, { ...now.attrs, open }).setMeta('wholeSecret', true));
      });
      input.addEventListener('keydown', e => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        v.dispatch(v.state.tr.setSelection(Selection.near(v.state.doc.resolve(getPos() + 1))));
        v.focus();
      });
      const stop = button('Stop hiding', () => {
        const pos = getPos(), now = v.state.doc.nodeAt(pos);
        v.dispatch(closeHistory(v.state.tr).replaceWith(pos, pos + now.nodeSize, now.content).setMeta('wholeSecret', true));
        v.focus();
      });
      const contentDOM = el('div');
      const header = el('header', { contentEditable: 'false' }, input, stop);
      return {
        dom: el('section', { className: 'secret is-hidden' }, header, contentDOM), contentDOM,
        update(n) { if (n.type !== N.secret) return false; if (document.activeElement !== input) input.value = title(n); return true; },
        stopEvent: e => header.contains(e.target),
        ignoreMutation: m => !contentDOM.contains(m.target),
      };
    },
    box(node, v, getPos) {
      const kinds = { note: 'Note', 'read-aloud': 'Read aloud', rules: 'Rules', warning: 'Warning' };
      const set = attrs => v.dispatch(v.state.tr.setNodeMarkup(getPos(), null, { ...v.state.doc.nodeAt(getPos()).attrs, ...attrs }));
      const kind = el('select'), input = el('input', { maxLength: 200 }), contentDOM = el('div'), dom = el('div');
      kind.setAttribute('aria-label', 'Kind of box');
      input.setAttribute('aria-label', 'Title of the box');
      kind.addEventListener('change', () => set({ kind: kind.value }));
      input.addEventListener('input', () => set({ title: input.value.trim() }));
      input.addEventListener('keydown', e => {
        if (e.key !== 'Enter') return;
        e.preventDefault();
        v.dispatch(v.state.tr.setSelection(Selection.near(v.state.doc.resolve(getPos() + 1))));
        v.focus();
      });
      const remove = button('Remove box', () => {
        const pos = getPos(), now = v.state.doc.nodeAt(pos);
        v.dispatch(closeHistory(v.state.tr).replaceWith(pos, pos + now.nodeSize, now.content));
        v.focus();
      });
      const header = el('header', { contentEditable: 'false' }, kind, input, remove);
      const show = n => {
        const all = { ...kinds, ...(Object.hasOwn(kinds, n.attrs.kind) ? {} : { [n.attrs.kind]: n.attrs.kind }) };
        kind.replaceChildren(...Object.entries(all).map(([k, name]) => new Option(name, k, false, k === n.attrs.kind)));
        dom.className = `box ve-box ${{ 'read-aloud': 'is-read', rules: 'is-rules', warning: 'is-warning' }[n.attrs.kind] ?? 'is-note'}`;
        input.placeholder = all[n.attrs.kind];
        if (document.activeElement !== input) input.value = n.attrs.title;
      };
      show(node);
      dom.append(header, contentDOM);
      return { dom, contentDOM, update(n) { if (n.type !== N.box) return false; show(n); return true; }, stopEvent: e => header.contains(e.target), ignoreMutation: m => !contentDOM.contains(m.target) };
    },
    table(node, v, getPos) {
      const contentDOM = el('tbody');
      const change = how => () => {
        const pos = getPos(), table = v.state.doc.nodeAt(pos), { $from } = v.state.selection;
        let row = table.childCount - 1, col = Math.max(...table.content.content.map(r => r.childCount)) - 1;
        for (let d = $from.depth; d > 0; d--) if ($from.node(d).type === N.table && $from.before(d) === pos) { row = $from.index(d); col = $from.index(d + 1); }
        let rows = table.content.content.map(r => [...r.content.content]);
        if (how === 'row') rows.splice(row + 1, 0, rows[0].map(c => N.table_cell.create({ align: c.attrs.align })));
        if (how === 'col') rows = rows.map((r, i) => r.toSpliced(col + 1, 0, N.table_cell.create({ header: i === 0 })));
        if (how === 'no-row') rows = rows.filter((_, i) => i !== row || i === 0);
        if (how === 'no-col') rows = rows.map(r => r.filter((_, i) => i !== col));
        const { tr } = v.state;
        if (!rows[0].length) tr.delete(pos, pos + table.nodeSize);
        else {
          tr.replaceWith(pos, pos + table.nodeSize, N.table.create(table.attrs, rows.map(r => N.table_row.create(null, r))));
          let to = pos + 1;
          const r = Math.min(row + (how === 'row'), rows.length - 1), c = Math.min(col + (how === 'col'), rows[0].length - 1);
          for (let i = 0; i < r; i++) to += tr.doc.nodeAt(pos).child(i).nodeSize;
          to++;
          for (let i = 0; i < c; i++) to += tr.doc.nodeAt(pos).child(r).child(i).nodeSize;
          tr.setSelection(TextSelection.create(tr.doc, to + 1));
        }
        v.dispatch(tr);
        v.focus();
      };
      const tools = el('div', { className: 've-tools', contentEditable: 'false' }, button('Add row', change('row')), button('Add column', change('col')), button('Remove row', change('no-row')), button('Remove column', change('no-col')));
      return { dom: el('div', { className: 've-table' }, el('table', {}, contentDOM), tools), contentDOM, stopEvent: e => tools.contains(e.target), ignoreMutation: m => !contentDOM.contains(m.target) };
    },
    raw(node, v, getPos) {
      const dom = el('div', { className: 've-raw', contentEditable: 'false' });
      const show = () => {
        const shown = el('div', { innerHTML: render(node.attrs.src) });
        if (!shown.textContent.trim() && !shown.querySelector('img, input')) shown.replaceChildren(el('pre', { textContent: node.attrs.src }));
        shown.querySelectorAll('a').forEach(a => a.removeAttribute('href'));
        dom.replaceChildren(shown, el('div', { className: 've-tools' }, button('Edit as Markdown', edit)));
      };
      const edit = () => {
        const area = el('textarea', { value: node.attrs.src, rows: Math.min(20, node.attrs.src.split('\n').length + 1) });
        area.setAttribute('aria-label', 'Markdown');
        // Kept as you type, so nothing is lost if you save without choosing Done.
        area.addEventListener('input', () => v.dispatch(v.state.tr.setNodeMarkup(getPos(), null, { src: area.value })));
        dom.replaceChildren(area, el('div', { className: 've-tools' }, button('Done', () => {
          const pos = getPos();
          v.dispatch(v.state.tr.replaceWith(pos, pos + 1, source.parts(area.value, depthAt(v.state.doc.resolve(pos)))));
          v.focus();
        })));
        area.focus();
      };
      show();
      return { dom, update(n) { if (n.type !== N.raw) return false; const moved = n.attrs.src !== node.attrs.src; node = n; const area = dom.querySelector('textarea'); if (area ? area.value !== n.attrs.src : moved) show(); return true; }, stopEvent: e => dom.contains(e.target) && e.type !== 'dragstart', ignoreMutation: () => true };
    },
  };

  // ---- Keys ----
  const inCell = state => state.selection.$from.parent.type === N.table_cell;
  const nextCell = dir => (state, dispatch) => {
    if (!inCell(state)) return false;
    const { $from } = state.selection;
    const cells = [];
    const table = $from.node(-2), first = $from.start(-2);
    table.descendants((n, pos) => { if (n.type === N.table_cell) cells.push(first + pos); });
    const to = cells[cells.indexOf($from.before()) + dir];
    if (dispatch && to !== undefined) dispatch(state.tr.setSelection(TextSelection.create(state.doc, to + 1, to + 1 + state.doc.nodeAt(to).content.size)).scrollIntoView());
    return to !== undefined || dir < 0;
  };
  const softBreak = (state, dispatch) => { if (!state.selection.$from.parent.inlineContent) return false; dispatch?.(state.tr.replaceSelectionWith(N.hard_break.create()).scrollIntoView()); return true; };
  const across = (state, dispatch) => { if (!crosses(state.selection)) return false; dispatch?.(deleteAcross(state)); return true; };
  const link = () => {
    const { state } = view, { from, to, empty } = state.selection;
    linkWords = '';
    if (crosses(state.selection)) return;
    const words = empty ? '' : state.doc.textBetween(from, to, ' ').replace(/[\[\]|#\n]/g, '').trim();
    view.dispatch(state.tr.insertText(`[[${words}`, from, to));
    linkWords = words;
    view.focus();
    suggest();
  };
  const keys = {
    'Mod-z': undo, 'Shift-Mod-z': redo, 'Mod-y': redo,
    'Mod-b': toggleMark(M.strong), 'Mod-i': toggleMark(M.em), 'Mod-k': () => { link(); return true; },
    Backspace: across, Delete: across, 'Mod-Backspace': across, 'Mod-Delete': across,
    Enter: chainCommands(across, (s, d) => inCell(s) && (nextCell(1)(s, d) || true), splitListItem(N.list_item)),
    'Shift-Enter': chainCommands(exitCode, softBreak),
    Tab: chainCommands(nextCell(1), sinkListItem(N.list_item)), 'Shift-Tab': chainCommands(nextCell(-1), liftListItem(N.list_item)),
  };
  const rules = inputRules({ rules: [
    textblockTypeInputRule(/^(#{1,6})\s$/, N.heading, m => ({ level: m[1].length })),
    wrappingInputRule(/^\s*([-+*])\s$/, N.bullet_list), wrappingInputRule(/^(\d+)\.\s$/, N.ordered_list, m => ({ order: +m[1] }), (m, n) => n.childCount + n.attrs.order === +m[1]),
    wrappingInputRule(/^\s*>\s$/, N.blockquote),
    new InputRule(new RegExp(`${BOX.source.replace('[ \\t]*', '\\s')}$`, 'u'), (state, m, from, to) => {
      const { $from } = state.selection, at = $from.depth - 1;
      if (at < 1 || $from.node(at).type !== N.blockquote || $from.index(at) !== 0) return null;
      return state.tr.delete(from, to).setNodeMarkup($from.before(at), N.box, { kind: m[1].trim(), fold: m[2], title: '' });
    }),
    markRule(/(?:^|[\s(])(\*\*([^\s*](?:[^*]*[^\s*])?)\*\*)$/, M.strong), markRule(/(?:^|[\s(])(\*([^\s*](?:[^*]*[^\s*])?)\*)$/, M.em), markRule(/(?:^|[\s(])(`([^`]+)`)$/, M.code),
  ] });

  // ---- Brackets and quotes in pairs. Not `, which has its own rule above. ----
  const around = ($a, $b = $a) => [$a.parent.textBetween(0, $a.parentOffset, '\n', '\ufffc'), $b.parent.textBetween($b.parentOffset, $b.parent.content.size, '\n', '\ufffc')];
  const pair = (v, from, to, c) => {
    if (!o.pairs || c.length !== 1 || c === '`' || v.composing) return false;
    const { doc, tr } = v.state, $from = doc.resolve(from), $to = doc.resolve(to);
    if (!$from.parent.isTextblock || !$from.sameParent($to)) return false;
    const [before, after] = around($from, $to);
    if (from !== to) {
      const close = o.pairs.wraps(c);
      if (!close) return false;
      tr.insertText(close, to).insertText(c, from);
      v.dispatch(tr.setSelection(TextSelection.create(tr.doc, from + 1, to + 1)));
      return true;
    }
    if (o.pairs.skips(c, before, after)) { v.dispatch(tr.setSelection(TextSelection.create(doc, from + 1))); return true; }
    const close = o.pairs.closing(c, before, after);
    if (!close) return false;
    tr.insertText(c + close, from, to);
    v.dispatch(tr.setSelection(TextSelection.create(tr.doc, from + 1)).scrollIntoView());
    return true;
  };
  const unpair = (state, dispatch) => {
    const { $from, empty, from } = state.selection;
    if (!o.pairs || !empty || !$from.parent.isTextblock || !o.pairs.empty(...around($from))) return false;
    dispatch?.(state.tr.delete(from - 1, from + 1));
    return true;
  };
  keys.Backspace = chainCommands(across, unpair);

  const plugin = new Plugin({
    filterTransaction: tr => !tr.docChanged || tr.getMeta('wholeSecret') || tr.getMeta('history$') || tr.getMeta('load') || !breaksOut(tr),
    appendTransaction: (trs, old, state) => {
      if (trs.some(t => t.getMeta('history$'))) return null;
      const tr = convert(state, false) ?? state.tr;
      // Always somewhere to write below a table, a secret or a picture box
      if (!tr.doc.lastChild.isTextblock) tr.insert(tr.doc.content.size, N.paragraph.create());
      return tr.docChanged ? tr : null;
    },
    props: {
      nodeViews,
      attributes: { class: 'prose', 'aria-label': o.label, 'aria-multiline': 'true', role: 'textbox', spellcheck: 'true' },
      decorations(s) {
        const shown = hints(s.doc).map(([a, b]) => Decoration.inline(a, b, { class: 've-hint' })), { $from } = s.selection;
        for (let d = $from.depth; d > 0; d--) if ($from.node(d).type === N.table) shown.push(Decoration.node($from.before(d), $from.after(d), { class: 'has-cursor' }));
        return DecorationSet.create(s.doc, shown);
      },
      handleTextInput(v, from, to, text) {
        if (!crosses(v.state.selection)) return pair(v, from, to, text);
        const tr = deleteAcross(v.state);
        v.dispatch(tr.insertText(text));
        return true;
      },
      handleKeyDown(v, e) {
        if (list.hidden) return false;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { active = (active + (e.key === 'ArrowDown' ? 1 : picks.length - 1)) % picks.length; draw(); } else if (e.key === 'Enter' || e.key === 'Tab') choose(active);
        else if (e.key === 'Escape') { picks = []; draw(); } else return false;
        return true;
      },
      handleClick(v, pos) {
        const hit = v.state.selection.empty && hints(v.state.doc).find(([a, b]) => a < pos && pos < b);
        if (hit) v.dispatch(v.state.tr.setSelection(TextSelection.create(v.state.doc, ...hit)));
        return !!hit;
      },
      // A click on a link shows its code, ready to change.
      handleClickOn(v, pos, node, at, e, direct) {
        if (!direct || node.type !== N.wiki) return false;
        const tr = v.state.tr.replaceWith(at, at + 1, schema.text(node.attrs.src, node.marks));
        v.dispatch(tr.setSelection(TextSelection.create(tr.doc, at + node.attrs.src.length - 2)));
        return true;
      },
      handlePaste(v, e, slice) {
        const files = [...(e.clipboardData?.files ?? [])].filter(f => f.type.startsWith('image/')), text = e.clipboardData?.getData('text/plain') ?? '';
        if (files.length && !text && o.addImages) { o.addImages(files); return true; }
        const { empty, $from, $to } = v.state.selection;
        if (!empty && $from.sameParent($to) && /^https?:\/\/\S+$/.test(text.trim())) { v.dispatch(v.state.tr.addMark($from.pos, $to.pos, M.link.create({ href: text.trim() }))); return true; }
        return false;
      },
      handleDrop(v, e) {
        const files = [...(e.dataTransfer?.files ?? [])].filter(f => f.type.startsWith('image/'));
        if (!files.length || !o.addImages) return false;
        const at = v.posAtCoords({ left: e.clientX, top: e.clientY });
        if (at) v.dispatch(v.state.tr.setSelection(Selection.near(v.state.doc.resolve(at.pos))));
        o.addImages(files);
        return true;
      },
      transformPastedHTML: withoutStyles,
      // Plain text is read as Markdown.
      clipboardTextParser(text, $context, plain) {
        if (plain || $context.parent.type === N.table_cell) return new Slice(Fragment.from(schema.text(text.replace(/\s*\n\s*/g, ' ') || ' ')), 0, 0);
        const parts = new Source().parts(text.replace(/\r\n?/g, '\n').trim());
        const joins = n => n?.isTextblock;
        return new Slice(Fragment.from(parts), +!!joins(parts[0]), +!!joins(parts.at(-1)));
      },
      handleDOMEvents: { blur() { picks = []; draw(); return false; } },
    },
    view: () => ({
      update(v, old) {
        toolbar();
        if (v.state.doc !== old.doc || !v.state.selection.eq(old.selection)) { suggest(); o.moved(); }
        if (v.state.doc !== old.doc) o.changed();
      },
    }),
  });

  // ---- Toolbar ----
  const style = el('select', {}, new Option('Text', '0'), ...[1, 2, 3, 4, 5, 6].map(n => new Option(`Heading ${n}`, n)));
  style.setAttribute('aria-label', 'Text style');
  style.addEventListener('change', () => run(+style.value ? setBlockType(N.heading, { level: +style.value }) : setBlockType(N.paragraph))());
  const inside = type => { const { $from } = view.state.selection; for (let d = $from.depth; d > 0; d--) if ($from.node(d).type === type) return true; return false; };
  const listButton = type => (state, dispatch) => {
    if (inside(type)) return liftListItem(N.list_item)(state, dispatch);
    const { $from } = state.selection, other = type === N.bullet_list ? N.ordered_list : N.bullet_list;
    for (let d = $from.depth; d > 0; d--) if ($from.node(d).type === other) { dispatch?.(state.tr.setNodeMarkup($from.before(d), type, { tight: $from.node(d).attrs.tight })); return true; }
    return wrapInList(type)(state, dispatch);
  };
  const markOn = type => { const { from, to, empty, $from } = view.state.selection; return empty ? !!type.isInSet(view.state.storedMarks ?? $from.marks()) : view.state.doc.rangeHasMark(from, to, type); };
  const insertTable = (state, dispatch) => {
    if (box(state.selection.$from) >= 0 && inCell(state)) return false;
    const cell = header => N.table_cell.create({ header });
    const node = N.table.create(null, [true, false].map(h => N.table_row.create(null, [cell(h), cell(h)])));
    const { $from } = state.selection;
    let d = $from.depth;
    while (d > 0 && ![N.doc, N.secret].includes($from.node(d - 1).type)) d--;
    const at = d ? $from.after(d) : $from.pos, { tr } = state;
    tr.insert(at, node);
    dispatch?.(tr.setSelection(TextSelection.create(tr.doc, at + 3)).scrollIntoView());
    return true;
  };
  const tools = [
    [button(el('b', { textContent: 'B' }), () => run(toggleMark(M.strong))(), { title: 'Bold' }), () => markOn(M.strong)],
    [button(el('i', { textContent: 'I' }), () => run(toggleMark(M.em))(), { title: 'Italic' }), () => markOn(M.em)],
    [button('List', () => run(listButton(N.bullet_list))()), () => inside(N.bullet_list)],
    [button('Numbers', () => run(listButton(N.ordered_list))(), { title: 'Numbered list' }), () => inside(N.ordered_list)],
    [button('Quote', () => run(inside(N.blockquote) ? lift : wrapIn(N.blockquote))()), () => inside(N.blockquote)],
    [button('Box', () => run(inside(N.box) ? lift : wrapIn(N.box))(), { title: 'Box for a note, rules or text to read aloud' }), () => inside(N.box)],
    [button('Link', link, { title: 'Link to a note' }), null],
    [button('Table', () => run(insertTable)()), null],
    [button('Undo', () => run(undo)()), null],
  ];
  for (const [b] of tools) if (b.title) b.setAttribute('aria-label', b.title);
  const toolbar = () => {
    const { $from } = view.state.selection;
    style.value = $from.parent.type === N.heading ? $from.parent.attrs.level : 0;
    style.disabled = inCell(view.state);
    for (const [b, on] of tools) if (on) b.setAttribute('aria-pressed', on());
  };
  const bar = el('div', { className: 've-bar' }, style, ...tools.map(([b]) => b));
  bar.setAttribute('role', 'toolbar');
  bar.setAttribute('aria-label', 'Formatting');
  const page = el('div', { className: 've-page' });
  const root = el('div', { className: 'visual' }, bar, page, list);
  o.place.after(root);

  const fresh = text => {
    source = new Source();
    original = text;
    let state = EditorState.create({ doc: source.doc(text), plugins: [plugin, rules, keymap(keys), keymap(baseKeymap), history(), dropCursor({ class: 've-drop', color: false, width: 3 }), gapCursor()] });
    state = state.apply(state.tr.setMeta('load', true)); // adds the empty line at the end
    start = state.doc;
    return state;
  };
  view = new EditorView(page, { state: fresh(o.text) });
  toolbar();
  // Pictures need their addresses.
  const loadPictures = known => { pictures = known.pictures ?? {}; if (view.docView) view.setProps({ nodeViews: { picture: n => nodeViews.picture(n) } }); /* a new function draws them again */ };
  if (/!\[\[/.test(o.text)) o.names().then(loadPictures);

  const picture = () => (view.state.selection instanceof NodeSelection && view.state.selection.node.type === N.picture ? view.state.selection : null);
  return {
    /** @returns {{text: string, safe: boolean}} */
    read() {
      const tr = convert(view.state, true);
      if (tr) view.dispatch(tr);
      return view.state.doc === start ? { text: original, safe: true } : source.text(view.state.doc);
    },
    write(text) { view.updateState(fresh(text)); toolbar(); if (/!\[\[/.test(text)) o.names().then(loadPictures); },
    async addPicture(name) {
      loadPictures(await o.names());
      const { $from } = view.state.selection, node = N.picture.create({ name }), { tr } = view.state;
      let at = $from.pos;
      if (!$from.parent.isTextblock || ($from.parent.content.size && $from.parent.type !== N.table_cell)) {
        at = $from.parent.isTextblock ? $from.after() : view.state.selection.to;
        tr.insert(at, N.paragraph.create(null, node));
        at++;
      } else tr.replaceSelectionWith(node, false);
      at = tr.doc.nodeAt(at)?.type === N.picture ? at : tr.selection.from - 1;
      view.dispatch(tr.setSelection(NodeSelection.create(tr.doc, at)).scrollIntoView());
      view.focus();
    },
    /** @returns {?string} left, right, center or '' for the chosen picture, null without one */
    placement() { const p = picture(); return p && (p.node.attrs.options.split('|').find(x => PLACE.test(x)) ?? '').trim().toLowerCase().replace('centre', 'center'); },
    place(where) {
      const p = picture();
      if (!p) return;
      const options = p.node.attrs.options.split('|').slice(1).filter(x => !PLACE.test(x));
      if (where) options.unshift(where);
      const tr = view.state.tr.setNodeMarkup(p.from, null, { ...p.node.attrs, options: options.map(x => `|${x}`).join('') });
      view.dispatch(tr.setSelection(NodeSelection.create(tr.doc, p.from)));
    },
    makeSecret() {
      const { state } = view, { $from, $to } = state.selection;
      const range = $from.blockRange($to, n => [N.doc, N.secret].includes(n.type));
      if (!range || crosses(state.selection)) return false;
      const node = N.secret.create({ open: ':::secret ' }, state.doc.slice(range.start, range.end).content);
      view.dispatch(closeHistory(state.tr).replaceWith(range.start, range.end, node));
      view.nodeDOM(range.start)?.querySelector('input')?.focus();
      return true;
    },
    makeHint() {
      const { state } = view, { from, to, empty } = state.selection;
      if (crosses(state.selection)) return;
      const { tr } = state;
      tr.insertText('}}', to).insertText('{{', from);
      if (empty) tr.setSelection(TextSelection.create(tr.doc, from + 2));
      view.dispatch(tr);
      view.focus();
    },
    focus: () => view.focus(),
    remove() { view.destroy(); root.remove(); },
  };
}
