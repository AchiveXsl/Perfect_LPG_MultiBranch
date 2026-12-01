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
