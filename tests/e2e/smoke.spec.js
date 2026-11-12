// Smoke test: the app is up, the layout renders, and nothing overflows at 360 px (NF4).
const { test, expect } = require('@playwright/test');

test('start page loads with one h1 and the stylesheet', async ({ page }) => {
  const response = await page.goto('/');
  expect(response?.status()).toBe(200);

  await expect(page).toHaveTitle(/PharmaFlow/);
  await expect(page.locator('h1')).toHaveCount(1);
  await expect(page.locator('.topbar__brand')).toHaveText('PharmaFlow');

  // app.css applied: the top bar uses the dark teal from the mockups
  await expect(page.locator('.topbar')).toHaveCSS('background-color', 'rgb(18, 57, 74)');
});

test('no horizontal scrolling', async ({ page }) => {
  await page.goto('/');
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth
  );
  expect(overflow).toBeLessThanOrEqual(0);
});

test('first Tab focuses the skip link, which jumps to main', async ({ page }) => {
  await page.goto('/');
  await page.keyboard.press('Tab');
  await expect(page.locator('.skip-link')).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(page.locator('#main')).toBeFocused();
});
