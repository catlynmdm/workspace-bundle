import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { base, login } from './session';

// Needs the demo data: Product objects under /Products, Device objects under /Devices.
const run = Date.now().toString(36).slice(-5);
const role = `e2e-devices-${run}`;
const username = `e2e.devices.${run}`;
const userPassword = `E2e-devices-${run}-pw!`;

async function total(page: Page, className: string) {
  const response = await page.request.get(`${base}/api/v1/classes/${className}/objects?pageSize=1`);
  expect(response.ok()).toBe(true);
  return ((await response.json()) as { total: number }).total;
}

async function audit(page: Page) {
  const result = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
    .exclude('.sf-toolbar')
    .exclude('[id^=sfMiniToolbar]')
    .analyze();
  expect(result.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).slice(0, 4).join(' | ')}`)).toEqual([]);
}

test('users and roles pages pass the accessibility checks', async ({ page }) => {
  await login(page);
  await page.goto(`${base}/users`);
  await expect(page.locator('.acc-table tbody tr').first()).toBeVisible();
  await audit(page);
  await page.goto(`${base}/roles`);
  await expect(page.getByRole('button', { name: 'Create role' })).toBeVisible();
  await audit(page);
});

test('a role limited to /Devices only lets its users see devices', async ({ page, browser }) => {
  await login(page);

  // create the role and limit it to one folder
  await page.goto(`${base}/roles`);
  await page.getByRole('button', { name: 'Create role' }).click();
  await page.getByRole('dialog').getByLabel('Name').fill(role);
  await page.getByRole('dialog').getByRole('button', { name: 'Create role' }).click();
  await expect(page.getByRole('dialog')).toBeHidden();
  await expect(page.getByLabel('Name', { exact: true })).toHaveValue(role);

  await page.getByRole('tab', { name: /All permissions/ }).click();
  for (const key of ['catlyn_workspace_access', 'objects']) {
    await page.locator('label.acc-perm').filter({ has: page.locator(`code:text-is("${key}")`) }).getByRole('checkbox').check();
  }
  await page.getByRole('tab', { name: /^Workspaces/ }).click();
  await page.getByRole('button', { name: 'Add path' }).click();
  await page.getByPlaceholder('Search a path…').fill('Devices');
  await page.getByRole('option', { name: /^\s*\/Devices$/ }).first().click();
  await page.getByLabel('/Devices: List').check();
  await page.getByLabel('/Devices: View').check();
  await page.getByRole('button', { name: 'Save permissions' }).click();
  await expect(page.getByRole('status')).toContainText(`Role ${role} saved`);

  // a user who only has that role
  await page.goto(`${base}/users`);
  await page.getByRole('button', { name: 'Add user' }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Username').fill(username);
  await dialog.getByLabel('Password', { exact: true }).fill(userPassword);
  await dialog.getByRole('tab', { name: /^Roles/ }).click();
  await dialog.getByLabel(role).check();
  await dialog.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(dialog.getByRole('status')).toContainText(`${username} created`);
  await dialog.getByRole('tab', { name: 'Effective permissions' }).click();
  await expect(dialog.getByRole('row', { name: /\/Devices.*List, View/ })).toBeVisible();

  // sign in as that user
  const context = await browser.newContext();
  const limited = await context.newPage();
  await limited.goto(`${base}/login`);
  await limited.getByLabel('Username').fill(username);
  await limited.getByLabel('Password', { exact: true }).fill(userPassword);
  await limited.getByRole('button', { name: 'Sign in' }).click();
  await expect(limited).not.toHaveURL(/\/login/);

  await expect(limited.locator('#sidebar')).not.toContainText('Users');
  expect(await total(limited, 'Product')).toBe(0);
  expect(await total(limited, 'Device')).toBeGreaterThan(0);
  expect((await limited.request.get(`${base}/api/v1/access/users`)).status()).toBe(403);

  await limited.goto(`${base}/classes/Device`);
  await expect(limited.getByRole('grid').getByRole('row').nth(1)).toBeVisible();
  await context.close();
});
