// Mobile top bar (fix 2026-11-28): the sidebar menu toggle is visible and on-screen at every width,
// and on phones/tablets it opens the sidebar. Layout only.
import { test, expect } from '@playwright/test';

async function login(page) {
  await page.goto('login', { waitUntil: 'load' });
  await page.fill('input[name="login"]', 'admin');
  await page.fill('input[name="password"]', 'admin123');
  await Promise.all([page.waitForURL(/\/(dashboard|branches\/select)/), page.click('form:has(input[name="login"]) button[type="submit"]')]);
  if (page.url().includes('branches/select')) {
    await Promise.all([page.waitForURL(/\/dashboard/), page.locator('.branch-card').first().click()]);
  }
}

for (const [name, width, height] of [['LM-01 phone 360', 360, 740], ['LM-02 phone 414', 414, 896], ['LM-03 tablet 768', 768, 1024], ['LM-04 desktop 1366', 1366, 768]]) {
  test(name, async ({ page }) => {
    await page.setViewportSize({ width, height });
    await login(page);
    for (const path of ['dashboard', 'sales', 'cash']) {
      await page.goto(path, { waitUntil: 'load' });
      const t = page.locator('#sidebarToggle');
      await expect(t).toBeVisible();
      const b = await t.boundingBox();
      expect(b.x).toBeGreaterThanOrEqual(0);
      expect(b.x + b.width).toBeLessThanOrEqual(width);
      expect(b.width).toBeGreaterThan(20);
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), `${path}: no horizontal page scroll`).toBe(true);
    }
    if (width < 992) {
      await page.locator('#sidebarToggle').click();
      await expect(page.locator('#sidebar')).toHaveClass(/show/);
      await page.screenshot({ path: `test-results/layout-${width}.png` });
    }
  });
}
