// S4 (catalog) and S5 (user accounts): search, filters and pages, with the state in the URL.
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
// Other specs add medications and accounts, so totals are read from the page, never assumed.
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';

async function signIn(page, username = 'admin.01') {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await page.waitForLoadState('load');   // tests here read styles: wait for the stylesheet (LESSONS.md)
}

const summary = (page) => page.locator('.list-summary');
const query = (page) => Object.fromEntries(new URL(page.url()).searchParams);

/** "Showing 11–14 of 14" → { from: 11, to: 14, total: 14 } */
async function showing(page) {
  const [, from, to, total] = (await summary(page).textContent()).match(/Showing (\d+)–(\d+) of (\d+)/);
  return { from: Number(from), to: Number(to), total: Number(total) };
}

test('S4: pages of 10 with Showing, Previous and Next; the count covers the whole catalog', async ({ page }) => {
  await signIn(page);
  const first = await showing(page);
  expect(first).toMatchObject({ from: 1, to: 10 });
  expect(first.total).toBeGreaterThanOrEqual(14);
  await expect(page.locator('.catalog-table tbody tr')).toHaveCount(10);
  await expect(page.getByRole('link', { name: 'Previous' })).toHaveCount(0);   // shown, but not a link
  await expect(page.locator('.pagination [aria-disabled="true"]', { hasText: 'Previous' })).toBeVisible();

  await page.getByRole('link', { name: 'Next' }).click();
  expect(query(page)).toEqual({ page: '2' });
  expect(await showing(page)).toMatchObject({ from: 11 });

  // The count is the whole catalog's on every page and filter. Other specs run at the same time and add
  // medications, so compare two reads taken back to back, and retry if one landed in between.
  const countAt = async (path) => (await (await page.request.get(path)).text())
    .match(/(\d+) medications? low or out of stock/)[1];
  await expect.poll(async () => {
    const [plain, paged, filtered] = [await countAt('/admin/medications.php'),
      await countAt('/admin/medications.php?page=2'), await countAt('/admin/medications.php?status=inactive&q=zzz')];
    return plain === paged && paged === filtered;
  }).toBe(true);
});

test('S4: search and filter are in the URL; reload and Back keep them; applying resets to page 1', async ({ page }) => {
  await signIn(page);
  await page.goto('/admin/medications.php?page=2');
  await expect(page.getByLabel('Stock status').locator('option'))   // UX review #30: every badge status
    .toHaveText(['All', 'In stock', 'Low', 'Out of stock', 'Inactive']);
  await page.getByLabel('Search medications').fill('AMOX');
  await page.getByLabel('Stock status').selectOption({ label: 'Low' });
  await page.getByRole('button', { name: 'Search' }).click();
  expect(query(page)).toEqual({ q: 'AMOX', status: 'low' });   // no page: back to page 1
  const names = page.locator('.catalog-table tbody th');
  await expect(names).toHaveText(['Amoxicillin 500 mg capsule']);

  await page.reload();
  await expect(page.getByLabel('Search medications')).toHaveValue('AMOX');
  await expect(page.getByLabel('Stock status')).toHaveValue('low');
  await expect(names).toHaveText(['Amoxicillin 500 mg capsule']);

  await page.goBack();
  expect(query(page)).toEqual({ page: '2' });

  await page.goto('/admin/medications.php?q=zzz');
  await expect(page.getByText('No medications match.')).toBeVisible();
  await expect(page.locator('.pagination')).toHaveCount(0);
  await page.getByRole('link', { name: 'Clear' }).click();
  expect(query(page)).toEqual({});
});

test('S4, S5: an invalid or out-of-range page redirects to the nearest valid page', async ({ page }) => {
  await signIn(page);
  await page.goto('/admin/medications.php?page=99');
  const last = Number(query(page).page);
  expect(last).toBeGreaterThanOrEqual(2);
  await expect(page.locator('.pagination [aria-disabled="true"]', { hasText: 'Next' })).toBeVisible();
  for (const bad of ['abc', '0', '-1']) {
    const response = await page.goto(`/admin/medications.php?status=low&page=${bad}`);
    expect(response?.status()).toBe(200);
    expect(query(page)).toEqual({ status: 'low' });
  }
  await page.goto('/admin/users.php?page=99');   // other specs add accounts: there may be 1 page or more
  expect(query(page).page ?? '1').not.toBe('99');
  await expect(page.locator('.pagination [aria-disabled="true"]', { hasText: 'Next' })).toBeVisible();   // the last page
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('User accounts');
});

test('S5: search and filters on user accounts combine, and live in the URL', async ({ page }) => {
  await signIn(page);
  await page.goto('/admin/users.php');
  await page.getByLabel('Role').selectOption({ label: 'Pharmacist' });
  await page.getByLabel('Search usernames').fill('pharm.0');
  await page.getByRole('button', { name: 'Search' }).click();
  expect(query(page)).toEqual({ q: 'pharm.0', role: 'pharmacist' });
  await expect(page.locator('.users-table tbody th')).toHaveText(['pharm.01', 'pharm.04']);

  await page.goto('/admin/users.php?ward=2&q=sur');   // Surgery
  await expect(page.locator('.users-table tbody th')).toHaveText(['nurse.sur02']);
  await expect(page.getByLabel('Ward')).toHaveValue('2');
  await page.goto('/admin/users.php?status=inactive&q=ort05');
  await expect(page.locator('.users-table tbody th')).toHaveText(['nurse.ort05']);
  await expect(page.getByText('Showing 1–1 of 1')).toBeVisible();
});

test('S4: after Edit medication the admin returns to the catalog as they left it', async ({ page }) => {
  await signIn(page);
  await page.goto('/admin/medications.php?q=Vancomycin&status=all');
  await page.getByRole('link', { name: 'Edit Vancomycin 1 g vial', exact: true }).click();
  await page.getByRole('button', { name: 'Save' }).click();   // unchanged values
  await expect(page.getByRole('status').first()).toHaveText('Medication saved.');
  expect(query(page)).toEqual({ q: 'Vancomycin' });   // "all" is the default, so it is left out

  // a crafted list value can only ever lead back to the catalog
  await page.goto('/admin/medication-edit.php?id=13&list=' + encodeURIComponent('https://evil.example/'));
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(page).toHaveURL(/^http:\/\/localhost:8000\/admin\/medications\.php$/);
});

test('S5: after Deactivate and Reactivate the admin returns to User accounts as they left it', async ({ page }) => {
  await signIn(page);
  const username = `nurse.e2e${Date.now() % 1e9}${Math.floor(Math.random() * 100)}`;
  await page.goto('/admin/user-edit.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Role').selectOption({ label: 'Nurse' });
  await page.getByLabel('Ward').selectOption({ label: 'Neurology' });
  await page.getByRole('button', { name: 'Create account' }).click();

  await page.goto(`/admin/users.php?q=${username}&role=nurse`);
  await page.getByRole('link', { name: username, exact: true }).click();
  await page.locator('summary', { hasText: 'Deactivate account' }).click();
  await page.getByRole('button', { name: 'Confirm deactivate' }).click();
  await expect(page.getByRole('status').first()).toHaveText(`${username} deactivated.`);
  expect(query(page)).toEqual({ q: username, role: 'nurse' });
  await expect(page.locator('.users-table tbody tr', { hasText: username })).toContainText('Inactive');

  await page.getByRole('link', { name: username, exact: true }).click();
  await page.getByRole('link', { name: 'Back to user accounts' }).click();
  expect(query(page)).toEqual({ q: username, role: 'nurse' });
});
