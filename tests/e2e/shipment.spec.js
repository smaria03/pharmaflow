// M3 (confirm shipment), M4 (partial shipment, close order) and S2 (in preparation).
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
// Every test works on orders it creates itself, so the seeded queue used by queue.spec.js stays intact.
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';
const CHANGED = 'This order changed since you opened it. Check the new values and try again.';

async function signIn(page, username) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
}

/** A page in its own browser context (its own session), signed in as the given user. */
async function pageAs(browser, username) {
  const context = await browser.newContext();
  const page = await context.newPage();
  await signIn(page, username);
  return page;
}

/** nurse.sur02 submits an order; lines: [[medication, quantity], ...]. Returns the order number. */
async function nurseOrders(browser, lines) {
  const page = await pageAs(browser, 'nurse.sur02');
  await page.goto('/ward/new-order.php');
  for (const [medication, quantity] of lines) {
    await page.getByLabel('Search medications').fill(medication.split(' ')[0]);
    await page.getByLabel(`Quantity for ${medication}`, { exact: true }).fill(String(quantity));
    await page.getByRole('button', { name: `Add ${medication}` }).click();
  }
  await page.getByRole('button', { name: 'Submit order' }).click();
  await expect(page).toHaveURL(/\/ward\/order\.php\?id=\d+$/);
  const id = Number(new URL(page.url()).searchParams.get('id'));
  await page.context().close();
  return id;
}

/** S2 is a gate: Confirm shipment only after Start preparing. */
async function startPreparing(page) {
  await page.getByRole('button', { name: 'Start preparing' }).click();
  await expect(page.locator('.details .badge--in_preparation')).toHaveText('In preparation');
}

const toSend = (page, medication) => page.getByLabel(`To send for ${medication}`, { exact: true });
const PARACETAMOL = 'Paracetamol 500 mg tablet';
const CEFTRIAXONE = 'Ceftriaxone 1 g vial';

test('S2: start preparing; the queue shows who is preparing it', async ({ page, browser }) => {
  const id = await nurseOrders(browser, [[PARACETAMOL, 5]]);
  await signIn(page, 'pharm.01');
  await page.goto(`/pharmacy/order.php?id=${id}`);
  await page.getByRole('button', { name: 'Start preparing' }).click();

  await expect(page.getByRole('status').first()).toHaveText(`Order #${id} is in preparation.`);
  await expect(page.locator('.details .badge--in_preparation')).toHaveText('In preparation');
  await expect(page.getByRole('button', { name: 'Start preparing' })).toHaveCount(0);

  await page.goto('/pharmacy/queue.php');
  await expect(page.locator(`[data-order-id="${id}"]`)).toContainText(/In preparation by pharm\.01 since today at \d{2}:\d{2}/);
});

test('M3: full shipment with the default quantities; the ward sees "Sent today at HH:MM"', async ({ page, browser }) => {
  const id = await nurseOrders(browser, [[PARACETAMOL, 5]]);
  await signIn(page, 'pharm.01');
  await page.goto(`/pharmacy/order.php?id=${id}`);
  await startPreparing(page);
  await expect(toSend(page, PARACETAMOL)).toHaveValue('5');
  await page.getByRole('button', { name: 'Confirm shipment' }).click();

  await expect(page.getByRole('status').first()).toHaveText(`Order #${id} sent.`);   // on the queue (#28)
  await page.goto(`/pharmacy/order.php?id=${id}`);
  await expect(page.getByRole('button', { name: 'Confirm shipment' })).toHaveCount(0);   // read-only now

  const ward = await pageAs(browser, 'nurse.sur02');
  await ward.goto(`/ward/order.php?id=${id}`);
  await expect(ward.getByText(/^Sent today at \d{2}:\d{2}$/)).toBeVisible();   // #33
  await ward.context().close();
});

