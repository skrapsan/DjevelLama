// node test.js [folder with Markdown files]
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { Source, split } from './src/markdown.js';
import { schema } from './src/schema.js';

let failed = 0;
const check = (name, ok, detail) => { if (!ok) { failed++; console.log('  FAIL', name, detail === undefined ? '' : JSON.stringify(detail)); } else console.log('  ok  ', name); };
const { nodes: N, marks: M } = schema;
const open = text => { const s = new Source(); return [s, s.doc(text)]; };
const again = doc => new Source().text(doc);
const plain = n => JSON.stringify(n, (k, v) => (['tail', 'tight', 'close', 'auto', 'marker'].includes(k) ? undefined : v));

const untouched = ['', '\n', 'a', 'a\n', '\n\n  a  \n\n\n\nb\n', '# A\ntext\n* x\n* y\n\n\n1) z', '| a | b |\n|:-|--|\n| 1 | [[X\\|y]] |', 'Odd *a*_b_ __c__ \\* &amp; <b>x</b>\n\n[r]: http://x\n\n[r] and [q][r]',
  ':::secret A {#abc123}\n\nhid\n:::secret B\nx\n:::\n:::\nout', ':::secret never ends\ntext', '> :::secret odd\n> x\n> :::\ny', ':::\na', '```\n:::secret in code\n:::\n```', ':::secret c\n```\n:::\n```\n:::\nz', '- a\n\n      code\n- b\n   \n   c', 'a\r', '- [ ] task\n- [x] done', '> [!note] Box\n> text', 'a  \nb\\\nc'];
check('nothing changes in a note that is only opened', untouched.every(t => { const [s, d] = open(t); const r = s.text(d); return r.text === t && r.safe; }), untouched.filter(t => { const [s, d] = open(t); const r = s.text(d); return r.text !== t || !r.safe; }));

