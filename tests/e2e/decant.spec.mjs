// Gas Decanting by type and count, gas lost and void (owner decision 2026-12-01).
// Run: npx playwright test tests/e2e/decant.spec.mjs --workers=1
// Needs admin / admin123, the Head Office card MAIN with at least one filled cylinder and one cylinder with room.
// Data: DC-01 saves one decanting (1 KG + 0.2 KG lost) and voids it, so stock ends as it started.
import { test, expect } from '@playwright/test';

async function enterHo(page) {
  await page.goto('login', { waitUntil: 'load' });
  await page.fill('input[name="login"]', 'admin');
  await page.fill('input[name="password"]', 'admin123');
  await Promise.all([page.waitForLoadState('load'), page.click('form:has(input[name="login"]) button[type="submit"]')]);
  if (page.url().includes('branches/select')) {
    await Promise.all([page.waitForLoadState('load'), page.locator('[data-testid="branch-card-MAIN"]').click()]);
  }
  // Work on today: follow today if a back date was left set.
  await page.locator('#systemDateButton').click();
  await page.locator('#systemDateFollow').check();
  await Promise.all([page.waitForLoadState('load'), page.locator('#systemDateSave').click()]);
}

const alertText = async page => (await page.locator('.alert-success, .alert-danger').allInnerTexts()).join(' | ');

// One source row (first type, qty 1) and one target row (first type, KG each), loss total.
async function fill(page, { kgEach, loss = '0', reason = '' }) {
  await page.goto('inventory/decant', { waitUntil: 'load' });
  const src = page.locator('#dcSources .dc-row').first();
  await src.locator('.dc-type').selectOption({ index: 1 });
  await src.locator('.dc-qty').fill('1');
  const tgt = page.locator('#dcTargets .dc-row').first();
  await tgt.locator('.dc-type').selectOption({ index: 1 });
  await tgt.locator('.dc-qty').fill('1');
  await tgt.locator('input.dc-fill[value="kg"]').check();
  await tgt.locator('.dc-kg').fill(kgEach);
  await page.fill('#dcLoss', loss);
  await page.fill('#dcLossReason', reason);
}

test('DC-01 type + count with gas lost: check panel, save, then void restores the source', async ({ page }) => {
  test.setTimeout(240_000);
  page.on('dialog', d => d.accept());
  await enterHo(page);
  await fill(page, { kgEach: '1', loss: '0.2', reason: 'DC-01 normal decanting loss' });
  await expect(page.locator('#dcBalance')).toHaveText('Sources give 1.200 KG = 1.000 into cylinders + 0.200 lost', { timeout: 15000 });
  await expect(page.locator('#decantSave')).toBeEnabled();
  const srcRow = page.locator('#dcPreview table').first().locator('tbody tr').first();
  const srcCode = (await srcRow.locator('td').nth(0).innerText()).trim();
  const srcBefore = (await srcRow.locator('td').nth(2).innerText()).trim();

  await page.locator('#decantSave').click();
  await page.waitForLoadState('load');
  const msg = await alertText(page);
  expect(msg).toMatch(/Decanting DC\S+ saved: 1\.000 KG into 1 cylinder\(s\) from 1 cylinder\(s\), 0\.200 KG lost\./);
  const no = msg.match(/Decanting (DC\S+) saved/)[1];
  const row = page.locator(`#dcRecent tr[data-no="${no}"]`);
  await expect(row).toContainText('0.200');
  await expect(row).toContainText(srcCode);

  // Void: everything back, the same source shows its old gas again.
  await row.locator('.dc-void-btn').click();
  await page.fill('#dcVoidReason', 'DC-01 test void');
  await page.locator('#dcVoidConfirm').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain(`Decanting ${no} voided.`);
  await expect(page.locator(`#dcRecent tr[data-no="${no}"]`)).toContainText('Voided');
  await expect(page.locator(`#dcRecent tr[data-no="${no}"] .dc-void-btn`)).toHaveCount(0);

  await fill(page, { kgEach: '1' });
  const again = page.locator('#dcPreview table').first().locator('tbody tr').first();
  await expect(again.locator('td').nth(0)).toHaveText(srcCode, { timeout: 15000 });
  await expect(again.locator('td').nth(2)).toHaveText(srcBefore);
});

