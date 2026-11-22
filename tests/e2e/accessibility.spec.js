// NF5 and the UX review (docs/UX_REVIEW.md): visible affordances that unit tests can't see.
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';
const DANGER = 'rgb(180, 35, 24)';   // --color-danger #b42318, white text on it is 6.6:1

async function signIn(page, username) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
}

/** A disclosure summary must not look like a heading: it shows a chevron and has a button-like border. */
async function expectLooksClickable(summary) {
  const look = await summary.evaluate((el) => ({
    chevron: getComputedStyle(el, '::before').content,
    border: getComputedStyle(el).borderTopWidth,
  }));
  expect(look.chevron).not.toBe('none');
  expect(look.border).not.toBe('0px');
}

async function expectDangerous(button) {
  await expect(button).toHaveCSS('background-color', DANGER);
  await expect(button).toHaveCSS('color', 'rgb(255, 255, 255)');
}

test('#1: Close order looks clickable, and its confirm button looks dangerous', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await page.goto('/pharmacy/order.php?id=1004');
  const summary = page.locator('summary', { hasText: 'Close order' });
  await expectLooksClickable(summary);

  await summary.click();
  await expectDangerous(page.getByRole('button', { name: 'Confirm close order' }));
  await expect(page.getByRole('button', { name: 'Confirm shipment' })).not.toHaveCSS('background-color', DANGER);
});

test('#1: Reset password and Deactivate look clickable, and their confirm buttons look dangerous', async ({ page }) => {
  await signIn(page, 'admin.01');
  await page.goto('/admin/user-edit.php?id=4');
  for (const [label, confirm] of [['Reset password', 'Confirm reset password'], ['Deactivate account', 'Confirm deactivate']]) {
    const summary = page.locator('summary', { hasText: label });
    await expectLooksClickable(summary);
    await summary.click();
    await expectDangerous(page.getByRole('button', { name: confirm }));
  }
  await expect(page.getByRole('button', { name: 'Save ward' })).not.toHaveCSS('background-color', DANGER);
});

test('#3: Add confirms visibly and to screen readers; on a phone a link jumps to the order', async ({ page }) => {
  await signIn(page, 'nurse.im01');
  await page.goto('/ward/new-order.php');
  const item = page.locator('.catalog__item', { hasText: 'Paracetamol 500 mg tablet' });
  await page.getByLabel('Quantity for Paracetamol 500 mg tablet', { exact: true }).fill('40');
  await page.getByRole('button', { name: 'Add Paracetamol 500 mg tablet' }).click();

  await expect(page.locator('#order-status')).toHaveText('Added Paracetamol 500 mg tablet × 40. 1 medication in your order.');
  await expect(page.locator('#order-status')).toHaveAttribute('aria-live', 'polite');
  await expect(item.locator('.catalog__in-order')).toHaveText('40 in your order');

  await page.getByRole('button', { name: 'Add Paracetamol 500 mg tablet' }).click();   // again: an update
  await expect(page.locator('#order-status')).toHaveText('Updated Paracetamol 500 mg tablet to 40. 1 medication in your order.');

  const jump = page.getByRole('link', { name: 'Your order (1)' });
  if ((page.viewportSize()?.width ?? 0) < 900) {
    await expect(jump).toBeInViewport();
  } else {
    await expect(page.locator('#order-jump')).toBeAttached();
    await expect(page.locator('#order-jump')).toBeHidden();   // both columns are on screen at desktop
  }

  await page.getByRole('button', { name: 'Remove Paracetamol 500 mg tablet' }).click();
  await expect(page.locator('#order-status')).toHaveText('Removed Paracetamol 500 mg tablet. No medications in your order.');
  await expect(item.locator('.catalog__in-order')).toBeHidden();
});

test('#5: the pharmacist sees which items the shelf cannot cover before confirming', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await page.goto('/pharmacy/order.php?id=1006');   // seeded: 20 Amoxicillin ordered, 12 in stock
  const row = page.locator('tr', { hasText: 'Amoxicillin 500 mg capsule' });
  await expect(row).toHaveClass(/shipment__row--short/);
  await expect(row).toContainText('8 short');
  await expect(page.locator('.shipment__shortage')).toContainText('Only 12 in stock for Amoxicillin 500 mg capsule: 8 stay pending.');
});

test('#6: after an error the summary takes focus and links to the field', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await page.goto('/pharmacy/order.php?id=1004');
  await page.locator('summary', { hasText: 'Close order' }).click();
  await page.getByLabel('Reason for closing').fill('no');
  await page.getByRole('button', { name: 'Confirm close order' }).click();

  const summary = page.locator('.error-summary');
  await expect(summary).toBeFocused();
  const link = summary.getByRole('link', { name: 'Reason for closing: Enter a reason of 5 to 200 characters' });
  await expect(link).toHaveAttribute('href', '#close-reason');
  await link.click();
  await expect(page.getByLabel('Reason for closing')).toBeInViewport();
});

test('#11: the ward sees what is still pending and what happens next', async ({ page }) => {
  await signIn(page, 'nurse.onc01');
  await page.goto('/ward/order.php?id=1002');   // seeded: 10 Ceftriaxone still pending
  await expect(page.getByText('Still pending: 10 Ceftriaxone 1 g vial.')).toBeVisible();
  await expect(page.locator('.order-items__pending')).toHaveText('10');
});

