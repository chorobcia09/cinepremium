import { expect, test } from '@playwright/test';
import { mockApi, MOVIE } from './mock-api';
import { expectAccessible } from './a11y';

test.describe('gość', () => {
  test.beforeEach(async ({ page }) => {
    await mockApi(page);
  });

  test('strona główna → karta filmu → plan sali, zakup wymaga logowania', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('heading', { name: MOVIE.title }).first()).toBeVisible();
    await expectAccessible(page);

    await page.goto('/movie/1');
    await expect(page.getByRole('heading', { name: MOVIE.title, level: 1 })).toBeVisible();
    await expectAccessible(page);

    await page.goto('/show/7');
    await expect(page.getByRole('button', { name: /rząd B.*miejsce 3/i })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Zaloguj się, aby kupić' })).toBeVisible();
    await expectAccessible(page);
  });

  test('wyszukiwanie w repertuarze', async ({ page }) => {
    await page.goto('/movies');
    await expect(page.getByText('Kometa').first()).toBeVisible();
    await expectAccessible(page);
  });

  test('chronione trasy prowadzą do logowania', async ({ page }) => {
    await page.goto('/orders');
    await expect(page).toHaveURL(/\/login\?returnUrl=%2Forders/);
    await page.goto('/admin');
    await expect(page).toHaveURL(/\/login/);
  });

  test('złe hasło pokazuje komunikat', async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('E-mail').fill('klient@test.pl');
    await page.getByLabel('Hasło', { exact: true }).fill('zlehaslo1');
    await page.getByRole('button', { name: 'Zaloguj się' }).last().click();
    await expect(page.getByRole('alert').filter({ hasText: 'Niepoprawne dane logowania.' })).toBeVisible();
    await expectAccessible(page);
  });

  test('nieznany adres pokazuje stronę 404', async ({ page }) => {
    await page.goto('/nie-ma-takiej-strony');
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await expectAccessible(page);
  });
});
