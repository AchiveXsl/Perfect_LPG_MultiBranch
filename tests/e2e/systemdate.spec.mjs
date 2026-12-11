// System Date browser tests (owner decision 2026-11-26). Case list: systemdate_testcase.md.
// Every branch has a System Date in the top bar, after the branch switch. Transactions take that date
// with the clock time, screens open on it, stock and balances show the end of that day, and a posting
// that would put a cylinder movement before a later one is refused with a popup that explains why and
// what to do.
//
// Run:  npx playwright test tests/e2e/systemdate.spec.mjs --headed
// Needs: admin / admin123, migration 054, filled stock of at least one cylinder type in the Head Office.
// Data: changes the Head Office System Date (restored to "follow today" at the end), opens / closes
// counter sessions and posts small walk-in cash gas sales.
import { test, expect } from '@playwright/test';

test.describe.configure({ mode: 'serial' });

const pad = n => String(n).padStart(2, '0');
const iso = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const dmy = d => `${pad(d.getDate())}-${d.toLocaleString('en-US', { month: 'short' })}-${d.getFullYear()}`;
const today = new Date();
const back = new Date(today.getTime() - 3 * 86400000); // three days ago

async function login(page) {
  await page.goto('login', { waitUntil: 'load' });
  const gate = page.getByRole('button', { name: /Execute Pending Migrations/i });
  if (await gate.count()) { await gate.click(); await page.waitForURL(/\/login/); }
  await page.fill('input[name="login"]', 'admin');
  await page.fill('input[name="password"]', 'admin123');
  await Promise.all([page.waitForURL(/\/(dashboard|branches\/select)/), page.click('form:has(input[name="login"]) button[type="submit"]')]);
  if (page.url().includes('branches/select')) {
    await Promise.all([page.waitForURL(/\/dashboard/), page.locator('.branch-card').first().click()]);
  }
}

/** Sets the System Date from the top bar; null = follow today. */
async function setSystemDate(page, date) {
  await page.locator('#systemDateButton').click();
  const follow = page.locator('#systemDateFollow');
  if (date === null) {
    await follow.check();
  } else {
    await page.locator('#systemDateInput').fill(iso(date));
    await follow.uncheck();
  }
  await Promise.all([page.waitForLoadState('load'), page.locator('#systemDateSave').click()]);
  await expect(page.locator('.alert-success').filter({ hasText: 'System Date set to' })).toHaveCount(1);
}

async function csrf(page, path = 'sales') {
  const html = await (await page.request.get(path)).text();
  return html.match(/name="csrf_test_name" value="([^"]+)"/)[1];
}

/** First cylinder type with filled stock on the POS, as [typeId, availableKg]. */
async function stockedType(page) {
  await page.goto('sales', { waitUntil: 'load' });
  // The POS keeps the usable filled cylinders per type in the page constant filledUnits.
  // eslint-disable-next-line no-undef
  const types = await page.evaluate(() => Object.entries(typeof filledUnits === 'object' && filledUnits ? filledUnits : {})
    .map(([id, units]) => [id, (units || []).reduce((s, u) => s + Number(u.gas_weight_kg || 0), 0)]));
  const t = types.find(([, kg]) => kg >= 1);
  return t || null;
}

function saleForm(token, typeId, kg, rate, at, sourceUnitId = '') {
  return {
    csrf_test_name: token, discount_amount: '0', stock_override_confirmed: '0', transaction_type: 'gas_sale', customer_id: '',
    transaction_at: at, rate_change_reason: 'System Date test',
    lines_json: JSON.stringify([{ cylinder_type_id: String(typeId), source_cylinder_unit_id: String(sourceUnitId), quantity: String(kg), cylinder_quantity: '0', gas_entry_mode: 'quantity', gas_rate: String(rate), entered_amount: '', customer_cylinder_unit_id: '' }]),
    payments_json: JSON.stringify([{ payment_type: 'sale', payment_mode: 'cash', amount: (kg * rate).toFixed(2) }]),
  };
}

