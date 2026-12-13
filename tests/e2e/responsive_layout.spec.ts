import { test, expect, Page } from '@playwright/test';

/**
 * Übergang zu kleineren Displays: Kopfzeile bleibt einzeilig, nichts ragt seitlich heraus, die Hauptnavigation
 * (Spiele, Training, Admin) bleibt in einer Zeile und ihre Schrift wird mit kleinerem Display nie größer.
 * Erst ab 16,5rem (264 px) und schmaler ersetzt eine Auswahlliste die Reiter.
 */
const widths = [1280, 1024, 834, 768, 600, 480, 414, 390, 375, 360, 340, 320, 300, 280, 270, 264, 250];
const dropdownMaxWidth = 264; // @media (max-width: 16.5rem)

type Layout = {
  overflow: number;
  headerHeight: number;
  headerRows: number;
  tabsVisible: boolean;
  dropdownVisible: boolean;
  tabRows: number;
  tabFont: number;
  tabsRight: number;
  subtabsRight: number;
};

async function measure(page: Page): Promise<Layout> {
  return page.evaluate(() => {
    const visible = (el: Element | null) => !!el && getComputedStyle(el).display !== 'none';
    const tabs = document.querySelector('.tabs')!;
    const tabButtons = [...tabs.querySelectorAll<HTMLElement>('.tab-btn')];
    const headerItems = [...document.querySelectorAll<HTMLElement>('.player-name, .copy-link-btn, .team-info-header')];
    const centers = headerItems.map(el => { const r = el.getBoundingClientRect(); return Math.round((r.top + r.bottom) / 2); });
    const rightEdge = (selector: string) => Math.max(0, ...[...document.querySelectorAll(selector)]
      .filter(el => visible(el)).map(el => el.getBoundingClientRect().right));
    return {
      overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
      headerHeight: document.querySelector('header')!.getBoundingClientRect().height,
      // Elemente gelten als in einer Zeile, wenn ihre Mitten höchstens 6 px auseinanderliegen
      headerRows: Math.max(...centers) - Math.min(...centers) <= 6 ? 1 : 2,
      tabsVisible: visible(tabs),
      dropdownVisible: visible(document.querySelector('.tab-dropdown')),
      tabRows: new Set(tabButtons.map(b => b.offsetTop)).size,
      tabFont: tabButtons.length ? parseFloat(getComputedStyle(tabButtons[0]).fontSize) : 0,
      tabsRight: rightEdge('.tabs .tab-btn, .tabs .btn-add'),
      subtabsRight: rightEdge('.subtabs .subtab-btn, .subtabs .btn-add'),
    };
  });
}

async function checkAllWidths(page: Page, target: string) {
  await page.goto('login.php?hash=testHash');
  let previousFont = Infinity;
  for (const width of widths) {
    await page.setViewportSize({ width, height: 800 });
    await page.goto(target);
    const m = await measure(page);
    const at = `${target} bei ${width} px`;

    expect(m.overflow, `${at}: nichts ragt seitlich heraus`).toBeLessThanOrEqual(0);
    expect(m.headerRows, `${at}: Kopfzeile einzeilig`).toBe(1);
    expect(m.headerHeight, `${at}: Kopfzeile niedrig`).toBeLessThanOrEqual(60);

    if (width <= dropdownMaxWidth) {
      expect(m.tabsVisible, `${at}: Reiter ausgeblendet`).toBe(false);
      expect(m.dropdownVisible, `${at}: Auswahlliste sichtbar`).toBe(true);
      continue;
    }
    expect(m.tabsVisible, `${at}: Reiter sichtbar`).toBe(true);
    expect(m.dropdownVisible, `${at}: keine Auswahlliste`).toBe(false);
    expect(m.tabRows, `${at}: Reiter in einer Zeile`).toBe(1);
    expect(m.tabsRight, `${at}: Reiter passen in die Breite`).toBeLessThanOrEqual(width);
    expect(m.subtabsRight, `${at}: Unterseiten passen in die Breite`).toBeLessThanOrEqual(width);
    expect(m.tabFont, `${at}: Schrift mindestens 16 px`).toBeGreaterThanOrEqual(16);
    expect(m.tabFont, `${at}: Schrift wird beim Verkleinern nicht größer`).toBeLessThanOrEqual(previousFont);
    previousFont = m.tabFont;
  }
}

