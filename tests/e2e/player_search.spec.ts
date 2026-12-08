import { test, expect, Page } from '@playwright/test';

/**
 * Spielersuche (players.php): filtert die Karten 500 ms nach der letzten Eingabe (Debounce).
 * Die Uhr der Seite wird angehalten und gezielt vorgespult (page.clock), statt real zu warten.
 */
const DEBOUNCE_MS = 500;

test.describe('Spieler-Suche Tests', () => {
  const adminHash = 'testHash';
  const cards = (page: Page) => page.locator('#players .events .event-card');
  const visibleCards = (page: Page) => page.locator('#players .events .event-card:visible');
  const card = (page: Page, name: string) => page.locator('#players .events .event-card', { hasText: name });

  /** Suchbegriff eingeben und die Debounce-Zeit vorspulen. */
  async function search(page: Page, query: string) {
    await page.fill('#player-search', query);
    await page.clock.runFor(DEBOUNCE_MS);
  }

  test.beforeEach(async ({ page }) => {
    await page.clock.install();
    await page.goto(`login.php?hash=${adminHash}`);
    await page.goto('players.php');
    // Uhr anhalten: Zeit vergeht nur noch über runFor()
    await page.clock.pauseAt(new Date(Date.now() + 60_000));
  });

  test('Suchfeld ist sichtbar', async ({ page }) => {
    await expect(page.locator('#player-search')).toBeVisible();
  });

  test('Alle Spieler sind initial sichtbar', async ({ page }) => {
    const count = await cards(page).count();
    expect(count).toBeGreaterThanOrEqual(6);
    await expect(visibleCards(page)).toHaveCount(count);
  });

  test('Suche filtert Spieler nach Name', async ({ page }) => {
    await search(page, 'Admin');
    await expect(card(page, 'Admin').first()).toBeVisible();
    // Spieler ohne "Admin" im Namen sind ausgeblendet
    await expect(card(page, 'E2E Test Spieler Game')).toBeHidden();
  });

  test('Suche ist case-insensitiv', async ({ page }) => {
    await search(page, 'admin');
    await expect(card(page, 'Admin').first()).toBeVisible();
    await expect(card(page, 'E2E Test Spieler Game')).toBeHidden();

    await search(page, 'ADMIN');
    await expect(card(page, 'Admin').first()).toBeVisible();
    await expect(card(page, 'E2E Test Spieler Game')).toBeHidden();
  });

  test('Leere Suche zeigt alle Spieler wieder an', async ({ page }) => {
    const count = await cards(page).count();
    await search(page, 'Admin');
    await expect(card(page, 'E2E Test Spieler Game')).toBeHidden();

    await search(page, '');
    await expect(visibleCards(page)).toHaveCount(count);
  });

  test('Suche ohne Treffer blendet alle Spieler aus', async ({ page }) => {
    await search(page, 'xyzNichtVorhanden');
    await expect(visibleCards(page)).toHaveCount(0);
  });

  test('Suche mit Teilstring findet Spieler', async ({ page }) => {
    await search(page, 'Spieler');
    await expect(card(page, 'E2E Test Spieler Game')).toBeVisible();
    await expect(card(page, 'E2E Test Spieler Training')).toBeVisible();

    // "Admin" hat kein "Spieler" im Namen
    const admin = cards(page).filter({ has: page.locator('.card-header h3', { hasText: /^\s*Admin\s*$/ }) });
    await expect(admin).toHaveCount(1);
    await expect(admin).toBeHidden();
  });

  test('Debounce verzögert die Filterung', async ({ page }) => {
    const count = await cards(page).count();
    await page.fill('#player-search', 'xyzNichtVorhanden');

    // Kurz vor Ablauf der Debounce-Zeit ist noch nichts gefiltert
    await page.clock.runFor(DEBOUNCE_MS - 1);
    await expect(visibleCards(page)).toHaveCount(count);

    // Danach sind alle ausgeblendet
    await page.clock.runFor(1);
    await expect(visibleCards(page)).toHaveCount(0);
  });
});
