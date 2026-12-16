// S2 as a gate (Confirm shipment only after Start preparing) and S2b (Stop preparing), ADR-018.
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
// Every test works on an order it creates, so the seeded queue stays as it is.
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';
const CHANGED = 'This order changed since you opened it. Check the new values and try again.';

async function signIn(page, username) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await page.waitForLoadState('load');
}

async function pageAs(browser, username) {
  const page = await (await browser.newContext()).newPage();
  await signIn(page, username);
  return page;
}

/** nurse.sur02 orders 2 Paracetamol; returns the order number. */
async function newOrder(browser) {
  const nurse = await pageAs(browser, 'nurse.sur02');
  await nurse.goto('/ward/new-order.php');
  await nurse.getByLabel('Search medications').fill('Paracetamol');   // page 2 of the catalog since A3
  await nurse.getByRole('button', { name: 'Add Paracetamol 500 mg tablet' }).click();
  await nurse.getByRole('button', { name: 'Submit order' }).click();
  const id = Number(new URL(nurse.url()).searchParams.get('id'));
  await nurse.context().close();
  return id;
}

const badge = (page) => page.locator('.details .badge').first();

test('S2: a submitted order cannot be confirmed until Start preparing; the reason is shown and announced', async ({ page, browser }) => {
  const id = await newOrder(browser);
  await signIn(page, 'pharm.01');
  await page.goto(`/pharmacy/order.php?id=${id}`);

  const confirm = page.getByRole('button', { name: 'Confirm shipment' });
  await expect(confirm).toBeDisabled();
  await expect(page.getByLabel('To send for Paracetamol 500 mg tablet', { exact: true })).toBeDisabled();
  const hint = page.locator(`#${await confirm.getAttribute('aria-describedby')}`);
  await expect(hint).toHaveText('Start preparing first');
  await expect(hint).toBeVisible();
  await expect(page.locator('summary', { hasText: 'Close order' })).toBeVisible();   // closing stays allowed

  // a crafted POST: re-enable the controls in the page and submit anyway; the server refuses it
  await page.evaluate(() => document.querySelectorAll('form.shipment :disabled').forEach((el) => { el.disabled = false; }));
  await confirm.click();
  await expect(page.getByRole('alert')).toHaveText(CHANGED);
  await expect(badge(page)).toHaveText('Submitted');

  await page.getByRole('button', { name: 'Start preparing' }).click();
  await expect(confirm).toBeEnabled();
  await expect(page.locator('#ship-hint')).toHaveCount(0);
});

test('S2b: any pharmacist can stop preparing; the order keeps its place and can be started again', async ({ page, browser }) => {
  const id = await newOrder(browser);
  const first = await pageAs(browser, 'pharm.01');
  await first.goto(`/pharmacy/order.php?id=${id}`);
  await first.getByRole('button', { name: 'Start preparing' }).click();
  await expect(badge(first)).toHaveText('In preparation');

  await signIn(page, 'pharm.04');
  await page.goto('/pharmacy/queue.php');
  const queueBefore = await page.locator('.queue__item').evaluateAll((items) => items.map((i) => i.dataset.orderId));
  await page.goto(`/pharmacy/order.php?id=${id}`);
  await page.getByRole('button', { name: 'Stop preparing' }).click();
  await expect(page.getByRole('status').first()).toHaveText(`Order #${id} is no longer in preparation.`);
  await expect(badge(page)).toHaveText('Submitted');
  await expect(page.getByRole('list', { name: 'Timeline' }).locator('li').last()).toContainText(/Stopped preparing · .+ · pharm\.04/);

  await page.goto('/pharmacy/queue.php');
  const queueAfter = await page.locator('.queue__item').evaluateAll((items) => items.map((i) => i.dataset.orderId));
  expect(queueAfter.indexOf(String(id))).toBe(queueBefore.indexOf(String(id)));
  await expect(page.locator(`[data-order-id="${id}"]`)).not.toContainText('In preparation by');

  // the first pharmacist's page is stale now: Stop preparing again is refused
  await first.getByRole('button', { name: 'Stop preparing' }).click();
  await expect(first.getByRole('alert')).toHaveText(CHANGED);
  await first.getByRole('button', { name: 'Start preparing' }).click();   // any pharmacist can start again
  await expect(badge(first)).toHaveText('In preparation');
  await first.context().close();
});