test('#7, #8: catalog names are the strongest text in their row, and rows are compact on desktop', async ({ page }) => {
  await signIn(page, 'admin.01');
  const name = page.getByRole('rowheader', { name: 'Paracetamol 500 mg tablet' });
  await expect(name).toHaveCSS('font-size', '16px');
  await expect(name).toHaveCSS('color', 'rgb(31, 41, 51)');
  if ((page.viewportSize()?.width ?? 0) >= 900) {
    const row = await page.locator('tr', { has: name }).boundingBox();
    expect(row?.height).toBeLessThan(70);
  }
});

test('#9: detail screens start with a back link, and stacked cards have a gap', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await page.goto('/pharmacy/order.php?id=1001');
  const back = await page.getByRole('link', { name: 'Back to the queue' }).boundingBox();
  const h1 = await page.getByRole('heading', { level: 1 }).boundingBox();
  expect(back.y).toBeLessThan(h1.y);
  await expect(page.locator('main > .card + .card')).toHaveCSS('margin-top', '16px');
});

test('#14: sub-pages mark their section as current', async ({ page }) => {
  await signIn(page, 'admin.01');
  await page.goto('/admin/stock.php?medication_id=2');
  const nav = page.getByRole('navigation', { name: 'Main' });
  await expect(nav.getByRole('link', { name: 'Catalog' })).toHaveAttribute('aria-current', 'page');
  await expect(nav.getByRole('link', { name: 'User accounts' })).not.toHaveAttribute('aria-current', 'page');
  await page.goto('/admin/user-edit.php?id=4');
  await expect(nav.getByRole('link', { name: 'User accounts' })).toHaveAttribute('aria-current', 'page');
});

/** WCAG contrast ratio of two computed "rgb(r, g, b)" colours. */
function contrast(a, b) {
  const lum = (c) => {
    const [r, g, bl] = c.match(/\d+/g).slice(0, 3).map((v) => {
      const s = Number(v) / 255;
      return s <= 0.03928 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * bl;
  };
  const [x, y] = [lum(a), lum(b)].sort((m, n) => n - m);
  return (x + 0.05) / (y + 0.05);
}

test('#27: the navigation is folder tabs; the current one joins the page', async ({ page }) => {
  await signIn(page, 'admin.01');
  const nav = page.getByRole('navigation', { name: 'Main' });
  const current = nav.getByRole('link', { name: 'Catalog' });
  const other = nav.getByRole('link', { name: 'User accounts' });
  const look = (link) => link.evaluate((el) => {
    const s = getComputedStyle(el);
    return { bg: s.backgroundColor, fg: s.color, weight: s.fontWeight, line: s.textDecorationLine,
      border: s.borderBottomWidth, radius: s.borderTopLeftRadius };
  });

  // current: page background, dark bold text, rounded top, no underline, aria-current (not colour alone)
  await expect(current).toHaveAttribute('aria-current', 'page');
  const c = await look(current);
  const pageBg = await page.locator('body').evaluate((el) => getComputedStyle(el).backgroundColor);
  expect(c.bg).toBe(pageBg);
  expect(Number(c.weight)).toBeGreaterThanOrEqual(700);
  expect(c.line).toBe('none');
  expect(c.border).toBe('0px');
  expect(c.radius).not.toBe('0px');
  expect(contrast(c.fg, c.bg)).toBeGreaterThanOrEqual(4.5);

  // it touches the page: no line between the tab and the content below
  const tab = await current.boundingBox();
  const bar = await page.locator('header.topbar').boundingBox();
  expect(Math.abs(tab.y + tab.height - (bar.y + bar.height))).toBeLessThan(1);
  await expect(page.locator('header.topbar')).toHaveCSS('border-bottom-width', '0px');

  // other tabs: a muted shade of the bar, lighter on hover, readable in both states
  const o = await look(other);
  const barBg = await page.locator('header.topbar').evaluate((el) => getComputedStyle(el).backgroundColor);
  expect(o.bg).not.toBe(barBg);
  expect(o.bg).not.toBe(pageBg);
  expect(o.line).toBe('none');
  expect(contrast(o.fg, o.bg)).toBeGreaterThanOrEqual(4.5);
  if ((page.viewportSize()?.width ?? 0) >= 900) {   // no hover on touch screens
    await other.hover();
    const h = await look(other);
    expect(h.bg).not.toBe(o.bg);
    expect(contrast(h.fg, h.bg)).toBeGreaterThanOrEqual(4.5);
    await page.mouse.move(0, 400);
  }

  // keyboard focus on the light current tab uses a dark ring, not the white one used on the bar
  await page.keyboard.press('Shift');
  await current.focus();
  const ring = await current.evaluate((el) => getComputedStyle(el).outlineColor);
  expect(contrast(ring, pageBg)).toBeGreaterThanOrEqual(3);
});

test('#15: "not found" offers the way back and another try', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await page.goto('/pharmacy/order.php?id=99999');
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Order #99999 not found');
  await expect(page.getByRole('link', { name: 'Back to the queue' })).toBeVisible();
  await page.getByLabel('Go to order #').fill('1001');
  await page.getByRole('button', { name: 'Open' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Order #1001');
});

test('#16, #17: the queue counts and explains its order; finished orders say they are read-only', async ({ page }) => {
  await signIn(page, 'pharm.01');
  await expect(page.locator('.queue__summary')).toHaveText(/^\d+ pending orders? · Urgent first, then oldest first$/);
  await page.goto('/pharmacy/order.php?id=1001');
  await expect(page.getByText('This order is Sent. It can no longer be changed.')).toBeVisible();
});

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
      '/admin/user-edit.php'],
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
    'admin.01': ['/admin/medications.php', '/admin/medication-edit.php?id=1', '/admin/stock.php?medication_id=2',
      '/admin/users.php', '/admin/user-edit.php?id=4', '/admin/user-edit.php?id=1', '/admin/user-edit.php'],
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
