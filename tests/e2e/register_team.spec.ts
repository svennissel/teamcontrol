import { test, expect, Page } from '@playwright/test';

/**
 * Selbstanmeldung über den Mannschafts-Link (register_team.php).
 * Testdaten: Mannschaft 7 „Anmelde Team“ (teamHashAnmeldung) mit „Spieler Anmeldung“ und dem Admin.
 */
const registerUrl = 'register_team.php?hash=teamHashAnmeldung';

/** Ändert ein verstecktes Feld des ersten Spieler-Formulars (simuliert manipulierte Anfragen). */
async function setHiddenField(page: Page, name: string, value: string) {
  await page.locator('.register-player-form').first().evaluate((form, [n, v]) => {
    (form.querySelector(`input[name="${n}"]`) as HTMLInputElement).value = v;
  }, [name, value]);
}

test.describe('Mannschafts-Link', () => {
  test('Ungültiger Link', async ({ page }) => {
    await page.goto('register_team.php?hash=gibtEsNicht');
    await expect(page.locator('body')).toContainText('Ungültiger Link.');
  });

  test('Vereinsadmins werden nicht zur Auswahl angeboten', async ({ page }) => {
    await page.goto(registerUrl);
    await expect(page.locator('h2')).toContainText('Anmeldung für Anmelde Team');
    const buttons = page.locator('.register-player-btn');
    await expect(buttons.filter({ hasText: 'Spieler Anmeldung' })).toHaveCount(1);
    await expect(buttons.filter({ hasText: /^\s*Admin\s*$/ })).toHaveCount(0);
  });

  test('Bestehenden Spieler auswählen meldet an', async ({ page }) => {
    await page.goto(registerUrl);
    await page.locator('.register-player-btn', { hasText: 'Spieler Anmeldung' }).click();
    await expect(page).toHaveURL(/games\.php/);
    await expect(page.locator('header')).toBeVisible();
  });

  test('Spieler ohne Mannschaft wird beim Auswählen hinzugefügt', async ({ page }) => {
    await page.goto(registerUrl);
    await setHiddenField(page, 'player_id', '8');
    await page.locator('.register-player-btn').first().click();
    await expect(page).toHaveURL(/games\.php/);

    // Erneuter Aufruf als angemeldeter Spieler: direkt Mitglied
    await page.goto(registerUrl);
    await expect(page.locator('.register-success')).toBeVisible();
  });

  test('Vereinsadmin kann sich nicht über den Link anmelden', async ({ page }) => {
    await page.goto(registerUrl);
    await setHiddenField(page, 'player_id', '1');
    await page.locator('.register-player-btn').first().click();
    await expect(page.locator('.error')).toContainText('Vereinsadmin');
  });

  test('Neuen Spieler anlegen und doppelten Namen ablehnen', async ({ page }) => {
    await page.goto(registerUrl);
    await page.locator('input[name="name"]').fill('Neuer Anmelder');
    await page.locator('.register-submit').click();
    await expect(page).toHaveURL(/games\.php/);

    // Ohne Anmeldung erneut: der Name ist vergeben
    await page.context().clearCookies();
    await page.evaluate(() => localStorage.clear());
    await page.goto(registerUrl);
    await page.locator('input[name="name"]').fill('Neuer Anmelder');
    await page.locator('.register-submit').click();
    await expect(page.locator('.error')).toContainText('Es gibt bereits einen Spieler mit diesem Namen.');
  });

  test('Ungültiges CSRF-Token und manipulierte Mannschaft', async ({ page }) => {
    await page.goto(registerUrl);
    await setHiddenField(page, 'csrf_token', 'manipuliert');
    await page.locator('.register-player-btn').first().click();
    await expect(page.locator('.error')).toContainText('Ungültiges CSRF-Token');

    await page.goto(registerUrl);
    await setHiddenField(page, 'hash', 'gibtEsNicht');
    await page.locator('.register-player-btn').first().click();
    await expect(page.locator('body')).toContainText('Ungültiger Link.');
  });
});
