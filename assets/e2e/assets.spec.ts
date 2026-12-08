import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { base, login } from './session';

// a 2×2 PNG, uploaded through the hidden file input like a picked file; the bytes after
// the image make it unique per run, so the duplicate check sees only this run's copies
const png = Buffer.concat([
  Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGP8z8DAwMDAxMDAwMDAAAANHQEDasKb6QAAAABJRU5ErkJggg==', 'base64'),
  Buffer.from(String(Date.now())),
]);
const folder = `E2E dam ${Date.now().toString(36).slice(-5)}`;

test('upload into a new folder, edit metadata, then delete file and folder', async ({ page }) => {
  await login(page);
  await page.getByRole('link', { name: /Assets/ }).first().click();
  await expect(page.getByRole('heading', { level: 1, name: 'Assets' })).toBeVisible();

  // a folder of its own, so the test sees only its file
  await page.getByRole('button', { name: 'New folder' }).click();
  await page.getByRole('dialog').getByLabel('Folder name').fill(folder);
  await page.getByRole('dialog').getByRole('button', { name: 'Create folder' }).click();
  await expect(page.getByRole('treeitem', { name: folder })).toBeVisible();
  await expect(page.getByText('No assets in this view')).toBeVisible();

  await page.locator('input[type=file][multiple]').setInputFiles({ name: 'e2e-front.png', mimeType: 'image/png', buffer: png });
  await expect(page.getByText('1 files uploaded.')).toBeVisible();
  await expect(page.getByRole('button', { name: 'e2e-front.png' })).toBeVisible();

  // the same file again is held back until we decide
  await page.locator('input[type=file][multiple]').setInputFiles({ name: 'e2e-copy.png', mimeType: 'image/png', buffer: png });
  const dup = page.getByRole('alertdialog', { name: 'Already in the library' });
  await expect(dup).toContainText('e2e-front.png');
  await dup.getByRole('button', { name: 'Skip' }).click();
  await expect(page.getByText('Skipped, already in the library')).toBeVisible();
  await expect(page.getByRole('button', { name: 'e2e-copy.png' })).toHaveCount(0);

  const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa']).exclude('.sf-toolbar').exclude('[id^=sfMiniToolbar]').analyze();
  expect(result.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target.join(' ')).slice(0, 3).join(' | ')}`)).toEqual([]);

  // details: alt text in English, a tag, then rename
  await page.getByRole('button', { name: 'e2e-front.png' }).click();
  const drawer = page.getByRole('dialog');
  await expect(drawer.getByText('2 × 2 px')).toBeVisible();
  await drawer.getByRole('tab', { name: 'Metadata' }).click();
  await drawer.getByLabel(/^Alt text/).fill('A test image');
  await drawer.getByRole('button', { name: 'Save metadata' }).click();
  await expect(page.getByText('Metadata saved.')).toBeVisible();
  await drawer.getByRole('tab', { name: 'Versions' }).click();
  await expect(drawer.getByText('Current')).toBeVisible();
  await drawer.getByRole('tab', { name: 'Overview' }).click();
  const tag = `e2e-${Date.now().toString(36)}`;
  await drawer.getByLabel('Find or create a tag…').fill(tag);
  await drawer.getByRole('option', { name: `+ Create tag “${tag}”` }).click();
  await expect(page.getByText('Tags saved.')).toBeVisible();
  await expect(drawer.getByRole('list', { name: 'Tags' })).toContainText(tag);
  await drawer.getByLabel('File name').fill('e2e-renamed.png');
  await drawer.getByRole('button', { name: 'Rename' }).click();
  await expect(page.getByText('Renamed to e2e-renamed.png.')).toBeVisible();
  await page.keyboard.press('Escape');

  // list view, select, delete
  await page.getByRole('button', { name: 'List view' }).click();
  await page.getByLabel('Select e2e-renamed.png').check();
  await expect(page.getByText('1 selected')).toBeVisible();
  await page.getByRole('region', { name: '1 selected' }).getByRole('button', { name: 'Delete' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Delete' }).click();
  await expect(page.getByText('No assets in this view')).toBeVisible();

  // and the folder
  await page.getByRole('button', { name: `Actions for ${folder}` }).click();
  await page.getByRole('menuitem', { name: 'Delete folder' }).click();
  await page.getByRole('dialog').getByLabel('Folder name').fill(folder);
  await page.getByRole('dialog').getByRole('button', { name: 'Delete folder' }).click();
  await expect(page.getByRole('treeitem', { name: folder })).toHaveCount(0);
});

test('a stale link to a deleted asset or folder leaves the page usable', async ({ page }) => {
  await login(page);
  await page.goto(`${base}/assets?folder=99999998&asset=99999999`);
  await expect(page.getByText(/no longer exists/).first()).toBeVisible();
  await expect(page).not.toHaveURL(/asset=|folder=/);
  await expect(page.getByRole('dialog')).toHaveCount(0);
  await page.getByRole('link', { name: 'Dashboard' }).click();
  await expect(page).not.toHaveURL(/assets/);
});
