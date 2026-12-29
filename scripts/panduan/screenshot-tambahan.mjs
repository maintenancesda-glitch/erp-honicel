import { chromium } from 'playwright';
import path from 'node:path';

/**
 * Gambar pendukung untuk Bab 01 (Masuk & Tampilan):
 *   docs/images/dashboard-full.png   — seluruh isi dashboard
 *   docs/images/form-contoh.png      — contoh form tambah data
 *   docs/images/filter-contoh.png    — contoh panel filter
 *
 *   $env:ERP_PASSWORD="..." ; node scripts/panduan/screenshot-tambahan.mjs
 */

const BASE = process.env.ERP_BASE_URL ?? 'http://127.0.0.1:8000';
const EMAIL = process.env.ERP_EMAIL ?? 'admin@honicel.co.id';
const PASSWORD = process.env.ERP_PASSWORD;
const OUT = path.resolve('docs/images');

if (!PASSWORD) {
  console.error('ERP_PASSWORD belum diisi.');
  process.exit(1);
}

const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage({ viewport: { width: 1600, height: 1000 } });

const simpan = async (nama, opsi = {}) => {
  const file = path.join(OUT, nama);
  await page.screenshot({ path: file, ...opsi });
  console.log('  [OK]', nama);
};

try {
  await page.goto(`${BASE}/admin/login`, { waitUntil: 'domcontentloaded' });
  await page.fill('input[type="email"]', EMAIL);
  await page.fill('input[type="password"]', PASSWORD);
  await Promise.all([
    page.waitForURL((u) => !u.pathname.includes('login'), { timeout: 30000 }),
    page.click('button[type="submit"]'),
  ]);

  // 1. Dashboard penuh (sampai widget paling bawah)
  await page.goto(`${BASE}/admin`, { waitUntil: 'load', timeout: 60000 });
  await page.waitForTimeout(2500);
  await simpan('dashboard-full.png', { fullPage: true });

  // 2. Contoh form tambah data (modal "Tambah Customer")
  await page.goto(`${BASE}/admin/customers`, { waitUntil: 'load', timeout: 60000 });
  await page.waitForTimeout(1200);
  await page.getByRole('button', { name: 'Tambah Customer' }).click();
  await page.waitForTimeout(1500);
  await simpan('form-contoh.png');
  await page.keyboard.press('Escape');
  await page.waitForTimeout(600);

  // 3. Contoh panel filter (halaman Pengguna punya filter Role)
  await page.goto(`${BASE}/admin/users`, { waitUntil: 'load', timeout: 60000 });
  await page.waitForTimeout(1500);
  const tombolFilter = page.locator('button').filter({ hasText: /^Filter/ }).first();
  if (await tombolFilter.count()) {
    await tombolFilter.click();
    await page.waitForTimeout(1000);
    await simpan('filter-contoh.png');
  } else {
    console.log('  [LEWAT] tombol filter tidak ditemukan di /admin/users');
  }
} finally {
  await browser.close();
}
