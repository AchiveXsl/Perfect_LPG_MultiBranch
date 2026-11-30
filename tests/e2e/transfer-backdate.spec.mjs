// Stock transfer on a back-dated System Date (owner decision 2026-11-30, option A).
// On a back-dated System Date any time of that day is allowed, so a transfer dispatched late on the back date
// (here 23:30) can be received on the same back date even when the real clock is earlier.
// Before the fix the receive form showed "Minimum date must come before Maximum date".
//
// Run: npx playwright test tests/e2e/transfer-backdate.spec.mjs --headed
// Needs admin / admin123, the Head Office card MAIN and a second active branch.
// Data: one transfer of one cylinder, received. Both System Dates are set back to today afterwards.
import { test, expect } from '@playwright/test';

const iso = d => { const p = n => String(n).padStart(2, '0'); return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`; };
const back = (() => { const d = new Date(); d.setDate(d.getDate() - 3); return d; })();

async function enterHo(page) {
  await page.goto('login', { waitUntil: 'load' });
  await page.fill('input[name="login"]', 'admin');
  await page.fill('input[name="password"]', 'admin123');
  await Promise.all([page.waitForLoadState('load'), page.click('form:has(input[name="login"]) button[type="submit"]')]);
  if (page.url().includes('branches/select')) {
    await Promise.all([page.waitForLoadState('load'), page.locator('[data-testid="branch-card-MAIN"]').click()]);
  }
}

async function switchBranch(page, name) {
  await page.locator('#branchSwitch').click();
  await page.locator('.dropdown-menu button.dropdown-item', { hasText: name }).click();
  await page.waitForLoadState('load');
  await expect(page.locator('#branchSwitch')).toContainText(name);
}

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

const alertText = async page => (await page.locator('.alert-success, .alert-danger').allInnerTexts()).join(' | ');

test('TB-01 back-dated transfer dispatched at 23:30 is received on the same back date', async ({ page }) => {
  test.setTimeout(300_000);
  page.on('dialog', d => d.accept());
  await enterHo(page);
  const hoName = (await page.locator('#branchSwitch').innerText()).trim();
  await setSystemDate(page, back);

  // Dispatch one cylinder (empty if any, else filled) to the first other branch at 23:30 on the back date.
  await page.goto('stock-transfers/new', { waitUntil: 'load' });
  await expect(page.locator('#transferDate')).toHaveAttribute('max', `${iso(back)}T23:59`);
  // The hint names the back date's last minute, not "now".
  await expect(page.locator('#transferDate + .form-text')).toContainText(' 23:59. Not before the cylinders');
  const to = page.locator('select[name="to_location_id"]');
  const toName = (await to.locator('option:not([value=""])').first().innerText()).trim();
  await to.selectOption({ label: toName });
  let picked = false, pickedName = '';
  for (const kind of ['empty', 'filled']) {
    const inputs = page.locator(`input[name$="[${kind}]"]`);
    for (let i = 0; i < await inputs.count() && !picked; i++) {
      if (Number(await inputs.nth(i).getAttribute('max')) > 0) {
        await inputs.nth(i).fill('1'); picked = true; pickedName = await inputs.nth(i).getAttribute('name');
      }
    }
    if (picked) break;
  }
  expect(picked, 'a cylinder at the Head Office to transfer').toBe(true);
  await page.fill('#transferDate', `${iso(back)}T23:30`);
  await page.locator('#transferForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('dispatched');
  const transferUrl = page.url();

  // Receive at the other branch, also on the back date: min <= max, default is valid, and it saves.
  await switchBranch(page, toName);
  await setSystemDate(page, back);
  await page.goto(transferUrl, { waitUntil: 'load' });
  const rd = page.locator('#receiveDate');
  const [min, max, value] = [await rd.getAttribute('min'), await rd.getAttribute('max'), await rd.inputValue()];
  expect(min).toBe(`${iso(back)}T23:30`);
  expect(max).toBe(`${iso(back)}T23:59`);
  expect(value >= min && value <= max, `default ${value} within ${min}..${max}`).toBe(true);
  await page.locator('#receiveForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('received');
  await expect(page.locator('body')).toContainText(`${back.getDate().toString().padStart(2, '0')} `);

  // Sending all cylinders of that type back at 23:00, before the one just received (23:30) arrived:
  // the automatic pick only takes cylinders free at 23:00, so it is short by that one and says so. Nothing is posted.
  await page.goto('stock-transfers/new', { waitUntil: 'load' });
  const hoValue = await page.locator('select[name="to_location_id"] option', { hasText: hoName }).first().getAttribute('value');
  await page.locator('select[name="to_location_id"]').selectOption(hoValue);
  const all = page.locator(`input[name="${pickedName}"]`);
  const countOnBack = Number(await all.getAttribute('max'));
  await all.fill(String(countOnBack));
  await page.fill('#transferDate', `${iso(back)}T23:00`);
  await page.locator('#transferForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toMatch(/are in stock on \d{2} \w{3} \d{4} 23:00; \d+ requested\. Cylinders moved after that time cannot be sent on that date\./);

  // A day earlier, the screen does not count the cylinder that only arrived on the back date.
  const dayBefore = new Date(back); dayBefore.setDate(dayBefore.getDate() - 1);
  await setSystemDate(page, dayBefore);
  await page.goto('stock-transfers/new', { waitUntil: 'load' });
  const countDayBefore = Number(await page.locator(`input[name="${pickedName}"]`).getAttribute('max'));
  expect(countDayBefore, 'cylinders counted the day before').toBeLessThan(countOnBack);

  // Put both branches back on today.
  await setSystemDate(page, null);
  await switchBranch(page, hoName);
  await setSystemDate(page, null);
});

test('TB-02 receiving branch on a date before the dispatch: clear message, Confirm Receipt disabled', async ({ page }) => {
  test.setTimeout(300_000);
  page.on('dialog', d => d.accept());
  await enterHo(page);
  const hoName = (await page.locator('#branchSwitch').innerText()).trim();
  await setSystemDate(page, back);
  await page.goto('stock-transfers/new', { waitUntil: 'load' });
  const to = page.locator('select[name="to_location_id"]');
  const toName = (await to.locator('option:not([value=""])').first().innerText()).trim();
  await to.selectOption({ label: toName });
  let picked = false;
  for (const kind of ['empty', 'filled']) {
    const inputs = page.locator(`input[name$="[${kind}]"]`);
    for (let i = 0; i < await inputs.count() && !picked; i++) {
      if (Number(await inputs.nth(i).getAttribute('max')) > 0) { await inputs.nth(i).fill('1'); picked = true; }
    }
    if (picked) break;
  }
  expect(picked, 'a cylinder at the Head Office to transfer').toBe(true);
  await page.fill('#transferDate', `${iso(back)}T10:00`);
  await page.locator('#transferForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('dispatched');
  const transferUrl = page.url();

  // The receiving branch is one day before the dispatch.
  const dayBefore = new Date(back); dayBefore.setDate(dayBefore.getDate() - 1);
  await switchBranch(page, toName);
  await setSystemDate(page, dayBefore);
  await page.goto(transferUrl, { waitUntil: 'load' });
  await expect(page.locator('#receiveTooEarly')).toContainText('Change the System Date to');
  await expect(page.locator('#receiveForm button[type="submit"]')).toBeDisabled();

  // On the dispatch date it can be received.
  await setSystemDate(page, back);
  await page.goto(transferUrl, { waitUntil: 'load' });
  await expect(page.locator('#receiveTooEarly')).toHaveCount(0);
  // A time before the dispatch (10:00), sent past the browser check: the server says why.
  await page.locator('#receiveDate').evaluate((el, v) => { el.removeAttribute('min'); el.value = v; }, `${iso(back)}T09:00`);
  await page.locator('#receiveForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain(`10:00: the transfer was dispatched then. Choose that time or later.`);
  await page.goto(transferUrl, { waitUntil: 'load' });
  await page.locator('#receiveForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('received');

  await setSystemDate(page, null);
  await switchBranch(page, hoName);
  await setSystemDate(page, null);
});
