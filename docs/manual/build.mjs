// Merakit buku panduan: node build.mjs [--only 03,04] -> Panduan-Pengguna-KMS.pdf (atau preview.pdf bila --only)
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const DIR = dirname(fileURLToPath(import.meta.url));
const onlyArg = process.argv.indexOf('--only');
const only = onlyArg > -1 ? process.argv[onlyArg + 1].split(',') : null;
const files = readdirSync(join(DIR, 'chapters')).filter((f) => f.endsWith('.html')).sort().filter((f) => !only || only.some((o) => f.startsWith(o)));
// Ukuran gambar dipasang di HTML agar tata letak tidak bergantung pada kecepatan muat gambar.
function jpegSize(file) {
  const b = readFileSync(file);
  for (let i = 2; i < b.length; ) {
    if (b[i] !== 0xff) { i++; continue; }
    const m = b[i + 1];
    if (m >= 0xc0 && m <= 0xcf && ![0xc4, 0xc8, 0xcc].includes(m)) return [b.readUInt16BE(i + 7), b.readUInt16BE(i + 5)];
    i += 2 + b.readUInt16BE(i + 2);
  }
  throw new Error('bukan JPEG: ' + file);
}
const sized = (html) => html.replace(/<img([^>]*?)src="(shots\/[^"]+)"/g, (m, a, src) => { const [w, h] = jpegSize(join(DIR, src)); return `<img${a}src="${src}" width="${w}" height="${h}"`; });
const esc = (s) => s.replace(/<[^>]+>/g, '').replace(/&amp;/g, '&').replace(/&nbsp;/g, ' ').trim();

// 1) Nomori bab dan subbab, kumpulkan daftar isi.
const toc = [];
const chapters = files.map((f) => {
  let html = readFileSync(join(DIR, 'chapters', f), 'utf8').replaceAll('../shots/', 'shots/');
  html = sized(html);
  const kind = (html.match(/data-kind="(\w+)"/) || [])[1] || 'bab';
  const no = (html.match(/data-no="([^"]+)"/) || [])[1] || '';
  const h1 = (html.match(/<h1[^>]*>([\s\S]*?)<\/h1>/) || [])[1] || f;
  const id = `c-${f.replace(/\.html$/, '')}`;
  html = html.replace(/<section([^>]*)>/, (m, a) => `<section${a.includes(' id=') ? '' : ` id="${id}"`}${kind === 'bab' && /^\d+$/.test(no) ? ` style="counter-set: bab ${no}"` : ''}${a}>`).replace(/<h1([^>]*)>([\s\S]*?)<\/h1>/, (m, a, t) => `<h1${a}>${t}<span class="tok">@@${id}@@</span></h1>`);
  const label = kind === 'lampiran' ? `Lampiran ${no}` : kind === 'front' ? '' : `Bab ${no}`;
  if (label) html = html.replace(/<span class="no">[\s\S]*?<\/span>/, `<span class="no">${label}</span>`);
  toc.push({ lvl: kind === 'front' ? 0 : 1, n: kind === 'bab' ? no : kind === 'lampiran' ? no : '', text: esc(h1), id });
  let k = 0;
  html = html.replace(/<h2([^>]*)>([\s\S]*?)<\/h2>/g, (m, a, t) => {
    k += 1;
    const hid = `${id}-s${k}`;
    const num = kind === 'bab' ? `${no}.${k}  ` : '';
    toc.push({ lvl: 2, n: kind === 'bab' ? `${no}.${k}` : '', text: esc(t), id: hid });
    return `<h2 id="${hid}">${num}${t}<span class="tok">@@${hid}@@</span></h2>`;
  });
  return html;
});

const css = readFileSync(join(DIR, 'manual.css'), 'utf8');
const logo = 'file://' + join(DIR, '../../resources/report/logo.png');
// Nama aplikasi di sampul masih sementara; ganti di sini (satu baris per elemen) bila namanya sudah diputuskan.
const APP_NAME = ['Sistem Informasi', 'KMS'];
const cover = `<section class="cover"><div class="band"></div><div class="inner">
  <img class="logo" src="${logo}">
  <div class="kicker">Panduan Pengguna</div>
  <h1>${APP_NAME.join('<br>')}</h1>
  <div class="sub">Penjualan, servis, stok, pembelian, keuangan, SDM, dan penggajian dalam satu aplikasi, di komputer dan di HP.</div>
  <div class="meta"><b>PT Kanda Medical Solutions Indonesia</b>Edisi Desember 2026 &nbsp;·&nbsp; Untuk seluruh pengguna aplikasi</div>
</div><img class="phones" src="${join(DIR, 'shots/m-beranda.jpg')}"></section>`;

function tocHtml(pages) {
  const rows = toc.map((t) => `<li class="l${t.lvl}"><span class="n">${t.n ? t.n : ''}</span><a class="t" href="#${t.id}">${t.text}</a><span class="dots"></span><span class="p">${pages?.[t.id] ?? ''}</span></li>`);
  return `<section class="toc"><h1>Daftar Isi</h1><ul>${rows.join('')}</ul></section>`;
}

function render(pages, out) {
  const doc = `<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Panduan Pengguna ${APP_NAME.join(' ')}</title><style>${css}</style></head><body>${only ? '' : cover + tocHtml(pages)}${chapters.join('\n')}</body></html>`;
  const html = join(DIR, only ? `preview-${only.join('-')}.html` : 'manual.html');
  writeFileSync(html, doc);
  execFileSync('/usr/bin/google-chrome', ['--headless=new', '--disable-gpu', '--no-pdf-header-footer', `--print-to-pdf=${out}`, '--virtual-time-budget=20000', 'file://' + html], { stdio: 'ignore' });
}

const out = join(DIR, only ? `preview-${only.join('-')}.pdf` : 'Panduan-Pengguna-KMS.pdf');
render(null, out);
if (!only) {
  // 2) Cari halaman tiap judul lewat penanda tak terlihat, lalu cetak ulang dengan nomor halaman.
  const total = Number(/Pages:\s+(\d+)/.exec(execFileSync('pdfinfo', [out]).toString())[1]);
  const pages = {};
  for (let p = 1; p <= total; p++) {
    const t = execFileSync('pdftotext', ['-f', String(p), '-l', String(p), out, '-']).toString();
    for (const m of t.matchAll(/@@([\w-]+)@@/g)) pages[m[1]] ??= p;
  }
  render(pages, out);
  const total2 = Number(/Pages:\s+(\d+)/.exec(execFileSync('pdfinfo', [out]).toString())[1]);
  console.log(`OK ${out} (${total2} halaman; ${Object.keys(pages).length}/${toc.length} judul ditemukan)`);
} else {
  console.log(`OK ${out}`);
}
