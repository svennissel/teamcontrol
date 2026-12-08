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
