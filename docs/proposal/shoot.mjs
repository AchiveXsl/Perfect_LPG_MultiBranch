// Takes the proposal screenshots from a running app. Read-only: it only opens pages and
// fills forms without saving. Test-data labels are renamed in the browser for the picture only.
// Run: LPG_BASE_URL=https://.../ node docs/proposal/shoot.mjs [name ...]
import { chromium } from 'playwright';
import { fileURLToPath } from 'node:url';

const base = (process.env.LPG_BASE_URL || '').replace(/\/?$/, '/');
const dir = fileURLToPath(new URL('./screens/', import.meta.url));

// [file name, path, full = keep sidebar, prepare(page)]
const pages = [
  ['01-dashboard', 'dashboard', true],
  ['01b-dashboard-charts', 'dashboard', true, async (p) => { await p.locator('#dashViewToggle').click({ force: true }); await p.waitForTimeout(2500); }],
  ['02-pos-sales', 'sales', true, fillPos],
  ['03-sale-history', 'sales/history', false],
  ['04-customer-receipts', 'receipts'], ['05-purchases', 'purchases'], ['06-supplier-payments', 'supplier-payments'],
  ['07-inventory', 'inventory', true], ['08-opening-inventory', 'inventory/opening'], ['09-old-issued', 'inventory/old-issued'],
  ['10-fill-empty', 'inventory/fill-empty'], ['11-gas-decanting', 'inventory/decant'], ['12-cylinder-types', 'cylinder-types'],
  ['13-stock-adjustments', 'inventory/adjustments'], ['14-stock-transfers', 'stock-transfers'], ['15-new-transfer', 'stock-transfers/new'],
  ['16-inventory-controls', 'inventory/controls'], ['17-customers', 'customers'], ['18-suppliers', 'suppliers'],
  ['19-counter-cash', 'cash'], ['20-expenses', 'expenses'], ['21-loans', 'loans'], ['22-reports', 'reports'],
  ['23-inventory-detail', 'reports/inventory-detail'], ['24-customer-balances', 'reports/customer-balances'],
  ['25-audit-log', 'audit'], ['26-lpg-rates', 'rates'], ['27-branches', 'branches'], ['28-users-roles', 'users'],
  ['29-shop-settings', 'shop-settings', false, async (p) => { await p.locator('a,button', { hasText: 'POS & Sales' }).first().click(); await p.waitForTimeout(600); }], ['30-backup', 'database-backup'], ['31-online-sync', 'online-sync'],
  ['35-dashboard-urdu', 'dashboard', true, null, 'ur'],
  ['37-receipt', 'sales/history', true, async (p) => { const h = await p.locator('a[href*="sales/receipt/"]').last().getAttribute('href'); await p.goto(h, { waitUntil: 'networkidle' }); await p.setViewportSize({ width: 440, height: 720 }); await p.waitForTimeout(800); }],
  ['33-custody', 'reports/custody'], ['34-wastage', 'inventory/wastage'],
];

const rename = [
  ['QA E2E Customer', 'Al-Noor Traders'], ['QA-E2E-CUST', 'CUS-03'], ['RV Customer', 'Bilal Gas Agency'],
  ['zeeshan', 'Zeeshan Ahmed'], ['cus-01', 'CUS-01'], [/DC-\d+ cleanup/g, 'Entry correction'],
  [/\b(SD|TB|DC|RV|MB|POS|TC)-[A-Z]?\d+[a-z]?\b/g, 'Routine entry'], [/"reason": "[^"]*"/g, '"reason": "Customer request"'], [/Routine entry[^"<]*/g, 'Entry correction'], [/\bTC /g, ''], [/\bQA /g, ''], [/E2E ?/g, ''],
];