async function postWalkinGas(page, typeId, kg, rate, at, sourceUnitId = '') {
  const token = await csrf(page);
  const res = await page.request.post('sales/save', {
    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
    form: saleForm(token, typeId, kg, rate, at, sourceUnitId),
  });
  return { status: res.status(), json: await res.json().catch(() => ({})), conflict: res.headers()['x-lpg-conflict'] || '' };
}

/** Filled gas KG of one cylinder type offered on the POS at the current System Date. */
async function typeKg(page, typeId) {
  await page.goto('sales', { waitUntil: 'load' });
  // eslint-disable-next-line no-undef
  return page.evaluate(id => ((typeof filledUnits === 'object' && filledUnits ? filledUnits[id] : null) || [])
    .reduce((s, u) => s + Number(u.gas_weight_kg || 0), 0), String(typeId));
}

/** Voids a sale through the normal form post; returns after the page reloads. */
async function voidSale(page, id, reason) {
  await page.goto('sales', { waitUntil: 'load' });
  const token = await csrf(page);
  await page.evaluate(({ id, token, reason }) => {
    const f = document.createElement('form');
    f.method = 'post'; f.action = 'sales/void/' + id;
    f.innerHTML = `<input name="csrf_test_name" value="${token}"><input name="void_reason" value="${reason}">`;
    document.body.appendChild(f); f.submit();
  }, { id, token, reason });
  await page.waitForLoadState('load');
}

/**
 * Shop Settings -> POS: Individual Cylinder Tracking and "select the source filled cylinder" (needs tracking).
 * applyTracking(page, null) only reads; with { tracking, source } it saves them. Returns the values before.
 */
async function applyTracking(page, want) {
  await page.goto('shop-settings', { waitUntil: 'load' });
  await page.click('button[data-bs-target="#pos"]');
  const tracking = page.locator('#individualCylinderTracking');
  const source = page.locator('#allowPosSourceCylinderSelection');
  const was = { tracking: await tracking.isChecked(), source: await source.isChecked() };
  if (want && (want.tracking !== was.tracking || want.source !== was.source)) {
    await tracking.setChecked(want.tracking);
    await source.evaluate((el, v) => { el.disabled = false; el.checked = v; }, want.source && want.tracking);
    await Promise.all([page.waitForLoadState('load'), page.getByRole('button', { name: 'Save Shop Settings' }).click()]);
    await expect(page.locator('.alert-success')).toContainText('saved');
  }
  return was;
}

async function closeOpenCash(page) {
  await page.goto('cash', { waitUntil: 'load' });
  const close = page.locator('form[action$="cash/close"]');
  if (await close.count()) {
    await close.locator('input[name="counted_cash"]').fill('0');
    await Promise.all([page.waitForLoadState('load'), close.locator('button').first().click()]);
  }
}

async function openCash(page) {
  await page.goto('cash', { waitUntil: 'load' });
  const open = page.locator('form[action$="cash/open"] button');
  if (await open.count()) { await Promise.all([page.waitForLoadState('load'), open.first().click()]); }
}

/** Shop Settings -> Cash -> One counter session per day. */
async function setCashPerDay(page, on) {
  await page.goto('shop-settings', { waitUntil: 'load' });
  await page.click('button[data-bs-target="#cash"]');
  await page.setChecked('#cashSessionPerDay', on);
  await Promise.all([page.waitForLoadState('load'), page.getByRole('button', { name: 'Save Shop Settings' }).click()]);
  await expect(page.locator('.alert-success')).toContainText('saved');
}

/**
 * Shop Settings -> POS -> "Allow user to select the source filled cylinder on POS". The cases post gas sales with
 * automatic allocation (no source cylinder), so it must be off while they run. Returns the previous value.
 */
async function setSourceSelection(page, on) {
  await page.goto('shop-settings', { waitUntil: 'load' });
  await page.click('button[data-bs-target="#pos"]');
  const box = page.locator('#allowPosSourceCylinderSelection');
  const was = await box.isChecked();
  if (was !== on && !(on && await box.isDisabled())) {
    await box.setChecked(on);
    await Promise.all([page.waitForLoadState('load'), page.getByRole('button', { name: 'Save Shop Settings' }).click()]);
    await expect(page.locator('.alert-success')).toContainText('saved');
  }
  return was;
}
let sourceSelectionWas = false;

