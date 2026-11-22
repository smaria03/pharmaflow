// M7 (catalog), M8 (deliveries, corrections, history; stale-stock check ADR-010) and S3 (stock warnings).
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
// Other specs change stock levels, so the S3 test checks the ordering rule, not fixed rows.
// Tests that add medications use unique names, so runs and projects don't collide.
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';
const LOCKED = 'Used in orders – deactivate and add a new medication to change this';
const STATUS_RANK = { out_of_stock: 0, low: 1, in_stock: 2 };

async function signIn(page, username = 'admin.01') {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
}

const uniqueName = () => `Testmed ${Date.now()}${Math.floor(Math.random() * 1000)}`;

/** Adds a medication through the form and returns its display name. */
async function addMedication(page, name, strength = '10 mg', form = 'Tablet', minimum = '5') {
  await page.goto('/admin/medications.php');
  await page.getByRole('link', { name: 'Add medication' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Add medication');
  await page.getByLabel('Name').fill(name);
  await page.getByLabel('Strength').fill(strength);
  await page.getByLabel('Form').selectOption({ label: form });
  await page.getByLabel('Minimum level').fill(minimum);
  await page.getByRole('button', { name: 'Save' }).click();
  return `${name} ${strength} ${form.toLowerCase()}`;
}

/**
 * Opens the catalog searched for one medication (S4), so it is found on any page.
 * The search matches the name: the first word of a seed medication, "Testmed <digits>" for one added here.
 */
async function searchCatalog(page, displayName) {
  const words = displayName.split(' ');
  const query = words[0] === 'Testmed' ? words.slice(0, 2).join(' ') : words[0];
  await page.goto(`/admin/medications.php?q=${encodeURIComponent(query)}`);
}

async function openStock(page, displayName) {
  await searchCatalog(page, displayName);
  await page.getByRole('link', { name: `Stock for ${displayName}`, exact: true }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(displayName);
}

test('S3: catalog lists Out of stock, then Low, then the rest alphabetically, with a count on top', async ({ page }) => {
  await signIn(page);
  await expect(page).toHaveURL(/\/admin\/medications\.php$/);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Catalog and stock');

  // every page (S4): the order runs across pages
  const rows = [];
  for (;;) {
    rows.push(...await page.locator('.catalog-table tbody tr').evaluateAll((trs) => trs.map((tr) => ({
      status: tr.dataset.status, active: tr.dataset.active === '1', name: tr.dataset.name,
    }))));
    const next = page.getByRole('link', { name: 'Next' });
    if (await next.count() === 0) break;
    await next.click();
  }
  const active = rows.filter((r) => r.active);
  const firstInactive = rows.findIndex((r) => !r.active);
  expect(firstInactive === -1 || rows.slice(firstInactive).every((r) => !r.active)).toBe(true);
  for (let i = 1; i < active.length; i++) {
    const [a, b] = [active[i - 1], active[i]];
    expect(STATUS_RANK[a.status], `${a.name} before ${b.name}`).toBeLessThanOrEqual(STATUS_RANK[b.status]);
    if (a.status === b.status && a.status === 'in_stock') {
      expect(a.name.localeCompare(b.name, 'en', { sensitivity: 'base' }), `${a.name} before ${b.name}`).toBeLessThanOrEqual(0);
    }
  }
  expect(active[0].status).toBe('out_of_stock');   // Ceftriaxone: never delivered in any spec

  const warnings = active.filter((r) => r.status !== 'in_stock').length;
  await expect(page.locator('.catalog-summary'))   // plus a decorative ⚠ icon (aria-hidden)
    .toContainText(`${warnings} ${warnings === 1 ? 'medication' : 'medications'} low or out of stock`);
  // status is text, not colour only (Ceftriaxone is on page 1; the loop above ended on the last page)
  await page.goto('/admin/medications.php?q=Ceftriaxone');
  await expect(page.locator('.catalog-table tbody tr', { hasText: 'Ceftriaxone' }).first()).toContainText('Out of stock');
});

test('M7: add a medication; a duplicate is rejected next to the field with the typed data kept', async ({ page }) => {
  await signIn(page);
  const name = uniqueName();
  const displayName = await addMedication(page, name);
  await expect(page).toHaveURL(/\/admin\/medications\.php$/);
  await expect(page.getByRole('status').first()).toHaveText('Medication added.');
  await expect(page.locator('.catalog-table tbody tr', { hasText: displayName })).toContainText('Out of stock');

  await addMedication(page, name.toUpperCase(), '10 MG');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Add medication');
  await expect(page.locator('#name-error')).toHaveText('A medication with this name, strength and form already exists');
  await expect(page.getByLabel('Name')).toHaveValue(name.toUpperCase());
  await expect(page.getByLabel('Name')).toHaveAttribute('aria-invalid', 'true');
});

test('M7: a used medication shows name, strength and form read-only; minimum level is still editable', async ({ page }) => {
  await signIn(page);
  await searchCatalog(page, 'Vancomycin 1 g vial');
  await page.getByRole('link', { name: 'Edit Vancomycin 1 g vial', exact: true }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Edit medication');
  for (const label of ['Name', 'Strength', 'Form']) {
    await expect(page.getByLabel(label)).toBeDisabled();
  }
  await expect(page.getByText(LOCKED)).toBeVisible();
  await expect(page.getByText(/Stock is changed only on the stock page/)).toBeVisible();

  await page.getByLabel('Minimum level').fill('16');
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByRole('status').first()).toHaveText('Medication saved.');
  await page.getByRole('link', { name: 'Edit Vancomycin 1 g vial', exact: true }).click();
  await expect(page.getByLabel('Minimum level')).toHaveValue('16');
  await page.getByLabel('Minimum level').fill('15');   // restore the seed value
  await page.getByRole('button', { name: 'Save' }).click();
});

test('M7: a deactivated medication is hidden from the nurse\'s order form', async ({ page, browser }) => {
  await signIn(page);
  const name = uniqueName();
  const displayName = await addMedication(page, name);

  const nurseContext = await browser.newContext();
  const nurse = await nurseContext.newPage();
  await signIn(nurse, 'nurse.im01');
  await nurse.goto('/ward/new-order.php');
  await expect(nurse.locator('.catalog__item', { hasText: displayName })).toHaveCount(1);

  await searchCatalog(page, displayName);
  await page.getByRole('link', { name: `Edit ${displayName}`, exact: true }).click();
  await page.getByLabel('Active').uncheck();
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(page.locator('.catalog-table tbody tr', { hasText: displayName })).toContainText('Inactive');

  await nurse.reload();
  await expect(nurse.locator('.catalog__item', { hasText: displayName })).toHaveCount(0);
  await nurseContext.close();
});

test('M8: delivery and correction update the stock and appear in the history, newest first', async ({ page }) => {
  await signIn(page);
  const displayName = await addMedication(page, uniqueName());
  await openStock(page, displayName);
  await expect(page.locator('.stock-current')).toHaveText('0');

  await page.getByLabel('Quantity received').fill('50');
  await page.getByRole('button', { name: 'Record delivery' }).click();
  await expect(page.getByRole('status').first()).toHaveText('Delivery of 50 recorded. Stock is now 50.');

  await page.getByLabel('Counted quantity').fill('47');
  await page.getByLabel('Reason').fill('Three tablets damaged');
  await page.getByRole('button', { name: 'Record correction' }).click();
  await expect(page.getByRole('status').first()).toHaveText('Correction of -3 recorded. Stock is now 47.');
  await expect(page.locator('.stock-current')).toHaveText('47');

  const history = page.locator('.stock-history tbody tr');
  await expect(history).toHaveCount(2);
  await expect(history.nth(0)).toContainText(/admin\.01\s*Correction\s*-3\s*Three tablets damaged/);
  await expect(history.nth(1)).toContainText(/admin\.01\s*Delivery\s*\+50/);

  await page.getByLabel('Counted quantity').fill('47');
  await page.getByLabel('Reason').fill('Weekly count');
  await page.getByRole('button', { name: 'Record correction' }).click();
  await expect(page.locator('#counted-error')).toHaveText('No change to record');
  await expect(history).toHaveCount(2);
});

test('M8: shipment history rows show the order number', async ({ page }) => {
  await signIn(page);
  await openStock(page, 'Omeprazole 20 mg capsule');
  await expect(page.locator('.stock-history tbody tr', { hasText: 'Order #1001' })).toContainText('pharm.01');
});

test('ADR-010: a correction is refused when stock changed after the form was opened', async ({ page, context }) => {
  await signIn(page);
  const displayName = await addMedication(page, uniqueName());
  await openStock(page, displayName);   // this tab shows stock 0

  const other = await context.newPage();   // same admin, second tab: a delivery arrives meanwhile
  await openStock(other, displayName);
  await other.getByLabel('Quantity received').fill('20');
  await other.getByRole('button', { name: 'Record delivery' }).click();
  await expect(other.locator('.stock-current')).toHaveText('20');

  await page.getByLabel('Counted quantity').fill('5');
  await page.getByLabel('Reason').fill('Weekly count');
  await page.getByRole('button', { name: 'Record correction' }).click();
  await expect(page.locator('#counted-error')).toHaveText('Stock changed since you opened this form (now 20). Please recount.');
  await expect(page.locator('.stock-current')).toHaveText('20');
  await expect(page.getByLabel('Counted quantity')).toHaveValue('');
  await expect(page.getByLabel('Reason')).toHaveValue('Weekly count');
  await expect(page.locator('.stock-history tbody tr')).toHaveCount(1);   // only the delivery
});

test('ADR-014: an edit is refused when the medication changed after the form was opened', async ({ page, context }) => {
  await signIn(page);
  const displayName = await addMedication(page, uniqueName());   // active, minimum level 5
  await searchCatalog(page, displayName);
  await page.getByRole('link', { name: `Edit ${displayName}`, exact: true }).click();

  const other = await context.newPage();   // same admin, second tab: changes the minimum meanwhile
  await other.goto(page.url());
  await other.getByLabel('Minimum level').fill('9');
  await other.getByRole('button', { name: 'Save' }).click();
  await expect(other.getByRole('status').first()).toHaveText('Medication saved.');

  await page.getByLabel('Active').uncheck();
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByRole('alert')).toHaveText('This medication changed since you opened it. Check the new values and try again.');
  await expect(page.getByLabel('Minimum level')).toHaveValue('9');   // fresh values, not the typed ones
  await expect(page.getByLabel('Active')).toBeChecked();

  await page.getByLabel('Active').uncheck();   // saving again from the fresh values works
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByRole('status').first()).toHaveText('Medication saved.');
  await expect(page.locator('.catalog-table tbody tr', { hasText: displayName })).toContainText('Inactive');
});