test.describe('Übergang zu kleineren Displays', () => {
  test('Spiele-Seite', async ({ page }) => {
    await checkAllWidths(page, 'games.php');
  });

  test('Admin-Seite mit Unterseiten', async ({ page }) => {
    await checkAllWidths(page, 'players.php');
  });

  test('Name und Kopier-Knopf stehen rechtsbündig, Mannschaften links', async ({ page }) => {
    await page.setViewportSize({ width: 1024, height: 800 });
    await page.goto('login.php?hash=playerHashGame');
    await page.goto('games.php');
    const box = (selector: string) => page.locator(selector).evaluate(el => el.getBoundingClientRect().toJSON());
    const teams = await box('.team-info-header');
    const name = await box('.player-name');
    const copy = await box('.copy-link-btn');

    expect(teams.left).toBeLessThan(40);
    expect(copy.right).toBeGreaterThan(1024 - 40);
    expect(name.right).toBeLessThanOrEqual(copy.left);
    expect(name.left - teams.right, 'Platz zwischen Mannschaften und Name').toBeGreaterThan(300);
  });

  test('Bei Platzmangel wird zuerst der Name gekürzt, dann die Mannschaften', async ({ page }) => {
    const truncated = (selector: string) => page.locator(selector).evaluate(el => el.scrollWidth > el.clientWidth);

    // Ein Spieler mit langem Namen und einer Mannschaft: nur der Name wird gekürzt
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto('login.php?hash=playerHashGame');
    await page.goto('games.php');
    await expect(page.locator('.player-name')).toHaveCSS('text-overflow', 'ellipsis');
    expect(await truncated('.player-name')).toBe(true);
    expect(await truncated('.team-info-header')).toBe(false);

    // Der Vereinsadmin ist in sechs Mannschaften: Name auf Mindestbreite, danach wird die Mannschaftsliste gekürzt
    await page.goto('login.php?hash=testHash');
    await page.goto('games.php');
    expect(await truncated('.team-info-header')).toBe(true);
    expect((await measure(page)).headerRows).toBe(1);
  });

  test('Teilnehmerliste-Knopf bleibt neben den Abstimmknöpfen mindestens 1,9rem breit', async ({ page }) => {
    await page.goto('login.php?hash=testHash');
    for (const target of ['games.php', 'trainings.php']) {
      for (const width of [375, 340, 330, 324, 320, 300, 280, 264]) {
        await page.setViewportSize({ width, height: 800 });
        await page.goto(target);
        const result = await page.evaluate(() => {
          const rem = parseFloat(getComputedStyle(document.documentElement).fontSize);
          const buttons = [...document.querySelectorAll<HTMLElement>('.vote-buttons .btn-attendance')]
            .filter(b => b.closest('.vote-buttons')!.querySelector('.vote-form'));
          return { min: 1.9 * rem, count: buttons.length, widths: buttons.map(b => b.getBoundingClientRect().width) };
        });
        const at = `${target} bei ${width} px`;
        expect(result.count, `${at}: Karten mit Abstimmknöpfen vorhanden`).toBeGreaterThan(0);
        for (const w of result.widths) {
          expect(w, `${at}: Teilnehmerliste-Knopf breit genug`).toBeGreaterThanOrEqual(result.min - 0.5);
        }
      }
    }
  });

  test('Kopier-Knopf hat ein gut erkennbares Symbol', async ({ page }) => {
    await page.goto('login.php?hash=playerHashGame');
    await page.goto('games.php');
    const icon = page.locator('.copy-link-btn i');
    const size = await icon.evaluate(el => el.getBoundingClientRect().height);
    expect(size).toBeGreaterThanOrEqual(20);
  });

  test('Reiterzeile ist auf allen Seiten gleich hoch', async ({ page }) => {
    await page.goto('login.php?hash=testHash');
    for (const width of [1280, 768, 375, 300]) {
      await page.setViewportSize({ width, height: 800 });
      const heights: Record<string, number> = {};
      for (const target of ['games.php', 'trainings.php', 'teams.php', 'players.php', 'import.php', 'settings.php']) {
        await page.goto(target);
        const box = await page.locator('.tabs').evaluate(el => { const r = el.getBoundingClientRect(); return { top: r.top, height: r.height }; });
        heights[target] = box.height;
        const underline = await page.locator('.tabs .tab-btn.active').evaluate(el => el.getBoundingClientRect().bottom);
        heights[target + ' Unterstrich'] = underline - box.top;
      }
      const values = Object.entries(heights);
      const base = heights['games.php'];
      for (const [target, height] of values.filter(([k]) => !k.includes('Unterstrich'))) {
        expect(height, `${target} bei ${width} px`).toBeCloseTo(base, 0);
      }
      const baseLine = heights['games.php Unterstrich'];
      for (const [target, line] of values.filter(([k]) => k.includes('Unterstrich'))) {
        expect(line, `${target} bei ${width} px`).toBeCloseTo(baseLine, 0);
      }
    }
  });
});
