import { chromium } from 'playwright';

const BASE = process.env.ERP_BASE_URL ?? 'http://127.0.0.1:8000';
const EMAIL = process.env.ERP_EMAIL ?? 'admin@honicel.co.id';
const PASSWORD = process.env.ERP_PASSWORD;

if (!PASSWORD) {
  console.error('ERP_PASSWORD belum diisi. Jalankan dengan:');
  console.error('  $env:ERP_PASSWORD="..." ; node scripts/panduan/nav.mjs');
  process.exit(1);
}

const browser = await chromium.launch({ channel: 'chrome', headless: true });
const page = await browser.newPage({ viewport: { width: 1600, height: 1000 } });

await page.goto(`${BASE}/admin/login`, { waitUntil: 'domcontentloaded' });
console.log('login page title:', await page.title());

await page.fill('input[type="email"]', EMAIL);
await page.fill('input[type="password"]', PASSWORD);
await Promise.all([
  page.waitForURL((u) => !u.pathname.includes('login'), { timeout: 30000 }),
  page.click('button[type="submit"]'),
]);
console.log('setelah login:', page.url());

const links = await page.$$eval('aside a[href], nav a[href], .fi-sidebar a[href]', (els) =>
  els.map((a) => ({ href: a.getAttribute('href'), text: (a.textContent || '').replace(/\s+/g, ' ').trim() }))
);

const unik = [];
const lihat = new Set();
for (const l of links) {
  if (!l.href || !l.href.startsWith('/admin')) continue;
  if (l.href.includes('logout') || lihat.has(l.href)) continue;
  lihat.add(l.href);
  unik.push(l);
}
console.log('jumlah link menu:', unik.length);
for (const l of unik) console.log('  ', l.href, '|', l.text);

await browser.close();
