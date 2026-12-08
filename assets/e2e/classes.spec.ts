import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { base, login } from './session';

const name = `E2eGadget${Date.now().toString(36).slice(-5)}`;

// remove classes this spec created, also after a failed run, so other specs see only real classes
test.afterEach(async ({ page }) => {
  const token = /"csrfToken":"([^"]+)"/.exec(await page.content())?.[1];
  const list = await page.request.get(`${base}/api/v1/class-editor/classes`);
  if (!token || !list.ok()) return;
  const classes = ((await list.json()) as { classes: { id: string; name: string }[] }).classes;
  for (const c of classes.filter((x) => x.name.startsWith('E2eGadget'))) {
    await page.request.delete(`${base}/api/v1/class-editor/classes/${c.id}`, { data: { confirm: c.name }, headers: { 'x-catlyn-csrf-token': token } });
  }
  for (const c of classes.filter((x) => !x.name.startsWith('E2eGadget'))) {
    const layouts = await page.request.get(`${base}/api/v1/class-editor/classes/${c.id}/layouts`);
    for (const l of ((await layouts.json()) as { layouts: { id: string; name: string }[] }).layouts.filter((x) => x.name.startsWith('E2E'))) {
      await page.request.delete(`${base}/api/v1/class-editor/classes/${c.id}/layouts/${l.id}`, { data: {}, headers: { 'x-catlyn-csrf-token': token } });
    }
  }
});

