import { chromium } from 'playwright';
import { mkdir, writeFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import path from 'node:path';

/**
 * Screenshot seluruh halaman menu Honicel ERP untuk keperluan panduan pengguna.
 *
 * Jalankan dari root project:
 *   $env:ERP_PASSWORD="..." ; node scripts/panduan/screenshot.mjs
 *
 * Keluaran:
 *   docs/images/<slug>.png     screenshot tiap halaman
 *   scripts/panduan/menu.json  peta menu (grup, label, path, file, status)
 */

const BASE = process.env.ERP_BASE_URL ?? 'http://127.0.0.1:8000';
const EMAIL = process.env.ERP_EMAIL ?? 'admin@honicel.co.id';
const PASSWORD = process.env.ERP_PASSWORD;
const OUT_DIR = path.resolve('docs/images');
const MANIFEST = path.resolve('scripts/panduan/menu.json');

if (!PASSWORD) {
  console.error('ERP_PASSWORD belum diisi. Jalankan dengan:');
  console.error('  $env:ERP_PASSWORD="..." ; node scripts/panduan/screenshot.mjs');
  process.exit(1);
}

const VIEWPORT = { width: 1600, height: 1000 };

/** Nama file screenshot dari path halaman. */
function slug(pathname) {
  if (pathname === '/admin' || pathname === '/admin/') return 'dashboard';
  return pathname.replace(/^\/admin\/?/, '').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '').toLowerCase();
}

const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage({ viewport: VIEWPORT });

const halamanGagal = [];

try {
  // --- 1. Halaman login (dipakai bab "Cara Masuk") ---
  await mkdir(OUT_DIR, { recursive: true });
  await page.goto(`${BASE}/admin/login`, { waitUntil: 'networkidle', timeout: 60000 });
  await page.screenshot({ path: path.join(OUT_DIR, 'login.png') });
  console.log('  [OK] login.png');

  // --- 2. Login ---
  await page.fill('input[type="email"]', EMAIL);
  await page.fill('input[type="password"]', PASSWORD);
  await Promise.all([
    page.waitForURL((u) => !u.pathname.includes('login'), { timeout: 30000 }),
    page.click('button[type="submit"]'),
  ]);
  await page.waitForTimeout(1500);

  // --- 3. Baca struktur sidebar: grup + item ---
  const menu = await page.evaluate(() => {
    const aside = document.querySelector('aside.fi-sidebar');
    if (!aside) return [];

    const labelGrup = (grup) => {
      if (!grup) return '';
      const el = grup.querySelector('[class*="group-label"]');
      return el ? el.textContent.replace(/\s+/g, ' ').trim() : '';
    };

    return Array.from(aside.querySelectorAll('a.fi-sidebar-item-button')).map((a) => {
      const href = a.getAttribute('href') || '';
      const grup = a.closest('.fi-sidebar-group');
      return {
        group: labelGrup(grup) || 'Lainnya',
        label: a.textContent.replace(/\s+/g, ' ').trim(),
        path: new URL(href, location.origin).pathname,
      };
    });
  });

  // Hilangkan duplikat, pertahankan urutan sidebar
  const unik = [];
  const sudah = new Set();
  for (const m of menu) {
    if (sudah.has(m.path)) continue;
    sudah.add(m.path);
    unik.push(m);
  }
  console.log(`  ditemukan ${unik.length} halaman menu\n`);

  // --- 4. Screenshot tiap halaman ---
  for (const m of unik) {
    const nama = slug(m.path);
    const file = path.join(OUT_DIR, `${nama}.png`);
    let status = 'OK';
    let pesan = '';

    try {
      const res = await page.goto(`${BASE}${m.path}`, { waitUntil: 'load', timeout: 60000 });
      // Tunggu render tabel/form selesai; jangan gagal bila masih ada permintaan menggantung.
      await page.waitForLoadState('networkidle', { timeout: 10000 }).catch(() => {});
      await page.waitForTimeout(800);

      const http = res ? res.status() : 0;
      const adaError = await page.evaluate(() => {
        const t = document.body.innerText || '';
        return /Whoops|Application error|SQLSTATE|Server Error/i.test(t);
      });

      // Tandai halaman daftar yang masih kosong (untuk tahu mana yang
      // screenshot-nya perlu diberi keterangan "belum ada data").
      // Dua jenis halaman: tabel Filament (.fi-ta-content) atau halaman
      // custom yang memakai <table> biasa.
      const isi = await page.evaluate(() => {
        // Beberapa halaman punya lebih dari satu tabel (mis. tab kartu),
        // jadi hitung seluruh baris di dokumen, bukan dari elemen pertama.
        const barisFilamen = document.querySelectorAll('.fi-ta-row').length;
        if (barisFilamen > 0) return { jenis: 'filament', rekor: barisFilamen };

        const tabel = document.querySelector('table');
        if (!tabel) return { jenis: 'tanpa-tabel', rekor: 0 };

        const rekor = tabel.querySelectorAll('tbody tr').length;
        // Belum ada baris sama sekali -> pastikan ini memang tabel data,
        // bukan tabel layout/hiasan.
        const adaKepala = Boolean(tabel.querySelector('thead'));
        return { jenis: adaKepala ? 'custom' : 'tanpa-tabel', rekor };
      });
      m.jenisTabel = isi.jenis;
      m.rekor = isi.rekor;
      m.kosong = isi.jenis !== 'tanpa-tabel' && isi.rekor === 0;

      if (http >= 400 || adaError) {
        status = 'ERROR';
        pesan = `HTTP ${http}${adaError ? ' + pesan error di halaman' : ''}`;
        halamanGagal.push({ ...m, status, pesan });
      }

      await page.screenshot({ path: file });
    } catch (e) {
      status = 'GAGAL';
      pesan = String(e.message || e).split('\n')[0].slice(0, 160);
      halamanGagal.push({ ...m, status, pesan });
    }

    const ikon = status === 'OK' ? '[OK]' : `[${status}]`;
    const infoIsi = m.jenisTabel && m.jenisTabel !== 'tanpa-tabel' ? `  (${m.rekor} baris)` : '';
    console.log(`  ${ikon} ${nama}.png  (${m.group} > ${m.label})${infoIsi}${m.kosong ? '  [TABEL KOSONG]' : ''}${pesan ? '  -- ' + pesan : ''}`);
    m.file = `images/${nama}.png`;
    m.status = status;
    if (pesan) m.pesan = pesan;
  }

  await writeFile(MANIFEST, JSON.stringify({ base: BASE, dibuat: new Date().toISOString(), menu: unik }, null, 2), 'utf8');
  console.log(`\n  manifest: ${MANIFEST}`);
  console.log(`  gambar  : ${OUT_DIR}`);
  console.log(`  gagal   : ${halamanGagal.length}`);
} finally {
  await browser.close();
}
