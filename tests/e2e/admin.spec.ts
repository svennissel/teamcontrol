import { test, expect, Page } from '@playwright/test';

/**
 * Admin-Bereich: Reiter „Admin“ mit den Unterseiten Mannschaften, Spieler, Spiele importieren und Konfiguration.
 * Sichtbar ist nur, worauf man Rechte hat; Konfiguration nur für Vereinsadmins.
 */
const clubAdmin = 'testHash';
const teamAdmin = 'playerHashTeamAdmin';
const player = 'playerHashGame';

async function login(page: Page, hash: string, target = 'games.php') {
  await page.goto(`login.php?hash=${hash}`);
  await page.goto(target);
}

function subtabs(page: Page) {
  return page.locator('.subtabs .subtab-btn');
}

test.describe('Admin-Bereich', () => {
  test('Spieler ohne Admin-Rechte sehen keinen Admin-Reiter und keine Admin-Seiten', async ({ page }) => {
    await login(page, player);
    await expect(page.locator('.tabs .tab-btn')).toHaveText(['Spiele', 'Training']);
    await expect(page.locator('.tab-select optgroup[label="Admin"]')).toHaveCount(0);

    for (const target of ['teams.php', 'players.php', 'import.php', 'settings.php']) {
      await page.goto(target);
      await expect(page).toHaveURL(/games\.php/);
    }
  });

  test('Team-Admin sieht Mannschaften, Spieler und Import, aber keine Konfiguration', async ({ page }) => {
    await login(page, teamAdmin);
    await expect(page.locator('.tabs .tab-btn')).toHaveText(['Spiele', 'Training', 'Admin']);
    await expect(page.locator('.subtabs')).toHaveCount(0);

    await page.locator('.tabs .tab-btn', { hasText: 'Admin' }).click();
    await expect(page).toHaveURL(/teams\.php/);
    await expect(page.locator('.tabs .tab-btn.active')).toHaveText('Admin');
    await expect(subtabs(page)).toHaveText(['Mannschaften', 'Spieler', 'Spiele importieren']);
    await expect(page.locator('.subtab-btn.active')).toHaveAttribute('aria-current', 'page');

    await page.goto('settings.php');
    await expect(page).toHaveURL(/games\.php/);
  });

  test('Vereinsadmin sieht alle Unterseiten, auch in der Auswahlliste', async ({ page }) => {
    await login(page, clubAdmin, 'players.php');
    await expect(subtabs(page)).toHaveText(['Mannschaften', 'Spieler', 'Spiele importieren', 'Konfiguration']);
    await expect(page.locator('.subtab-btn.active')).toHaveText('Spieler');
    await expect(page.locator('.tab-select optgroup[label="Admin"] option')).toHaveText(['Mannschaften', 'Spieler', 'Spiele importieren', 'Konfiguration']);

    await subtabs(page).filter({ hasText: 'Konfiguration' }).click();
    await expect(page).toHaveURL(/settings\.php/);
    await expect(page.locator('#settingsTitle')).toHaveText('Konfiguration');
  });

  test('Import ist eine eigene Seite und meldet Fehler in der Vorschau', async ({ page }) => {
    await login(page, clubAdmin);
    // Auf der Spiele-Seite gibt es keinen Import-Knopf mehr
    await expect(page.locator('#import-match-btn')).toHaveCount(0);

    await page.goto('import.php');
    await expect(page.locator('.subtab-btn.active')).toHaveText('Spiele importieren');
    await page.locator('#loadIcsPreviewBtn').click();
    await expect(page.locator('#icsPreviewMessage')).toHaveText('Bitte zuerst URL und Mannschaft ausfüllen.');

    await page.fill('#import_ics_url', 'http://127.0.0.1/spielplan.ics');
    await page.selectOption('#import_team_id', { label: 'E2E Test Team Game' });
    await page.locator('#loadIcsPreviewBtn').click();
    await expect(page.locator('#icsPreviewMessage')).toHaveText('Interne Adressen sind für den Import nicht erlaubt.');
    await expect(page.locator('#submitIcsImportBtn')).toBeHidden();

    // Die Vorschau hat keine eigene Höhe mit Scrollbalken, die Seite wächst mit der Liste
    const preview = page.locator('#icsPreviewContainer');
    await expect(preview).toHaveCSS('max-height', 'none');
    await expect(preview).toHaveCSS('overflow-y', 'visible');
  });

  test('Konfiguration speichern und ungültige Werte ablehnen', async ({ page }) => {
    await login(page, clubAdmin, 'settings.php');
    const count = page.locator('#setting_training_display_count');
    await expect(count).toHaveValue('10');

    await count.fill('12');
    await page.getByRole('button', { name: 'Speichern' }).click();
    await expect(page.locator('.toast-success')).toHaveText('Konfiguration gespeichert.');
    await expect(count).toHaveValue('12');

    // Die Browser-Prüfung umgehen, um die Prüfung auf dem Server zu testen
    await count.evaluate((input: HTMLInputElement) => { input.removeAttribute('max'); input.value = '999'; });
    await page.getByRole('button', { name: 'Speichern' }).click();
    await expect(page.locator('.toast-error')).toContainText('bitte eine ganze Zahl von 1 bis 52 eingeben');
    await expect(count).toHaveValue('12');

    // Zurücksetzen, damit andere Tests mit dem Standard laufen
    await count.fill('10');
    await page.getByRole('button', { name: 'Speichern' }).click();
    await expect(page.locator('.toast-success')).toHaveText('Konfiguration gespeichert.');
  });

  test('Spielerkarten zeigen Rollen kompakt', async ({ page }) => {
    await login(page, clubAdmin, 'players.php');
    const card = (name: string) => page.locator('.event-card').filter({ has: page.locator('h3', { hasText: new RegExp(`^\\s*${name}\\s*$`) }) });

    // Vereinsadmin als eigene Zeile, sonst keine Angaben wie „Vereinsadmin: Nein“ oder „Mannschaftsadmin: Keine“
    await expect(card('Admin').locator('.player-club-admin')).toHaveText('Vereinsadmin');
    await expect(card('Team Admin Bereich').locator('.player-club-admin')).toHaveCount(0);
    await expect(page.locator('.event-card', { hasText: 'Mannschaftsadmin' })).toHaveCount(0);

    // Mannschaftsadmin steht als „(Admin)“ hinter der Mannschaft
    await expect(card('Team Admin Bereich').locator('.player-teams')).toHaveText('Mannschaften: Admin Bereich Team (Admin)');
    await expect(card('E2E Test Spieler Game').locator('.player-teams')).toHaveText('Mannschaften: E2E Test Team Game');

    // Label des Login-Links steht vertikal mittig zum Textfeld
    const row = card('E2E Test Spieler Game').locator('.copy-link-row');
    const middle = (el: Element) => { const r = el.getBoundingClientRect(); return (r.top + r.bottom) / 2; };
    const labelMiddle = await row.locator('label').evaluate(middle);
    const inputMiddle = await row.locator('input[type="text"]').evaluate(middle);
    expect(Math.abs(labelMiddle - inputMiddle)).toBeLessThanOrEqual(2);
  });

  test('Löschen und Entfernen haben unterscheidbare Mülleimer', async ({ page }) => {
    await login(page, clubAdmin, 'teams.php');
    const card = page.locator('.event-card', { hasText: 'E2E Test Team Game' });
    await expect(card.locator('.delete-team-btn i')).toHaveClass(/fa-solid fa-trash/);
    const removeIcon = card.locator('.remove-player-btn i').first();
    await expect(removeIcon).toHaveClass(/fa-regular fa-trash-can/);
    expect(await removeIcon.evaluate(el => getComputedStyle(el, '::before').content)).toBe('"\uf2ed"');
    expect(await removeIcon.evaluate(el => el.getBoundingClientRect().width)).toBeGreaterThan(8);
  });
});
