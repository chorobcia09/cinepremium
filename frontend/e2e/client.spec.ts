import { expect, test } from '@playwright/test';
import { login, mockApi } from './mock-api';
import { expectAccessible } from './a11y';

test('klient: wybór miejsc, zamówienie, płatność i wynik', async ({ page }) => {
  const log = await mockApi(page);
  await login(page, 'klient@test.pl');
  await page.goto('/show/7');

  await page.getByRole('button', { name: /rząd B.*miejsce 3/i }).click();
  await page.getByRole('button', { name: /rząd C.*miejsce 2/i }).click();
  await expectAccessible(page);
  await page.getByRole('button', { name: 'Przejdź do podsumowania →' }).last().click();

  await expect(page).toHaveURL(/\/checkout/);
  await expectAccessible(page);
  await page.getByRole('button', { name: 'Zamawiam i płacę' }).last().click();

  await expect(page).toHaveURL(/\/orders\/101\/payment-result/);
  await expect(page.getByText('Opłacone').first()).toBeVisible();
  await expectAccessible(page);

  const placed = log.writes.find((w) => w.path === '/orders');
  expect(placed?.body).toEqual({ screeningId: 7, seatIds: [13, 22] });

  await page.goto('/orders');
  await expect(page.getByText('CP-E2E-0001')).toBeVisible();
  await expectAccessible(page);
});
