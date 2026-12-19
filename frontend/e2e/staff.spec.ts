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

test('administrator: edycja sali przez zaznaczenie', async ({ page }) => {
  const log = await mockApi(page);
  await login(page, 'admin@test.pl');
  await page.goto('/admin/halls/1');
  await expect(page.getByRole('heading', { name: 'Edycja sali' })).toBeVisible();
  await expect(page.getByText('Nic nie zaznaczono')).toBeVisible();
  await expectAccessible(page);

  // przeciągnięcie zaznacza prostokąt C1–D6, strefa VIP dla wszystkich
  const c1 = page.locator('[data-cell="3:1"]');
  const d6 = page.locator('[data-cell="4:6"]');
  await c1.hover();
  await page.mouse.down();
  await d6.hover();
  await page.mouse.up();
  await expect(page.getByText('12 miejsc')).toBeVisible();
  await page.getByRole('button', { name: 'VIP' }).click();
  await expect(page.getByRole('button', { name: 'VIP' })).toHaveAttribute('aria-pressed', 'true');
  await expectAccessible(page);

  // klik w literę rzędu A: miejsce z rezerwacją zostaje pominięte
  await page.locator('.hall-rowhead').first().click();
  await page.getByRole('button', { name: 'Tylko w kasie' }).click();
  await expect(page.locator('.hall-note')).toContainText('Pominięte miejsca z rezerwacją: 1.');

  // przejście w środku sali, potem cofnięcie i ponowienie
  await page.locator('.hall-colhead').nth(3).click();
  await page.getByRole('button', { name: 'Wstaw kolumnę przed' }).click();
  await expect(page.getByText('Siatka 4 × 7')).toBeVisible();
  await page.keyboard.press('Control+z');
  await expect(page.getByText('Siatka 4 × 6')).toBeVisible();
  await page.getByRole('button', { name: 'Ponów' }).click();
  await expect(page.getByText('Siatka 4 × 7')).toBeVisible();

  await page.getByRole('button', { name: 'Zapisz salę' }).click();
  await expect.poll(() => log.writes.some((w) => w.path === '/admin/halls/1/seats')).toBe(true);
  const saved = (log.writes.find((w) => w.path === '/admin/halls/1/seats')!.body as { seats: { rowLabel: string; seatNumber: number; gridColumn: number; zoneCode: string; poolStatus: string }[] }).seats;
  expect(saved.filter((s) => s.zoneCode === 'vip')).toHaveLength(12);
  expect(saved.find((s) => s.rowLabel === 'A' && s.seatNumber === 2)).toMatchObject({ poolStatus: 'box_office' });
  expect(saved.find((s) => s.rowLabel === 'A' && s.seatNumber === 1)).toMatchObject({ poolStatus: 'online' });
  expect(saved.find((s) => s.rowLabel === 'B' && s.seatNumber === 4)).toMatchObject({ gridColumn: 5 });
});
