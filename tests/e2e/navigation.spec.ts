import { test, expect } from '@playwright/test';

/** Startseite, Abmelden und Installer bei vorhandener Konfiguration. */
test.describe('Navigation', () => {
  test('Startseite ohne Anmeldung führt zum Login', async ({ page }) => {
    await page.goto('index.php');
    await expect(page).toHaveURL(/login\.php/);
    await expect(page.locator('.login-container')).toContainText('persönlichen Login-Link');
  });

  test('Startseite öffnet den zuletzt besuchten Tab', async ({ page }) => {
    await page.goto('login.php?hash=testHash');
    await expect(page).toHaveURL(/games\.php/);
    await page.goto('teams.php');
    await page.goto('index.php');
    await expect(page).toHaveURL(/teams\.php/);
  });

  test('Abmelden löscht die Anmeldung', async ({ page }) => {
    await page.goto('login.php?hash=playerHashAbmelden');
    await expect(page).toHaveURL(/games\.php/);
    await page.goto('logout.php');
    await expect(page).toHaveURL(/login\.php/);
    expect(await page.evaluate(() => localStorage.getItem('playerHash'))).toBeNull();

    await page.goto('games.php');
    await expect(page).toHaveURL(/login\.php/);
  });

  test('Installer ist nach der Einrichtung gesperrt', async ({ page }) => {
    await page.goto('installer.php');
    await expect(page).not.toHaveURL(/installer\.php/);
  });
});

test('Seite ist auf dem Handy nicht breiter als der Bildschirm', async ({ page }) => {
  // Der Admin ist in sieben Mannschaften: die Namen im Header müssen umbrechen
  await page.goto('login.php?hash=testHash');
  await expect(page).toHaveURL(/games\.php/);
  const [clientWidth, scrollWidth] = await page.evaluate(() =>
    [document.documentElement.clientWidth, document.documentElement.scrollWidth]);
  expect(scrollWidth).toBeLessThanOrEqual(clientWidth);
});

test('Menü bleibt beim Scrollen oben stehen, der Header scrollt weg', async ({ page }) => {
  await page.setViewportSize({ width: 800, height: 400 });
  await page.goto('login.php?hash=testHash');
  await expect(page).toHaveURL(/games\.php/);
  await page.evaluate(() => window.scrollTo(0, 600));
  await expect.poll(() => page.evaluate(() => window.scrollY)).toBeGreaterThan(100);

  const headerBottom = await page.locator('header').evaluate((e) => e.getBoundingClientRect().bottom);
  expect(headerBottom).toBeLessThanOrEqual(0);
  const navTop = await page.locator('.main-nav').evaluate((e) => e.getBoundingClientRect().top);
  expect(navTop).toBe(0);
  await expect(page.locator('nav.tabs .tab-btn', { hasText: 'Training' })).toBeInViewport();
});
