import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { base, login } from './session';

const id = `E2eColor${Date.now().toString(36).slice(-5)}`;

// remove what this spec created, also after a failed run
test.afterEach(async ({ page }) => {
  const token = /"csrfToken":"([^"]+)"/.exec(await page.content())?.[1];
  const list = await page.request.get(`${base}/api/v1/class-editor/selectoptions`);
  if (!token || !list.ok()) return;
  for (const s of ((await list.json()) as { selectOptions: { id: string }[] }).selectOptions.filter((x) => x.id.startsWith('E2eColor'))) {
    await page.request.delete(`${base}/api/v1/class-editor/selectoptions/${s.id}`, { headers: { 'x-catlyn-csrf-token': token } });
  }
});

test('create select options, fix a duplicate value, reorder, then delete them', async ({ page }) => {
  await login(page);
  await page.goto(`${base}/class-editor`);
  await page.getByRole('navigation', { name: 'Definitions' }).getByRole('link', { name: 'Select options' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Select options' })).toBeVisible();
  await page.getByRole('button', { name: 'Select options' }).click();
  await page.getByRole('dialog').getByLabel(/^ID/).fill(id);
  await page.getByRole('dialog').getByRole('button', { name: 'Create', exact: true }).click();
  await expect(page.getByRole('heading', { level: 1 })).toContainText(id);

  await page.getByRole('button', { name: 'Add option' }).click();
  await page.getByRole('button', { name: 'Add option' }).click();
  await page.getByLabel('Value 1').fill('red');
  await page.getByLabel('Label 1').fill('Red');
  await page.getByLabel('Value 2').fill('red');
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByText('The value "red" is used twice.')).toBeVisible();

  await page.getByLabel('Value 2').fill('blue');
  await page.getByRole('button', { name: 'Move blue up' }).click();
  await expect(page.getByLabel('Value 1')).toHaveValue('blue');

  const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).exclude('.sf-toolbar').exclude('[id^=sfMiniToolbar]').analyze();
  expect(result.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join(' | ')}`)).toEqual([]);

  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByText(`${id} saved.`)).toBeVisible();
  await page.reload();
  await expect(page.getByLabel('Value 1')).toHaveValue('blue');
  await expect(page.getByLabel('Label 2')).toHaveValue('Red');

  await page.getByRole('button', { name: `Delete ${id}` }).click();
  await page.getByRole('dialog').getByRole('button', { name: `Delete ${id}` }).click();
  await expect(page).toHaveURL(new RegExp(`${base}/class-editor/selectoptions$`));
  await expect(page.getByRole('link', { name: id })).toHaveCount(0);
});
