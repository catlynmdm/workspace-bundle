import { readFileSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';
import { base, login } from './session';

test.beforeEach(async ({ page }) => login(page));

async function load(page: Page, yaml: string) {
  await page.getByLabel('Configuration file').setInputFiles({ name: 'config.yaml', mimeType: 'application/yaml', buffer: Buffer.from(yaml) });
}

test('export the configuration, preview an import and apply it', async ({ page }) => {
  await page.goto(`${base}/settings?tab=transfer`);
  await expect(page.getByRole('tab', { name: 'Import & export', selected: true })).toBeVisible();

  const [download] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'Download YAML' }).click()]);
  expect(download.suggestedFilename()).toMatch(/^catlyn-workspace-\d{4}-\d{2}-\d{2}\.yaml$/);
  const exported = readFileSync((await download.path())!, 'utf8');
  expect(exported).toContain('catlyn_workspace:');

  // the same file changes nothing
  await load(page, exported);
  await expect(page.getByText('The file matches the current configuration.')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Import', exact: true })).toBeDisabled();

  const titled = exported.replace(/^ {2}settings:.*$/m, "  settings:\n    title: 'Imported PIM'");
  await load(page, titled);
  const row = page.getByRole('row').filter({ hasText: 'title' });
  await expect(row).toContainText('Setting');
  await expect(row).toContainText('Added');
  await page.getByRole('button', { name: 'Import', exact: true }).click();
  await expect(page.getByText('Configuration imported.')).toBeVisible();

  // a broken file is refused with its reason
  await load(page, 'catlyn_workspace: [unclosed\n');
  await expect(page.getByRole('alert')).toContainText('not valid YAML');

  // back to the bundle defaults
  await load(page, exported.replace(/^ {2}settings:.*$/m, '  settings: {  }'));
  await expect(page.getByRole('row').filter({ hasText: 'title' })).toContainText('Removed');
  await page.getByRole('button', { name: 'Import', exact: true }).click();
  await expect(page.getByText('Configuration imported.')).toBeVisible();
});