test.afterAll(async ({ browser }) => {
  const page = await browser.newPage();
  try { await login(page); await setSystemDate(page, null); } catch { /* best effort */ }
  try { if (sourceSelectionWas) await setSourceSelection(page, true); } catch { /* best effort */ }
  await page.close();
});

// Every case leaves the branch on today with no open counter session, so later cases and other specs
// never meet a back-dated session (the one-session-per-date rule would refuse their cash).
test.afterEach(async ({ page }) => {
  try { await setSystemDate(page, null); await closeOpenCash(page); } catch { /* best effort */ }
});

test('SD-00 setup: filled stock that existed before the back date', async ({ page }) => {
  // Opening stock dated ten days ago, so cylinders are free on the back date (SD-06, SD-07, SD-08).
  await login(page);
  await setSystemDate(page, null);
  // The cases sell gas with automatic allocation: source cylinder selection off (restored in afterAll).
  sourceSelectionWas = await setSourceSelection(page, false);
  const d = new Date(today.getTime() - 10 * 86400000);
  await page.goto('inventory/opening', { waitUntil: 'load' });
  await page.locator('button[onclick="prepareAdd()"]').click();
  await page.fill('#inventoryDate', iso(d));
  await page.selectOption('#cylinderTypeId', { index: 1 });
  await page.fill('#quantity', '3');
  await page.fill('#actualGasWeight', '11.8');
  if (await page.locator('#cylinderCost').count()) await page.fill('#cylinderCost', '4000');
  await Promise.all([page.waitForLoadState('load'), page.getByRole('button', { name: 'Save Opening Inventory' }).click()]);
  // A re-run on the same day finds the entry of the first run: that stock is already there.
  const err = (await page.locator('.alert-danger').allInnerTexts()).join(' ');
  expect(err === '' || err.includes('already exists'), err).toBe(true);
});