const p = (...c) => N.paragraph.create(null, c.map(x => (typeof x === 'string' ? schema.text(x) : x)));
const doc = (...c) => N.doc.create(null, c);
const secret = (open, ...c) => N.secret.create({ open }, c);
{
  const text = '#  Loud\n*  one\n*  two\n\n\n__old__ style\n\n:::secret S {#aaaa11}\n__x__\n\ny\n:::\n';
  const [s, d] = open(text);
  const changed = d.replaceChild ? d : N.doc.create(d.attrs, d.content.replaceChild(2, p('new')));
  check('only the changed block is written anew', s.text(changed).text === text.replace('\n\n\n__old__ style\n\n:::', '\n\nnew\n\n:::'), s.text(changed).text);
  const sec = d.child(3), inner = sec.copy(sec.content.replaceChild(1, p('y', schema.text('z', [M.strong.create()]))));
  check('also inside a secret', s.text(N.doc.create(d.attrs, d.content.replaceChild(3, inner))).text === text.replace('\ny\n', '\ny**z**\n'));
}
check('typed text can never end or start a secret', [':::', ':::secret x', '  ::::', '> :::', '- :::secret'].every(t => {
  const r = again(doc(secret(':::secret A', p(t), p('HIDDEN')), p(t), p('seen')));
  const parts = split(r.text.split('\n'));
  return r.safe && parts.filter(x => typeof x !== 'string').length === 1 && !parts.filter(x => typeof x === 'string').join('\n').includes('HIDDEN');
}));
{
  const r = again(doc(secret(':::secret A', N.raw.create({ src: ':::' }), p('HIDDEN'))));
  check('a save that would leak is refused', !r.safe);
  const [s, d] = open(':::secret A\nx');
  const r2 = s.text(N.doc.create(d.attrs, d.content.addToEnd(p('seen'))));
  check('text after an unclosed secret stays outside it', r2.safe && r2.text === ':::secret A\nx\n:::\n\nseen');
}
{
  const box = (attrs, ...c) => N.box.create(attrs, c);
  const same = ['> [!note] Box\n> text', '> [!rules]- Falling *fast*\n> 1d6 for each **10 feet**\n>\n> - a\n> - b', '> [!read-aloud]\n> The door is open.', '> [!warning] Only a title', '> [!note] A\n>\n> - list', '> [!Own kind]+ [[Olga]]\n> x'];
  check('boxes are read and written', same.every(t => { const [s, d] = open(t); return d.firstChild.type === N.box && s.rewritten(d) === t; }), same.map(t => open(t)[0].rewritten(open(t)[1])));
  const [, d] = open('> [!note] T\n>\n> text');
  check('a blank line after the title is fine', d.firstChild.type === N.box && d.firstChild.attrs.title === 'T' && d.firstChild.textContent === 'text');
  check('a quote with the same letters stays a quote', open(again(doc(N.blockquote.create(null, p('[!note] x')))).text)[1].firstChild.type === N.blockquote);
  const r = again(doc(secret(':::secret A', box({ kind: 'note', title: ':::secret B' }, p(':::'), p('HIDDEN'))), p('seen')));
  check('a box never ends a secret', r.safe && split(r.text.split('\n')).length === 3, r.text);
}
const strong = t => schema.text(t, [M.strong.create()]), em = t => schema.text(t, [M.em.create()]);
const wrote = d => again(d).text;
check('emphasis beside letters and spaces', wrote(doc(p('a', strong(' b.'), 'c', em('d '), strong('e')))) === 'a **b.**&#99;*d* **e**', wrote(doc(p('a', strong(' b.'), 'c', em('d '), strong('e')))));
check('few backslashes', wrote(doc(p('Roll [d20] + 3 * 2 for snake_case & "x" (see https://a.b/c_d_)'))) === 'Roll [d20] + 3 * 2 for snake_case & "x" (see https://a.b/c_d_)');
check('hints stay as they are', wrote(doc(p('{{What? [a] - b}}'))) === '{{What? [a] - b}}');
check('two lists do not become one', wrote(doc(...[1, 2].map(() => N.bullet_list.create(null, N.list_item.create(null, p('x')))))) === '- x\n\n* x');
check('table cells with a link with other words', wrote(doc(N.table.create(null, [N.table_row.create(null, [N.table_cell.create({ header: true }, N.wiki.create({ src: '[[A|b]]' })), N.table_cell.create({ header: true }, schema.text('x|y'))])]))) === '| [[A\\|b]] | x\\|y |\n| --- | --- |');

