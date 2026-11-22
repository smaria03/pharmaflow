// M2 (fair pharmacy queue, live within 5 s) and S1 (urgent on top), pharmacist side.
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
// Other e2e files add orders to the same database, so order checks are relative, not exact.
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';
// #33: a time inside a sentence always says the day: "today at 15:00", "yesterday at 21:40", "on 20 Nov at 09:15"
const TIME = String.raw`(today|yesterday|on \d{1,2} [A-Z][a-z]{2}( \d{4})?) at \d{2}:\d{2}`;

async function signIn(page, username) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
}

const queueList = (page) => page.getByRole('list', { name: 'Pending orders' });
const entry = (page, id) => queueList(page).locator(`[data-order-id="${id}"]`);

async function queueIds(page) {
  return (await queueList(page).locator('[data-order-id]').evaluateAll(
    (items) => items.map((item) => Number(item.dataset.orderId))
  ));
}

/** A nurse in a separate browser context submits a one-line order and returns its number. */
async function nurseSubmitsOrder(browser) {
  const context = await browser.newContext();
  const page = await context.newPage();
  await signIn(page, 'nurse.sur02');
  await page.goto('/ward/new-order.php');
  await page.getByLabel('Search medications').fill('Paracetamol');
  await page.getByLabel('Quantity for Paracetamol 500 mg tablet', { exact: true }).fill('5');
  await page.getByRole('button', { name: 'Add Paracetamol 500 mg tablet' }).click();
  await page.getByRole('button', { name: 'Submit order' }).click();
  await expect(page).toHaveURL(/\/ward\/order\.php\?id=\d+$/);
  const id = Number(new URL(page.url()).searchParams.get('id'));
  await context.close();
  return id;
}

test('queue lists open orders fairly: urgent first, then by arrival', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await expect(page).toHaveURL(/\/pharmacy\/queue\.php$/);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Queue');

  const ids = await queueIds(page);
  expect(ids).not.toContain(1001);   // sent
  const seeded = ids.filter((id) => id >= 1002 && id <= 1006);
  expect(seeded).toEqual([1006, 1002, 1003, 1004, 1005]);
  expect(ids[0]).toBe(1006);         // oldest urgent order is first

  const urgent = entry(page, 1006);
  await expect(urgent.getByRole('link', { name: 'Order #1006' })).toBeVisible();
  await expect(urgent).toContainText('Internal Medicine');
  await expect(urgent).toContainText('2 items');
  await expect(urgent.locator('.badge--urgent')).toContainText('Urgent');
  await expect(urgent).toContainText('Post-op patient, next dose due within the hour');
  await expect(urgent.locator('.badge--submitted')).toHaveText('Submitted');
  await expect(urgent).toContainText(new RegExp(`Received ${TIME}`));

  await expect(entry(page, 1002).locator('.badge--partially_sent')).toHaveText('Partially sent');
  await expect(entry(page, 1003)).toContainText(new RegExp(`In preparation by pharm\\.01 since ${TIME}`));
  // #33: every time is a <time> with the full date and time as its hover title
  const time = urgent.locator('time').first();
  await expect(time).toHaveAttribute('datetime', /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/);
  await expect(time).toHaveAttribute('title', /^[A-Z][a-z]+day \d{1,2} [A-Z][a-z]+ \d{4}, \d{2}:\d{2}$/);
});

test('a new order appears within 5 seconds without reloading; focus stays on the same row', async ({ page, browser }) => {
  await signIn(page, 'pharm.01');
  await page.evaluate(() => { window.__notReloaded = true; });
  await entry(page, 1004).getByRole('link', { name: 'Order #1004' }).focus();

  const id = await nurseSubmitsOrder(browser);

  await expect(entry(page, id)).toBeVisible({ timeout: 5000 });
  await expect(entry(page, id)).toContainText('Surgery');
  expect(await page.evaluate(() => window.__notReloaded)).toBe(true);
  await expect(entry(page, 1004).getByRole('link', { name: 'Order #1004' })).toBeFocused();
});

test('"Go to order #" opens any order, including finished ones, or says it was not found', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await page.getByLabel('Go to order #').fill('1001');
  await page.getByRole('button', { name: 'Open' }).click();
  await expect(page).toHaveURL(/\/pharmacy\/order\.php\?id=1001$/);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Order #1001');
  await expect(page.getByText('Sent', { exact: true })).toBeVisible();
  await expect(page.getByRole('button')).toHaveText(['Sign out']);   // read-only

  await page.goto('/pharmacy/queue.php');
  await page.getByLabel('Go to order #').fill('99999');
  await page.getByRole('button', { name: 'Open' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Order #99999 not found');
});

test('queue has no horizontal scrolling', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await expect(queueList(page)).toBeVisible();
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth
  );
  expect(overflow).toBeLessThanOrEqual(0);
});
