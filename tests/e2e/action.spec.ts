import { test, expect, Page } from '@playwright/test';

/**
 * Antworten von action.php, wenn etwas nicht passt: veraltete Seite (CSRF-Token) oder abgelaufene Anmeldung.
 * AJAX-Aufrufe bekommen JSON, damit das JavaScript eine verständliche Meldung zeigen bzw. zur Anmeldung leiten kann.
 */
const hash = 'playerHashGame';
const ajax = { 'X-Requested-With': 'XMLHttpRequest' };

async function csrfTokenOf(page: Page): Promise<string> {
  await page.goto(`login.php?hash=${hash}`);
  await page.goto('games.php');
  return page.evaluate(() => (0, eval)('csrfToken') as string); // const im Seitenskript
}

function vote(csrf: string) {
  return { action: 'vote', csrf_token: csrf, event_type: 'match', event_id: '999999', status: 'yes' };
}

test.describe('action.php', () => {
  test('Ungültiges CSRF-Token: AJAX bekommt JSON, Formulare eine Textmeldung', async ({ page }) => {
    await csrfTokenOf(page);

    const viaAjax = await page.request.post('action.php', { form: vote('falsch'), headers: ajax });
    expect(viaAjax.status()).toBe(403);
    expect(await viaAjax.json()).toEqual({ success: false, error: 'Die Seite ist veraltet. Bitte lade sie neu.' });

    const viaForm = await page.request.post('action.php', { form: vote('falsch') });
    expect(viaForm.status()).toBe(403);
    expect(await viaForm.text()).toContain('Ungültiges CSRF-Token');
  });

  test('Ohne Anmeldung: AJAX bekommt 401, Formulare werden zur Anmeldung geleitet', async ({ page, context }) => {
    const csrf = await csrfTokenOf(page);
    await context.clearCookies();

    const viaAjax = await page.request.post('action.php', { form: vote(csrf), headers: ajax });
    expect(viaAjax.status()).toBe(401);
    expect(await viaAjax.json()).toEqual({ success: false, error: 'Bitte melde dich erneut an.' });

    const viaForm = await page.request.post('action.php', { form: vote(csrf), maxRedirects: 0 });
    expect(viaForm.status()).toBe(302);
    expect(viaForm.headers()['location']).toBe('login.php');
  });

  test('Formular ohne Referer leitet nach der Aktion zur Startseite', async ({ page }) => {
    const csrf = await csrfTokenOf(page);
    const response = await page.request.post('action.php', { form: vote(csrf), maxRedirects: 0 });
    expect(response.status()).toBe(302);
    expect(response.headers()['location']).toBe('index.php');
  });
});
