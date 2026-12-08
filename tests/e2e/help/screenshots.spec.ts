import { test, expect, type Page, type Locator } from '@playwright/test';

/**
 * Erneuert die Screenshots der Hilfe (public/help/screenshots/*.webp). Kein Test im eigentlichen Sinn:
 * läuft nur über ./dev.sh help-screenshots, mit eigenen Testdaten (tests/e2e/help/seed.sql) und als Smartphone.
 *
 * Jonas Becker ist ein normaler Spieler (darf für Laura abstimmen), Lena Hoffmann ist Mannschaftsadmin.
 */

const OUT_DIR = 'public/help/screenshots';
const JONAS = 'helpJonas';
const LENA = 'helpLena';

test.describe.configure({ mode: 'serial' });

/** Playwright erzeugt nur PNG/JPEG: im Browser per Canvas nach WebP umwandeln und speichern. */
async function saveWebp(page: Page, png: Buffer, name: string): Promise<void> {
  const converter = await page.context().newPage();
  const dataUrl = await converter.evaluate(async (base64) => {
    const img = new Image();
    img.src = 'data:image/png;base64,' + base64;
    await img.decode();
    const canvas = document.createElement('canvas');
    canvas.width = img.naturalWidth;
    canvas.height = img.naturalHeight;
    canvas.getContext('2d')!.drawImage(img, 0, 0);
    return canvas.toDataURL('image/webp', 0.82);
  }, png.toString('base64'));
  await converter.close();
  expect(dataUrl.startsWith('data:image/webp')).toBe(true);
  const fs = await import('node:fs/promises');
  await fs.writeFile(`${OUT_DIR}/${name}.webp`, Buffer.from(dataUrl.split(',')[1], 'base64'));
}

async function shot(page: Page, name: string, target?: Locator): Promise<void> {
  const options = { animations: 'disabled' as const, caret: 'hide' as const };
  const png = target ? await target.screenshot(options) : await page.screenshot(options);
  await saveWebp(page, png, name);
}

async function login(page: Page, hash: string, target: string): Promise<void> {
  await page.goto(`login.php?hash=${hash}`);
  await page.waitForURL(/(games|trainings)\.php/);
  await page.goto(target);
  // Schriften (Icons) müssen geladen sein, sonst fehlen sie auf dem Bild
  await page.evaluate(() => document.fonts.ready);
}

test('Spiele aus Sicht eines Spielers', async ({ page }) => {
  await login(page, JONAS, 'games.php');
  await expect(page.locator('.event-card').first()).toContainText('TV Hackenberg');
  await shot(page, 'spiele');
});

test('Kopfzeile mit eigenem Namen und Login-Link', async ({ page }) => {
  await login(page, JONAS, 'games.php');
  await expect(page.locator('header .player-name')).toHaveText('Jonas Becker');
  await shot(page, 'kopfzeile', page.locator('header'));
});

test('Teilnehmerliste', async ({ page }) => {
  await login(page, JONAS, 'games.php');
  await page.locator('.event-card').first().locator('.btn-attendance').click();
  await expect(page.locator('#attendanceModal')).toBeVisible();
  await expect(page.locator('#list-none')).toContainText('Laura Kessler');
  await shot(page, 'teilnehmer');
});

test('Für andere abstimmen', async ({ page }) => {
  await login(page, JONAS, 'games.php');
  await page.locator('.event-card').first().locator('.vote-form button[value="yes"]').click({ button: 'right' });
  const menu = page.locator('#voteTargetMenu');
  await expect(menu).toContainText('Laura Kessler');
  // Ausschnitt: erste Karte bis unter das Menü
  const card = (await page.locator('.event-card').first().boundingBox())!;
  const box = (await menu.boundingBox())!;
  const top = card.y - 8;
  const png = await page.screenshot({
    animations: 'disabled',
    clip: { x: 0, y: top, width: page.viewportSize()!.width, height: box.y + box.height + 16 - top },
  });
  await saveWebp(page, png, 'fuer-andere');
});

test('Training', async ({ page }) => {
  await login(page, JONAS, 'trainings.php');
  await expect(page.locator('.event-card').first()).toContainText('Hobby Mixed');
  await shot(page, 'training');
});

test('Admin: Spiel anlegen', async ({ page }) => {
  await login(page, LENA, 'games.php');
  await page.locator('button#add-match-btn:visible').click();
  const modal = page.locator('#addMatchModal');
  await expect(modal).toBeVisible();
  const date = new Date(Date.now() + 30 * 86400000).toISOString().split('T')[0];
  await modal.locator('input[name="match_date"]').fill(date);
  await modal.locator('input[name="start_time"]').fill('20:00');
  await modal.locator('input[name="meeting_time"]').fill('19:15');
  await modal.locator('input[name="opponent"]').fill('TV Bergneustadt');
  await modal.locator('input[name="location"]').fill('Sporthalle Am Wiedenhof, 51702 Bergneustadt');
  await modal.locator('select[name="team_id"]').selectOption({ label: 'Hobby Mixed' });
  await modal.locator('h2').click(); // Fokus aus dem Eingabefeld nehmen
  await shot(page, 'admin-spiel-anlegen');
});

test('Admin: Mannschaft mit Mannschafts-Link', async ({ page }) => {
  await login(page, LENA, 'teams.php');
  await expect(page.locator('.event-card').first()).toContainText('Mannschafts-Anmeldelink');
  // Adresse wie auf einem echten Server statt https://localhost/
  await page.locator('.reg-link-row input').first().evaluate((input: HTMLInputElement) => {
    input.value = input.value.replace(/^https?:\/\/[^/]+/, 'https://teamcontrol.example.org');
  });
  await shot(page, 'admin-mannschaft');
});
