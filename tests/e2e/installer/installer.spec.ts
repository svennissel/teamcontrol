import { test, expect } from '@playwright/test';

/**
 * Ersteinrichtung (installer.php). Läuft nur im Playwright-Projekt "installer" (./dev.sh e2e-browser installer):
 * eigene Umgebung mit einer Kopie von public/ ohne config.php und einer leeren Datenbank
 * (docker-compose.installer.yml). Die Tests bauen aufeinander auf und laufen deshalb nacheinander.
 */
test.describe.configure({ mode: 'serial' });

test.describe('Installer', () => {
  async function fill(page, values: Record<string, string>) {
    for (const [name, value] of Object.entries(values)) {
      await page.locator(`input[name="${name}"]`).fill(value);
    }
  }

  const database = {
    database_host: 'mariadb-e2e',
    database: 'teamcontrol_test',
    database_user: 'teamcontrol',
    database_password: 'teamcontrol',
    player_name: 'Erster Admin',
  };

  test('Ohne Konfiguration leitet jede Seite zum Installer', async ({ page }) => {
    await page.goto('index.php');
    await expect(page).toHaveURL(/installer\.php/);
    await page.goto('games.php');
    await expect(page).toHaveURL(/installer\.php/);
    await expect(page.locator('h2')).toHaveText('Installation');
  });

  test('Pflichtfelder werden geprüft', async ({ page }) => {
    await page.goto('installer.php');
    // Browser-Prüfung abschalten, damit die Prüfung des Servers greift
    await page.locator('form').evaluate((form: HTMLFormElement) => { form.noValidate = true; });
    await fill(page, { database: '', database_user: '' });
    await page.locator('button[type="submit"]').click();
    await expect(page.locator('.error')).toContainText('Pflichtfelder');
  });

  test('Falsches Passwort zeigt den Datenbankfehler', async ({ page }) => {
    await page.goto('installer.php');
    await fill(page, { ...database, database_password: 'falsch' });
    await page.locator('button[type="submit"]').click();
    await expect(page.locator('.error')).toContainText('Datenbankverbindung fehlgeschlagen');
    // Eingaben bleiben erhalten
    await expect(page.locator('input[name="database"]')).toHaveValue('teamcontrol_test');
  });

  test('Einrichtung legt Schema, Admin und Konfiguration an', async ({ page }) => {
    await page.goto('installer.php');
    await fill(page, database);
    await page.locator('button[type="submit"]').click();

    // Der neue Vereinsadmin ist direkt angemeldet
    await expect(page).toHaveURL(/games\.php/);
    await page.goto('players.php');
    await expect(page.locator('.event-card', { hasText: 'Erster Admin' })).toBeVisible();

    // Danach ist der Installer gesperrt
    await page.goto('installer.php');
    await expect(page).not.toHaveURL(/installer\.php/);
  });
});