async function tidy(page) {
  await page.evaluate((rules) => {
    const re = rules.map(([a, b]) => [a.startsWith('/') ? new RegExp(a.slice(1, a.lastIndexOf('/')), 'g') : a, b]);
    const w = document.createTreeWalker(document.querySelector('.main-content') || document.body, NodeFilter.SHOW_TEXT);
    for (let n; (n = w.nextNode());) { let t = n.nodeValue; for (const [a, b] of re) t = typeof a === 'string' ? t.split(a).join(b) : t.replace(a, b); n.nodeValue = t; }
    document.querySelectorAll('.main-content *').forEach((e) => { if (e.children.length === 0 && /Cash session: NOT OPEN/.test(e.textContent)) e.style.visibility = 'hidden'; });
    document.querySelectorAll('.main-content input').forEach((i) => { for (const [a, b] of re) if (typeof a === 'string' && i.value.includes(a)) i.value = i.value.split(a).join(b); });
  }, rename.map(([a, b]) => [a instanceof RegExp ? a.toString() : a, b]));
}

async function fillPos(page) {
  const pick = async (row, sel, idx) => { const s = row.locator(sel); const n = await s.locator('option').count(); if (n > idx) await s.selectOption({ index: idx }); };
  const rows = page.locator('#lines tr');
  let row = rows.last();
  await pick(row, '.cyl', 2); await page.waitForTimeout(800);
  if (await row.locator('.sourceCyl').isEnabled()) await pick(row, '.sourceCyl', 1);
  await row.locator('.entryValue').fill('45'); await row.locator('.entryValue').dispatchEvent('input');
  await page.locator('button:visible:has-text("Add Line")').first().click(); await page.waitForTimeout(400);
  row = rows.last();
  await pick(row, '.cyl', 1); await page.waitForTimeout(800);
  if (await row.locator('.sourceCyl').isEnabled()) await pick(row, '.sourceCyl', 1);
  await row.locator('.entryValue').fill('11.8'); await row.locator('.entryValue').dispatchEvent('input');
  await page.locator('body').click({ position: { x: 900, y: 860 } }); await page.waitForTimeout(800);
}

async function snap(page, name, full) {
  await tidy(page);
  const clip = await page.evaluate((full) => {
    const m = document.querySelector('.main-content');
    if (!m) return null;
    let bottom = 0;
    m.querySelectorAll('*').forEach((e) => { const r = e.getBoundingClientRect(); if (r.height && r.width && getComputedStyle(e).visibility !== 'hidden') bottom = Math.max(bottom, r.bottom); });
    const x = full ? 0 : m.getBoundingClientRect().left;
    const h = Math.min(900, Math.max(520, Math.ceil(bottom + 28)));
    return { x, y: 0, width: innerWidth - x, height: full ? innerHeight : h };
  }, full);
  await page.screenshot({ path: dir + name + '.png', ...(clip ? { clip } : {}) });
}

const only = process.argv.slice(2);
const browser = await chromium.launch({ channel: 'chrome' });
const ctx = await browser.newContext({ baseURL: base, viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1.5 });
const page = await ctx.newPage();
await page.goto('login', { waitUntil: 'load' });
if (!only.length || only.includes('00-login')) await page.screenshot({ path: dir + '00-login.png' });
await page.fill('input[name="login"]', 'admin');
await page.fill('input[name="password"]', 'admin123');
await Promise.all([page.waitForLoadState('load'), page.click('form:has(input[name="login"]) button[type="submit"]')]);
if (!page.url().includes('branches/select')) await page.goto('branches/select', { waitUntil: 'load' });
if (page.url().includes('branches/select')) {
  if (!only.length || only.includes('32-branch-select')) await page.screenshot({ path: dir + '32-branch-select.png' });
  const card = page.locator('[data-testid="branch-card-MAIN"]');
  if (await card.count()) await Promise.all([page.waitForLoadState('load'), card.click()]);
}
for (const [name, path, full = false, prepare, lang] of pages) {
  if (only.length && !only.includes(name)) continue;
  try {
    if (lang) await page.goto('language/' + lang, { waitUntil: 'load' });
    await page.goto(path, { waitUntil: 'networkidle', timeout: 60000 });
    await page.waitForTimeout(1200);
    if (prepare) await prepare(page);
    await snap(page, name, full);
    if (lang) await page.goto('language/en', { waitUntil: 'load' });
    await page.setViewportSize({ width: 1440, height: 900 });
    console.log('ok', name);
  } catch (e) { console.log('FAIL', name, e.message.split('\n')[0]); }
}
await browser.close();
