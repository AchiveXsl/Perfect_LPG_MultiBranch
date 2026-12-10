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

  // Sending all cylinders of that type back at 23:00, before the one just received (23:30) was moved.
  // Stock is checked by date, not time (owner decision 2026-12-01): same date, so it is accepted and
  // recorded at 23:30, right after the receipt. Then cancel it (default = its dispatch time) to clean up.
  await page.goto('stock-transfers/new', { waitUntil: 'load' });
  const hoValue = await page.locator('select[name="to_location_id"] option', { hasText: hoName }).first().getAttribute('value');
  await page.locator('select[name="to_location_id"]').selectOption(hoValue);
  const all = page.locator(`input[name="${pickedName}"]`);
  await all.fill(await all.getAttribute('max'));
  await page.fill('#transferDate', `${iso(back)}T23:00`);
  await page.locator('#transferForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('dispatched');
  await page.locator('#cancelTransferBtn').click();
  await expect(page.locator('#cancelTransferModal')).toBeVisible();
  // The dispatch was recorded at the receipt time (23:30, or later if the real clock was past it), not 23:00.
  const sentAt = await page.locator('#cancelDate').inputValue();
  expect(sentAt.startsWith(`${iso(back)}T`) && sentAt >= `${iso(back)}T23:30`, `dispatch recorded at ${sentAt}`).toBe(true);
  await page.fill('#cancelReason', 'TB-01 cleanup');
  await page.locator('#cancelTransferConfirm').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('cancelled');

  // Put both branches back on today.
  await setSystemDate(page, null);
  await switchBranch(page, hoName);
  await setSystemDate(page, null);
});

test('TB-03 cancel defaults to the dispatch time, so the same cylinder can be sent again on the back date', async ({ page }) => {
  test.setTimeout(300_000);
  page.on('dialog', d => d.accept());
  await enterHo(page);
  const hoName = (await page.locator('#branchSwitch').innerText()).trim();
  const dayLabel = `${String(back.getDate()).padStart(2, '0')} ${back.toLocaleString('en-GB', { month: 'short' })} ${back.getFullYear()}`;

  // Pick one exact filled cylinder and send it on the back date at 23:40.
  const sendUnit = async (unitId, time, nth = 0) => {
    await page.goto('stock-transfers/new', { waitUntil: 'load' });
    const to = page.locator('select[name="to_location_id"]');
    const toName = (await to.locator('option:not([value=""])').first().innerText()).trim();
    await to.selectOption({ label: toName });
    const box = unitId ? page.locator(`input.pick-unit[value="${unitId}"]`) : page.locator('input.pick-unit').nth(nth);
    expect(await box.count(), 'a filled cylinder at the Head Office to transfer').toBeGreaterThan(0);
    await box.evaluate(el => { el.closest('tr.collapse')?.classList.add('show'); });
    await box.check();
    const id = await box.getAttribute('value');
    const code = (await box.locator('xpath=..').innerText()).split('·')[0].trim();
    await page.fill('#transferDate', `${iso(back)}T${time}`);
    await page.locator('#transferForm button[type="submit"]').click();
    await page.waitForLoadState('load');
    return { id, code, toName };
  };
  await setSystemDate(page, back);
  // A cylinder that last moved after 23:40 on the back date (e.g. bought later) is refused: try the next one.
  let first = null;
  for (let i = 0; i < 15 && !first; i++) {
    const sent = await sendUnit(null, '23:40', i);
    if ((await alertText(page)).includes('dispatched')) first = sent;
  }
  expect(first, 'a filled cylinder free at 23:40 on the back date').not.toBeNull();
  const firstUrl = page.url();

  // Cancel it later, with the System Date back on today: the popup offers the dispatch time.
  await setSystemDate(page, null);
  await page.goto(firstUrl, { waitUntil: 'load' });
  await page.locator('#cancelTransferBtn').click();
  await expect(page.locator('#cancelTransferModal')).toBeVisible();
  await expect(page.locator('#cancelDate')).toHaveValue(`${iso(back)}T23:40`);
  await page.fill('#cancelReason', 'TB-03 wrong entry');
  await page.locator('#cancelTransferConfirm').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain(`cancelled. The cylinders are back in this branch's stock from ${dayLabel} 23:40`);

  // Same cylinder again on the back date, after the original dispatch time: accepted.
  await setSystemDate(page, back);
  await sendUnit(first.id, '23:45');
  expect(await alertText(page), `${first.code} can be sent again on ${dayLabel}`).toContain('dispatched');
  // Clean up: cancel this one too (default = its dispatch time).
  await page.locator('#cancelTransferBtn').click();
  await page.fill('#cancelReason', 'TB-03 cleanup');
  await page.locator('#cancelTransferConfirm').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain(`from ${dayLabel} 23:45`);

  await setSystemDate(page, null);
  expect(hoName).not.toBe('');
});

