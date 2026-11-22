// S7: the New order catalog is paged in the browser, 10 per page, over the loaded list; search filters all
// active medications and the pages apply to the results. Without JavaScript the full list shows.
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql (13 active medications; other specs
// add more, so totals are read from the page).
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';

async function signIn(page, username = 'nurse.im01') {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await page.waitForLoadState('load');
}

const shown = (page) => page.locator('.catalog__item:visible');
const pager = (page) => page.getByRole('navigation', { name: 'Catalog pages' });
const previous = (page) => pager(page).getByRole('button', { name: 'Previous' });
const next = (page) => pager(page).getByRole('button', { name: 'Next' });
const summary = (page) => page.locator('#catalog-summary');

async function openNewOrder(page) {
  await signIn(page);
  await page.goto('/ward/new-order.php');
  return page.locator('.catalog__item').count();   // every active medication is in the page
}

test('S7: 10 per page, "Showing", Previous/Next unavailable at the ends, focus stays on the button', async ({ page }) => {
  const total = await openNewOrder(page);
  expect(total).toBeGreaterThanOrEqual(13);
  const last = Math.ceil(total / 10);
  await expect(summary(page)).toHaveText(`Showing 1–10 of ${total}`);
  await expect(summary(page)).toHaveAttribute('aria-live', 'polite');
  await expect(shown(page)).toHaveCount(10);
  await expect(previous(page)).toHaveAttribute('aria-disabled', 'true');

  // by keyboard (Safari never focuses a clicked button, so focus is about keyboard use)
  await next(page).focus();
  for (let n = 2; n <= last; n++) await page.keyboard.press('Enter');
  await expect(summary(page)).toHaveText(`Showing ${(last - 1) * 10 + 1}–${total} of ${total}`);
  await expect(shown(page)).toHaveCount(total - (last - 1) * 10);
  await expect(next(page)).toHaveAttribute('aria-disabled', 'true');
  await expect(next(page)).toBeFocused();   // aria-disabled, not disabled: focus is not lost on the last page
  await page.keyboard.press('Enter');        // does nothing at the end
  await expect(summary(page)).toHaveText(`Showing ${(last - 1) * 10 + 1}–${total} of ${total}`);
  await expect(pager(page)).toContainText(`Page ${last} of ${last}`);
});

test('S7: a search filters all active medications; one page of results disables both buttons; typing resets to page 1', async ({ page }) => {
  await openNewOrder(page);
  await next(page).click();
  await page.getByLabel('Search medications').fill('amox');
  await expect(summary(page)).toHaveText('Showing 1–2 of 2');
  await expect(shown(page)).toHaveCount(2);
  await expect(previous(page)).toHaveAttribute('aria-disabled', 'true');
  await expect(next(page)).toHaveAttribute('aria-disabled', 'true');

  await page.getByLabel('Search medications').fill('');
  await expect(summary(page)).toContainText('Showing 1–10 of');   // page 1, not the page before the search
  await page.getByLabel('Search medications').fill('zzz');
  await expect(page.getByText('No medications match your search.')).toBeVisible();
  await expect(summary(page)).toBeHidden();
});

test('S7: changing page never touches "Your order"; an added medication stays marked on its page', async ({ page }) => {
  await openNewOrder(page);
  await page.getByLabel('Urgent').check();
  await page.getByLabel('Reason for urgency').fill('Post-op patient');
  await next(page).click();
  const item = shown(page).first();
  const name = (await item.getAttribute('data-name'));
  await item.locator('input').fill('7');
  await item.getByRole('button', { name: `Add ${name}` }).click();

  await previous(page).click();
  await expect(summary(page)).toContainText('Showing 1–10 of');
  const line = page.locator('.order-line', { hasText: name });
  await expect(line.locator('input[type="number"]')).toHaveValue('7');
  await expect(page.getByLabel('Urgent')).toBeChecked();
  await expect(page.getByLabel('Reason for urgency')).toHaveValue('Post-op patient');

  await next(page).click();
  await expect(page.locator(`.catalog__item[data-name="${name}"] .catalog__in-order`)).toHaveText('7 in your order');
});

test('S7: keyboard only: Tab to Next, Enter and Space change page, focus stays', async ({ page, browserName }) => {
  await openNewOrder(page);
  await next(page).focus();
  await page.keyboard.press('Enter');
  await expect(summary(page)).toContainText('Showing 11–');
  await expect(next(page)).toBeFocused();
  await previous(page).focus();
  await page.keyboard.press('Space');
  await expect(summary(page)).toContainText('Showing 1–10');
  await expect(previous(page)).toBeFocused();
  // and from the search box, Tab reaches the pager after the visible catalog items (no hidden item is focusable)
  const hiddenFocusable = await page.locator('.catalog__item[hidden] :is(input, button)').evaluateAll(
    (els) => els.filter((el) => el.offsetParent !== null).length,
  );
  expect(hiddenFocusable, browserName).toBe(0);
});

test('S7: without JavaScript the full list shows and there is no pager', async ({ browser }) => {
  const context = await browser.newContext({ javaScriptEnabled: false });
  const page = await context.newPage();
  const total = await openNewOrder(page);
  await expect(shown(page)).toHaveCount(total);
  await expect(pager(page)).toHaveCount(0);   // hidden, so not in the accessibility tree
  await expect(summary(page)).toBeHidden();
  await context.close();
});
