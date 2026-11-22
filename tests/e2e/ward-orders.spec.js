// M5 (nurse follows own ward's orders) and NF1 (ward list and detail refresh within 5 s).
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
// Live-update tests use orders they create themselves (nurse.ped01), so other spec files are not affected.
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';
// #33: a time inside a sentence always says the day: "today at 15:00", "yesterday at 21:40", "on 20 Nov at 09:15"
const TIME = String.raw`(today|yesterday|on \d{1,2} [A-Z][a-z]{2}( \d{4})?) at \d{2}:\d{2}`;
const PARACETAMOL = 'Paracetamol 500 mg tablet';

async function signIn(page, username) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
}

async function pageAs(browser, username) {
  const context = await browser.newContext();
  const page = await context.newPage();
  await signIn(page, username);
  return page;
}

/** The nurse (already signed in on this page) orders 5 Paracetamol; returns the order number. */
async function orderParacetamol(page) {
  await page.goto('/ward/new-order.php');
  await page.getByLabel('Search medications').fill('Paracetamol');
  await page.getByLabel(`Quantity for ${PARACETAMOL}`, { exact: true }).fill('5');
  await page.getByRole('button', { name: `Add ${PARACETAMOL}` }).click();
  await page.getByRole('button', { name: 'Submit order' }).click();
  await expect(page).toHaveURL(/\/ward\/order\.php\?id=\d+$/);
  return Number(new URL(page.url()).searchParams.get('id'));
}

const wardList = (page) => page.getByRole('list', { name: "My ward's orders" });
const row = (page, id) => wardList(page).locator(`[data-order-id="${id}"]`);

async function listIds(page) {
  return wardList(page).locator('[data-order-id]').evaluateAll(
    (items) => items.map((item) => Number(item.dataset.orderId))
  );
}

test("nurse lands on own ward's orders, newest first, with number, time, items, urgent flag and status", async ({ page }) => {
  await signIn(page, 'nurse.im01');
  await expect(page).toHaveURL(/\/ward\/orders\.php$/);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText("My ward's orders");

  const ids = await listIds(page);
  expect(ids).not.toContain(1004);                       // Surgery
  expect(ids.indexOf(1006)).toBeLessThan(ids.indexOf(1001));
  expect([...ids].sort((a, b) => b - a)).toEqual(ids);    // newest first

  const urgent = row(page, 1006);
  await expect(urgent.getByRole('link', { name: 'Order #1006' })).toBeVisible();
  await expect(urgent).toContainText(new RegExp(TIME));
  await expect(urgent).toContainText('2 items');
  await expect(urgent.locator('.badge--urgent')).toContainText('Urgent');
  await expect(urgent.locator('.badge--submitted')).toHaveText('Submitted');
  await expect(row(page, 1001).locator('.badge--sent')).toHaveText('Sent');
});

test('the list updates within 5 seconds without reloading; focus stays on the same row', async ({ page, browser }) => {
  await signIn(page, 'nurse.ped01');
  const id = await orderParacetamol(page);
  await page.goto('/ward/orders.php');
  await page.evaluate(() => { window.__notReloaded = true; });
  await row(page, id).getByRole('link', { name: `Order #${id}` }).focus();

  const pharmacy = await pageAs(browser, 'pharm.01');
  await pharmacy.goto(`/pharmacy/order.php?id=${id}`);
  await pharmacy.getByRole('button', { name: 'Start preparing' }).click();
  await pharmacy.context().close();

  await expect(row(page, id).locator('.badge--in_preparation')).toHaveText('In preparation', { timeout: 5000 });
  expect(await page.evaluate(() => window.__notReloaded)).toBe(true);
  await expect(row(page, id).getByRole('link', { name: `Order #${id}` })).toBeFocused();
});

test('the detail shows a partial shipment within 5 seconds without reloading', async ({ page, browser }) => {
  await signIn(page, 'nurse.ped01');
  const id = await orderParacetamol(page);
  await page.evaluate(() => { window.__notReloaded = true; });

  const pharmacy = await pageAs(browser, 'pharm.01');
  await pharmacy.goto(`/pharmacy/order.php?id=${id}`);
  await pharmacy.getByRole('button', { name: 'Start preparing' }).click();   // S2: a gate
  await pharmacy.getByLabel(`To send for ${PARACETAMOL}`, { exact: true }).fill('2');
  await pharmacy.getByRole('button', { name: 'Confirm shipment' }).click();
  await expect(pharmacy.getByRole('status').first()).toContainText('partially sent');
  await pharmacy.context().close();

  await expect(page.getByRole('row', { name: /Paracetamol 500 mg tablet\s+5\s+2\s+3/ })).toBeVisible({ timeout: 5000 });
  await expect(page.getByText('1 item still pending')).toBeVisible();
  await expect(page.getByRole('list', { name: 'Timeline' }).getByRole('listitem')).toHaveCount(3);   // submitted, in preparation, partially sent
  expect(await page.evaluate(() => window.__notReloaded)).toBe(true);
});

test("another ward's order is 403, also when polled", async ({ page }) => {
  await signIn(page, 'nurse.im01');
  const response = await page.request.get('/ward/order.php?id=1004&fragment=1');   // Surgery
  expect(response.status()).toBe(403);
});