test('M4: partial shipment keeps the order in the queue; closing it shows Not supplied and the reason', async ({ page, browser }) => {
  const id = await nurseOrders(browser, [[CEFTRIAXONE, 3], [PARACETAMOL, 5]]);   // Ceftriaxone stock is 0
  await signIn(page, 'pharm.01');
  await page.goto(`/pharmacy/order.php?id=${id}`);
  await startPreparing(page);
  await expect(toSend(page, CEFTRIAXONE)).toHaveValue('0');
  await page.getByRole('button', { name: 'Confirm shipment' }).click();
  await expect(page.getByRole('status').first()).toHaveText(`Order #${id} partially sent: 1 item still pending.`);

  await page.goto('/pharmacy/queue.php');
  await expect(page.locator(`[data-order-id="${id}"] .badge--partially_sent`)).toHaveText('Partially sent');

  const ward = await pageAs(browser, 'nurse.sur02');
  await ward.goto(`/ward/order.php?id=${id}`);
  await expect(ward.getByText('1 item still pending')).toBeVisible();
  await expect(ward.getByRole('row', { name: /Ceftriaxone 1 g vial\s+3\s+0\s+3/ })).toBeVisible();

  await page.goto(`/pharmacy/order.php?id=${id}`);
  await page.getByText('Close order', { exact: true }).click();
  await page.getByLabel('Reason for closing').fill('Ceftriaxone out of stock until Monday');
  await page.getByRole('button', { name: 'Confirm close order' }).click();
  await expect(page.getByRole('status').first()).toHaveText(`Order #${id} closed.`);
  await page.goto('/pharmacy/queue.php');
  await expect(page.locator(`[data-order-id="${id}"]`)).toHaveCount(0);

  await ward.reload();
  await expect(ward.locator('.details .badge--closed')).toHaveText('Closed – not fully supplied');
  await expect(ward.getByRole('columnheader', { name: 'Not supplied' })).toBeVisible();
  await expect(ward.getByRole('list', { name: 'Timeline' })).toContainText('Ceftriaxone out of stock until Monday');
  await ward.context().close();
});

test('M3: the banner says the order was updated, without touching what was typed', async ({ page, browser }) => {
  const id = await nurseOrders(browser, [[PARACETAMOL, 5]]);
  await signIn(page, 'pharm.01');
  await page.goto(`/pharmacy/order.php?id=${id}`);
  await startPreparing(page);
  await page.evaluate(() => { window.__notReloaded = true; });
  await toSend(page, PARACETAMOL).fill('3');

  const other = await pageAs(browser, 'pharm.04');   // S2b: a colleague stops preparing it meanwhile
  await other.goto(`/pharmacy/order.php?id=${id}`);
  await other.getByRole('button', { name: 'Stop preparing' }).click();
  await other.context().close();

  await expect(page.locator('#order-banner')).toContainText('This order was updated', { timeout: 5000 });
  await expect(page.locator('#order-banner').getByRole('link', { name: 'Reload' })).toBeVisible();
  await expect(toSend(page, PARACETAMOL)).toHaveValue('3');
  expect(await page.evaluate(() => window.__notReloaded)).toBe(true);

  // Submitting the stale form saves nothing and shows the fresh order.
  await page.getByRole('button', { name: 'Confirm shipment' }).click();
  await expect(page.getByRole('alert')).toHaveText(CHANGED);
  await expect(page.locator('.details .badge--submitted')).toHaveText('Submitted');
  await expect(toSend(page, PARACETAMOL)).toHaveValue('5');
});

test('M3: a quantity above the maximum is rejected by the server next to its field', async ({ page, browser }) => {
  const id = await nurseOrders(browser, [[PARACETAMOL, 5]]);
  await signIn(page, 'pharm.01');
  await page.goto(`/pharmacy/order.php?id=${id}`);
  await startPreparing(page);
  await toSend(page, PARACETAMOL).evaluate((input) => input.removeAttribute('max'));
  await toSend(page, PARACETAMOL).fill('99');
  await page.getByRole('button', { name: 'Confirm shipment' }).click();

  await expect(page.locator('.shipment .field__error')).toHaveText('Enter a whole number from 0 to 5');
  await expect(toSend(page, PARACETAMOL)).toHaveValue('99');
  await expect(toSend(page, PARACETAMOL)).toHaveAttribute('aria-invalid', 'true');
});

test('pharmacy order detail has no horizontal scrolling', async ({ page, browser }) => {
  const id = await nurseOrders(browser, [[CEFTRIAXONE, 3], [PARACETAMOL, 5]]);
  await signIn(page, 'pharm.01');
  await page.goto(`/pharmacy/order.php?id=${id}`);
  await page.getByText('Close order', { exact: true }).click();
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth - document.documentElement.clientWidth
  );
  expect(overflow).toBeLessThanOrEqual(0);
});