test('SD-01 top bar shows the System Date after the branch switch, today by default', async ({ page }) => {
  await login(page);
  await setSystemDate(page, null);
  const box = page.locator('#systemDateBox');
  await expect(box).toBeVisible();
  await expect(box).toHaveAttribute('data-state', 'today');
  await expect(page.locator('#systemDateLabel')).toHaveText(dmy(today));
  await expect(page.locator('#systemDateNotice')).toHaveCount(0);
  // Placed after the branch switch in the top bar.
  const order = await page.evaluate(() => {
    const bar = document.querySelector('.topbar');
    const b = bar.querySelector('#branchSwitch') || bar.querySelector('.dropdown, span.small');
    const s = bar.querySelector('#systemDateBox');
    return b && s ? (b.compareDocumentPosition(s) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0 : false;
  });
  expect(order).toBeTruthy();
});

test('SD-02 a back date is highlighted, shown on every page and kept until changed', async ({ page }) => {
  await login(page);
  await setSystemDate(page, back);
  await expect(page.locator('#systemDateBox')).toHaveAttribute('data-state', 'past');
  await expect(page.locator('#systemDateBadge')).toHaveText('Back-dated');
  await expect(page.locator('#systemDateNotice')).toContainText(dmy(back));
  for (const path of ['sales', 'purchases', 'cash', 'inventory', 'reports']) {
    await page.goto(path, { waitUntil: 'load' });
    await expect(page.locator('#systemDateLabel')).toHaveText(dmy(back));
  }
  // Sign out and in again: the date stays.
  await page.goto('logout');
  await login(page);
  await expect(page.locator('#systemDateLabel')).toHaveText(dmy(back));
});

test('SD-03 a future date is allowed and labelled Future', async ({ page }) => {
  await login(page);
  const future = new Date(today.getTime() + 2 * 86400000);
  await setSystemDate(page, future);
  await expect(page.locator('#systemDateBox')).toHaveAttribute('data-state', 'future');
  await expect(page.locator('#systemDateBadge')).toHaveText('Future');
  await setSystemDate(page, null);
  await expect(page.locator('#systemDateBox')).toHaveAttribute('data-state', 'today');
});

test('SD-04 screens open on the System Date (POS time, purchase date, receipt date, sale history)', async ({ page }) => {
  await login(page);
  await setSystemDate(page, back);
  await page.goto('sales', { waitUntil: 'load' });
  await expect(page.locator('input[name="transaction_at"]')).toHaveValue(new RegExp('^' + iso(back) + 'T'));
  await page.goto('purchases', { waitUntil: 'load' });
  await expect(page.locator('#purchaseDate')).toHaveValue(new RegExp('^' + iso(back) + 'T'));
  await page.goto('receipts', { waitUntil: 'load' });
  await expect(page.locator('#receiveDate')).toHaveValue(iso(back));
  await page.goto('sales/history', { waitUntil: 'load' });
  await expect(page.locator('#historyFrom')).toHaveValue(iso(back));
  await expect(page.locator('#historyTo')).toHaveValue(iso(back));
});

test('SD-05 counter cash: one session per System Date, cash of another date is refused with a popup', async ({ page }) => {
  test.setTimeout(300_000); // two Shop Settings saves, two date changes, cash open / close and a popup
  await login(page);
  await setCashPerDay(page, true); // the per-day rule is a Shop Setting, off by default
  await setSystemDate(page, null);
  await closeOpenCash(page);
  await openCash(page); // session of today
  await setSystemDate(page, back);
  // A manual cash entry on the back date must not go into today's session.
  await page.goto('cash', { waitUntil: 'load' });
  const move = page.locator('form[action$="cash/move"]');
  await move.locator('input[name="amount"]').fill('10');
  await Promise.all([page.waitForLoadState('load'), move.locator('button').first().click()]);
  const modal = page.locator('#lpgConflictModal');
  await expect(modal).toBeVisible();
  await expect(modal).toContainText('Each counter session belongs to one date');
  await expect(modal).toContainText('What you can do');
  await expect(modal.getByRole('link', { name: 'Go to Counter Cash' })).toBeVisible();
  await expect(modal.getByRole('button', { name: /Change System Date to/ })).toBeVisible();
  // The popup's fix: go back to the session's date.
  // The button saves the date, then reloads the page: wait for that reload.
  await Promise.all([page.waitForEvent('load', { timeout: 60_000 }), modal.getByRole('button', { name: /Change System Date to/ }).click()]);
  await expect(page.locator('#systemDateBox')).toHaveAttribute('data-state', 'today');
  await setCashPerDay(page, false); // back to the default for the other cases
});

test('SD-06 a back-dated cash sale is dated the System Date and goes into that day\'s session', async ({ page }) => {
  await login(page);
  await setSystemDate(page, null);
  await closeOpenCash(page);
  await setSystemDate(page, back);
  await openCash(page);
  await page.goto('cash', { waitUntil: 'load' });
  await expect(page.locator('body')).toContainText(dmy(back).slice(0, 6)); // session opened on the back date
  const t = await stockedType(page);
  test.skip(!t, 'No filled stock that was free on the back date.');
  const r = await postWalkinGas(page, t[0], 1, 300, `${iso(back)}T${pad(today.getHours())}:${pad(today.getMinutes())}`);
  expect(r.json.success, JSON.stringify(r.json)).toBeTruthy();
  await page.goto(`sales/history?from=${iso(back)}&to=${iso(back)}`, { waitUntil: 'load' });
  await expect(page.locator('body')).toContainText(r.json.sale_no);
  await closeOpenCash(page);
});

test('SD-07 a posting before a later movement of the same cylinder is blocked with an explained popup', async ({ page }) => {
  // A cashier who picks the source cylinder by hand on a back date can choose one that a later sale already
  // used. The server refuses it with the System Date popup. (Until 2026-12-11 this case voided today's sale
  // from a back date; a void now puts the stock back at the sale's own time, so it no longer conflicts: SD-14.)
  test.setTimeout(300_000);
  page.on('dialog', d => d.accept());
  await login(page);
  await setSystemDate(page, null);
  await closeOpenCash(page);
  await openCash(page);
  const t = await stockedType(page);
  test.skip(!t, 'No filled stock.');
  // eslint-disable-next-line no-undef
  const unit = await page.evaluate(id => (filledUnits[id] || []).find(u => Number(u.gas_weight_kg) >= 2), String(t[0]));
  test.skip(!unit, 'Needs a filled cylinder with at least 2 KG.');
  const was = await applyTracking(page, { tracking: true, source: true });
  let sale = null;
  try {
    sale = await postWalkinGas(page, t[0], 1, 300, `${iso(today)}T${pad(today.getHours())}:${pad(today.getMinutes())}`, unit.id);
    expect(sale.json.success, JSON.stringify(sale.json)).toBeTruthy();
    await closeOpenCash(page);
    // Three days back, the same cylinder by hand: it was already used today.
    await setSystemDate(page, back);
    await openCash(page);
    await page.goto('sales', { waitUntil: 'load' });
    const token = await csrf(page);
    // fetch() from the page, so lpg-system-date.js shows the popup from the X-LPG-Conflict header.
    await page.evaluate(form => fetch('sales/save', { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, body: new URLSearchParams(form) }),
      saleForm(token, t[0], 1, 300, `${iso(back)}T10:00`, unit.id));
    const modal = page.locator('#lpgConflictModal');
    await expect(modal).toBeVisible();
    await expect(modal).toContainText('Why it was blocked');
    await expect(modal).toContainText('already used after ' + dmy(back));
    await expect(modal).toContainText(sale.json.sale_no);
    await expect(modal).toContainText('What you can do');
    await expect(modal).toContainText('Use another cylinder');
    // Fix offered in the popup: move the System Date to the later transaction's date.
    // The button saves the date, then reloads the page: wait for that reload.
    await Promise.all([page.waitForEvent('load', { timeout: 60_000 }), modal.getByRole('button', { name: /Change System Date to/ }).click()]);
    await expect(page.locator('#systemDateLabel')).toHaveText(dmy(today));
    await closeOpenCash(page);
  } finally {
    await applyTracking(page, was);
    if (sale && sale.json.id) { await setSystemDate(page, null); await voidSale(page, sale.json.id, 'SD-07 cleanup'); }
  }
});

test('SD-14 a void puts the stock back at the sale date, so the sale can be entered again on that date', async ({ page }) => {
  // Owner decision 2026-12-11 (Attock, S20261108-00004): a sale of 08-Nov voided while the System Date was
  // 11-Nov put the gas back only from 11-Nov, so the corrected sale could not be entered on 08-Nov.
  // A void now reverses the stock and cash at the sale's own time when its cylinders did not move later.
  test.setTimeout(300_000);
  page.on('dialog', d => d.accept());
  await login(page);
  await setSystemDate(page, null);
  await closeOpenCash(page);
  await setSystemDate(page, back);
  await openCash(page);
  const t = await stockedType(page);
  test.skip(!t, 'No filled stock free on the back date.');
  const [typeId, kg] = t;
  const all = Number(kg.toFixed(3));
  // Sell all gas of that type on the back date.
  const first = await postWalkinGas(page, typeId, all, 300, `${iso(back)}T10:00`);
  expect(first.json.success, JSON.stringify(first.json)).toBeTruthy();
  expect(Number((await typeKg(page, typeId)).toFixed(3))).toBe(0);
  await closeOpenCash(page);

  // Void it from today's System Date.
  await setSystemDate(page, null);
  await voidSale(page, first.json.id, 'SD-14 wrong rate');
  await expect(page.locator('#lpgConflictModal')).toHaveCount(0);
  await expect(page.locator('.alert-success').filter({ hasText: 'voided successfully' })).toHaveCount(1);

  // Back on the sale date: the gas is there again and the corrected sale goes through.
  await setSystemDate(page, back);
  await openCash(page);
  expect(Number((await typeKg(page, typeId)).toFixed(3))).toBe(all);
  const again = await postWalkinGas(page, typeId, all, 310, `${iso(back)}T10:05`);
  expect(again.conflict, 'no System Date conflict').toBe('');
  expect(again.json.success, JSON.stringify(again.json)).toBeTruthy();

  // Clean up on the same date: void the re-entered sale, the gas is back.
  await voidSale(page, again.json.id, 'SD-14 cleanup');
  await expect(page.locator('.alert-success').filter({ hasText: 'voided successfully' })).toHaveCount(1);
  expect(Number((await typeKg(page, typeId)).toFixed(3))).toBe(all);
  await closeOpenCash(page);
});

test('SD-08 the POS only offers stock that was free on the System Date', async ({ page }) => {
  await login(page);
  await setSystemDate(page, null);
  const now = await stockedType(page);
  test.skip(!now, 'No filled stock.');
  // Far back, before any stock existed: nothing is offered.
  await setSystemDate(page, new Date(2000, 0, 3));
  const then = await stockedType(page);
  expect(then).toBeNull();
  await setSystemDate(page, null);
});

test('SD-12 back date: stock is checked by date, not time, so a cylinder moved later that day is still usable', async ({ page }) => {
  // Owner decision 2026-12-01: on a back-dated System Date stock is validated by date only. A 17:00 sale may
  // use a cylinder that an 18:00 entry of the same day already moved (the owner's example: stock received at
  // 6 PM, sale entered at 5 PM). Any time of the back date is allowed, even later than the real clock.
  // Before the change the cylinder was hidden from the 17:00 allocation and the sale failed for lack of stock.
  test.setTimeout(300_000);
  page.on('dialog', d => d.accept());
  await login(page);
  await setSystemDate(page, null);
  await closeOpenCash(page);
  await setSystemDate(page, back);
  await openCash(page);
  const t = await stockedType(page);
  test.skip(!t || t[1] < 2, 'Needs at least 2 KG of filled stock free on the back date.');
  const [typeId, kg] = t;

  // 1 KG at 18:00 on the back date (allowed even when the real clock is earlier than 18:00).
  const late = await postWalkinGas(page, typeId, 1, 300, `${iso(back)}T18:00`);
  expect(late.json.success, JSON.stringify(late.json)).toBeTruthy();

  // The POS offers every KG left, including what is left in the cylinder that sale used.
  const after = await stockedType(page);
  expect(after && after[0] === typeId ? Number(after[1].toFixed(3)) : -1).toBe(Number((kg - 1).toFixed(3)));

  // Selling all of it at 17:00 the same day must use that cylinder too: allowed, no conflict popup.
  const rest = Number((kg - 1).toFixed(3));
  const early = await postWalkinGas(page, typeId, rest, 300, `${iso(back)}T17:00`);
  expect(early.conflict, 'no System Date conflict').toBe('');
  expect(early.json.success, JSON.stringify(early.json)).toBeTruthy();

  // Put the stock back: void the 17:00 sale, then the 18:00 one (same back date, so no conflict).
  for (const id of [early.json.id, late.json.id]) {
    const token = await csrf(page);
    await page.evaluate(({ id, token }) => {
      const f = document.createElement('form');
      f.method = 'post'; f.action = 'sales/void/' + id;
      f.innerHTML = `<input name="csrf_test_name" value="${token}"><input name="void_reason" value="SD-12 cleanup">`;
      document.body.appendChild(f); f.submit();
    }, { id, token });
    await page.waitForLoadState('load');
    await expect(page.locator('#lpgConflictModal')).toHaveCount(0);
    await expect(page.locator('.alert-success').filter({ hasText: 'voided successfully' })).toHaveCount(1);
  }
  const restored = await stockedType(page);
  expect(restored && restored[0] === typeId ? Number(restored[1].toFixed(3)) : -1).toBe(Number(kg.toFixed(3)));
});

test('SD-13 today keeps the time check: an earlier time today cannot use a cylinder moved later today', async ({ page }) => {
  // Only back-dated transactions ignore the clock time (owner decision 2026-12-01).
  test.setTimeout(300_000);
  page.on('dialog', d => d.accept());
  await login(page);
  await setSystemDate(page, null);
  await closeOpenCash(page);
  await openCash(page);
  const t = await stockedType(page);
  const clock = new Date();
  test.skip(!t || t[1] < 2 || clock.getHours() < 1, 'Needs 2 KG of filled stock and a clock after 01:00.');
  const [typeId, kg] = t;
  const first = await postWalkinGas(page, typeId, 1, 300, `${iso(clock)}T${pad(clock.getHours())}:${pad(clock.getMinutes())}`);
  expect(first.json.success, JSON.stringify(first.json)).toBeTruthy();
  // All the KG left, at 00:01 today: it needs the cylinder the first sale moved later today, so it is refused.
  const early = await postWalkinGas(page, typeId, Number((kg - 1).toFixed(3)), 300, `${iso(clock)}T00:01`);
  expect(early.json.success, 'an earlier time today must not use a cylinder moved later today').toBeFalsy();
  // Clean up: void the first sale.
  const token = await csrf(page);
  await page.evaluate(({ id, token }) => {
    const f = document.createElement('form');
    f.method = 'post'; f.action = 'sales/void/' + id;
    f.innerHTML = `<input name="csrf_test_name" value="${token}"><input name="void_reason" value="SD-13 cleanup">`;
    document.body.appendChild(f); f.submit();
  }, { id: first.json.id, token });
  await page.waitForLoadState('load');
  await expect(page.locator('.alert-success').filter({ hasText: 'voided successfully' })).toHaveCount(1);
});

test('SD-09 each branch has its own System Date', async ({ page }) => {
  await login(page);
  const branches = await page.locator('.dropdown-menu button.dropdown-item').count();
  test.skip(branches < 2, 'Only one branch.');
  await setSystemDate(page, back);
  const first = (await page.locator('#branchSwitch').innerText()).trim();
  await page.locator('#branchSwitch').click();
  await Promise.all([page.waitForLoadState('load'), page.locator('.dropdown-menu button.dropdown-item:not([disabled])').first().click()]);
  await expect(page.locator('#systemDateBox')).toHaveAttribute('data-state', 'today');
  await page.locator('#branchSwitch').click();
  await Promise.all([page.waitForLoadState('load'), page.locator('.dropdown-menu button.dropdown-item', { hasText: first }).first().click()]);
  await expect(page.locator('#systemDateLabel')).toHaveText(dmy(back));
  await setSystemDate(page, null);
});

test('SD-11 default: a counter session stays open across dates and takes back-dated cash', async ({ page }) => {
  test.setTimeout(300_000);
  await login(page);
  await setCashPerDay(page, false);
  await setSystemDate(page, null);
  await closeOpenCash(page);
  await openCash(page); // session of today
  await setSystemDate(page, back);
  // A cash entry on the back date goes into the open session, dated the back date.
  await page.goto('cash', { waitUntil: 'load' });
  const move = page.locator('form[action$="cash/move"]');
  await move.locator('input[name="amount"]').fill('10');
  await Promise.all([page.waitForLoadState('load'), move.locator('button').first().click()]);
  await expect(page.locator('#lpgConflictModal')).toHaveCount(0);
  await expect(page.locator('.alert-success').filter({ hasText: 'Cash movement posted' })).toHaveCount(1);
  await page.goto(`cash/history?from=${iso(back)}&to=${iso(back)}`, { waitUntil: 'load' });
  await expect(page.locator('body')).toContainText(iso(back));
});

test('SD-10 every System Date change is in the audit log', async ({ page }) => {
  await login(page);
  await setSystemDate(page, back);
  await setSystemDate(page, null);
  await page.goto('audit', { waitUntil: 'load' });
  // The log is a paged table, oldest first: search it, so a long log on a used database still finds the entry.
  const search = page.locator('.dataTables_filter input, .dt-search input').first();
  if (await search.count()) await search.fill('SYSTEM_DATE_CHANGE');
  await expect(page.locator('body')).toContainText('SYSTEM_DATE_CHANGE');
});
