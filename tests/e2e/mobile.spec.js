// NF4: every screen usable at 360 px. "No horizontal scroll" alone missed tables whose cells shrank until
// words broke letter by letter ("Userna me", "Ed it"): the page didn't scroll, it just became unreadable.
// This check fails when any word in <main> is split across lines. It runs in both projects; the
// phone-360 one is the one that matters.
// Needs the seed data: psql -d pharmaflow -f db/schema.sql -f db/seed.sql
const { test, expect } = require('@playwright/test');

const PASSWORD = 'PharmaFlow2026!';

async function signIn(page, username) {
  await page.goto('/login.php');
  await page.getByLabel('Username').fill(username);
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Sign in' }).click();
}

/** Words in <main> rendered on more than one line. A break after a hyphen or slash is allowed. */
function brokenWords(page) {
  return page.evaluate(() => {
    const broken = [];
    const range = document.createRange();
    const walker = document.createTreeWalker(document.querySelector('main'), NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) {
      const node = walker.currentNode;
      for (const match of node.data.matchAll(/[^\s\-‐–—/]+/g)) {
        range.setStart(node, match.index);
        range.setEnd(node, match.index + match[0].length);
        const lines = new Set([...range.getClientRects()].filter((r) => r.width > 0).map((r) => Math.round(r.top)));
        if (lines.size > 1) broken.push(match[0]);
      }
    }
    return broken;
  });
}

const SCREENS = {
  'nurse.im01': ['/ward/orders.php', '/ward/new-order.php', '/ward/order.php?id=1006', '/change-password.php'],
  'nurse.onc01': ['/ward/order.php?id=1002'],
  'pharm.01': ['/pharmacy/queue.php', '/pharmacy/order.php?id=1004', '/pharmacy/order.php?id=1002',
    '/pharmacy/order.php?id=1001'],
  'admin.01': ['/admin/medications.php', '/admin/medication-edit.php?id=1', '/admin/stock.php?medication_id=2',
    '/admin/users.php', '/admin/user-edit.php?id=4', '/admin/user-edit.php'],
};

for (const [username, paths] of Object.entries(SCREENS)) {
  test(`no word is broken mid-word on ${username}'s screens`, async ({ page }) => {
    await signIn(page, username);
    for (const path of paths) {
      await page.goto(path);
      expect.soft(await brokenWords(page), path).toEqual([]);
    }
  });
}

test('#4: below 900 px the new-order catalog is part of the page, not a scroll box inside it', async ({ page }) => {
  test.skip((page.viewportSize()?.width ?? 0) >= 900, 'desktop keeps the catalog in its own box beside the order');
  await signIn(page, 'nurse.im01');
  await page.goto('/ward/new-order.php');
  const scrolls = await page.locator('#catalog-list').evaluate((el) => el.scrollHeight > el.clientHeight);
  expect(scrolls).toBe(false);
});

test('#10: on a phone the top bar takes at most three rows', async ({ page }) => {
  await signIn(page, 'nurse.im01');
  const bar = await page.locator('.topbar').boundingBox();
  expect(bar.height).toBeLessThanOrEqual(160);
  await expect(page.getByRole('link', { name: 'Change password' })).toBeInViewport();
  await expect(page.getByRole('button', { name: 'Sign out' })).toBeInViewport();
});

test('each account is reachable without scrolling the users table sideways', async ({ page }) => {
  await signIn(page, 'admin.01');
  await page.goto('/admin/users.php');
  const name = page.getByRole('link', { name: 'nurse.im01', exact: true });
  await expect(name).toBeInViewport();
  await name.click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('nurse.im01');
});
