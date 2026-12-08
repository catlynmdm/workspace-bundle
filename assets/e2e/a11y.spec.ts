import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { base, login } from './session';

const className = process.env.PIM_CLASS ?? 'Product';


/** WCAG 2.1 A and AA checks on the workspace only, not the Symfony toolbar. */
async function audit(page: Page) {
  const result = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
    .exclude('.sf-toolbar')
    .exclude('[id^=sfMiniToolbar]')
    .analyze();
  const summary = result.violations.map((v) => `${v.id} (${v.impact}): ${v.nodes.length}× ` + v.nodes.slice(0, 6).map((n) => `${n.target.join(' ')} ${(n.any[0]?.data as { contrastRatio?: number; fgColor?: string; bgColor?: string } | undefined)?.fgColor ?? ''}/${(n.any[0]?.data as { bgColor?: string } | undefined)?.bgColor ?? ''} ${(n.any[0]?.data as { contrastRatio?: number } | undefined)?.contrastRatio ?? ''}`).join(' | '));
  expect(summary, summary.join('\n')).toEqual([]);
}

test.beforeEach(async ({ page }) => login(page));

test('dashboard', async ({ page }) => {
  await page.goto(`${base}/`);
  await expect(page.locator('.widget').first()).toBeVisible();
  await page.waitForLoadState('networkidle');
  await audit(page);
});

test('grid', async ({ page }) => {
  await page.goto(`${base}/classes/${className}`);
  await expect(page.getByRole('grid').getByRole('row').nth(1)).toBeVisible();
  await audit(page);
});

test('grid with a filter open', async ({ page }) => {
  await page.goto(`${base}/classes/${className}`);
  await expect(page.getByRole('grid').getByRole('row').nth(1)).toBeVisible();
  await page.getByRole('group', { name: /filter/i }).locator('button.fselect').first().click();
  await expect(page.getByRole('dialog')).toBeVisible();
  await audit(page);
});

test('detail in edit mode', async ({ page }) => {
  await page.goto(`${base}/classes/${className}`);
  await page.getByRole('grid').getByRole('row').nth(1).getByRole('link').first().click();
  await page.getByRole('link', { name: 'Edit all' }).click();
  await expect(page.getByRole('button', { name: 'Save', exact: true }).first()).toBeVisible();
  await audit(page);
});

test('container fields', async ({ page }) => {
  await page.goto(`${base}/classes/Device`);
  await page.getByRole('grid').getByRole('row').nth(1).getByRole('link').first().click();
  await expect(page.locator('section.detail-section').first()).toBeVisible();
  await audit(page);
});

test('settings', async ({ page }) => {
  await page.goto(`${base}/settings/classes/${className}`);
  await expect(page.getByRole('tab').first()).toBeVisible();
  await audit(page);
});
