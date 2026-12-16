// UX review #28, #29: where each form goes after saving, and the message it shows there.
// Rule: an edit goes back to its list with a message naming what changed. Exceptions: Create account and
// Reset password stay on the account page (the temporary password is shown there once); Record delivery or
// correction and Start preparing stay, because the user carries on with that item; New order opens the
// order (SPEC M1).
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';

async function signIn(page, username) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
}

const uniqueUsername = (prefix) => `${prefix}.e2e${Date.now() % 1e9}${Math.floor(Math.random() * 100)}`;
const message = (page) => page.getByRole('status').first();

test('#28, #29: account actions go back to User accounts, except create and reset password', async ({ page }) => {
  await signIn(page, 'admin.01');
  const username = uniqueUsername('nurse');
  await page.goto('/admin/user-edit.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Role').selectOption({ label: 'Nurse' });
  await page.getByLabel('Ward').selectOption({ label: 'Neurology' });
  await page.getByRole('button', { name: 'Create account' }).click();
  await expect(page).toHaveURL(/\/admin\/user-edit\.php\?id=\d+$/);   // stays: temporary password shown once
  await expect(page.locator('#temporary-password')).toBeVisible();
  const accountUrl = page.url();

  await page.getByRole('button', { name: 'Save ward' }).click();   // same ward (#29)
  await expect(page).toHaveURL(/\/admin\/users\.php$/);
  await expect(message(page)).toHaveText(`No change: ${username} is already in Neurology.`);

  await page.goto(accountUrl);
  await page.getByLabel('Ward', { exact: true }).selectOption({ label: 'Surgery' });
  await page.getByRole('button', { name: 'Save ward' }).click();
  await expect(page).toHaveURL(/\/admin\/users\.php$/);
  await expect(message(page)).toHaveText(`Ward of ${username} changed to Surgery.`);

  await page.goto(accountUrl);
  await page.locator('summary', { hasText: 'Reset password' }).click();
  await page.getByRole('button', { name: 'Confirm reset password' }).click();
  await expect(page).toHaveURL(accountUrl);   // stays: the new temporary password is shown once
  await expect(message(page)).toHaveText('Password reset.');
  await expect(page.locator('#temporary-password')).toBeVisible();

  await page.locator('summary', { hasText: 'Deactivate account' }).click();
  await page.getByRole('button', { name: 'Confirm deactivate' }).click();
  await expect(page).toHaveURL(/\/admin\/users\.php$/);
  await expect(message(page)).toHaveText(`${username} deactivated.`);
  await page.goto(`/admin/users.php?q=${username}`);   // S5: found on any page
  await expect(page.locator('tr', { hasText: username })).toContainText('Inactive');

  await page.goto(accountUrl);
  await page.getByRole('button', { name: 'Reactivate account' }).click();
  await expect(page).toHaveURL(/\/admin\/users\.php$/);
  await expect(message(page)).toHaveText(`${username} reactivated.`);
});

test('#28: Confirm shipment and Close order go back to the queue; Start preparing stays', async ({ page, browser }) => {
  // two orders of their own, so the seeded queue stays as it is
  const nurse = await (await browser.newContext()).newPage();
  await signIn(nurse, 'nurse.sur02');
  const ids = [];
  for (let i = 0; i < 2; i++) {
    await nurse.goto('/ward/new-order.php');
    await nurse.getByLabel('Search medications').fill('Paracetamol');   // page 2 of the catalog since A3
    await nurse.getByLabel('Quantity for Paracetamol 500 mg tablet', { exact: true }).fill('2');
    await nurse.getByRole('button', { name: 'Add Paracetamol 500 mg tablet' }).click();
    await nurse.getByRole('button', { name: 'Submit order' }).click();
    await expect(nurse).toHaveURL(/\/ward\/order\.php\?id=\d+$/);
    ids.push(Number(new URL(nurse.url()).searchParams.get('id')));
  }
  await nurse.context().close();
  const [shipped, closed] = ids;

  await signIn(page, 'pharm.01');
  await page.goto(`/pharmacy/order.php?id=${shipped}`);
  await page.getByRole('button', { name: 'Start preparing' }).click();
  await expect(page).toHaveURL(new RegExp(`/pharmacy/order\\.php\\?id=${shipped}$`));   // stays
  await page.getByRole('button', { name: 'Confirm shipment' }).click();
  await expect(page).toHaveURL(/\/pharmacy\/queue\.php$/);
  await expect(message(page)).toHaveText(`Order #${shipped} sent.`);

  await page.goto(`/pharmacy/order.php?id=${closed}`);
  await page.locator('summary', { hasText: 'Close order' }).click();
  await page.getByLabel('Reason for closing').fill('Ward no longer needs it');
  await page.getByRole('button', { name: 'Confirm close order' }).click();
  await expect(page).toHaveURL(/\/pharmacy\/queue\.php$/);
  await expect(message(page)).toHaveText(`Order #${closed} closed.`);
});
