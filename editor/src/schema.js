import { Schema } from 'prosemirror-model';

const list = (tag, attrs) => ({
  content: 'list_item+', group: 'block',
  attrs: { tight: { default: true }, ...attrs },
  parseDOM: [{ tag, getAttrs: el => (tag === 'ol' ? { order: +el.getAttribute('start') || 1 } : {}) }],
  toDOM: n => [tag, n.attrs.order > 1 ? { start: n.attrs.order } : {}, 0],
});

export const schema = new Schema({
  nodes: {
    // tail: the blank lines at the end, kept as they were
    doc: { content: '(block | part)+', attrs: { tail: { default: [] } } },
    paragraph: { content: 'inline*', group: 'block', parseDOM: [{ tag: 'p' }], toDOM: () => ['p', 0] },
    heading: {
      content: 'inline*', group: 'block', defining: true, attrs: { level: { default: 2 } },
      parseDOM: [1, 2, 3, 4, 5, 6].map(level => ({ tag: `h${level}`, attrs: { level } })),
      toDOM: n => [`h${n.attrs.level}`, 0],
    },
    blockquote: { content: 'block+', group: 'block', defining: true, parseDOM: [{ tag: 'blockquote' }], toDOM: () => ['blockquote', 0] },
    // > [!note] Title, with - or + after the bracket if it can be folded. The same as src/Notes/Boxes.php
    box: {
      content: 'block+', group: 'block', defining: true, attrs: { kind: { default: 'note' }, fold: { default: '' }, title: { default: '' } },
      parseDOM: [{ tag: 'div[data-box]', getAttrs: el => ({ kind: el.dataset.box, fold: el.dataset.fold ?? '', title: el.dataset.title ?? '' }) }],
      toDOM: n => ['div', { 'data-box': n.attrs.kind, 'data-fold': n.attrs.fold, 'data-title': n.attrs.title }, 0],
    },
    horizontal_rule: { group: 'block', parseDOM: [{ tag: 'hr' }], toDOM: () => ['hr'] },
    bullet_list: list('ul', { marker: { default: '-' } }),
    ordered_list: list('ol', { order: { default: 1 }, marker: { default: '.' } }),
    list_item: { content: 'paragraph block*', defining: true, parseDOM: [{ tag: 'li' }], toDOM: () => ['li', 0] },
    table: { content: 'table_row+', group: 'part', isolating: true, parseDOM: [{ tag: 'table' }], toDOM: () => ['table', ['tbody', 0]] },
    table_row: { content: 'table_cell+', parseDOM: [{ tag: 'tr' }], toDOM: () => ['tr', 0] },
    table_cell: {
      content: 'inline*', isolating: true, attrs: { header: { default: false }, align: { default: '' } },
      parseDOM: [{ tag: 'td' }, { tag: 'th', attrs: { header: true } }],
      toDOM: n => [n.attrs.header ? 'th' : 'td', n.attrs.align ? { align: n.attrs.align } : {}, 0],
    },
    // open and close are the lines themselves. close is null when the secret runs to the end of the note.
    secret: {
      content: '(block | part)+', group: 'part', isolating: true, defining: true,
      attrs: { open: { default: ':::secret ' }, close: { default: ':::' }, tail: { default: [] } },
      parseDOM: [{ tag: 'section[data-open]', getAttrs: el => ({ open: el.dataset.open }), contentElement: 'div' }],
      toDOM: n => ['section', { 'data-open': n.attrs.open }, ['div', 0]],
    },
    // Markdown the editor has no other way to show without changing it
    raw: {
      group: 'part', atom: true, attrs: { src: { default: '' } },
      parseDOM: [{ tag: 'pre[data-raw]', getAttrs: el => ({ src: el.textContent }) }, { tag: 'pre', getAttrs: el => ({ src: fence(el.textContent) }) }],
      toDOM: n => ['pre', { 'data-raw': '' }, n.attrs.src],
    },
    text: { group: 'inline' },
    hard_break: { inline: true, group: 'inline', selectable: false, parseDOM: [{ tag: 'br' }], toDOM: () => ['br'] },
    soft_break: { inline: true, group: 'inline', selectable: false, parseDOM: [{ tag: 'span[data-soft]' }], toDOM: () => ['span', { 'data-soft': '' }, ' '] },
    wiki: {
      inline: true, group: 'inline', atom: true, attrs: { src: {} },
      parseDOM: [{ tag: 'span[data-wiki]', getAttrs: el => ({ src: el.dataset.wiki }) }],
      toDOM: n => ['span', { 'data-wiki': n.attrs.src, class: 'wikilink' }, wikiLabel(n.attrs.src)],
    },
    picture: {
      inline: true, group: 'inline', atom: true, draggable: true, attrs: { name: {}, options: { default: '' } },
      parseDOM: [{ tag: 'span[data-picture]', getAttrs: el => ({ name: el.dataset.picture, options: el.dataset.options }) }],
      toDOM: n => ['span', { 'data-picture': n.attrs.name, 'data-options': n.attrs.options }, n.attrs.name],
    },
  },
  marks: {
    link: {
      attrs: { href: {}, title: { default: null }, auto: { default: false } }, inclusive: false,
      parseDOM: [{ tag: 'a[href]', getAttrs: el => (/^(https?:|mailto:)/i.test(el.getAttribute('href')) ? { href: el.getAttribute('href') } : false) }],
      toDOM: m => ['a', { href: m.attrs.href, title: m.attrs.title }, 0],
    },
    em: { parseDOM: [{ tag: 'i' }, { tag: 'em' }], toDOM: () => ['em', 0] },
    strong: { parseDOM: [{ tag: 'b' }, { tag: 'strong' }], toDOM: () => ['strong', 0] },
    strike: { parseDOM: [{ tag: 's' }, { tag: 'del' }], toDOM: () => ['del', 0] },
    code: { parseDOM: [{ tag: 'code' }], toDOM: () => ['code', 0] },
  },
});

function fence(text) {
  const marks = '`'.repeat(Math.max(3, ...[...text.matchAll(/`+/g)].map(m => m[0].length + 1)));
  return `${marks}\n${text.replace(/\n$/, '')}\n${marks}`;
}

export function wikiLabel(src) {
  const [target, label] = src.slice(2, -2).split(/\|(.*)/s);
  return label?.trim() || target.split('#')[0].trim();
}
