// M9: sign in, see only your role's screens, 403 on other roles' pages.
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';
const GENERIC = 'Username or password is incorrect';

async function signIn(page, username, password = PASSWORD) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in' }).click();
}

test.describe('sign in errors', () => {
  for (const [name, username, password] of [
    ['wrong password', 'nurse.im01', 'not-the-password'],
    ['unknown user', 'nobody.here', PASSWORD],
    ['deactivated account', 'nurse.ort05', PASSWORD],
  ]) {
    test(`${name} shows the generic error`, async ({ page }) => {
      await signIn(page, username, password);
      await expect(page).toHaveURL(/\/login\.php$/);
      await expect(page.getByRole('alert')).toHaveText(GENERIC);
      await expect(page.getByLabel('Username')).toHaveValue(username.trim());
      await expect(page.getByLabel('Password', { exact: true })).toHaveValue('');
    });
  }
});

test('tampered CSRF token returns 400 "This form has expired"', async ({ page }) => {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill('nurse.im01');
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.locator('input[name="csrf_token"]').evaluate((el) => { el.value = 'tampered'; });

  const [response] = await Promise.all([
    page.waitForResponse((r) => r.url().includes('/login.php') && r.request().method() === 'POST'),
    page.getByRole('button', { name: 'Sign in' }).click(),
  ]);
  expect(response.status()).toBe(400);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('This form has expired');
  await expect(page.locator('.topbar__username')).toHaveCount(0);
});

test('sign-in regenerates the session id', async ({ page, context }) => {
  await page.goto('/login.php');
  const sessionId = async () => (await context.cookies()).find((c) => c.name === 'PHARMAFLOW')?.value;
  const before = await sessionId();
  expect(before).toBeTruthy();

  await page.getByLabel('Username').fill('pharm.01');
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page).toHaveURL(/\/pharmacy\/queue\.php$/);

  const after = await sessionId();
  expect(after).toBeTruthy();
  expect(after).not.toBe(before);
});

test('nurse lands on own home and sees only nurse screens', async ({ page }) => {
  await signIn(page, 'nurse.im01');
  await expect(page).toHaveURL(/\/ward\/orders\.php$/);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText("My ward's orders");

  await expect(page.locator('.topbar__area')).toHaveText('Internal Medicine');
  await expect(page.locator('.topbar__username')).toHaveText('nurse.im01');
  await expect(page.getByRole('link', { name: 'Change password' })).toBeVisible();

  const nav = page.getByRole('navigation', { name: 'Main' });
  await expect(nav.getByRole('link')).toHaveText(["My ward's orders", 'New order']);
});

test('each role lands on its home with only its navigation', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await expect(page).toHaveURL(/\/pharmacy\/queue\.php$/);
  await expect(page.locator('.topbar__area')).toHaveText('Pharmacy');
  await expect(page.getByRole('navigation', { name: 'Main' }).getByRole('link')).toHaveText(['Queue']);
  await page.getByRole('button', { name: 'Sign out' }).click();

  await signIn(page, 'admin.01');
  await expect(page).toHaveURL(/\/admin\/medications\.php$/);
  await expect(page.locator('.topbar__area')).toHaveText('Administration');
  await expect(page.getByRole('navigation', { name: 'Main' }).getByRole('link'))
    .toHaveText(['Catalog', 'User accounts']);
});

test('direct URLs to other roles\' pages return 403', async ({ page }) => {
  await signIn(page, 'nurse.im01');
  for (const path of ['/pharmacy/queue.php', '/admin/medications.php', '/admin/medication-edit.php',
                      '/admin/stock.php?medication_id=1', '/admin/users.php']) {
    const response = await page.goto(path);
    expect(response?.status(), path).toBe(403);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText("You don't have access to this page");
  }
  await page.getByRole('button', { name: 'Sign out' }).click();

  await signIn(page, 'admin.01');
  for (const path of ['/ward/orders.php', '/ward/new-order.php', '/pharmacy/queue.php']) {
    const response = await page.goto(path);
    expect(response?.status(), path).toBe(403);
  }
});

test('not signed in: pages redirect to login, fragments return 401', async ({ page, request }) => {
  await page.goto('/admin/users.php');
  await expect(page).toHaveURL(/\/login\.php$/);

  await page.goto('/');
  await expect(page).toHaveURL(/\/login\.php$/);

  for (const path of ['/ward/orders.php?fragment=1', '/pharmacy/queue.php?fragment=1']) {
    const fragment = await request.get(path, { maxRedirects: 0 });
    expect(fragment.status(), path).toBe(401);
    expect(await fragment.text(), path).toBe('');
  }
});

test('sign out ends the session', async ({ page }) => {
  await signIn(page, 'nurse.im01');
  await page.getByRole('button', { name: 'Sign out' }).click();
  await expect(page).toHaveURL(/\/login\.php$/);
  await expect(page.getByRole('status')).toHaveText('You have signed out.');

  await page.goto('/ward/orders.php');
  await expect(page).toHaveURL(/\/login\.php$/);
});

test('signed-in user visiting login goes to their home', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await page.goto('/login.php');
  await expect(page).toHaveURL(/\/pharmacy\/queue\.php$/);
});

test('signed-in pages are never cached, so Back after sign-out shows no data', async ({ browser }) => {
  const pages = {
    'nurse.im01': ['/ward/orders.php', '/ward/new-order.php', '/ward/order.php?id=1001', '/change-password.php'],
    'pharm.01': ['/pharmacy/queue.php', '/pharmacy/order.php?id=1001', '/pharmacy/queue.php?fragment=1'],
    'admin.01': ['/admin/medications.php', '/admin/medication-edit.php?id=1', '/admin/stock.php?medication_id=1', '/admin/users.php'],
  };
  for (const [username, paths] of Object.entries(pages)) {
    const context = await browser.newContext();   // one fresh session per role
    const page = await context.newPage();
    await signIn(page, username);
    for (const path of paths) {
      const response = await page.goto(path);
      expect(response?.status(), path).toBe(200);
      expect(response?.headers()['cache-control'], path).toContain('no-store');
    }
    await context.close();
  }
});
