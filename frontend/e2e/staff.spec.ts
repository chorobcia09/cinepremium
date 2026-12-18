import { expect, test } from '@playwright/test';
import { login, mockApi, MOVIE } from './mock-api';
import { expectAccessible } from './a11y';

test('bileter: wybór seansu i ręczne sprawdzenie biletu', async ({ page }) => {
  const log = await mockApi(page);
  await login(page, 'bileter@test.pl');
  await expect(page).toHaveURL(/\/entry/);
  await page.getByRole('link', { name: new RegExp(MOVIE.title) }).first().click();
  await expect(page).toHaveURL(/\/entry\/7/);
  await expectAccessible(page);

  await page.getByLabel('Kod biletu').fill('tk-abcde-12345');
  await page.getByRole('button', { name: 'Sprawdź' }).click();
  await expect(page.getByText('Ważny – wpuść na salę')).toBeVisible();
  await expectAccessible(page);
  await page.getByRole('button', { name: 'Wpuść', exact: true }).click();
  await expect.poll(() => log.writes.some((w) => w.path === '/entry/admit')).toBe(true);

  await page.getByLabel('Kod biletu').fill('TK-ZLY-KOD');
  await page.getByRole('button', { name: 'Sprawdź' }).click();
  await expect(page.getByText('Nieważny lub na inny seans')).toBeVisible();
});

test('administrator: wskaźniki, raport kasowy, filmy i personel', async ({ page }) => {
  const log = await mockApi(page);
  await login(page, 'admin@test.pl');
  await page.goto('/admin');
  await expect(page).toHaveURL(/\/admin\/kpi/);
  await expect(page.getByText('50%')).toBeVisible();
  await expect(page.getByText('2 min 30 s')).toBeVisible();
  await expectAccessible(page);

  await page.getByRole('link', { name: 'Raporty kasowe' }).click();
  await page.getByLabel('Bilety w kasie').fill('120');
  await page.getByLabel('Przychód (zł)').fill('3600,5');
  await page.getByRole('button', { name: 'Zapisz' }).click();
  await expect(page.getByRole('heading', { name: 'Popraw raport' })).toBeVisible();
  expect(log.writes.find((w) => w.path.startsWith('/admin/box-office-reports/'))?.body).toEqual({ ticketCount: 120, revenuePln: '3600.50' });
  await expectAccessible(page);

  await page.getByRole('link', { name: 'Filmy' }).click();
  await expect(page.getByRole('cell', { name: 'Kometa', exact: true })).toBeVisible();
  await page.getByRole('link', { name: 'Dodaj film' }).click();
  await page.getByRole('button', { name: 'Zapisz' }).click();
  await expect(page.locator('#mf-title-err')).toHaveText('To pole jest wymagane.');
  await expectAccessible(page);

  await page.getByRole('link', { name: 'Personel' }).click();
  await expect(page.getByRole('cell', { name: 'bileter@test.pl', exact: true })).toBeVisible();
  await expectAccessible(page);
});
