// M6: the administrator manages accounts; a new user changes the temporary password at first sign-in.
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
// Every test creates its own accounts with unique usernames, so runs and projects don't collide.
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';
const GENERIC = 'Username or password is incorrect';

async function signIn(page, username, password = PASSWORD) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in' }).click();
}

const uniqueUsername = (prefix) => `${prefix}.e2e${Date.now() % 1e9}${Math.floor(Math.random() * 100)}`;

/** Creates an account through the form; returns the temporary password shown once. */
async function createAccount(page, username, role, ward = null) {
  await page.goto('/admin/users.php');
  await page.getByRole('link', { name: 'Add account' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Add account');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Role').selectOption({ label: role });
  if (ward !== null) {
    await page.getByLabel('Ward').selectOption({ label: ward });
  }
  await page.getByRole('button', { name: 'Create account' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText(username);
  const shown = page.locator('#temporary-password');
  await expect(shown).toBeVisible();
  return (await shown.textContent()).trim();
}

test('M6: admin creates a nurse; the temporary password is shown once and must be changed at first sign-in', async ({ page }) => {
  await signIn(page, 'admin.01');
  const username = uniqueUsername('nurse');
  const temporary = await createAccount(page, username, 'Nurse', 'Cardiology');
  await expect(page.getByRole('status').first()).toHaveText('Account created.');
  expect(temporary).toMatch(/^[A-Za-z2-9]{12}$/);

  await page.reload();
  await expect(page.locator('#temporary-password')).toHaveCount(0);
  await expect(page.locator('body')).not.toContainText(temporary);

  await page.goto(`/admin/users.php?q=${username}`);   // S5: found on any page
  const row = page.locator('.users-table tbody tr', { hasText: username });
  await expect(row).toContainText('Nurse');
  await expect(row).toContainText('Cardiology');
  await expect(row).toContainText('Must change password');

  await page.getByRole('button', { name: 'Sign out' }).click();
  await signIn(page, username, temporary);
  await expect(page).toHaveURL(/\/change-password\.php$/);
  await page.goto('/ward/orders.php');   // nothing else is usable until the password is changed
  await expect(page).toHaveURL(/\/change-password\.php$/);
  await page.getByLabel('Current password').fill(temporary);
  await page.getByLabel('New password', { exact: true }).fill('my-first-own-password');
  await page.getByLabel('Repeat new password').fill('my-first-own-password');
  await page.getByRole('button', { name: 'Change password' }).click();
  await expect(page).toHaveURL(/\/ward\/orders\.php$/);
  await expect(page.locator('.topbar__area')).toHaveText('Cardiology');
});

test('M9: a password change issues a new session id, and the old id no longer works', async ({ page, browser }) => {
  await signIn(page, 'admin.01');
  const username = uniqueUsername('pharm');
  const temporary = await createAccount(page, username, 'Pharmacist');

  const context = await browser.newContext();
  const user = await context.newPage();
  await signIn(user, username, temporary);
  await expect(user).toHaveURL(/\/change-password\.php$/);
  const sessionId = async () => (await context.cookies()).find((c) => c.name === 'PHARMAFLOW')?.value;
  const before = await sessionId();
  expect(before).toBeTruthy();

  await user.getByLabel('Current password').fill(temporary);
  await user.getByLabel('New password', { exact: true }).fill('fresh-own-password');
  await user.getByLabel('Repeat new password').fill('fresh-own-password');
  await user.getByRole('button', { name: 'Change password' }).click();
  await expect(user).toHaveURL(/\/pharmacy\/queue\.php$/);
  const after = await sessionId();
  expect(after).toBeTruthy();
  expect(after).not.toBe(before);

  // Someone holding the old id (e.g. copied before the change) is not signed in.
  const stale = await browser.newContext();
  await stale.addCookies([{ name: 'PHARMAFLOW', value: before, url: 'http://localhost:8000' }]);
  const stalePage = await stale.newPage();
  await stalePage.goto('/pharmacy/queue.php');
  await expect(stalePage).toHaveURL(/\/login\.php$/);
  await stale.close();
  await context.close();
});

test('M6: invalid account data is rejected next to the fields with the typed data kept', async ({ page }) => {
  await signIn(page, 'admin.01');
  await page.goto('/admin/user-edit.php');
  await page.getByLabel('Username').fill('Pharm.01');
  await page.getByLabel('Role').selectOption({ label: 'Pharmacist' });
  await page.getByLabel('Ward').selectOption({ label: 'ICU' });
  await page.getByRole('button', { name: 'Create account' }).click();
  await expect(page.locator('#username-error')).toHaveText('This username is already taken');
  await expect(page.locator('#ward_id-error')).toHaveText('Only nurses have a ward');
  await expect(page.getByLabel('Username')).toHaveValue('Pharm.01');
  await expect(page.getByLabel('Username')).toHaveAttribute('aria-invalid', 'true');
});

test('M6: reset password, deactivate and reactivate, each confirmed, end the open session', async ({ page, browser }) => {
  await signIn(page, 'admin.01');
  const username = uniqueUsername('pharm');
  const first = await createAccount(page, username, 'Pharmacist');
  const editUrl = page.url();

  const userContext = await browser.newContext();
  const userPage = await userContext.newPage();
  await signIn(userPage, username, first);
  await expect(userPage).toHaveURL(/\/change-password\.php$/);

  await page.getByText('Reset password', { exact: true }).click();
  await page.getByRole('button', { name: 'Confirm reset password' }).click();
  const second = (await page.locator('#temporary-password').textContent()).trim();
  expect(second).not.toBe(first);
  await userPage.reload();
  await expect(userPage).toHaveURL(/\/login\.php$/);   // session ended at once

  await page.goto(editUrl);
  await page.getByText('Deactivate account', { exact: true }).click();
  await page.getByRole('button', { name: 'Confirm deactivate' }).click();
  await expect(page.getByRole('status').first()).toHaveText(`${username} deactivated.`);   // back on the list (#28)
  await page.goto(`/admin/users.php?q=${username}`);
  await expect(page.locator('.users-table tbody tr', { hasText: username })).toContainText('Inactive');
  await signIn(userPage, username, second);
  await expect(userPage.getByRole('alert')).toHaveText(GENERIC);

  await page.goto(editUrl);
  await page.getByRole('button', { name: 'Reactivate account' }).click();
  await expect(page.getByRole('status').first()).toHaveText(`${username} reactivated.`);
  await signIn(userPage, username, second);
  await expect(userPage).toHaveURL(/\/change-password\.php$/);
  await userContext.close();
});

test('M6: a ward change signs the nurse out; afterwards they see the new ward', async ({ page, browser }) => {
  await signIn(page, 'admin.01');
  const username = uniqueUsername('nurse');
  const temporary = await createAccount(page, username, 'Nurse', 'Neurology');

  const nurseContext = await browser.newContext();
  const nurse = await nurseContext.newPage();
  await signIn(nurse, username, temporary);
  await nurse.getByLabel('Current password').fill(temporary);
  await nurse.getByLabel('New password', { exact: true }).fill('nurse-own-password');
  await nurse.getByLabel('Repeat new password').fill('nurse-own-password');
  await nurse.getByRole('button', { name: 'Change password' }).click();
  await expect(nurse.locator('.topbar__area')).toHaveText('Neurology');

  await page.getByLabel('Ward').selectOption({ label: 'Surgery' });
  await page.getByRole('button', { name: 'Save ward' }).click();
  await expect(page.getByRole('status').first()).toHaveText(`Ward of ${username} changed to Surgery.`);

  await nurse.reload();
  await expect(nurse).toHaveURL(/\/login\.php$/);
  await signIn(nurse, username, 'nurse-own-password');
  await expect(nurse.locator('.topbar__area')).toHaveText('Surgery');
  await expect(nurse.locator('main')).toContainText('#1004');   // a Surgery order from the seed
  await nurseContext.close();
});

test('M6: the admin cannot deactivate or reset their own account', async ({ page }) => {
  await signIn(page, 'admin.01');
  await page.goto('/admin/users.php');
  await page.getByRole('link', { name: 'Edit admin.01', exact: true }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('admin.01');
  await expect(page.getByText('Deactivate account', { exact: true })).toHaveCount(0);
  await expect(page.getByText('Reset password', { exact: true })).toHaveCount(0);

  // A crafted POST is refused on the server too.
  await page.evaluate(() => {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = window.location.href;
    for (const [name, value] of [['action', 'deactivate'], ['csrf_token', document.querySelector('input[name=csrf_token]').value]]) {
      const input = document.createElement('input');
      input.type = 'hidden'; input.name = name; input.value = value;
      form.appendChild(input);
    }
    document.body.appendChild(form);
    form.submit();
  });
  await expect(page.getByRole('alert')).toHaveText("You can't deactivate your own account");
  await expect(page.locator('.account-details .badge')).toHaveText('Active');
});

test('M6: other roles get 403 on the account screens', async ({ page }) => {
  await signIn(page, 'pharm.01');
  for (const path of ['/admin/users.php', '/admin/user-edit.php', '/admin/user-edit.php?id=4']) {
    const response = await page.goto(path);
    expect(response.status(), path).toBe(403);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText("You don't have access to this page");
  }
});
