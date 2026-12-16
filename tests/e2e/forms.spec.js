// UX review #31 and NF4: text fields, dropdowns and buttons share one height (at least 44 px), and labels in a
// row of fields are top-aligned. Runs in Chromium and WebKit: Safari draws a native <select> shorter.
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';

async function signIn(page, username) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await page.waitForLoadState('load');   // sizes depend on the stylesheet (LESSONS.md)
}

/** Every row of side-by-side controls (vertical overlap) must have one height, at least 44 px. */
function rowProblems(page) {
  return page.evaluate(() => {
    const problems = [];
    const controls = [...document.querySelectorAll(
      'main :is(input:not([type=hidden], [type=checkbox]), select, button)',
    )].filter((el) => el.getClientRects().length > 0 && !el.closest('[hidden], details:not([open])'));
    const box = (el) => el.getBoundingClientRect();
    const name = (el) => `${el.tagName.toLowerCase()} "${el.id || el.textContent.trim().slice(0, 15)}"`;
    const rows = [];
    for (const el of controls) {
      const b = box(el);
      if (b.height < 44) problems.push(`${name(el)} is ${Math.round(b.height)} px`);
      const row = rows.find((r) => r.some((o) => box(o).top < b.bottom && b.top < box(o).bottom && o.form === el.form));
      if (row) row.push(el); else rows.push([el]);
    }
    for (const row of rows.filter((r) => r.length > 1)) {
      const heights = new Set(row.map((el) => Math.round(box(el).height)));
      if (heights.size > 1) problems.push(`uneven row: ${row.map((el) => `${name(el)} ${Math.round(box(el).height)}`).join(', ')}`);
    }
    // labels of fields side by side in a filter row start at the same top
    for (const form of document.querySelectorAll('.list-controls')) {
      // a checkbox's label sits beside the box (not above a control): instead, the row must be level with the fields
      const fields = [...form.querySelectorAll('.field:not(.field--checkbox)')];
      for (const checkbox of form.querySelectorAll('.field--checkbox')) {
        const control = form.querySelector('.field :is(input, select)');
        const sameLine = control && box(checkbox).left >= box(control).right;   // stacked at 360 px: nothing to align
        if (sameLine && Math.abs(box(checkbox).bottom - box(control).bottom) > 1) {
          problems.push(`"${checkbox.textContent.trim()}" is not level with the fields`);
        }
      }
      for (const a of fields) {
        for (const b of fields) {
          const [ra, rb] = [box(a), box(b)];
          const sideBySide = ra.top < rb.bottom && rb.top < ra.bottom && a !== b;
          const [la, lb] = [box(a.querySelector('label')), box(b.querySelector('label'))];
          if (sideBySide && Math.abs(la.top - lb.top) > 1) {
            problems.push(`labels not top-aligned: "${a.querySelector('label').textContent}" ${Math.round(la.top)}, `
              + `"${b.querySelector('label').textContent}" ${Math.round(lb.top)}`);
          }
        }
      }
      const button = form.querySelector('button');
      const field = form.querySelector('.field :is(input, select)');
      if (button && field && Math.abs(box(button).bottom - box(field).bottom) > 1 && box(button).top < box(field).bottom) {
        problems.push('the filter button is not level with the fields');
      }
    }
    return [...new Set(problems)];
  });
}

const PAGES = {
  'admin.01': ['/admin/medications.php', '/admin/users.php', '/admin/medication-edit.php', '/admin/medication-edit.php?id=1',
    '/admin/stock.php?medication_id=2', '/admin/user-edit.php', '/admin/user-edit.php?id=4'],
  'pharm.01': ['/pharmacy/queue.php', '/pharmacy/order.php?id=1004'],
  'nurse.im01': ['/ward/orders.php', '/change-password.php'],
};

for (const [username, paths] of Object.entries(PAGES)) {
  test(`#31: one control height and top-aligned labels on ${username}'s forms`, async ({ page }) => {
    await signIn(page, username);
    for (const path of paths) {
      await page.goto(path);
      expect.soft(await rowProblems(page), path).toEqual([]);
    }
  });
}

test('#31: the new order form, with a line in "Your order"', async ({ page }) => {
  await signIn(page, 'nurse.im01');
  await page.goto('/ward/new-order.php');
  await page.getByLabel('Search medications').fill('Paracetamol');   // page 2 of the catalog since A3
  await page.getByRole('button', { name: 'Add Paracetamol 500 mg tablet' }).click();
  expect(await rowProblems(page)).toEqual([]);
});
