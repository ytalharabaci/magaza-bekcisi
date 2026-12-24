// Checks languages/*.po against the strings in the PHP files and compiles them to .mo.
// Usage: node bin/build-translations.mjs
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('..', import.meta.url));
const unquote = (s) => JSON.parse(`"${s}"`);

const php = ['magaza-bekcisi.php', ...fs.readdirSync(path.join(root, 'includes')).map((f) => `includes/${f}`)];
const used = new Set();
for (const file of php) {
  const code = fs.readFileSync(path.join(root, file), 'utf8');
  for (const m of code.matchAll(/\b(?:__|_e|esc_html__|esc_html_e|esc_attr__|esc_attr_e)\(\s*(?:'((?:[^'\\]|\\.)*)'|"((?:[^"\\]|\\.)*)")\s*,\s*'magaza-bekcisi'/g)) {
    used.add(m[1] !== undefined ? m[1].replace(/\\(['\\])/g, '$1') : unquote(m[2].replace(/\\\$/g, '$')));
  }
}

for (const file of fs.readdirSync(path.join(root, 'languages')).filter((f) => f.endsWith('.po'))) {
  const po = fs.readFileSync(path.join(root, 'languages', file), 'utf8').replace(/\r\n/g, '\n');
  const entries = new Map();
  for (const m of po.matchAll(/^msgid ((?:".*"\n)+)msgstr ((?:".*"(?:\n|$))+)/gm)) {
    const [id, str] = [m[1], m[2]].map((b) => b.trim().split('\n').map((l) => unquote(l.slice(1, -1))).join(''));
    entries.set(id, str);
  }
  const missing = [...used].filter((s) => !entries.get(s));
  const stale = [...entries.keys()].filter((s) => s && !used.has(s));
  if (missing.length || stale.length) {
    console.error(file, { missing, stale });
    process.exitCode = 1;
    continue;
  }

  const items = [...entries].map((e) => e.map((s) => Buffer.from(s))).sort((a, b) => Buffer.compare(a[0], b[0]));
  const n = items.length;
  const head = Buffer.alloc(28 + n * 16);
  [0x950412de, 0, n, 28, 28 + n * 8, 0, 28 + n * 16].forEach((v, i) => head.writeUInt32LE(v, i * 4));
  const parts = [head];
  let offset = head.length;
  for (const col of [0, 1]) {
    items.forEach((item, i) => {
      head.writeUInt32LE(item[col].length, 28 + (col * n + i) * 8);
      head.writeUInt32LE(offset, 32 + (col * n + i) * 8);
      parts.push(item[col], Buffer.from([0]));
      offset += item[col].length + 1;
    });
  }
  fs.writeFileSync(path.join(root, 'languages', file.replace(/\.po$/, '.mo')), Buffer.concat(parts));
  console.log(`${file}: ${n - 1} strings`);
}
