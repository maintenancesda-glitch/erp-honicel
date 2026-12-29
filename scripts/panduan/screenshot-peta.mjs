import { chromium } from 'playwright';
import path from 'node:path';

/**
 * Screenshot sidebar penuh (semua grup terbuka) untuk gambar "Peta Menu".
 *
 *   $env:ERP_PASSWORD="..." ; node scripts/panduan/screenshot-peta.mjs
 *
 * Keluaran: docs/images/peta-menu.png
 */

const BASE = process.env.ERP_BASE_URL ?? 'http://127.0.0.1:8000';
const EMAIL = process.env.ERP_EMAIL ?? 'admin@honicel.co.id';
const PASSWORD = process.env.ERP_PASSWORD;
const OUT = path.resolve('docs/images/peta-menu.png');

if (!PASSWORD) {
  console.error('ERP_PASSWORD belum diisi.');
  process.exit(1);
}

// Tinggi viewport dibuat besar supaya seluruh isi sidebar (38 menu, ±2400px)
// muat tanpa perlu di-scroll — kalau di-scroll, menu bagian atas terpotong.
const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage({ viewport: { width: 1600, height: 2400 } });

try {
  await page.goto(`${BASE}/admin/login`, { waitUntil: 'domcontentloaded' });
  await page.fill('input[type="email"]', EMAIL);
  await page.fill('input[type="password"]', PASSWORD);
  await Promise.all([
    page.waitForURL((u) => !u.pathname.includes('login'), { timeout: 30000 }),
    page.click('button[type="submit"]'),
  ]);
  await page.goto(`${BASE}/admin`, { waitUntil: 'load', timeout: 60000 });
  await page.waitForTimeout(2000);

  // Buka semua grup yang masih tertutup.
  const terbuka = await page.evaluate(() => {
    let klik = 0;
    document.querySelectorAll('aside.fi-sidebar .fi-sidebar-group > button').forEach((b) => {
      if (b.getAttribute('aria-expanded') !== 'true') {
        b.click();
        klik++;
      }
    });
    return klik;
  });
  if (terbuka) await page.waitForTimeout(800);

  // Pastikan isi sidebar tidak di-scroll (posisi paling atas).
  await page.evaluate(() => {
    document.querySelectorAll('aside.fi-sidebar *').forEach((el) => {
      if (el.scrollTop > 0) el.scrollTop = 0;
    });
  });
  await page.waitForTimeout(300);

  const ukuran = await page.evaluate(() => {
    const aside = document.querySelector('aside.fi-sidebar');
    if (!aside) return null;
    const scroll = Array.from(aside.querySelectorAll('*'))
      .filter((el) => el.scrollHeight > el.clientHeight + 4)
      .map((el) => ({ kelas: (el.className || '').toString().slice(0, 50), scrollHeight: el.scrollHeight, clientHeight: el.clientHeight }));
    return { jumlah: aside.querySelectorAll('a.fi-sidebar-item-button').length, scroll };
  });
  console.log('isi sidebar:', JSON.stringify(ukuran));

  const aside = page.locator('aside.fi-sidebar');
  await aside.screenshot({ path: OUT });
  console.log('tersimpan:', OUT);
} finally {
  await browser.close();
}
