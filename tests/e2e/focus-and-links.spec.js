// NF5 and the UX review (docs/UX_REVIEW.md): focus rings (#24) and link underlines (#25, #26) on every screen.
// Split from accessibility.spec.js to keep each file under 250 lines (CLAUDE.md).
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';

async function signIn(page, username) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await page.waitForLoadState('load');   // tests here read styles: wait for the stylesheet (LESSONS.md)
}

/** #24: focus each field on the page; its focus ring must not overlap a label, hint or error of that field. */
async function ringOverlaps(page) {
  const problems = [];
  const fields = page.locator('main :is(input:not([type=hidden], [type=checkbox]), select, textarea):not(:disabled)');
  for (let i = 0; i < await fields.count(); i++) {
    const field = fields.nth(i);
    if (!(await field.isVisible())) continue;
    await field.focus();
    problems.push(...await field.evaluate((el) => {
      const style = getComputedStyle(el);
      if (style.outlineStyle === 'none') return [`${el.id}: no focus ring`];
      const grow = parseFloat(style.outlineWidth) + parseFloat(style.outlineOffset);
      const b = el.getBoundingClientRect();
      const ring = { top: b.top - grow, bottom: b.bottom + grow, left: b.left - grow, right: b.right + grow };
      const group = el.closest('.field, .goto');
      if (!group) return [];
      return [...group.querySelectorAll('label, .field__hint, .field__error')]
        .filter((t) => t.getClientRects().length > 0 && !t.contains(el))
        .filter((t) => {
          const r = t.getBoundingClientRect();
          return r.top < ring.bottom && r.bottom > ring.top && r.left < ring.right && r.right > ring.left;
        })
        .map((t) => `${el.id}: ring overlaps "${t.textContent.trim().slice(0, 30)}"`);
    }));
  }
  return problems;
}

test('#24: focus rings never overlap a label, hint or error', async ({ page, browser }) => {
  await page.goto('/login.php');
  await page.getByRole('button', { name: 'Sign in' }).click();   // with errors below the fields
  await expect(page.locator('.field__error').first()).toBeVisible();
  await page.waitForLoadState('load');   // measure with the stylesheet applied (LESSONS.md)
  expect.soft(await ringOverlaps(page), 'sign in').toEqual([]);

  const pages = {
    'nurse.im01': ['/ward/new-order.php', '/change-password.php'],
    'pharm.01': ['/pharmacy/queue.php'],
    'admin.01': ['/admin/medication-edit.php?id=1', '/admin/stock.php?medication_id=2', '/admin/user-edit.php?id=4',
      '/admin/user-edit.php', '/admin/medications.php', '/admin/users.php'],
  };
  for (const [username, paths] of Object.entries(pages)) {
    const context = await browser.newContext({ viewport: page.viewportSize() });
    const p = await context.newPage();
    await signIn(p, username);
    for (const path of paths) {
      await p.goto(path);
      expect.soft(await ringOverlaps(p), path).toEqual([]);
    }
    if (username === 'pharm.01') {   // close order: textarea with hint above, then with an error below
      await p.goto('/pharmacy/order.php?id=1004');
      await p.locator('summary', { hasText: 'Close order' }).click();
      expect.soft(await ringOverlaps(p), 'close order').toEqual([]);
    }
    if (username === 'admin.01') {   // every field with an error below it
      await p.goto('/admin/medication-edit.php');
      await p.getByRole('button', { name: 'Save' }).click();
      await p.waitForLoadState('load');
      expect.soft(await ringOverlaps(p), 'add medication with errors').toEqual([]);
    }
    await context.close();
  }
});

/**
 * #25, #26: a link inside a sentence (its parent has its own words) keeps its underline (WCAG 1.4.1). Any other
 * link is standalone: it carries .link-standalone, has no underline at rest, and gets one on hover and on
 * keyboard focus. Brand, navigation tabs, button-styled links and the skip link have their own styles.
 */
async function linkProblems(page) {
  const links = page.locator('a:visible:not(.skip-link, .topbar__brand, .nav__link, .button, .order-jump)');
  const problems = [];
  for (let i = 0; i < await links.count(); i++) {
    const link = links.nth(i);
    const info = await link.evaluate((el) => ({
      text: el.textContent.trim(),
      inline: [...el.parentElement.childNodes].some((n) => n.nodeType === Node.TEXT_NODE && /\p{L}/u.test(n.textContent)),
      marked: el.classList.contains('link-standalone'),
      line: getComputedStyle(el).textDecorationLine,
    }));
    if (info.inline) {
      if (info.marked) problems.push(`"${info.text}" is inside a sentence but marked standalone`);
      if (info.line !== 'underline') problems.push(`"${info.text}" is inside a sentence but not underlined`);
      continue;
    }
    if (!info.marked) problems.push(`"${info.text}" stands alone but has no .link-standalone`);
    if (info.line !== 'none') problems.push(`"${info.text}" stands alone but is underlined at rest`);
    await link.hover();
    if (await link.evaluate((el) => getComputedStyle(el).textDecorationLine) !== 'underline') {
      problems.push(`"${info.text}" has no underline on hover`);
    }
    await page.mouse.move(0, 0);
    await page.keyboard.press('Shift');   // last input was the keyboard, so focus() counts as :focus-visible
    await link.focus();
    if (await link.evaluate((el) => getComputedStyle(el).textDecorationLine) !== 'underline') {
      problems.push(`"${info.text}" has no underline on keyboard focus`);
    }
    await link.blur();
  }
  return problems;
}

test('#25, #26: standalone links are underlined only on hover and focus; links in sentences always', async ({ browser, page }) => {
  test.setTimeout(90_000);
  const pages = {
    'nurse.im01': ['/ward/orders.php', '/ward/new-order.php', '/ward/order.php?id=1006', '/admin/users.php'],
    'pharm.01': ['/pharmacy/queue.php', '/pharmacy/order.php?id=1004', '/pharmacy/order.php?id=1001',
      '/pharmacy/order.php?id=99999'],
    'admin.01': ['/admin/medications.php', '/admin/medications.php?page=2&status=all', '/admin/medication-edit.php?id=1',
      '/admin/stock.php?medication_id=2', '/admin/users.php', '/admin/users.php?q=nurse', '/admin/user-edit.php?id=4', '/admin/user-edit.php?id=1', '/admin/user-edit.php'],
  };
  for (const [username, paths] of Object.entries(pages)) {
    const context = await browser.newContext({ viewport: page.viewportSize() });
    const p = await context.newPage();
    await signIn(p, username);
    for (const path of paths) {
      await p.goto(path);
      expect.soft(await linkProblems(p), path).toEqual([]);
    }
    if (username === 'admin.01') {
      await p.goto('/admin/medication-edit.php');
      await p.getByRole('button', { name: 'Save' }).click();
      await p.waitForLoadState('load');
      expect.soft(await linkProblems(p), 'error summary').toEqual([]);
    }
    await context.close();
  }
});