// Random documents must read back the same.
let seed = 7;
const rnd = n => (seed = (seed * 1103515245 + 12345) & 0x7fffffff) % n, pick = a => a[rnd(a.length)];
const bits = ['word', ' ', ' ', '*', '_', '**', '[x]', '](y)', '# ', '- ', '1. ', '> ', '`', '~', '<b>', '&amp;', '\\', '!', '|', ':::', '---', '=', 'é', '.', '"', 'https://x.y/a_b', '{{hint}}', '(', ')', ':', '+ ', '\\*', '12) ', '[ ] ', '[a]: b'];
const text = () => Array.from({ length: 1 + rnd(5) }, () => pick(bits)).join('');
const run = () => { const out = []; for (let i = rnd(5) + 1; i--;) { const m = [M.em, M.strong, M.strike, M.code].filter(() => rnd(6) === 0).map(t => t.create()); if (rnd(8) === 0) m.push(M.link.create({ href: 'http://x.y/(a)' })); out.push(rnd(9) === 0 ? N.wiki.create({ src: '[[Olga|the [host]'.replace('[host', 'host') + ']' }) : rnd(12) === 0 && out.length ? N.hard_break.create() : schema.text(text(), m.reduce((s, x) => x.addToSet(s), []))); } return out; };
const blockOf = d => { const k = rnd(d > 2 ? 3 : 9); return k < 3 ? N.paragraph.create(null, run()) : k === 3 ? N.heading.create({ level: 1 + rnd(4) }, run().filter(n => n.type !== N.hard_break)) : k === 4 ? (rnd(2) ? N.blockquote : N.box).create(null, [blockOf(d + 1), blockOf(d + 1)]) : k < 7 ? pick([N.bullet_list, N.ordered_list]).create(null, Array.from({ length: 1 + rnd(3) }, () => N.list_item.create(null, [N.paragraph.create(null, run()), ...(rnd(4) ? [] : [blockOf(d + 1)])]))) : k === 7 ? N.horizontal_rule.create() : N.paragraph.create(null, run()); };
const words = d => d.textBetween(0, d.content.size, ' ', ' ').replace(/\s+/g, '');
let unsafe = 0, lost = 0, sample = null;
for (let i = 0; i < 4000; i++) {
  const d = doc(blockOf(0), secret(':::secret A', blockOf(0), secret(':::secret B', blockOf(0))), blockOf(0));
  const r = again(d);
  if (!r.safe) { unsafe++; sample ??= r.text; }
  const back = new Source().doc(r.text);
  const src = x => { let s = ''; x.descendants(n => { if (n.type === N.raw) s += n.attrs.src; else if (n.isText) s += n.text; }); return s.replace(/[\s\\]/g, ''); };
  if (src(back) !== src(d) && !JSON.stringify(back).includes('"raw"')) { lost++; sample ??= [src(d), src(back), r.text]; }
}
check('4000 random notes: every secret keeps its text', unsafe === 0, [unsafe, sample]);
check('4000 random notes: no text is lost or gained', lost === 0, [lost, sample]);

{
  // Ordinary writing keeps its emphasis too.
  const say = ['the', 'Old', 'King’s', 'ale,', '(dark)', '“never”', 'end.', 'wolf!', 'who?', '3d6', 'a:', 'æøå'];
  let broken = 0;
  for (let i = 0; i < 3000; i++) {
    const c = Array.from({ length: 1 + rnd(5) }, () => {
      const t = Array.from({ length: 1 + rnd(3) }, () => pick(say)).join(' ');
      return [schema.text(rnd(2) ? `${t} ` : t, pick([[], [], [M.strong.create()], [M.em.create()], [M.em.create(), M.strong.create()], [M.link.create({ href: 'http://x.y' })]]))];
    }).flat();
    const d = doc(p(...c)), back = new Source().doc(again(d).text);
    const letters = x => { const s = []; x.descendants(n => { if (n.isText) for (const l of n.text.replace(/\s/g, '')) s.push(l + n.marks.map(m => m.type.name)); }); return s.join(); };
    if (letters(back) !== letters(d)) { broken++; if (broken < 9) (sample = broken === 1 ? [] : sample).push([again(d).text, d.toString()]); }
  }
  check('3000 ordinary paragraphs keep their words and emphasis', broken === 0, [broken, sample]);
}

if (process.argv[2]) {
  const files = readdirSync(process.argv[2], { recursive: true }).filter(f => f.endsWith('.md')).map(f => `${process.argv[2]}/${f}`);
  let bad = [], raw = 0, all = 0;
  const start = Date.now();
  for (const f of files) {
    const t = readFileSync(f, 'utf8').replace(/^---\n[^]*?\n---\n/, '').replace(/\r\n?/g, '\n');
    const [s, d] = open(t), r = s.text(d);
    if (r.text !== t || !r.safe) bad.push(f);
    d.descendants(n => { if (n.type === N.raw) raw++; if (n.isBlock) { all++; } return n.type === N.secret; });
  }
  check(`${files.length} files unchanged, ${raw} of ${all} blocks kept as Markdown, ${Date.now() - start} ms`, !bad.length, bad.slice(0, 5));
}
console.log(failed ? `${failed} failed` : 'All passed');
process.exitCode = failed ? 1 : 0;
