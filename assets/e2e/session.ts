import { expect, type Page } from '@playwright/test';

export const user = process.env.PIM_USER ?? 'admin';
export const password = process.env.PIM_PASSWORD ?? 'admin';
/** The app's catlyn_workspace.base_path; '' when the workspace sits at the root. */
export const base = (process.env.PIM_BASE_PATH ?? '/app').replace(/\/$/, '');

export async function login(page: Page) {
  await page.goto(`${base}/login`);
  await page.getByLabel('Username').fill(user);
  await page.getByLabel('Password', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page).not.toHaveURL(/\/login/);
}
