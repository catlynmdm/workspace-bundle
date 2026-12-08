import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { base, login } from './session';

const suffix = Date.now().toString(36).slice(-5);

test('a store gets a key, a group with that key and a collection', async ({ page }) => {
  await login(page);
  await page.goto(`${base}/class-editor`);
  await page.getByRole('navigation', { name: 'Definitions' }).getByRole('link', { name: 'Classification stores' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Classification stores' })).toBeVisible();

  await page.getByRole('button', { name: 'New store' }).click();
  await page.getByRole('dialog').getByLabel('Name').fill(`E2E specs ${suffix}`);
  await page.getByRole('dialog').getByRole('button', { name: 'Save' }).click();
  await expect(page.getByRole('tab', { name: /Keys/ })).toBeVisible();

  // a key; types a store cannot hold are not offered
  await page.getByRole('button', { name: 'New key' }).click();
  const dialog = page.getByRole('dialog');
  await expect(dialog.getByLabel('Type').locator('option', { hasText: 'Image' })).toHaveCount(0);
  await dialog.getByLabel('Name').fill('weight');
  await dialog.getByLabel('Type').selectOption({ label: 'Number' });
  await dialog.getByRole('button', { name: 'Save' }).click();
  const editor = page.getByRole('region', { name: 'weight' });
  await editor.getByLabel('Title', { exact: true }).fill('Weight');
  await editor.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByText('weight saved.')).toBeVisible();
  await expect(page.getByRole('row', { name: /weight/ })).toContainText('Weight');

  const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).exclude('.sf-toolbar').exclude('[id^=sfMiniToolbar]').analyze();
  expect(result.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join(' | ')}`)).toEqual([]);

  // a group holding the key
  await page.getByRole('tab', { name: /Groups/ }).click();
  await page.getByRole('button', { name: 'New group' }).click();
  await page.getByRole('dialog').getByLabel('Name').fill('Logistics');
  await page.getByRole('dialog').getByRole('button', { name: 'Save' }).click();
  const group = page.getByRole('region', { name: 'Logistics' });
  await group.getByLabel('Add key').selectOption({ label: 'weight' });
  await group.getByRole('checkbox', { name: 'Mandatory' }).check();
  await group.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByText('Logistics saved.')).toBeVisible();
  await expect(page.getByRole('row', { name: /Logistics/ })).toContainText('1');

  // a collection holding the group
  await page.getByRole('tab', { name: /Collections/ }).click();
  await page.getByRole('button', { name: 'New collection' }).click();
  await page.getByRole('dialog').getByLabel('Name').fill('Shipping');
  await page.getByRole('dialog').getByRole('button', { name: 'Save' }).click();
  const collection = page.getByRole('region', { name: 'Shipping' });
  await collection.getByLabel('Add group').selectOption({ label: 'Logistics' });
  await collection.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByText('Shipping saved.')).toBeVisible();
  await expect(page.getByRole('tab', { name: /Collections/ })).toContainText('1');
});