test('TB-04 a transfer cancelled back to its dispatch time does not block the cylinder on an earlier date', async ({ page }) => {
  // Production case 2026-12-10: Godam sent cylinders dated 04-Nov, cancelled ("date wrong"), then could not send
  // them on 03-Nov because the sent / back-in-stock pair on 04-Nov counted as later use (owner decision 2026-12-10).
  test.setTimeout(300_000);
  page.on('dialog', d => d.accept());
  await enterHo(page);
  const dayBefore = new Date(back); dayBefore.setDate(dayBefore.getDate() - 1);
  const label = d => `${String(d.getDate()).padStart(2, '0')} ${d.toLocaleString('en-GB', { month: 'short' })} ${d.getFullYear()}`;
  const openNew = async () => {
    await page.goto('stock-transfers/new', { waitUntil: 'load' });
    const to = page.locator('select[name="to_location_id"]');
    await to.selectOption({ label: (await to.locator('option:not([value=""])').first().innerText()).trim() });
  };
  const send = async (unitId, day, time) => {
    await openNew();
    const box = page.locator(`input.pick-unit[value="${unitId}"]`);
    expect(await box.count(), `cylinder ${unitId} is offered on ${label(day)}`).toBe(1);
    await box.evaluate(el => { el.closest('tr.collapse')?.classList.add('show'); });
    await box.check();
    await page.fill('#transferDate', `${iso(day)}T${time}`);
    await page.locator('#transferForm button[type="submit"]').click();
    await page.waitForLoadState('load');
    expect(await alertText(page), `sent on ${label(day)} ${time}`).toContain('dispatched');
  };
  const cancel = async reason => {
    await page.locator('#cancelTransferBtn').click();
    await expect(page.locator('#cancelTransferModal')).toBeVisible();
    await page.fill('#cancelReason', reason);
    await page.locator('#cancelTransferConfirm').click();
    await page.waitForLoadState('load');
    expect(await alertText(page)).toContain('cancelled');
  };

  // A cylinder free on the day before: it has no movement after that day.
  await setSystemDate(page, dayBefore);
  await openNew();
  const first = page.locator('input.pick-unit').first();
  expect(await first.count(), 'a cylinder at the Head Office free on the day before').toBe(1);
  const unitId = await first.getAttribute('value');

  // Send it on the back date and cancel with the default date (= its dispatch time).
  await setSystemDate(page, back);
  await send(unitId, back, '12:00');
  await cancel('TB-04 date wrong');

  // On the day before it is still offered and can be sent.
  await setSystemDate(page, dayBefore);
  await send(unitId, dayBefore, '12:00');
  await cancel('TB-04 cleanup');

  // A cancel dated later than the dispatch is not a no-op: the cylinder was away, so it still blocks earlier dates.
  await setSystemDate(page, null);
  await send(unitId, new Date(), '00:01');
  const url = page.url();
  await page.locator('#cancelTransferBtn').click();
  await page.locator('#cancelDate').fill(`${iso(new Date())}T00:02`);
  await page.fill('#cancelReason', 'TB-04 back later');
  await page.locator('#cancelTransferConfirm').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('cancelled');
  await setSystemDate(page, back);
  await openNew();
  await expect(page.locator(`input.pick-unit[value="${unitId}"]`), 'not offered before a real absence').toHaveCount(0);
  await setSystemDate(page, null);
  expect(url).toContain('stock-transfers/');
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
  // A time before the dispatch (10:00) on the same back date, sent past the browser check: a back-dated entry
  // ignores the clock time (owner decision 2026-12-01), so it is received and recorded at the dispatch time.
  await page.locator('#receiveDate').evaluate((el, v) => { el.removeAttribute('min'); el.value = v; }, `${iso(back)}T09:00`);
  await page.locator('#receiveForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('received');
  await expect(page.locator('body')).not.toContainText(`${String(back.getDate()).padStart(2, '0')} ${back.toLocaleString('en-GB', { month: 'short' })} ${back.getFullYear()} 09:00`);

  await setSystemDate(page, null);
  await switchBranch(page, hoName);
  await setSystemDate(page, null);
});
