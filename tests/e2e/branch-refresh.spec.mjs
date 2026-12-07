// Refresh one branch (owner decision 2026-12-07). Case list: multibranch_testcase.md (BR-01..05).
// Uses its own throwaway branch "BR Refresh Test" (code BRT), never the Head Office or other branches.
// Sets Purchasing mode to Split for the test and puts the original mode back at the end.
// Run: LPG_BASE_URL=<test server> npx playwright test tests/e2e/branch-refresh.spec.mjs --headed
// Needs admin / admin123, the Head Office card MAIN and at least 3 free cylinders of one type at the Head Office.
// Test database only: it deletes the data of branch BRT.
import { test, expect } from '@playwright/test';

test.describe.configure({ mode: 'serial' });

const BR = { code: 'BRT', name: 'BR Refresh Test' };
const alertText = page => page.locator('.alert').allInnerTexts().then(t => t.join(' | '));
let hoName = '';
let originalMode = '';
let inTransferUrl = '';
let sentPendingUrl = '';
let hoStockBefore = null;

async function enterHo(page) {
  await page.goto('login', { waitUntil: 'load' });
  const run = page.locator('form[action$="migrations/run"] button[type="submit"]');
  if (await run.count()) { await run.click(); await page.waitForLoadState('load'); }
  await page.fill('input[name="login"]', 'admin');
  await page.fill('input[name="password"]', 'admin123');
  await Promise.all([page.waitForLoadState('load'), page.click('form:has(input[name="login"]) button[type="submit"]')]);
  if (page.url().includes('branches/select')) {
    await Promise.all([page.waitForLoadState('load'), page.locator('[data-testid="branch-card-MAIN"]').click()]);
  }
  hoName = (await page.locator('#branchSwitch').innerText()).trim();
}

async function switchBranch(page, name) {
  await page.locator('#branchSwitch').click();
  await page.locator('.dropdown-menu button.dropdown-item', { hasText: name }).click();
  await page.waitForLoadState('load');
  await expect(page.locator('#branchSwitch')).toContainText(name);
}

async function purchaseMode(page) {
  await page.goto('shop-settings', { waitUntil: 'load' });
  return (await page.locator('#pmSplit').isChecked()) ? 'split' : 'central';
}

async function setPurchaseMode(page, mode) {
  await page.goto('shop-settings', { waitUntil: 'load' });
  await page.locator('button[data-bs-target="#security"]').click();
  await page.locator(mode === 'split' ? '#pmSplit' : '#pmCentral').check();
  await page.locator('button.btn-primary', { hasText: 'Save Shop Settings' }).click();
  await page.waitForLoadState('load');
}

// Inventory Detail "Stock by Branch" row of one branch: [kg, filled, empty].
async function branchStock(page, name) {
  await page.goto('reports/inventory-detail?branches=all', { waitUntil: 'load' });
  const row = page.locator('.card', { hasText: 'Stock by Branch' }).locator('tbody tr', { hasText: name });
  if (!(await row.count())) return [0, 0, 0];
  const t = (await row.first().locator('td').allInnerTexts()).map(s => Number(s.replace(/,/g, '')));
  return [t[1] || 0, t[2] || 0, t[3] || 0];
}

// Every branch's stock row except BRT, as text: must be identical before and after BRT's refresh.
let othersBefore = '';
async function otherBranchesStock(page) {
  await page.goto('reports/inventory-detail?branches=all', { waitUntil: 'load' });
  const rows = page.locator('.card', { hasText: 'Stock by Branch' }).locator('tbody tr');
  const out = [];
  for (let i = 0; i < await rows.count(); i++) {
    const t = (await rows.nth(i).innerText()).replace(/\s+/g, ' ').trim();
    if (!t.includes(BR.name)) out.push(t);
  }
  return out.join('\n');
}

async function openRefreshTab(page) {
  await page.goto('database-backup', { waitUntil: 'load' });
  await page.locator('#refresh-tab').click();
  await expect(page.locator('#refresh-pane')).toBeVisible();
}

