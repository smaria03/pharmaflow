// F4: a nurse reports a pump fault to MedAsset from Ward equipment (INTEGRATION_SPEC E2 v1.1, ADR-020).
// MedAsset is the stub tests/stub/medasset.php on :8090 (started by playwright.config.js). ICU: EQ-0001 → 201,
// EQ-0007 → 409 open repair; Oncology: both pumps unavailable; Surgery: E1 fails. "[stub:503]" in a description
// makes the stub answer 503 (only the stub knows it). Needs the seed data.
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';
const TEXT = 'Screen goes black after a few minutes; alarms still sound.';
const UNCONFIRMED = 'MedAsset did not confirm your report. Check Ward equipment before reporting again.';

async function signIn(page, username) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await page.waitForLoadState('load');
}

async function openForm(page, code) {
  await page.goto('/ward/orders.php');
  const panel = page.getByRole('region', { name: 'Ward equipment' });
  await panel.getByRole('link', { name: `Report fault on Infusion Pump ${code}` }).click();
  await page.waitForLoadState('load');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Report a fault');
}

async function submit(page, text) {
  await page.getByLabel('Describe the fault').fill(text);
  await page.getByRole('button', { name: 'Report fault' }).click();
  await page.waitForLoadState('load');
}

test('F4: a nurse reports a fault and is back on Ward equipment with the work order number', async ({ page }) => {
  await signIn(page, 'nurse.icu03');
  await openForm(page, 'EQ-0001');
  await expect(page.locator('main')).toContainText('EQ-0001');
  await expect(page.locator('main')).toContainText('ICU Room 3');

  await submit(page, TEXT);
  await expect(page).toHaveURL(/\/ward\/orders\.php(#ward-equipment)?$/);
  const flash = page.locator('.flash');
  await expect(flash).toContainText('Fault reported to MedAsset');
  expect((await flash.textContent()).trim()).toMatch(/^Fault reported to MedAsset \(work order #\d+\)$/);
  await expect(page.getByRole('region', { name: 'Ward equipment' })).toBeVisible();
});

test('F4: a device with an open repair says so and keeps the description', async ({ page }) => {
  await signIn(page, 'nurse.icu03');
  await openForm(page, 'EQ-0007');
  await submit(page, TEXT);
  await expect(page.locator('.error-summary')).toContainText('This device already has an open repair in MedAsset');
  await expect(page.getByLabel('Describe the fault')).toHaveValue(TEXT);
});

test('F4: a too short description is refused on the field and kept', async ({ page }) => {
  await signIn(page, 'nurse.icu03');
  await openForm(page, 'EQ-0001');
  await submit(page, '  Broken  ');
  const summary = page.locator('.error-summary');
  await expect(summary).toContainText('Enter a description of 10 to 1000 characters');
  await expect(summary.getByRole('link')).toHaveAttribute('href', '#description');
  const field = page.getByLabel('Describe the fault');
  await expect(field).toHaveValue('  Broken  ');
  await expect(field).toHaveAttribute('aria-invalid', 'true');
});

test('F4 T2: MedAsset failing twice shows "did not confirm" and keeps the description', async ({ page }) => {
  await signIn(page, 'nurse.icu03');
  await openForm(page, 'EQ-0001');
  const text = `${TEXT} [stub:503]`;
  await submit(page, text);
  await expect(page.locator('.error-summary')).toContainText(UNCONFIRMED);
  await expect(page.getByLabel('Describe the fault')).toHaveValue(text);
});

test('F4: Report fault only on available devices, never when MedAsset gave no list', async ({ browser }) => {
  async function panelFor(username) {
    const page = await (await browser.newContext()).newPage();
    await signIn(page, username);
    await page.goto('/ward/orders.php');
    return page.getByRole('region', { name: 'Ward equipment' });
  }
  const icu = await panelFor('nurse.icu03');
  await expect(icu.getByRole('link', { name: /^Report fault/ })).toHaveCount(2);

  const oncology = await panelFor('nurse.onc01');   // both unavailable
  await expect(oncology.locator('tbody tr')).toHaveCount(2);
  await expect(oncology.getByRole('link', { name: /^Report fault/ })).toHaveCount(0);

  const surgery = await panelFor('nurse.sur02');    // E1 fails
  await expect(surgery.getByRole('link', { name: /^Report fault/ })).toHaveCount(0);
});

test('F4: another ward\'s device is refused, by link and by a crafted POST', async ({ page }) => {
  await signIn(page, 'nurse.icu03');
  await page.goto('/ward/report-fault.php?equipment=EQ-0002');   // an Oncology pump
  await expect(page.locator('.error-summary')).toContainText('Only available devices of your ward can be reported');
  await expect(page.getByLabel('Describe the fault')).toHaveCount(0);

  await openForm(page, 'EQ-0001');
  const token = await page.locator('form:has(#description) input[name="csrf_token"]').inputValue();
  const response = await page.request.post('/ward/report-fault.php?equipment=EQ-0002', {
    form: { csrf_token: token, description: TEXT },
  });
  expect(response.status()).toBe(200);
  expect(await response.text()).toContain('Only available devices of your ward can be reported');
});

test('F4: a code that is not a device code is not found', async ({ page }) => {
  await signIn(page, 'nurse.icu03');
  const response = await page.goto('/ward/report-fault.php?equipment=..%2Fx');
  expect(response?.status()).toBe(404);
});

test('F4: only nurses, and only with the form\'s CSRF token', async ({ page }) => {
  await signIn(page, 'pharm.01');
  const forbidden = await page.goto('/ward/report-fault.php?equipment=EQ-0001');
  expect(forbidden?.status()).toBe(403);
  await page.getByRole('button', { name: 'Sign out' }).click();

  await signIn(page, 'nurse.icu03');
  await openForm(page, 'EQ-0001');
  await page.locator('form:has(#description) input[name="csrf_token"]').evaluate((el) => { el.value = 'tampered'; });
  const [response] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/report-fault.php') && r.request().method() === 'POST'),
    submit(page, TEXT),
  ]);
  expect(response.status()).toBe(400);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('This form has expired');
});

test('F4 NF4: the form fits a 360 px screen', async ({ page }) => {
  await page.setViewportSize({ width: 360, height: 740 });
  await signIn(page, 'nurse.icu03');
  await openForm(page, 'EQ-0001');
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
  expect(overflow).toBe(0);
  const button = await page.getByRole('button', { name: 'Report fault' }).boundingBox();
  expect(button.height).toBeGreaterThanOrEqual(44);
});
