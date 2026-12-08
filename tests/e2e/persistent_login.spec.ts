import { test, expect, BrowserContext } from '@playwright/test';

/**
 * Dauerhafte Anmeldung: Wer seinen Login-Link einmal geöffnet hat, soll sich auch nach Monaten ohne Besuch nicht
 * erneut anmelden müssen. Die PHP-Session ist dann längst abgelaufen; die Anmeldung kommt aus dem Cookie „hash“
 * (1 Jahr gültig, bei jedem Besuch höchstens einmal am Tag verlängert) und ersatzweise aus dem localStorage.
 */
const hash = 'playerHashGame';
const playerName = 'E2E Test Spieler Game';
const oneDay = 24 * 60 * 60;

async function addCookies(context: BrowserContext, baseURL: string, cookies: Record<string, { value: string; expires: number }>) {
  await context.addCookies(Object.entries(cookies).map(([name, c]) => ({
    name, value: c.value, url: baseURL, expires: c.expires, httpOnly: true, sameSite: 'Strict' as const,
  })));
}

test.describe('Dauerhafte Anmeldung', () => {
  test('Nach Monaten ohne Besuch: Cookie meldet an, obwohl die Session weg ist', async ({ page, context, baseURL }) => {
    const now = Math.floor(Date.now() / 1000);
    // Letzter Besuch vor 4 Monaten: Cookie läuft noch 8 Monate, Session-ID ist auf dem Server nicht mehr bekannt
    await addCookies(context, baseURL!, {
      hash: { value: hash, expires: now + 240 * oneDay },
      hash_lastupdate: { value: String(now - 120 * oneDay), expires: now + 240 * oneDay },
      PHPSESSID: { value: 'abgelaufenesession0123456789', expires: now + 240 * oneDay },
    });

    await page.goto('games.php');

    await expect(page).toHaveURL(/games\.php/);
    await expect(page.locator('.player-name')).toHaveText(playerName);
    expect(await page.evaluate(() => localStorage.getItem('playerHash'))).toBe(hash);
  });

  test('Der Besuch verlängert das Cookie wieder auf ein Jahr', async ({ page, context, baseURL }) => {
    const now = Math.floor(Date.now() / 1000);
    await addCookies(context, baseURL!, {
      hash: { value: hash, expires: now + 10 * oneDay },
      hash_lastupdate: { value: String(now - 120 * oneDay), expires: now + 10 * oneDay },
    });

    await page.goto('index.php');
    await expect(page).toHaveURL(/games\.php/);

    const cookies = await context.cookies();
    const hashCookie = cookies.find(c => c.name === 'hash');
    expect(hashCookie?.value).toBe(hash);
    expect(hashCookie!.expires).toBeGreaterThan(now + 360 * oneDay);
    expect(hashCookie!.httpOnly).toBe(true);
  });

  test('Ohne Cookies (z. B. vom Browser gelöscht) meldet der localStorage an', async ({ page }) => {
    await page.goto('login.php');
    await page.evaluate(h => localStorage.setItem('playerHash', h), hash);

    await page.goto('trainings.php');

    await expect(page).toHaveURL(/trainings\.php/);
    await expect(page.locator('.player-name')).toHaveText(playerName);
  });

  test('Abstimmen klappt auch mit abgelaufener Session', async ({ page, context }) => {
    await page.goto(`login.php?hash=${hash}`);
    await expect(page).toHaveURL(/games\.php/);

    // Session auf dem Server „vergessen“: Session-Cookie gegen eine unbekannte ID tauschen
    const cookies = (await context.cookies()).map(c => c.name === 'PHPSESSID' ? { ...c, value: 'unbekanntesession987654321' } : c);
    await context.clearCookies();
    await context.addCookies(cookies);

    const response = await page.evaluate(async h => {
      const data = new FormData();
      data.append('action', 'vote');
      data.append('event_type', 'match');
      data.append('event_id', '999999');
      data.append('status', 'yes');
      data.append('hash', h);
      data.append('csrf_token', (0, eval)('csrfToken')); // const im Seitenskript
      const r = await fetch('action.php', { method: 'POST', body: data, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      return { status: r.status, body: await r.json() };
    }, hash);

    // Angemeldet über den Hash im POST: keine 401, sondern eine fachliche Antwort (Termin gibt es nicht)
    expect(response.status).toBe(200);
    expect(response.body.success).toBe(false);
  });
});
