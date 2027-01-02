// Between Markdown and the editor's document. Every block remembers the lines it came from, and those lines are
// written back unless the block was changed. What cannot be shown without changing it becomes a "raw" block.
import MarkdownIt from 'markdown-it';
import { Fragment } from 'prosemirror-model';
import { schema } from './schema.js';

const { nodes: N, marks: M } = schema;

// The same rules as src/Notes/WikiLinks.php, ImageEmbeds.php and Secrets.php
export const WIKI = /\[\[(?=[^\[\]|#\n]*[^\[\]|#\s])[^\[\]|#\n]+(?:#[^\[\]|\n]*)?(?:\|[^\[\]\n]+)?\]\]/;
export const PICTURE = /!\[\[([^\[\]|#\n]+\.(?:jpe?g|png|gif|webp))((?:\|[^\[\]|\n]*)*)\]\]/i;
const OPEN = /^[\s>*+\-]*:{3,}\s*secret(?![\p{L}\p{N}_])(.*)$/iu;
const CLOSE = /^[\s>]*:{3,}\s*$/;
// The same rule as src/Notes/Boxes.php
export const BOX = /^\[!(\p{L}[\p{L}\p{N} _-]{0,30})\]([+-]?)[ \t]*/u;
const marker = line => OPEN.test(line) || CLOSE.test(line);
const blank = line => line.trim() === '';

const md = new MarkdownIt('commonmark', { html: false }).enable(['table', 'strikethrough']);
const inlineRule = (name, regex, token) => md.inline.ruler.before('link', name, (state, silent) => {
  const m = state.src.slice(state.pos, state.posMax).match(regex);
  if (!m) return false;
  if (!silent) token(state.push(name, '', 0), m);
  state.pos += m[0].length;
  return true;
});
inlineRule('wiki', new RegExp(`^${WIKI.source}`), (t, m) => { t.content = m[0]; });
inlineRule('picture', new RegExp(`^${PICTURE.source}`, 'i'), (t, m) => { t.content = m[0]; t.meta = { name: m[1], options: m[2] }; });
md.renderer.rules.wiki = (t, i) => `<span class="wikilink">${md.utils.escapeHtml(t[i].content)}</span>`;
md.renderer.rules.picture = (t, i) => `<span class="ve-picture-code">${md.utils.escapeHtml(t[i].content)}</span>`;
/** For showing only. The site allows no style attributes. */
export const render = src => md.render(src).replace(/ style="text-align:(\w+)"/g, ' align="$1"');

/** Splits lines into plain lines and secrets: string | {open, inner, close}. */
export function split(lines) {
  let i = 0;
  const block = depth => {
    const out = [];
    let fence = null;
    for (; i < lines.length; i++) {
      const line = lines[i];
      if (OPEN.test(line)) {
        i++;
        const inner = block(depth + 1);
        out.push({ open: line, inner, close: i < lines.length ? lines[i] : null });
        fence = null;
        continue;
      }
      if (depth > 0) {
        const f = line.match(/^\s{0,3}(`{3,}|~{3,})/);
        if (fence === null && f) fence = f[1];
        else if (fence !== null) {
          if (f && /^\s{0,3}(`{3,}|~{3,})\s*$/.test(line) && f[1][0] === fence[0] && f[1].length >= fence.length) fence = null;
        } else if (CLOSE.test(line)) return out;
      }
      out.push(line);
    }
    return out;
  };
  return block(0);
}

/** What is inside which secret, without blank lines. Two texts that hide the same things have the same outline. */
const outline = parts => {
  const out = [];
  let text = [];
  const flush = () => { if (text.length) out.push(text.join('\n')); text = []; };
  for (const p of parts) {
    if (typeof p !== 'string') { flush(); out.push([p.open, outline(p.inner)]); } else if (!blank(p)) text.push(p);
  }
  flush();
  return out;
};

class Unsupported extends Error {}

function inline(tokens) {
  const out = [];
  let marks = [];
  const add = node => out.push(node.mark(marks));
  const open = mark => { marks = mark.addToSet(marks); };
  const close = type => { marks = marks.filter(m => m.type !== type); };
  for (const t of tokens) {
    switch (t.type) {
      case 'text': if (t.content) add(schema.text(t.content)); break;
      case 'code_inline': out.push(schema.text(t.content, M.code.create().addToSet(marks))); break;
      case 'softbreak': add(N.soft_break.create()); break;
      case 'hardbreak': add(N.hard_break.create()); break;
      case 'wiki': add(N.wiki.create({ src: t.content })); break;
      case 'picture': add(N.picture.create(t.meta)); break;
      case 'em_open': open(M.em.create()); break;
      case 'em_close': close(M.em); break;
      case 'strong_open': open(M.strong.create()); break;
      case 'strong_close': close(M.strong); break;
      case 's_open': open(M.strike.create()); break;
      case 's_close': close(M.strike); break;
      case 'link_open': open(M.link.create({ href: t.attrGet('href'), title: t.attrGet('title'), auto: t.markup === 'autolink' })); break;
      case 'link_close': close(M.link); break;
      default: throw new Unsupported(t.type);
    }
  }
  return Fragment.fromArray(out); // joins texts with the same marks
}

function blocks(tokens, env = {}) {
  const stack = [{ content: [] }];
  const top = () => stack[stack.length - 1];
  const open = (type, attrs) => stack.push({ type, attrs, content: [] });
  const close = () => {
    const { type, attrs, content } = stack.pop();
    const fragment = Fragment.from(content);
    if (!type.validContent(fragment)) throw new Unsupported(type.name);
    top().content.push(type.create(attrs, fragment));
  };
  for (let i = 0; i < tokens.length; i++) {
    const t = tokens[i];
    switch (t.type) {
      case 'paragraph_open':
        open(N.paragraph);
        if (!t.hidden && stack.length > 3 && stack.at(-2).type === N.list_item) stack.at(-3).attrs.tight = false;
        break;
      case 'heading_open': open(N.heading, { level: +t.tag[1] }); break;
      case 'blockquote_open': {
        const first = tokens[i + 1]?.type === 'paragraph_open' ? tokens[i + 2].content : '', m = first.match(BOX);
        if (!m) { open(N.blockquote); break; }
        const [title, ...rest] = first.slice(m[0].length).split('\n');
        open(N.box, { kind: m[1].trim(), fold: m[2], title: title.trim() });
        i += 3; // the paragraph with the title, which can go on with text
        if (rest.length || tokens[i + 1].type === 'blockquote_close') top().content.push(N.paragraph.create(null, rest.length ? inline(md.parseInline(rest.join('\n'), env)[0].children) : null));
        break;
      }
      case 'bullet_list_open': open(N.bullet_list, { tight: true, marker: t.markup }); break;
      case 'ordered_list_open': open(N.ordered_list, { tight: true, marker: t.markup, order: t.attrGet('start') ?? 1 }); break;
      case 'list_item_open': open(N.list_item); if (tokens[i + 1].type === 'list_item_close') top().content.push(N.paragraph.create()); break;
      case 'table_open': open(N.table); break;
      case 'tr_open': open(N.table_row); break;
      case 'th_open': case 'td_open':
        open(N.table_cell, { header: t.tag === 'th', align: (t.attrGet('style') ?? '').replace('text-align:', '') }); break;
      case 'thead_open': case 'thead_close': case 'tbody_open': case 'tbody_close': break;
      case 'inline': top().content = top().content.concat(inline(t.children).content); break;
      case 'hr': top().content.push(N.horizontal_rule.create()); break;
      default:
        if (!t.type.endsWith('_close')) throw new Unsupported(t.type);
        close();
    }
  }
  return stack[0].content;
}

// Things markdown-it and the server read differently, or that mean more in other programs
const UNSURE = [
  /(?<!\\)<(?!https?:)[a-z\/!?]/i, // HTML
  /(?:[-+*]|\d[.)])\s+\[[ x]\]\s/i, // tasks
  /(?<![\\~])~(?!~)[^~]*(?<![\\~])~(?!~)/, // ~one tilde~
];
// A blank line between the title of a box and its text makes no difference.
const even = html => html.replace(/(<blockquote>\n<p>\[![^\n]*)<\/p>\n<p>/g, '$1\n');
const literalLink = node => { let found = false; node.descendants(n => { found ||= n.isTextblock && /\[\[[^\[\]\n]+\]\]/.test(n.textContent) && !n.firstChild?.marks.some(m => m.type === M.code); }); return found || (node.isTextblock && /\[\[[^\[\]\n]+\]\]/.test(node.textContent)); };

/** Keeps where every block came from. One for each open editor. */
export class Source {
  #blocks = new WeakMap(); // node => {src, before, prev, depth}
  #same = new Map(); // the same, for equal nodes made by undo and paste

  /** @returns {Node[]} for the inside of a document or a secret */
  parts(text, depth = 0) { return this.#container(split(text.split('\n')), depth).nodes; }

  doc(text) {
    const { nodes, tail } = this.#container(split(text.split('\n')), 0);
    return N.doc.create({ tail }, nodes);
  }

  #container(parts, depth) {
    const nodes = [];
    let before = [];
    const add = (node, src) => {
      const rec = { src, before, prev: nodes.at(-1) ?? null, depth };
      this.#blocks.set(node, rec);
      this.#same.set(JSON.stringify(node), rec);
      nodes.push(node);
      before = [];
    };
    for (let i = 0; i < parts.length;) {
      if (typeof parts[i] !== 'string') {
        const { open, inner, close } = parts[i++];
        const c = this.#container(inner, depth + 1);
        add(N.secret.create({ open, close, tail: c.tail }, c.nodes), []);
        continue;
      }
      let end = i;
      while (typeof parts[end] === 'string') end++;
      before = this.#text(parts.slice(i, end), before, (node, src, gap) => { before = gap; add(node, src); });
      i = end;
    }
    if (!nodes.length) { const p = N.paragraph.create(); this.#blocks.set(p, { src: [], before: [], prev: null, depth }); nodes.push(p); }
    return { nodes, tail: before };
  }

  /** Plain Markdown lines. Returns the blank lines left at the end. */
  #text(lines, before, add) {
    const env = {};
    const tokens = md.parse(lines.join('\n'), env);
    let gap = before, at = 0;
    const skip = to => { // lines no block covers: blank ones, and definitions of links
      while (at < to) {
        if (blank(lines[at])) { gap.push(lines[at++]); continue; }
        const start = at;
        while (at < to && !blank(lines[at])) at++;
        const src = lines.slice(start, at);
        add(N.raw.create({ src: src.join('\n') }), src, gap);
        gap = [];
      }
    };
    for (let i = 0; i < tokens.length;) {
      let j = i + 1;
      if (tokens[i].nesting === 1) while (tokens[j - 1].level !== 0 || tokens[j - 1].nesting !== -1) j++;
      const group = tokens.slice(i, j);
      const [from, to] = tokens[i].map;
      skip(from);
      let end = to;
      while (end > from + 1 && blank(lines[end - 1])) end--;
      const src = lines.slice(from, end);
      add(this.#node(group, src.join('\n'), env), src, gap);
      gap = [];
      at = end;
      i = j;
    }
    skip(lines.length);
    return gap;
  }

  #node(tokens, src, env) {
    try {
      const [node] = blocks(tokens, env);
      if (!UNSURE.some(r => r.test(src)) && !literalLink(node) && even(md.renderer.render(tokens, md.options, env)) === even(md.render(write(node)))) return node;
    } catch (e) {
      if (!(e instanceof Unsupported)) throw e;
    }
    return N.raw.create({ src });
  }

  /** @returns {{text: string, safe: boolean}} safe is false if something hidden would end up outside its secret, or the other way around */
  text(doc) {
    const out = this.#write(doc, 0, true);
    return { text: out.lines.join('\n'), safe: JSON.stringify(outline(split(out.lines))) === JSON.stringify(outline(out.parts)) };
  }

  /** The document written anew, block by block. For tests. */
  rewritten(doc) { return new Source().text(doc).text; }

  #write(container, depth, last) {
    const lines = [], parts = [];
    let prev = null, prevKept = true, prevList = null;
    container.forEach((node, _, i) => {
      const rec = this.#blocks.get(node) ?? this.#same.get(JSON.stringify(node));
      let kept = !!rec, own, part = null;
      if (node.type === N.secret) {
        const isLast = last && i === container.childCount - 1;
        const inner = this.#write(node, depth + 1, isLast);
        const close = node.attrs.close ?? (isLast ? null : ':::');
        own = [node.attrs.open, ...inner.lines, ...(close === null ? [] : [close])];
        part = { open: node.attrs.open, inner: inner.parts };
        prevList = null;
      } else {
        // Lines that start or end a secret mean something else in another place.
        kept &&= rec.depth === depth || !rec.src.some(marker);
        const list = [N.bullet_list, N.ordered_list].includes(node.type) ? node : null;
        if (list && prevList?.type === list.type && prevList.attrs.marker === list.attrs.marker) {
          // Two lists in a row with the same mark would become one.
          const other = list.type === N.bullet_list ? (list.attrs.marker === '-' ? '*' : '-') : (list.attrs.marker === '.' ? ')' : '.');
          node = list.type.create({ ...list.attrs, marker: other }, list.content);
          kept = false;
        }
        prevList = list && node;
        own = kept ? rec.src : lineList(write(node));
        if (!own.length) return;
      }
      const together = kept && prevKept && (rec.prev === prev || (rec.prev === null && prev === null));
      const gap = together ? rec.before : lines.length ? [''] : [];
      lines.push(...gap, ...own);
      parts.push(...gap, ...(part ? [part] : own));
      prev = container.child(i);
      prevKept = kept || node.type === N.secret;
    });
    lines.push(...container.attrs.tail);
    parts.push(...container.attrs.tail);
    return { lines, parts };
  }
}

const lineList = s => (s === '' ? [] : s.split('\n'));

/** Markdown for one block. Prefers few backslashes, and tries harder if the result would not read back the same. */
function write(node) {
  if (node.type === N.raw) return node.attrs.src;
  for (const how of [{}, { em: '_' }, { full: true }, { full: true, em: '_' }, { loose: true }, { loose: true, full: true, em: '_' }]) {
    const s = block(node, how);
    if (s === '' || readsAs(s, node)) return s;
  }
  // Some mixes of emphasis cannot be written in Markdown. Keep every word, and drop the emphasis that is in the way.
  let s = '';
  for (const type of [M.strike, M.em, M.strong, M.link]) {
    node = strip(node, type);
    s = block(node, { full: true });
    if (readsAs(s, node)) break;
  }
  return s;
}
function readsAs(s, node) {
  try {
    const back = blocks(md.parse(s, {}));
    return back.length === 1 && same(back[0], node);
  } catch (e) {
    if (e instanceof Unsupported) return false;
    throw e;
  }
}
const strip = (node, type) => (node.isText ? node.mark(type.removeFromSet(node.marks)) : node.copy(Fragment.fromArray(node.content.content.map(c => strip(c, type)))));
/** Whether two blocks mean the same. Spaces carry no emphasis, and those at the ends of a line do not count. */
const same = (a, b) => meaning(a) === meaning(b);
function meaning(node) {
  const attrs = JSON.stringify(node.attrs, (k, v) => (['tight', 'auto'].includes(k) ? undefined : v));
  if (!node.isTextblock) return `${node.type.name}${attrs}(${node.content.content.map(meaning).join()})`;
  const out = [];
  const trim = () => { while (out.at(-1) === ' ') out.pop(); };
  node.forEach(n => {
    const marks = n.marks.map(m => m.type.name + (m.attrs.href ?? '')).join('+');
    if (n.type === N.soft_break || n.type === N.hard_break) { trim(); out.push(node.type === N.paragraph ? n.type.name : ' '); } else if (!n.isText) out.push(JSON.stringify(n.attrs) + marks);
    else {
      for (const c of n.text) {
        if (c.trim() || marks.includes('code')) out.push(c + marks); else if (out.length && !out.at(-1).endsWith('_break')) out.push(' ');
      }
    }
  });
  trim();
  while (out.at(-1) === 'hard_break') { out.pop(); trim(); }
  return `${node.type.name}${attrs}(${out.join('\u0001')})`;
}

function block(node, how) {
  switch (node.type) {
    case N.raw: return node.attrs.src;
    case N.paragraph: return inlineText(node, how);
    case N.heading: return `${'#'.repeat(node.attrs.level)} ${inlineText(node, how).replace(/\\?\n/g, ' ').replace(/(#+)$/, '\\$1')}`.trimEnd();
    case N.horizontal_rule: return '---';
    case N.blockquote: return children(node, how).join('\n\n').split('\n').map(l => (l === '' ? '>' : `> ${l}`)).join('\n');
    case N.box: {
      const { kind, fold, title } = node.attrs, text = children(node, how);
      const gap = text.length && node.firstChild.type !== N.paragraph ? '\n\n' : '\n';
      return `[!${kind}]${fold} ${title}`.trimEnd().concat(text.length ? gap + text.join('\n\n') : '').split('\n').map(l => (l === '' ? '>' : `> ${l}`)).join('\n');
    }
    case N.table: return table(node, how);
    default: {
      let number = node.attrs.order;
      const tight = node.attrs.tight && !how.loose && !node.content.content.some(item => item.content.content.some((c, i) => i > 0 && c.type === N.paragraph));
      return node.content.content.map(item => {
        const mark = node.type === N.bullet_list ? node.attrs.marker : `${number++}${node.attrs.marker}`;
        const pad = ' '.repeat(mark.length + 1);
        const text = children(item, how).join(tight ? '\n' : '\n\n').split('\n').map((l, i) => (i && l ? pad + l : l)).join('\n');
        return `${mark} ${text}`.trimEnd();
      }).join(tight ? '\n' : '\n\n');
    }
  }
}

const children = (node, how) => {
  let prev = null;
  return node.content.content.map((c, i) => {
    if (prev?.type === c.type && 'marker' in c.attrs && prev.attrs.marker === c.attrs.marker) {
      c = c.type.create({ ...c.attrs, marker: { '-': '*', '*': '-', '+': '-', '.': ')', ')': '.' }[c.attrs.marker] }, c.content);
    }
    prev = c;
    return block(c, how);
  }).filter((s, i) => s !== '' || i === 0 && node.type === N.list_item);
};

function table(node, how) {
  const rows = node.content.content.map(r => r.content.content);
  const width = Math.max(...rows.map(r => r.length));
  const row = cells => `| ${Array.from({ length: width }, (_, i) => (cells[i] ? inlineText(cells[i], how).replace(/\\?\n/g, ' ').replace(/\|/g, '\\|') : '')).join(' | ')} |`;
  const rule = Array.from({ length: width }, (_, i) => ({ left: ':---', right: '---:', center: ':---:' })[rows[0][i]?.attrs.align] ?? '---');
  return [row(rows[0]), `| ${rule.join(' | ')} |`, ...rows.slice(1).map(row)].join('\n');
}

const punctuation = /[\p{P}\p{S}]/u, word = /[\p{L}\p{N}]/u;

function inlineText(node, how) {
  let items = node.content.content.map(n => ({ n, text: n.text ?? null, marks: n.marks }));
  // Emphasis cannot start or end with a space, so spaces move out of it.
  for (const type of [M.em, M.strong, M.strike]) {
    const has = x => x?.marks.some(m => m.type === type);
    for (let i = 0; i < items.length; i++) {
      const x = items[i];
      const breaks = x.n.type === N.soft_break || x.n.type === N.hard_break;
      if (!has(x) || (x.text === null && !breaks) || x.marks.some(m => m.type === M.code)) continue;
      const without = x.marks.filter(m => m.type !== type);
      if (breaks || x.text.trim() === '') {
        if (!has(items[i - 1]) || !has(items[i + 1])) { x.marks = without; i = Math.max(-1, i - 2); }
        continue;
      }
      const start = has(items[i - 1]) ? 0 : x.text.length - x.text.trimStart().length;
      const end = has(items[i + 1]) ? x.text.length : x.text.trimEnd().length;
      if (start === 0 && end === x.text.length) continue;
      const cut = [[x.text.slice(0, start), without], [x.text.slice(start, end), x.marks], [x.text.slice(end), without]].filter(([t]) => t);
      items.splice(i, 1, ...cut.map(([text, marks]) => ({ n: x.n, text, marks })));
      i += start > 0 ? 1 : 0;
    }
  }
  const sign = m => ({ em: how.em ?? '*', strong: '**', strike: '~~' })[m.type.name];
  let out = '', active = [];
  const close = to => {
    while (active.length > to) {
      const m = active.pop();
      if (m.type === M.link) {
        const href = m.attrs.href.replace(/[<>]/g, encodeURIComponent);
        const title = m.attrs.title ? ` "${m.attrs.title.replace(/(["\\])/g, '\\$1')}"` : '';
        out += `](${/[\s()\\]|^$/.test(href) ? `<${href}>` : href}${title})`;
      } else out += sign(m);
    }
  };
  items.forEach((x, i) => {
    const code = x.marks.some(m => m.type === M.code);
    const auto = x.marks.find(m => m.type === M.link && m.attrs.auto && x.text !== null);
    const wanted = x.marks.filter(m => m.type !== M.code && m !== auto);
    let keep = 0;
    while (keep < active.length && wanted.some(m => m.eq(active[keep]))) keep++;
    const closing = active.length > keep;
    close(keep);
    // Marks that last longest go outermost.
    const lasts = m => { let k = i; while (items[k + 1]?.marks.some(o => o.eq(m))) k++; return k; };
    const opening = wanted.filter(m => !active.some(a => a.eq(m))).sort((a, b) => lasts(b) - lasts(a));
    let text = x.text === null ? null : code ? codeText(x.text) : auto ? `<${x.text}>` : escape(x.text, how, i, items);
    // "**bold.**text" is not read as bold, so the letter outside is written as a number.
    if (closing && text && word.test(text[0]) && (how.em || punctuation.test(out.replace(/[*_~]+$/, '').at(-1) ?? ''))) text = `&#${text.codePointAt(0)};${text.slice(text.codePointAt(0) > 0xffff ? 2 : 1)}`;
    if (opening.length && opening[0].type !== M.link && /[\p{L}\p{N}]$/u.test(out) && (how.em || punctuation.test(text?.[0] ?? '['))) {
      const c = [...out].at(-1);
      out = `${out.slice(0, -c.length)}&#${c.codePointAt(0)};`;
    }
    for (const m of opening) { out += m.type === M.link ? '[' : sign(m); active.push(m); }
    if (text !== null) out += text;
    else if (x.n.type === N.wiki) out += x.n.attrs.src;
    else if (x.n.type === N.picture) out += `![[${x.n.attrs.name}${x.n.attrs.options}]]`;
    else if (x.n.type === N.soft_break) out += '\n';
    else if (x.n.type === N.hard_break && i < items.length - 1) out += '\\\n';
  });
  close(0);
  return out.split('\n').map(line => {
    line = line.replace(/^[ \t]+|[ \t]+$/g, '');
    if (marker(line)) return line.replace(':', '\\:');
    return line.replace(/^(#{1,6}(?=\s|$)|[-+](?=\s|$)|>|[-=|:][\s|:=-]*$)/, '\\$1').replace(/^(\d{1,9})([.)])(?=\s|$)/, '$1\\$2').replace(/^\[([ x])\](?=\s)/i, '\\[$1]');
  }).filter((l, i, all) => l !== '' || all.length === 1).join('\n');
}

function codeText(text) {
  const ticks = '`'.repeat(1 + Math.max(0, ...[...text.matchAll(/`+/g)].map(m => m[0].length)));
  const pad = /^`|`$|^ .*[^ ].* $/.test(text) ? ' ' : '';
  return ticks + pad + text + pad + ticks;
}

function escape(text, how, i, items) {
  const next = items[i + 1];
  const parts = text.split(/(https?:\/\/\S+)/);
  const out = parts.map((s, k) => {
    if (k % 2) return s.replace(/[\\`*<]/g, '\\$&');
    s = s.replace(/\\(?=[!-\/:-@\[-`{-~]|$)/g, '\\\\').replace(/`/g, '\\`').replace(/~/g, '\\~').replace(/<(?=[a-z\/!?])/gi, '\\<').replace(/&(?=#?\w+;)/g, '\\&');
    s = how.full ? s.replace(/[*_\[\]]/g, '\\$&') : s.replace(/(?<!\s)\*|\*(?!\s)/g, '\\*').replace(/(?<![\p{L}\p{N}])_|_(?![\p{L}\p{N}])/gu, '\\_');
    return s;
  }).join('');
  return next && (next.n.type === N.wiki || next.marks.some(m => m.type === M.link)) ? out.replace(/!$/, '\\!') : out;
}
