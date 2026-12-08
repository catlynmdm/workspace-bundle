import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { base, login } from './session';

test('an admin changes a workspace setting and goes back to the default', async ({ page }) => {
  await login(page);
  await page.goto(`${base}/settings?tab=general`);
  await expect(page.getByRole('tab', { name: 'General', selected: true })).toBeVisible();

  const title = page.getByLabel('Application title');
  const before = await title.inputValue();
  await title.fill('E2E PIM');
  await page.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByText('Settings saved.')).toBeVisible();
  await expect(page.getByText('Changed')).toBeVisible();
  await expect(page.getByText(`Default: ${before}`)).toBeVisible();

  await page.getByRole('button', { name: 'Use default' }).click();
  await expect(title).toHaveValue(before);
  await expect(page.getByText('Changed')).toHaveCount(0);

  await page.getByRole('tab', { name: 'Sign-in & security' }).click();
  await expect(page).toHaveURL(/tab=security/);
  await expect(page.getByRole('group', { name: 'Password rules' })).toBeVisible();
  const axe = await new AxeBuilder({ page }).include('main').analyze();
  expect(axe.violations).toEqual([]);
});

test('the account page saves the profile and starts two-factor set-up', async ({ page }) => {
  await login(page);
  await page.getByRole('button', { name: /admin/ }).first().click();
  await page.getByRole('menuitem', { name: 'Account' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Account' })).toBeVisible();

  const profile = page.getByRole('form', { name: 'Profile' });
  const first = profile.getByLabel('First name');
  const before = await first.inputValue();
  await first.fill('E2E');
  await profile.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByText('Profile saved.')).toBeVisible();
  await page.reload();
  await expect(profile.getByLabel('First name')).toHaveValue('E2E');
  await profile.getByLabel('First name').fill(before);
  await profile.getByRole('button', { name: 'Save' }).click();
  await expect(page.getByText('Profile saved.')).toBeVisible();

  // set-up shows a code to scan and a key; nothing is on until a code is confirmed
  const twoFactor = page.getByRole('region', { name: 'Two-factor sign-in' });
  await twoFactor.getByRole('button', { name: 'Set up' }).click();
  await expect(twoFactor.getByRole('img')).toBeVisible();
  await twoFactor.getByLabel('Code from the app').fill('000000');
  await twoFactor.getByRole('button', { name: 'Turn on' }).click();
  await expect(twoFactor.getByRole('alert')).toBeVisible();
  await twoFactor.getByRole('button', { name: 'Cancel' }).click();
  await expect(twoFactor.getByRole('button', { name: 'Set up' })).toBeVisible();

  const prefs = page.getByRole('region', { name: 'Preferences' });
  await prefs.getByLabel('The dashboard').check();
  await expect(page.getByText('Preference saved.')).toBeVisible();
  await prefs.getByLabel('The page I was on last').check();

  const axe = await new AxeBuilder({ page }).include('main').analyze();
  expect(axe.violations).toEqual([]);
});
