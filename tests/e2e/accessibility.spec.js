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

test('#3: Add confirms visibly and to screen readers; on a phone a link jumps to the order', async ({ page }) => {
  await signIn(page, 'nurse.im01');
  await page.goto('/ward/new-order.php');
  const item = page.locator('.catalog__item', { hasText: 'Paracetamol 500 mg tablet' });
  await page.getByLabel('Quantity for Paracetamol 500 mg tablet', { exact: true }).fill('40');
  await page.getByRole('button', { name: 'Add Paracetamol 500 mg tablet' }).click();

  await expect(page.locator('#order-status')).toHaveText('Added Paracetamol 500 mg tablet × 40. 1 medication in your order.');
  await expect(page.locator('#order-status')).toHaveAttribute('aria-live', 'polite');
  await expect(item.locator('.catalog__in-order')).toHaveText('40 in your order');

  await page.getByRole('button', { name: 'Add Paracetamol 500 mg tablet' }).click();   // again: an update
  await expect(page.locator('#order-status')).toHaveText('Updated Paracetamol 500 mg tablet to 40. 1 medication in your order.');

  const jump = page.getByRole('link', { name: 'Your order (1)' });
  if ((page.viewportSize()?.width ?? 0) < 900) {
    await expect(jump).toBeInViewport();
  } else {
    await expect(page.locator('#order-jump')).toBeAttached();
    await expect(page.locator('#order-jump')).toBeHidden();   // both columns are on screen at desktop
  }

  await page.getByRole('button', { name: 'Remove Paracetamol 500 mg tablet' }).click();
  await expect(page.locator('#order-status')).toHaveText('Removed Paracetamol 500 mg tablet. No medications in your order.');
  await expect(item.locator('.catalog__in-order')).toBeHidden();
});

test('#5: the pharmacist sees which items the shelf cannot cover before confirming', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await page.goto('/pharmacy/order.php?id=1006');   // seeded: 20 Amoxicillin ordered, 12 in stock
  const row = page.locator('tr', { hasText: 'Amoxicillin 500 mg capsule' });
  await expect(row).toHaveClass(/shipment__row--short/);
  await expect(row).toContainText('8 short');
  await expect(page.locator('.shipment__shortage')).toContainText('Only 12 in stock for Amoxicillin 500 mg capsule: 8 stay pending.');
});

test('#6: after an error the summary takes focus and links to the field', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await page.goto('/pharmacy/order.php?id=1004');
  await page.locator('summary', { hasText: 'Close order' }).click();
  await page.getByLabel('Reason for closing').fill('no');
  await page.getByRole('button', { name: 'Confirm close order' }).click();

  const summary = page.locator('.error-summary');
  await expect(summary).toBeFocused();
  const link = summary.getByRole('link', { name: 'Reason for closing: Enter a reason of 5 to 200 characters' });
  await expect(link).toHaveAttribute('href', '#close-reason');
  await link.click();
  await expect(page.getByLabel('Reason for closing')).toBeInViewport();
});

test('#11: the ward sees what is still pending and what happens next', async ({ page }) => {
  await signIn(page, 'nurse.onc01');
  await page.goto('/ward/order.php?id=1002');   // seeded: 10 Ceftriaxone still pending
  await expect(page.getByText('Still pending: 10 Ceftriaxone 1 g vial.')).toBeVisible();
  await expect(page.locator('.order-items__pending')).toHaveText('10');
});

test('#7, #8: catalog names are the strongest text in their row, and rows are compact on desktop', async ({ page }) => {
  await signIn(page, 'admin.01');
  const name = page.getByRole('rowheader', { name: 'Paracetamol 500 mg tablet' });
  await expect(name).toHaveCSS('font-size', '16px');
  await expect(name).toHaveCSS('color', 'rgb(31, 41, 51)');
  if ((page.viewportSize()?.width ?? 0) >= 900) {
    const row = await page.locator('tr', { has: name }).boundingBox();
    expect(row?.height).toBeLessThan(70);
  }
});

test('#9: detail screens start with a back link, and stacked cards have a gap', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await page.goto('/pharmacy/order.php?id=1001');
  const back = await page.getByRole('link', { name: 'Back to the queue' }).boundingBox();
  const h1 = await page.getByRole('heading', { level: 1 }).boundingBox();
  expect(back.y).toBeLessThan(h1.y);
  await expect(page.locator('main > .card + .card')).toHaveCSS('margin-top', '16px');
});

test('#14: sub-pages mark their section as current, with a clearly visible underline', async ({ page }) => {
  await signIn(page, 'admin.01');
  await page.goto('/admin/stock.php?medication_id=2');
  const nav = page.getByRole('navigation', { name: 'Main' });
  await expect(nav.getByRole('link', { name: 'Catalog' })).toHaveAttribute('aria-current', 'page');
  await expect(nav.getByRole('link', { name: 'User accounts' })).not.toHaveAttribute('aria-current', 'page');
  await expect(nav.getByRole('link', { name: 'Catalog' })).toHaveCSS('border-bottom-color', 'rgb(255, 255, 255)');
  await page.goto('/admin/user-edit.php?id=4');
  await expect(nav.getByRole('link', { name: 'User accounts' })).toHaveAttribute('aria-current', 'page');
});

test('#15: "not found" offers the way back and another try', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await page.goto('/pharmacy/order.php?id=99999');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Order #99999 not found');
  await expect(page.getByRole('link', { name: 'Back to the queue' })).toBeVisible();
  await page.getByLabel('Go to order #').fill('1001');
  await page.getByRole('button', { name: 'Open' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Order #1001');
});

test('#16, #17: the queue counts and explains its order; finished orders say they are read-only', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await expect(page.locator('.queue__summary')).toHaveText(/^\d+ pending orders? · Urgent first, then oldest first$/);
  await page.goto('/pharmacy/order.php?id=1001');
  await expect(page.getByText('This order is Sent. It can no longer be changed.')).toBeVisible();
});
