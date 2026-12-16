// F1 availability warning on New order and F3 Ward equipment on My ward's orders (INTEGRATION_SPEC sections 1, 6).
// MedAsset is the stub tests/stub/medasset.php on :8090 (started by playwright.config.js); config.local.php points
// medasset.base_url at it. The stub answers by department: ICU 2 available, ONC none available, IM 404 (not in
// MedAsset), PED no pumps, SURG 500. Needs the seed data.
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';

async function signIn(page, username) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await page.waitForLoadState('load');
}

async function add(page, name) {
  await page.getByLabel('Search medications').fill(name.split(' ')[0]);
  await page.getByRole('button', { name: `Add ${name}` }).click();
  return page.locator('#order-lines .order-line', { hasText: name });
}

const VANCOMYCIN = 'Vancomycin 1 g vial';
const PARACETAMOL = 'Paracetamol 500 mg tablet';

test('F1: a pump medication shows the pumps available in the ward; other lines show nothing', async ({ page }) => {
  await signIn(page, 'nurse.icu03');
  await page.goto('/ward/new-order.php');

  await page.getByLabel('Search medications').fill('Vancomycin');
  const item = page.locator('.catalog__item', { hasText: VANCOMYCIN });
  await expect(item.locator('.catalog__equipment')).toHaveText('Needs an infusion pump');

  const line = await add(page, VANCOMYCIN);
  const status = line.locator('.equipment-status');
  await expect(status).toHaveText('✓ 2 infusion pumps available in ICU');
  await expect(status).toHaveClass(/equipment-status--available/);
  await expect(page.locator('#order-status')).toContainText('2 infusion pumps available in ICU');   // announced
  const describedBy = await line.locator('input[type="number"]').getAttribute('aria-describedby');
  expect(describedBy).toContain(await status.getAttribute('id'));

  const other = await add(page, PARACETAMOL);
  await expect(other.locator('.equipment-status')).toBeHidden();
  await expect(page.locator('.catalog__item', { hasText: PARACETAMOL }).locator('.catalog__equipment')).toHaveCount(0);
});

test('F1: no pump available is a warning, and ordering is never blocked', async ({ page }) => {
  await signIn(page, 'nurse.onc01');
  await page.goto('/ward/new-order.php');
  const line = await add(page, 'Ceftriaxone 1 g vial');
  const status = line.locator('.equipment-status');
  await expect(status).toHaveText('⚠ No infusion pump available in Oncology (2 unavailable)');
  await expect(status).toHaveClass(/equipment-status--none_available/);

  await page.getByRole('button', { name: 'Submit order' }).click();
  await expect(page.locator('.flash')).toContainText('submitted');
});

test('F1 T4: a ward MedAsset does not have shows "no infusion pumps registered"', async ({ page }) => {
  await signIn(page, 'nurse.im01');
  await page.goto('/ward/new-order.php');
  const line = await add(page, 'Sodium chloride 0.9% 500 ml bag');
  await expect(line.locator('.equipment-status')).toHaveText('No infusion pumps registered in Internal Medicine');
});

test('F1 T2: MedAsset failing shows the neutral message; the order is still submitted', async ({ page }) => {
  await signIn(page, 'nurse.sur02');
  await page.goto('/ward/new-order.php');
  const line = await add(page, VANCOMYCIN);
  await expect(line.locator('.equipment-status')).toHaveText('Equipment status unavailable right now');
  await expect(line.locator('.equipment-status')).toHaveClass(/equipment-status--unknown/);
  await page.getByRole('button', { name: 'Submit order' }).click();
  await expect(page.locator('.flash')).toContainText('submitted');
});

test('F1: the message stays on the line when the form comes back with an error', async ({ page }) => {
  await signIn(page, 'nurse.icu03');
  await page.goto('/ward/new-order.php');
  await add(page, VANCOMYCIN);
  await page.getByLabel('Urgent').check();   // no reason: the server refuses and redraws the lines
  await page.getByRole('button', { name: 'Submit order' }).click();
  await expect(page.locator('.error-summary')).toBeVisible();
  const line = page.locator('#order-lines .order-line', { hasText: VANCOMYCIN });
  await expect(line.locator('.equipment-status')).toHaveText('✓ 2 infusion pumps available in ICU');
});

test('F3: My ward\'s orders lists the ward\'s pumps with their status', async ({ page }) => {
  await signIn(page, 'nurse.icu03');
  await page.goto('/ward/orders.php');
  const panel = page.getByRole('region', { name: 'Ward equipment' });
  await expect(panel).toContainText('✓ 2 infusion pumps available in ICU');
  const rows = panel.locator('tbody tr');
  await expect(rows).toHaveCount(2);
  await expect(rows.first()).toContainText('EQ-0001');
  await expect(rows.first()).toContainText('ICU Room 3');
  await expect(rows.first()).toContainText('Available');
});

test('F3: unavailable pumps say so in text; failures and unknown wards show only a message', async ({ browser }) => {
  async function panelFor(username) {
    const page = await (await browser.newContext()).newPage();   // one signed-in nurse per context
    await signIn(page, username);
    await page.goto('/ward/orders.php');
    return page.getByRole('region', { name: 'Ward equipment' });
  }

  const oncology = await panelFor('nurse.onc01');
  await expect(oncology.locator('tbody tr').first()).toContainText('Unavailable');

  const surgery = await panelFor('nurse.sur02');
  await expect(surgery).toContainText('Equipment status unavailable right now');
  await expect(surgery.locator('table')).toHaveCount(0);

  const internal = await panelFor('nurse.im01');
  await expect(internal).toContainText('No infusion pumps registered in Internal Medicine');
  await expect(internal.locator('table')).toHaveCount(0);
});

test('F3: the 4-second refresh does not include the panel (MedAsset is not polled)', async ({ page }) => {
  await signIn(page, 'nurse.icu03');
  const fragment = await page.request.get('/ward/orders.php?fragment=1');
  expect(fragment.status()).toBe(200);
  expect(await fragment.text()).not.toContain('Ward equipment');
});