async function refreshBranch(page, code) {
  await openRefreshTab(page);
  await page.fill('#branchRefreshConfirmation', code);
  await Promise.all([page.waitForLoadState('load'), page.locator('#branchRefreshForm button[type="submit"]').click()]);
}

test('BR-01 Central mode: the branch refresh is not offered', async ({ page }) => {
  test.setTimeout(180_000);
  page.on('dialog', d => d.accept());
  await enterHo(page);
  // LPG_RESTORE_MODE (central / split) overrides what to put back, for a re-run after an interrupted run.
  originalMode = process.env.LPG_RESTORE_MODE || await purchaseMode(page);
  if ((await purchaseMode(page)) === 'central') {
    await openRefreshTab(page);
    await expect(page.locator('#branchRefreshBlocked')).toContainText('Purchasing mode is Central');
    await expect(page.locator('#branchRefreshForm')).toHaveCount(0);
  }
  await setPurchaseMode(page, 'split');
  expect(await purchaseMode(page)).toBe('split');
  // The Head Office still has the refresh of all branches.
  await openRefreshTab(page);
  await expect(page.locator('#allBranchesRefreshCard')).toContainText('ALL BRANCHES');
});

test('BR-02 setup: branch BRT receives 3 cylinders from the Head Office, sends 1 back (received) and 1 more (left in transit), has counter cash', async ({ page }) => {
  test.setTimeout(420_000);
  page.on('dialog', d => d.accept());
  await enterHo(page);

  // The throwaway branch. On a re-run it already has data: refresh it, then the Head Office cancels what was reopened.
  await page.goto('branches', { waitUntil: 'load' });
  if ((await page.locator('.content-wrap table').first().innerText()).includes(BR.name)) {
    // Transfers BRT sent that are still in transit block its refresh: the Head Office receives them first.
    await page.goto('stock-transfers?from=2000-01-01&to=2099-12-31', { waitUntil: 'load' });
    const incoming = page.locator('tbody tr', { hasText: BR.name + ' → ' }).filter({ hasText: 'In transit' }).locator('a');
    const inHrefs = [];
    for (let i = 0; i < await incoming.count(); i++) inHrefs.push(await incoming.nth(i).getAttribute('href'));
    for (const href of inHrefs) {
      await page.goto(href, { waitUntil: 'load' });
      await page.locator('#receiveForm button[type="submit"]').click();
      await page.waitForLoadState('load');
      expect(await alertText(page)).toContain('received');
    }
    await switchBranch(page, BR.name);
    await refreshBranch(page, BR.code);
    expect(await alertText(page)).toContain('was refreshed and starts from zero');
    await switchBranch(page, hoName);
    await page.goto('stock-transfers?from=2000-01-01&to=2099-12-31', { waitUntil: 'load' });
    const open = page.locator('tbody tr', { hasText: '→ ' + BR.name }).filter({ hasText: 'In transit' }).locator('a');
    const hrefs = [];
    for (let i = 0; i < await open.count(); i++) hrefs.push(await open.nth(i).getAttribute('href'));
    for (const href of hrefs) {
      await page.goto(href, { waitUntil: 'load' });
      await page.locator('#cancelTransferBtn').click();
      await expect(page.locator('#cancelTransferModal')).toBeVisible();
      await page.fill('#cancelReason', 'BR re-run cleanup');
      await page.locator('#cancelTransferConfirm').click();
      await page.waitForLoadState('load');
      expect(await alertText(page)).toContain('cancelled');
    }
  } else {
    await page.locator('a[data-bs-target="#branchForm"]').click();
    const form = page.locator('#branchForm');
    await form.locator('input[name="code"]').fill(BR.code);
    await form.locator('input[name="name"]').fill(BR.name);
    await form.locator('input[name="city"]').fill('Lahore');
    await form.locator('button.btn-primary').click();
    await page.waitForLoadState('load');
    expect(await alertText(page)).toContain('created');
  }

  // Head Office sends 2 cylinders of one type to BRT.
  await page.goto('stock-transfers/new', { waitUntil: 'load' });
  await page.locator('select[name="to_location_id"]').selectOption({ label: BR.name });
  let picked = false;
  for (const kind of ['empty', 'filled']) {
    const inputs = page.locator(`input[name$="[${kind}]"]`);
    for (let i = 0; i < await inputs.count() && !picked; i++) {
      if (Number(await inputs.nth(i).getAttribute('max')) >= 3) { await inputs.nth(i).fill('3'); picked = true; }
    }
    if (picked) break;
  }
  expect(picked, 'three free cylinders of one type at the Head Office').toBe(true);
  await page.locator('#transferForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('dispatched');
  inTransferUrl = page.url();

  // BRT receives both.
  await switchBranch(page, BR.name);
  await page.goto(inTransferUrl, { waitUntil: 'load' });
  await page.locator('#receiveForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('received');

  // BRT sends one of them back to the Head Office, which receives it: that cylinder must stay at the Head Office.
  // The dispatch form works in whole minutes: wait for the next minute so the receipt is before the dispatch.
  await page.waitForTimeout(61_000);
  await page.goto('stock-transfers/new', { waitUntil: 'load' });
  const hoValue = await page.locator('select[name="to_location_id"] option', { hasText: hoName }).first().getAttribute('value');
  await page.locator('select[name="to_location_id"]').selectOption(hoValue);
  let sent = false;
  for (const kind of ['empty', 'filled']) {
    const inputs = page.locator(`input[name$="[${kind}]"]`);
    for (let i = 0; i < await inputs.count() && !sent; i++) {
      if (Number(await inputs.nth(i).getAttribute('max')) >= 1) { await inputs.nth(i).fill('1'); sent = true; }
    }
    if (sent) break;
  }
  expect(sent).toBe(true);
  await page.locator('#transferForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('dispatched');
  const backUrl = page.url();

  // One more cylinder to the Head Office, left in transit: it must stay in transit through the refresh.
  await page.goto('stock-transfers/new', { waitUntil: 'load' });
  await page.locator('select[name="to_location_id"]').selectOption(hoValue);
  let sent2 = false;
  for (const kind of ['empty', 'filled']) {
    const inputs = page.locator(`input[name$="[${kind}]"]`);
    for (let i = 0; i < await inputs.count() && !sent2; i++) {
      if (Number(await inputs.nth(i).getAttribute('max')) >= 1) { await inputs.nth(i).fill('1'); sent2 = true; }
    }
    if (sent2) break;
  }
  expect(sent2).toBe(true);
  await page.locator('#transferForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('dispatched');
  sentPendingUrl = page.url();

  // Counter cash at BRT: a session with a manual cash in.
  await page.goto('cash', { waitUntil: 'load' });
  const open = page.locator('form[action$="cash/open"] button');
  if (await open.count()) { await open.first().click(); await page.waitForLoadState('load'); }
  const move = page.locator('form[action$="cash/move"]');
  await move.locator('input[name="amount"]').fill('1234');
  await move.locator('select[name="direction"]').selectOption('in');
  await move.locator('[name="notes"]').fill('BR-02 test cash');
  await move.locator('button').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('Cash movement posted');

  await switchBranch(page, hoName);
  await page.goto(backUrl, { waitUntil: 'load' });
  await page.locator('#receiveForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('received');
  hoStockBefore = await branchStock(page, hoName);
  othersBefore = await otherBranchesStock(page);
  expect(othersBefore).toContain(hoName);
});

test('BR-03 refresh BRT: wrong code refused, then its data is cleared and the received transfer is in transit again', async ({ page }) => {
  test.setTimeout(300_000);
  page.on('dialog', d => d.accept());
  await enterHo(page);
  await switchBranch(page, BR.name);

  await openRefreshTab(page);
  await expect(page.locator('#branchRefreshCard')).toContainText(BR.name);
  // A child branch never sees the refresh of all branches.
  await expect(page.locator('#allBranchesRefreshCard')).toHaveCount(0);
  // The transfer BRT sent that is still in transit does not block the refresh.
  await expect(page.locator('#branchRefreshBlocked')).toHaveCount(0);
  await expect(page.locator('#branchRefreshCounts')).toContainText('1 received transfer(s) with 1 cylinder(s) go back to In Transit');
  await expect(page.locator('#branchRefreshCounts')).toContainText('1 transfer(s) sent by this branch stay in transit');

  await refreshBranch(page, 'WRONG');
  expect(await alertText(page)).toContain('Type the branch code BRT');

  await refreshBranch(page, BR.code);
  const msg = await alertText(page);
  expect(msg).toContain('was refreshed and starts from zero');
  expect(msg).toContain('1 received transfer(s) are in transit again');

  // BRT has no counter cash, no stock.
  await page.goto('cash/history?from=2000-01-01', { waitUntil: 'load' });
  await expect(page.locator('table.datatable tbody')).not.toContainText('BR-02 test cash');
  expect(await branchStock(page, BR.name)).toEqual([0, 0, 0]);
  // The Head Office did not change (the cylinder BRT sent back stays there), nor did any other branch.
  expect(await branchStock(page, hoName)).toEqual(hoStockBefore);
  expect(await otherBranchesStock(page)).toBe(othersBefore);

  // The transfer is in transit again: one line on the way, the line of the cylinder that went back stays received.
  await page.goto(inTransferUrl, { waitUntil: 'load' });
  await expect(page.locator('#transferReopened')).toContainText('Reopened by the data refresh of ' + BR.name);
  await expect(page.locator('h4')).toContainText('In transit');
  await expect(page.locator('#receiveForm tbody')).toContainText('On the way');
  await expect(page.locator('#receiveForm tbody')).toContainText('Received');
  await expect(page.locator('#receiveForm .arrived')).toHaveCount(1);

  // The transfer BRT sent is still in transit and the Head Office receives it as normal.
  await switchBranch(page, hoName);
  await page.goto(sentPendingUrl, { waitUntil: 'load' });
  await expect(page.locator('h4')).toContainText('In transit');
  await expect(page.locator('#receiveForm .arrived')).toHaveCount(1);
  await page.locator('#receiveForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('received: 1 cylinder(s) added to stock');
  // New baselines: the Head Office now holds that cylinder too.
  hoStockBefore = await branchStock(page, hoName);
  othersBefore = await otherBranchesStock(page);
});

test('BR-04 receiving the reopened transfer: a cylinder not ticked is written off at BRT, not returned', async ({ page }) => {
  test.setTimeout(240_000);
  page.on('dialog', d => d.accept());
  await enterHo(page);
  await switchBranch(page, BR.name);
  await page.goto(inTransferUrl, { waitUntil: 'load' });
  await page.locator('#receiveForm .arrived').uncheck();
  await page.locator('#receiveForm button[type="submit"]').click();
  await page.waitForLoadState('load');
  expect(await alertText(page)).toContain('1 cylinder(s) not found were written off at this branch');
  await expect(page.locator('#receiveForm tbody')).toContainText('Written off at receiver');
  // Nothing went back to the Head Office, nothing entered BRT stock.
  expect(await branchStock(page, hoName)).toEqual(hoStockBefore);
  expect(await branchStock(page, BR.name)).toEqual([0, 0, 0]);
});

test('BR-05 a second refresh of BRT works with the written-off cylinder; original purchasing mode restored', async ({ page }) => {
  test.setTimeout(240_000);
  page.on('dialog', d => d.accept());
  await enterHo(page);
  await switchBranch(page, BR.name);
  await refreshBranch(page, BR.code);
  expect(await alertText(page)).toContain('was refreshed and starts from zero');
  // Written off stays written off: nothing reopened, the Head Office still unchanged.
  await page.goto(inTransferUrl, { waitUntil: 'load' });
  await expect(page.locator('#receiveForm tbody')).toContainText('Written off at receiver');
  expect(await branchStock(page, hoName)).toEqual(hoStockBefore);
  expect(await otherBranchesStock(page)).toBe(othersBefore);

  await switchBranch(page, hoName);
  if (originalMode === 'central') {
    await setPurchaseMode(page, 'central');
    expect(await purchaseMode(page)).toBe('central');
  }
});
