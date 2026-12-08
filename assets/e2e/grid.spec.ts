import { expect, test } from '@playwright/test';
import { base, login } from './session';

const className = process.env.PIM_CLASS ?? 'Product';
const numberColumn = process.env.PIM_NUMBER_COLUMN ?? 'Price (EUR)';

test('double-click edits a number in the grid, Escape cancels', async ({ page }) => {
  await login(page);
  await page.goto(`${base}/classes/${className}`);
  const grid = page.getByRole('grid');
  const row = grid.getByRole('row').nth(1);
  await expect(row).toBeVisible();

  const headers = await grid.getByRole('columnheader').allTextContents();
  const index = headers.findIndex((h) => h.startsWith(numberColumn));
  expect(index, `column ${numberColumn}`).toBeGreaterThan(-1);
  const cell = row.getByRole('gridcell').nth(index);
  const before = (await cell.textContent()) ?? '';

  await cell.dblclick();
  const editor = cell.getByRole('spinbutton');
  await editor.fill('4321.5');
  await editor.press('Escape');
  await expect(cell).toHaveText(before);

  await cell.dblclick();
  const original = await cell.getByRole('spinbutton').inputValue();
  await cell.getByRole('spinbutton').fill('4321.5');
  await cell.getByRole('spinbutton').press('Enter');
  await expect(cell).toHaveText(/4,321\.5/);

  await cell.dblclick();
  await cell.getByRole('spinbutton').fill(original);
  await cell.getByRole('spinbutton').press('Enter');
  await expect(cell).toHaveText(before);
});