test('DC-02 refusals: no reason for a loss, not enough source gas, no room', async ({ page }) => {
  test.setTimeout(240_000);
  await enterHo(page);

  await fill(page, { kgEach: '1', loss: '0.1' });
  await expect(page.locator('.dc-error')).toContainText('Enter the reason for the gas lost.', { timeout: 15000 });
  await expect(page.locator('#decantSave')).toBeDisabled();

  await fill(page, { kgEach: '1', loss: '100000', reason: 'DC-02' });
  await expect(page.locator('.dc-error').first()).toContainText('The source cylinders hold', { timeout: 15000 });
  await expect(page.locator('#decantSave')).toBeDisabled();

  await fill(page, { kgEach: '99999' });
  await expect(page.locator('.dc-error').first()).toContainText('cylinder(s) can take 99,999.000 KG; 1 requested.', { timeout: 15000 });
  await expect(page.locator('#decantSave')).toBeDisabled();
});

test('DC-03 a loss above 3% of the gas moved warns but can still be saved', async ({ page }) => {
  test.setTimeout(240_000);
  await enterHo(page);
  await fill(page, { kgEach: '1', loss: '0.5', reason: 'DC-03' });
  await expect(page.locator('.dc-warning').first()).toContainText('is 50.0% of the gas moved', { timeout: 15000 });
  await expect(page.locator('#decantSave')).toBeEnabled();
});

// Production 2026-12-01: on a back-dated System Date the screen used the date + the current clock time, so a
// cylinder moved later that day (here back in stock at 23:50) was hidden ("no filled cylinder"). It must use the
// end of the back date, and a decanting saved there is dated on that day.
test('DC-04 back-dated System Date lists cylinders moved later that day and saves on that day', async ({ page }) => {
  test.setTimeout(300_000);
  page.on('dialog', d => d.accept());
  await enterHo(page);
  const back = new Date(); back.setDate(back.getDate() - 2);
  const p = n => String(n).padStart(2, '0');
  const isoBack = `${back.getFullYear()}-${p(back.getMonth() + 1)}-${p(back.getDate())}`;
  const dayLabel = `${p(back.getDate())} ${back.toLocaleString('en-GB', { month: 'short' })} ${back.getFullYear()}`;
  const setDate = async value => {
    await page.locator('#systemDateButton').click();
    if (value === null) { await page.locator('#systemDateFollow').check(); }
    else { await page.locator('#systemDateInput').fill(value); await page.locator('#systemDateFollow').uncheck(); }
    await Promise.all([page.waitForLoadState('load'), page.locator('#systemDateSave').click()]);
  };
  await setDate(isoBack);

  // Send one filled cylinder at 23:50 on the back date and cancel it (back in stock from 23:50).
  let code = null;
  for (let i = 0; i < 15 && !code; i++) {
    await page.goto('stock-transfers/new', { waitUntil: 'load' });
    const to = page.locator('select[name="to_location_id"]');
    await to.selectOption({ label: (await to.locator('option:not([value=""])').first().innerText()).trim() });
    const box = page.locator('input.pick-unit').nth(i);
    if (await box.count() === 0) break;
    await box.evaluate(el => { el.closest('tr.collapse')?.classList.add('show'); });
    await box.check();
    const c = (await box.locator('xpath=..').innerText()).split('·')[0].trim();
    await page.fill('#transferDate', `${isoBack}T23:50`);
    await page.locator('#transferForm button[type="submit"]').click();
    await page.waitForLoadState('load');
    if ((await alertText(page)).includes('dispatched')) code = c;
  }
  expect(code, 'a filled cylinder free at 23:50 on the back date').not.toBeNull();
  await page.locator('#cancelTransferBtn').click();
  await page.fill('#cancelReason', 'DC-04 setup');
  await page.locator('#cancelTransferConfirm').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain(`from ${dayLabel} 23:50`);

  // The decanting screen offers that cylinder.
  await page.goto('inventory/decant', { waitUntil: 'load' });
  await expect(page.locator('.alert-info', { hasText: 'There is no filled cylinder' })).toHaveCount(0);
  expect(await page.content(), `${code} offered as a source`).toContain(`"code":"${code}"`);

  // A decanting saved on the back date is dated on that day, then voided.
  await fill(page, { kgEach: '1' });
  await expect(page.locator('#decantSave')).toBeEnabled({ timeout: 15000 });
  await page.locator('#decantSave').click();
  await page.waitForLoadState('load');
  const msg = await alertText(page);
  expect(msg).toMatch(/Decanting DC\S+ saved/);
  const no = msg.match(/Decanting (DC\S+) saved/)[1];
  const row = page.locator(`#dcRecent tr[data-no="${no}"]`);
  await expect(row.locator('td').nth(1)).toContainText(`${dayLabel} 23:59`);
  await row.locator('.dc-void-btn').click();
  await page.fill('#dcVoidReason', 'DC-04 cleanup');
  await page.locator('#dcVoidConfirm').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain(`Decanting ${no} voided.`);

  await setDate(null);
});
