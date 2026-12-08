import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { base, login, password, user } from './session';

test('wrong password shows a generic error, the right one signs in and back out', async ({ page }) => {
  await page.goto(`${base}/classes/Product`);
  await expect(page).toHaveURL(new RegExp(`${base}/login\\?redirect=`));

  await page.getByLabel('Username').fill(user);
  await page.getByLabel('Password', { exact: true }).fill(`${password}-wrong`);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByRole('alert')).toHaveText('The username or password is wrong.');

  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in' }).click();
  // back to the page that was asked for
  await expect(page).toHaveURL(new RegExp(`${base}/classes/Product`));

  await page.locator('.user-btn').click();
  await page.getByRole('menuitem', { name: 'Log out' }).click();
  await expect(page).toHaveURL(new RegExp(`${base}/login`));
  await page.goto(`${base}/`);
  await expect(page).toHaveURL(new RegExp(`${base}/login`));
});

test('login page passes the accessibility checks and switches language', async ({ page }) => {
  await page.goto(`${base}/login`);
  const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).exclude('.sf-toolbar').exclude('[id^=sfMiniToolbar]').analyze();
  expect(result.violations.map((v) => v.id)).toEqual([]);
  await page.getByRole('button', { name: /^Language: EN/ }).click();
  await page.getByRole('menuitemradio', { name: /Deutsch/ }).click();
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Anmelden');
  await page.getByRole('button', { name: /^Sprache: DE/ }).click();
  await page.getByRole('menuitemradio', { name: /English/ }).click();
});

test('sidebar collapses with [ and keeps the choice after a reload', async ({ page }) => {
  await login(page);
  const sidebar = page.locator('#sidebar');
  await expect(sidebar.locator('.nav-section').first()).toBeVisible();
  // start expanded, whatever an earlier run left behind
  if (await sidebar.evaluate((el) => el.classList.contains('is-collapsed'))) {
    await page.keyboard.press('[');
    await page.waitForResponse((r) => r.url().endsWith('/preferences/sidebar') && r.ok());
  }
  await expect(sidebar.getByText('Product management')).toBeVisible();

  await page.keyboard.press('[');
  await expect(sidebar).toHaveClass(/is-collapsed/);
  await expect(sidebar.getByText('Product management')).toBeHidden();
  // let the preference save, then reload
  await page.waitForResponse((r) => r.url().endsWith('/preferences/sidebar') && r.ok());
  await page.reload();
  await expect(page.locator('#sidebar')).toHaveClass(/is-collapsed/);

  await page.getByRole('button', { name: /Expand sidebar/ }).click();
  await expect(page.locator('#sidebar')).not.toHaveClass(/is-collapsed/);
  await page.waitForResponse((r) => r.url().endsWith('/preferences/sidebar') && r.ok());
});

test('every class in the menu opens its grid', async ({ page }) => {
  await login(page);
  const links = page.locator('#sidebar a[href*="/classes/"]');
  await expect(links.first()).toBeVisible();
  const count = await links.count();
  expect(count).toBeGreaterThanOrEqual(2);
  for (let i = 0; i < count; i++) {
    const link = page.locator('#sidebar a[href*="/classes/"]').nth(i);
    // links keep the data language, e.g. /classes/Product?locale=en
    const name = (await link.getAttribute('href'))!.split('/classes/')[1].split('?')[0];
    await link.click();
    await expect(page).toHaveURL(new RegExp(`/classes/${name}`));
    await expect(page.getByRole('grid')).toBeVisible();
    await expect(page.locator('.breadcrumb [aria-current=page]')).toBeVisible();
  }
});

test('phones get a drawer', async ({ page }) => {
  await login(page);
  await page.setViewportSize({ width: 600, height: 800 });
  await expect(page.locator('#sidebar')).toBeHidden();
  await page.getByRole('button', { name: 'Open menu' }).click();
  await expect(page.locator('#sidebar')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.locator('#sidebar')).toBeHidden();
});
