// M1 (order from the catalog) and S1 (urgent with a reason), nurse side.
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';

async function signIn(page, username = 'nurse.im01') {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
}

async function openNewOrder(page) {
  await signIn(page);
  await page.goto('/ward/new-order.php');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('New order');
}

/** Types a quantity in the catalog row and clicks Add. */
async function add(page, medication, quantity) {
  await page.getByLabel('Search medications').fill(medication.split(' ')[0]);
  await page.getByLabel(`Quantity for ${medication}`, { exact: true }).fill(String(quantity));
  await page.getByRole('button', { name: `Add ${medication}` }).click();
}

const yourOrder = (page) => page.getByRole('region', { name: 'Your order' });

test('search filters the catalog; inactive medications are never listed', async ({ page }) => {
  await openNewOrder(page);
  const catalog = page.locator('.catalog__item:visible');

  await expect(page.locator('.catalog__item', { hasText: 'Ranitidine' })).toHaveCount(0);

  await page.getByLabel('Search medications').fill('amox');
  await expect(catalog).toHaveCount(2);
  await expect(catalog.nth(0)).toContainText('Amoxicillin 500 mg capsule');
  await expect(catalog.nth(1)).toContainText('Amoxicillin + clavulanic acid');
});

test('line shows stock status, shelf quantity and a warning above stock; re-adding updates the line', async ({ page }) => {
  await openNewOrder(page);
  await add(page, 'Amoxicillin 500 mg capsule', 20);

  const lines = yourOrder(page).locator('.order-line');
  await expect(lines).toHaveCount(1);
  await expect(lines.first()).toContainText('Low');
  await expect(lines.first()).toContainText('12 in pharmacy stock');
  await expect(lines.first()).toContainText('Pharmacy has 12 in stock now; the rest may stay pending');

  await add(page, 'Amoxicillin 500 mg capsule', 5);
  await expect(lines).toHaveCount(1);
  await expect(lines.first().getByRole('spinbutton')).toHaveValue('5');
  await expect(lines.first()).not.toContainText('Pharmacy has 12 in stock now');
});

test('submitting shows the order detail with a success message', async ({ page }) => {
  await openNewOrder(page);
  await add(page, 'Paracetamol 500 mg tablet', 30);
  await add(page, 'Ibuprofen 400 mg tablet', 10);
  await page.getByRole('button', { name: 'Submit order' }).click();

  await expect(page).toHaveURL(/\/ward\/order\.php\?id=\d+$/);
  const number = new URL(page.url()).searchParams.get('id');
  await expect(page.getByRole('status')).toHaveText(`Order #${number} submitted.`);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(`Order #${number}`);
  await expect(page.getByText('Submitted', { exact: true })).toBeVisible();
  await expect(page.getByRole('row', { name: /Paracetamol 500 mg tablet\s+30/ })).toBeVisible();
  await expect(page.getByRole('row', { name: /Ibuprofen 400 mg tablet\s+10/ })).toBeVisible();
});

test('S1: urgent needs a reason; lines are kept; urgent order is marked', async ({ page }) => {
  await openNewOrder(page);
  await add(page, 'Ceftriaxone 1 g vial', 4);
  await page.getByLabel('Urgent').check();
  await page.getByRole('button', { name: 'Submit order' }).click();

  await expect(page.locator('#urgent_reason-error')).toHaveText('Enter a reason of 5 to 200 characters');
  await expect(page.getByLabel('Urgent')).toBeChecked();
  const lines = yourOrder(page).locator('.order-line');
  await expect(lines).toHaveCount(1);
  await expect(lines.first().getByRole('spinbutton')).toHaveValue('4');

  await page.getByLabel('Reason for urgency').fill('Meningitis suspected, first dose now');
  await page.getByRole('button', { name: 'Submit order' }).click();

  await expect(page).toHaveURL(/\/ward\/order\.php\?id=\d+$/);
  await expect(page.locator('.badge--urgent')).toContainText('Urgent');
  await expect(page.getByText('Meningitis suspected, first dose now')).toBeVisible();
});

test('an empty order is rejected', async ({ page }) => {
  await openNewOrder(page);
  await page.getByRole('button', { name: 'Submit order' }).click();
  await expect(page.locator('#items-error')).toHaveText('Add at least one medication');
});

test('a medication deactivated after the form was opened is rejected on its line', async ({ page }) => {
  await openNewOrder(page);
  await add(page, 'Paracetamol 500 mg tablet', 10);
  // Stale form: the page still offers Ranitidine (id 14), which is inactive in the database.
  await page.locator('form#new-order').evaluate((form) => {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'items[14]';
    input.value = '3';
    form.appendChild(input);
  });
  await page.getByRole('button', { name: 'Submit order' }).click();

  await expect(page.locator('#item-14-error')).toHaveText('No longer available to order');
  await expect(yourOrder(page).locator('.order-line')).toHaveCount(2);
});

test('a tampered item key is not redrawn as a real line after an error', async ({ page }) => {
  await openNewOrder(page);
  await page.locator('form#new-order').evaluate((form) => {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'items[1abc]';
    input.value = '5';
    form.appendChild(input);
  });
  await page.getByRole('button', { name: 'Submit order' }).click();

  await expect(page.locator('#items-error')).toHaveText('Add at least one medication');
  await expect(yourOrder(page).locator('.order-line')).toHaveCount(0);
});

test('Submit is disabled after the first click', async ({ page }) => {
  await openNewOrder(page);
  await add(page, 'Paracetamol 500 mg tablet', 10);

  // Hold the submission in the browser (this listener runs after the app's) and look at the button.
  await page.locator('form#new-order').evaluate((form) => {
    form.addEventListener('submit', (event) => event.preventDefault());
  });

  const submit = page.getByRole('button', { name: 'Submit order' });
  await submit.click();
  await expect(submit).toBeDisabled();
  await expect(page).toHaveURL(/\/ward\/new-order\.php$/);
});

test('a nurse cannot open another ward\'s order', async ({ page }) => {
  await signIn(page);
  const response = await page.goto('/ward/order.php?id=1004');   // Surgery
  expect(response?.status()).toBe(403);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText("You don't have access to this page");
});

test('an order number beyond the database range is "not found", not a server error', async ({ page }) => {
  await signIn(page);
  const response = await page.goto('/ward/order.php?id=99999999999');
  expect(response?.status()).toBe(404);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Order not found');
});

test('new order form has no horizontal scrolling', async ({ page }) => {
  await openNewOrder(page);
  await add(page, 'Amoxicillin 500 mg capsule', 20);
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth
  );
  expect(overflow).toBeLessThanOrEqual(0);
});
