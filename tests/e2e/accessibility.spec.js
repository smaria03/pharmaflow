// NF5 and the UX review (docs/UX_REVIEW.md): visible affordances that unit tests can't see.
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';
const DANGER = 'rgb(180, 35, 24)';   // --color-danger #b42318, white text on it is 6.6:1

async function signIn(page, username) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
}

/** A disclosure summary must not look like a heading: it shows a chevron and has a button-like border. */
async function expectLooksClickable(summary) {
  const look = await summary.evaluate((el) => ({
    chevron: getComputedStyle(el, '::before').content,
    border: getComputedStyle(el).borderTopWidth,
  }));
  expect(look.chevron).not.toBe('none');
  expect(look.border).not.toBe('0px');
}

async function expectDangerous(button) {
  await expect(button).toHaveCSS('background-color', DANGER);
  await expect(button).toHaveCSS('color', 'rgb(255, 255, 255)');
}

test('#1: Close order looks clickable, and its confirm button looks dangerous', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await page.goto('/pharmacy/order.php?id=1004');
  const summary = page.locator('summary', { hasText: 'Close order' });
  await expectLooksClickable(summary);

  await summary.click();
  await expectDangerous(page.getByRole('button', { name: 'Confirm close order' }));
  await expect(page.getByRole('button', { name: 'Confirm shipment' })).not.toHaveCSS('background-color', DANGER);
});

test('#1: Reset password and Deactivate look clickable, and their confirm buttons look dangerous', async ({ page }) => {
  await signIn(page, 'admin.01');
  await page.goto('/admin/user-edit.php?id=4');
  for (const [label, confirm] of [['Reset password', 'Confirm reset password'], ['Deactivate account', 'Confirm deactivate']]) {
    const summary = page.locator('summary', { hasText: label });
    await expectLooksClickable(summary);
    await summary.click();
    await expectDangerous(page.getByRole('button', { name: confirm }));
  }
  await expect(page.getByRole('button', { name: 'Save ward' })).not.toHaveCSS('background-color', DANGER);
});
