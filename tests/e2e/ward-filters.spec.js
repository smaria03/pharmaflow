// S6: filters on My ward's orders (status group + Urgent only), with the state in the URL, kept by the
// 4-second auto-refresh. Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
// Other specs add orders, so lists are checked by property (every row matches), not by exact content.
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';
const OPEN = ['Submitted', 'In preparation', 'Partially sent'];

async function signIn(page, username) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await page.waitForLoadState('load');
}

const query = (page) => Object.fromEntries(new URL(page.url()).searchParams);
/** Status label of every listed order. */
const statuses = (page) => page.locator('.ward-orders__item .badge:not(.badge--urgent)').allTextContents();

test('S6: status and Urgent only are in the URL; reload keeps them; Clear resets', async ({ page }) => {
  await signIn(page, 'nurse.im01');
  await expect(page.getByLabel('Status').locator('option')).toHaveText(['All', 'Open', 'Sent', 'Closed']);
  await page.getByLabel('Status').selectOption({ label: 'Open' });
  await page.getByLabel('Urgent only').check();
  await page.getByRole('button', { name: 'Filter' }).click();
  expect(query(page)).toEqual({ status: 'open', urgent: '1' });

  await page.reload();
  await expect(page.getByLabel('Status')).toHaveValue('open');
  await expect(page.getByLabel('Urgent only')).toBeChecked();
  const items = page.locator('.ward-orders__item');
  await expect(items.first()).toBeVisible();   // 1006 at least
  for (const item of await items.all()) {
    await expect(item.locator('.badge--urgent')).toBeVisible();
  }
  for (const status of await statuses(page)) expect(OPEN).toContain(status);

  await page.getByRole('link', { name: 'Clear' }).click();
  expect(query(page)).toEqual({});
});

test('S6: invalid values count as All and redirect to the plain list; an empty result says so', async ({ page }) => {
  await signIn(page, 'nurse.onc01');
  await page.goto('/ward/orders.php?status=cancelled&urgent=yes&page=3');
  expect(query(page)).toEqual({});
  await page.goto('/ward/orders.php?status=closed&urgent=1');   // Oncology has no urgent closed order
  await expect(page.getByText('No orders match.')).toBeVisible();
});

test('S6: the auto-refresh keeps the filter; a shipment appears in the filtered list without a reload', async ({ page, browser }) => {
  // nurse.sur02 orders; the order starts as Submitted, so a "Sent" filter hides it
  await signIn(page, 'nurse.sur02');
  await page.goto('/ward/new-order.php');
  await page.getByLabel('Search medications').fill('Paracetamol');   // page 2 of the catalog since A3
  await page.getByRole('button', { name: 'Add Paracetamol 500 mg tablet' }).click();
  await page.getByRole('button', { name: 'Submit order' }).click();
  const id = Number(new URL(page.url()).searchParams.get('id'));

  await page.goto('/ward/orders.php?status=sent');
  const row = page.locator(`.ward-orders__item[data-order-id="${id}"]`);
  await expect(row).toHaveCount(0);

  // the refresh request carries the filter and gets the filtered list, not a redirect to the plain page
  const fragment = await page.request.get('/ward/orders.php?status=sent&fragment=1', { maxRedirects: 0 });
  expect(fragment.status()).toBe(200);
  expect(fragment.headers()['x-fragment-version']).toBeTruthy();
  expect(await fragment.text()).not.toContain(`data-order-id="${id}"`);

  const pharmacy = await (await browser.newContext()).newPage();
  await signIn(pharmacy, 'pharm.01');
  await pharmacy.goto(`/pharmacy/order.php?id=${id}`);
  await pharmacy.getByRole('button', { name: 'Start preparing' }).click();   // S2: a gate
  await pharmacy.getByRole('button', { name: 'Confirm shipment' }).click();
  await expect(pharmacy).toHaveURL(/\/pharmacy\/queue\.php$/);
  await pharmacy.context().close();

  await expect(row).toHaveCount(1, { timeout: 6000 });   // refreshed within 5 s, no reload
  expect(query(page)).toEqual({ status: 'sent' });
  await expect(page.getByLabel('Status')).toHaveValue('sent');
  for (const status of await statuses(page)) expect(status).toBe('Sent');
});
