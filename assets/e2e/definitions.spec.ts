import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { base, login } from './session';

const key = `E2eTier${Date.now().toString(36).slice(-5)}`;

// remove what this spec created, also after a failed run
test.afterEach(async ({ page }) => {
  const token = /"csrfToken":"([^"]+)"/.exec(await page.content())?.[1];
  const list = await page.request.get(`${base}/api/v1/class-editor/fieldcollections`);
  if (!token || !list.ok()) return;
  for (const d of ((await list.json()) as { definitions: { key: string }[] }).definitions.filter((x) => x.key.startsWith('E2eTier'))) {
    await page.request.delete(`${base}/api/v1/class-editor/fieldcollections/${d.key}`, { data: { confirm: d.key }, headers: { 'x-catlyn-csrf-token': token } });
  }
});

test('create a field collection, add and remove a field, then delete it', async ({ page }) => {
  await login(page);
  await page.goto(`${base}/class-editor`);
  await page.getByRole('navigation', { name: 'Definitions' }).getByRole('link', { name: 'Field collections' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Field collections' })).toBeVisible();
  await page.getByRole('button', { name: 'Field collection' }).click();
  await page.getByRole('dialog').getByLabel(/^Key/).fill(key);
  await page.getByRole('dialog').getByLabel('Title').fill('Price tier');
  await page.getByRole('dialog').getByRole('button', { name: 'Create', exact: true }).click();
  await expect(page.getByRole('heading', { level: 1 })).toContainText(key);

  // object bricks and other class-only types are not offered here
  const palette = page.getByRole('region', { name: 'Add' });
  await expect(palette.getByRole('button', { name: 'Object bricks', exact: true })).toHaveCount(0);
  await palette.getByRole('button', { name: 'Panel', exact: true }).click();
  await palette.getByRole('button', { name: 'Number', exact: true }).click();
  const settings = page.getByRole('region', { name: 'Settings' }).last();
  await settings.getByLabel(/^Name/).fill('minQty');
  await expect(page.getByRole('tree')).toContainText('minQty');

  const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).exclude('.sf-toolbar').exclude('[id^=sfMiniToolbar]').analyze();
  expect(result.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join(' | ')}`)).toEqual([]);

  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByText(`${key} saved.`)).toBeVisible();

  // removing a saved field asks first
  await page.getByRole('treeitem').filter({ hasText: 'minQty' }).click({ button: 'right' });
  await page.getByRole('menuitem', { name: 'Delete' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Delete', exact: true }).click();
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByRole('dialog')).toContainText('minQty');
  await page.getByRole('dialog').getByRole('button', { name: 'Remove and save' }).click();
  await expect(page.getByText(`${key} saved.`)).toBeVisible();

  await page.getByRole('button', { name: `Delete ${key}` }).click();
  await page.getByRole('dialog').getByLabel('Type the key to confirm').fill(key);
  await page.getByRole('dialog').getByRole('button', { name: `Delete ${key}` }).click();
  await expect(page).toHaveURL(new RegExp(`${base}/class-editor/fieldcollections$`));
  await expect(page.getByRole('link', { name: key })).toHaveCount(0);
});