test('create a class, add a field, see it in the grid, then delete the class', async ({ page }) => {
  await login(page);
  await page.goto(`${base}/class-editor`);
  await page.getByRole('button', { name: 'New class' }).click();
  const create = page.getByRole('dialog');
  await create.getByLabel(/^Name/).fill(name);
  await create.getByLabel('Title').fill('E2E gadget');
  await create.getByRole('button', { name: 'Create class' }).click();
  await expect(page.getByRole('heading', { level: 1 })).toContainText(name);

  // a panel at the root, then a text field inside it
  const palette = page.getByRole('region', { name: 'Add' });
  await palette.getByRole('button', { name: 'Panel', exact: true }).click();
  // the field through the tree's context menu, as in the classic editor
  await page.getByRole('treeitem').filter({ hasText: 'Panel' }).first().click({ button: 'right' });
  await page.getByRole('menuitem', { name: 'Add data component' }).click();
  await page.getByRole('menu').last().getByRole('menuitem', { name: 'Text', exact: true }).click();
  await page.getByRole('menu').last().getByRole('menuitem', { name: 'Text', exact: true }).click();
  const settings = page.getByRole('region', { name: 'Settings' });
  await settings.getByLabel(/^Name/).fill('sku');
  await settings.getByLabel('Title', { exact: true }).fill('SKU');
  await expect(page.getByRole('tree')).toContainText('sku');

  const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).exclude('.sf-toolbar').exclude('[id^=sfMiniToolbar]').analyze();
  expect(result.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join(' | ')}`)).toEqual([]);

  await page.getByRole('button', { name: 'Review & save' }).click();
  const review = page.getByRole('dialog');
  await expect(review).toContainText('New fields');
  await expect(review).toContainText('sku');
  await review.getByRole('button', { name: 'Save class' }).click();
  await expect(page.getByText(`Class ${name} saved.`)).toBeVisible();

  // an object of the new class, with the new field, shows up in its grid
  await page.goto(`${base}/classes/${name}/new`);
  await page.getByLabel('Object key').fill('e2e-gadget-1');
  await page.getByLabel('SKU').fill('GAD-001');
  await page.getByRole('button', { name: 'Create', exact: true }).click();
  await expect(page).not.toHaveURL(/\/new$/);
  await page.goto(`${base}/classes/${name}`);
  await expect(page.getByRole('columnheader', { name: /SKU/ })).toBeVisible();
  await expect(page.getByRole('grid')).toContainText('GAD-001');

  // remove it again
  await page.goto(`${base}/class-editor`);
  await page.getByRole('link', { name }).click();
  await page.getByRole('button', { name: 'Delete class' }).click();
  await page.getByRole('dialog').getByLabel('Class name').fill(name);
  await page.getByRole('dialog').getByRole('button', { name: 'Delete class' }).click();
  await expect(page).toHaveURL(new RegExp(`${base}/class-editor$`));
  await expect(page.getByRole('link', { name })).toHaveCount(0);
});

test('a removed field needs its data loss confirmed', async ({ page }) => {
  await login(page);
  await page.goto(`${base}/class-editor`);
  await page.getByRole('link', { name: 'Device', exact: true }).click();
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Device');

  // delete the first saved field: a confirmation first, then the review asks again
  const firstField = page.locator('.ce-row').filter({ has: page.locator('.ce-row-name') }).first();
  const field = (await firstField.locator('.ce-row-name').textContent())!;
  await firstField.click();
  await firstField.getByRole('button', { name: /^Delete:/ }).click();
  await expect(page.getByRole('alertdialog').or(page.getByRole('dialog'))).toContainText(field);
  await page.getByRole('dialog').getByRole('button', { name: 'Delete' }).click();

  await page.getByRole('button', { name: 'Review & save' }).click();
  const review = page.getByRole('dialog');
  await expect(review.getByRole('button', { name: 'Save class' })).toBeDisabled();
  await expect(review.getByLabel(`Drop the values of ${field}`)).toBeVisible();
  await review.getByRole('button', { name: 'Cancel' }).click();
  await page.getByRole('button', { name: 'Discard changes' }).click();
  await expect(page.getByRole('tree')).toContainText(field);
});

test('a custom layout hides a field and makes another read-only on the detail page', async ({ page }) => {
  await login(page);
  await page.goto(`${base}/class-editor`);
  await page.getByRole('link', { name: 'Device', exact: true }).click();
  await page.getByRole('tab', { name: 'Custom layouts' }).click();
  await page.getByRole('button', { name: 'New layout' }).click();
  await page.getByRole('dialog').getByLabel('Layout name').fill('E2E short');
  await page.getByRole('dialog').getByRole('button', { name: 'Create layout' }).click();
  await expect(page.getByRole('tab', { name: 'E2E short', selected: true })).toBeVisible();

  // hide the first field, make the next one read-only
  const fields = page.locator('.ce-row').filter({ has: page.locator('.ce-row-name') }).filter({ hasNot: page.locator('.ce-row-name', { hasText: /^localizedfields$/ }) });
  const hidden = (await fields.nth(0).locator('.ce-row-label').textContent())!;
  const locked = (await fields.nth(1).locator('.ce-row-label').textContent())!;
  await fields.nth(0).click();
  await fields.nth(0).getByRole('button', { name: /^Hide in this layout:/ }).click();
  await expect(page.getByRole('region', { name: 'Hidden fields' })).toContainText(hidden);
  await fields.filter({ hasText: locked }).first().locator('.ce-row-main').click();
  await expect(page.getByRole('region', { name: 'Settings' }).getByLabel(/^Name/)).toBeDisabled();
  await page.getByRole('region', { name: 'Settings' }).getByLabel('Not editable').check();
  await page.getByLabel('Default layout').check();

  const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).exclude('.sf-toolbar').exclude('[id^=sfMiniToolbar]').analyze();
  expect(result.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join(' | ')}`)).toEqual([]);

  await page.getByRole('button', { name: 'Save layout' }).click();
  await expect(page.getByText('Layout E2E short saved.')).toBeVisible();

  // the detail page opens in the default layout: one field gone, the other not editable
  await page.goto(`${base}/classes/Device`);
  await page.getByRole('grid').getByRole('row').nth(1).getByRole('link').first().click();
  // the layout choice sits in the header's More menu
  await page.getByRole('button', { name: 'More actions' }).click();
  await expect(page.getByRole('menuitemradio', { name: 'E2E short' })).toHaveAttribute('aria-checked', 'true');
  await page.keyboard.press('Escape');
  await expect(page.locator('section.detail-section').first()).toBeVisible();
  await expect(page.locator('.detail-sections')).not.toContainText(hidden);
  await expect(page.locator('.detail-sections')).toContainText(locked);
});
