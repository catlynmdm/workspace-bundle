import { expect, test, type Page } from '@playwright/test';
import { base, login } from './session';

async function openFirst(page: Page, className: string, nth = 0) {
  await page.goto(`${base}/classes/${className}`);
  await page.locator('.body-row a.cell-link').nth(nth).click();
  await expect(page.locator('.detail-header h1')).toBeVisible();
}

test('associations show as tabs and link to the related object', async ({ page }) => {
  await login(page);
  await openFirst(page, 'Product');
  const section = page.locator('#section-associations');
  test.skip(!(await section.count()), 'demo data without associations');

  const tabs = section.getByRole('tab');
  await expect(tabs.first()).toHaveAttribute('aria-selected', 'true');
  await tabs.nth(1).click();
  await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true');
  await tabs.nth(1).press('ArrowLeft');
  await expect(tabs.first()).toBeFocused();

  const link = section.getByRole('tabpanel').getByRole('link').first();
  const name = (await link.textContent()) ?? '';
  await link.click();
  await expect(page.locator('.detail-header h1')).toHaveText(name);
});

test('a workflow comment shows as the review note', async ({ page }) => {
  await login(page);
  await openFirst(page, 'Product', 5);
  const workflow = page.getByRole('button', { name: /^Status/ });
  // the workflow loads after the object; classes without one never show the button
  await workflow.waitFor({ timeout: 5000 }).catch(() => undefined);
  test.skip(!(await workflow.count()), 'no workflow for this class');

  const card = page.locator('#section-_history');
  const note = `Checked the specs ${Date.now()}`;
  await workflow.click();
  await page.getByRole('menu').waitFor();
  // a run that stopped halfway can leave the object in review
  const reject = page.getByRole('menuitem', { name: /Reject/ });
  if (await reject.count()) {
    await reject.click();
    await page.getByRole('dialog').getByRole('textbox').fill('Reset by the e2e run');
    await page.getByRole('dialog').getByRole('button', { name: /Reject/ }).click();
    await expect(page.getByRole('dialog')).toBeHidden();
    await workflow.click();
    await page.getByRole('menu').waitFor();
  }
  const submit = page.getByRole('menuitem', { name: /Submit for review/ });
  test.skip(!(await submit.count()), 'object is not in draft');
  await submit.click();
  await page.getByRole('dialog').getByRole('textbox').fill(note);
  await page.getByRole('dialog').getByRole('button', { name: /Submit for review/ }).click();
  await expect(card.getByText(note)).toBeVisible();
  await expect(card.locator('.stepper [aria-current="step"]')).toContainText('In review');
  await expect(workflow).toContainText('In review');

  // back to draft, so the test can run again
  await page.getByRole('button', { name: /^Status/ }).click();
  await page.getByRole('menuitem', { name: /Reject/ }).click();
  await page.getByRole('dialog').getByRole('textbox').fill('Back to draft after the e2e run');
  await page.getByRole('dialog').getByRole('button', { name: /Reject/ }).click();
  await expect(card.locator('.stepper [aria-current="step"]')).toContainText('Draft');
});

test('the header shows the PIM id, publish and update times', async ({ page }) => {
  await login(page);
  await openFirst(page, 'Device');
  const facts = page.locator('.detail-facts');
  await expect(facts.getByText('PIM ID')).toBeVisible();
  await expect(facts.getByText('Last updated')).toBeVisible();
  await expect(facts.locator('.fact').nth(1).locator('dd')).not.toBeEmpty();
});

test('versions open their changes, missing fields jump to the field', async ({ page }) => {
  await login(page);
  await openFirst(page, 'Product');

  const history = page.locator('#section-_history');
  await history.locator('.timeline, p.muted').first().waitFor();
  const compare = history.getByRole('button', { name: 'Changes' });
  if ((await compare.count()) > 1) {
    // the last save is open by default; another one opens on click
    await expect(compare.first()).toHaveAttribute('aria-expanded', 'true');
    await compare.nth(1).click();
    await expect(compare.nth(1)).toHaveAttribute('aria-expanded', 'true');
    await expect(history.locator('.timeline-row.is-open .diff')).toBeVisible();
  }

  const completeness = page.locator('#section-_completeness');
  await completeness.waitFor({ timeout: 5000 }).catch(() => undefined);
  const missing = completeness.locator('.chip-missing').first();
  if (await missing.count()) {
    const label = (await missing.textContent()) ?? '';
    await missing.click();
    await expect(page.locator('.field-row.is-flash')).toContainText(label);
  }
});

test('classification groups collapse with their counter', async ({ page }) => {
  await login(page);
  await openFirst(page, 'Device');
  const toggle = page.locator('.item-toggle').first();
  test.skip(!(await toggle.count()), 'no classification store data');

  await expect(toggle).toHaveAttribute('aria-expanded', 'true');
  await expect(toggle.locator('.item-counter')).toHaveText(/\d+ \/ \d+/);
  await toggle.click();
  await expect(toggle).toHaveAttribute('aria-expanded', 'false');
});
