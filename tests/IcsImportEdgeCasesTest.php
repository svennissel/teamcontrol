<?php

namespace Tests;

use PHPUnit\Framework\TestCase;
use RuntimeException;

require_once __DIR__ . '/../public/includes/ics_import.php';

/**
 * Randfälle des ICS-Imports (public/includes/ics_import.php): Laden, fehlerhafte Termine, Datumsformate.
 */
class IcsImportEdgeCasesTest extends TestCase
{
    /** @var resource|null Lokaler PHP-Webserver für die Abruf-Tests */
    private static $server = null;
    private static int $port = 0;

    public static function setUpBeforeClass(): void
    {
        // Kleiner Webserver mit Router: /ok.ics, /leer.ics, /fehlt.ics (404), /weiter (Weiterleitung), /gross.ics
        $dir = sys_get_temp_dir() . '/tc-ics-server';
        @mkdir($dir);
        file_put_contents($dir . '/router.php', <<<'PHP'
<?php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
switch ($path) {
    case '/ok.ics': echo "BEGIN:VCALENDAR\nEND:VCALENDAR\n"; break;
    case '/leer.ics': echo "  \n"; break;
    case '/weiter': header('Location: /ok.ics', true, 302); break;
    case '/schleife': header('Location: /schleife', true, 302); break;
    case '/gross.ics': echo str_repeat('X', 2 * 1024 * 1024 + 10); break;
    default: http_response_code(404); echo 'fehlt';
}
PHP);
        self::$port = random_int(20000, 40000);
        self::$server = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . self::$port, $dir . '/router.php'],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
        for ($i = 0; $i < 50; $i++) {
            $socket = @fsockopen('127.0.0.1', self::$port);
            if ($socket) {
                fclose($socket);
                break;
            }
            usleep(50000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
    }

    /** Testserver läuft lokal; für die Prüfung gilt er als öffentlicher Host. */
    private function fetch(string $path): string
    {
        return fetchIcsContent('http://127.0.0.1:' . self::$port . $path, fn() => ['93.184.216.34']);
    }

    public function testFetchIcsContentReadsUrl()
    {
        $this->assertStringContainsString('BEGIN:VCALENDAR', $this->fetch('/ok.ics'));
    }

    public function testFetchIcsContentFollowsRedirect()
    {
        $this->assertStringContainsString('BEGIN:VCALENDAR', $this->fetch('/weiter'));
    }

    public function testFetchIcsContentStopsEndlessRedirects()
    {
        $this->expectExceptionMessage('Zu viele Weiterleitungen');
        $this->fetch('/schleife');
    }

    public function testFetchIcsContentReportsHttpStatus()
    {
        $this->expectExceptionMessage('Antwort des Servers: 404');
        $this->fetch('/fehlt.ics');
    }

    public function testFetchIcsContentRejectsTooLargeFiles()
    {
        $this->expectExceptionMessage('zu groß');
        $this->fetch('/gross.ics');
    }

    public function testFetchIcsContentRejectsInvalidUrl()
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Ungültige URL.');
        fetchIcsContent('keine url');
    }

    public function testFetchIcsContentRejectsEmptyContent()
    {
        $this->expectExceptionMessage('Die ICS-Datei ist leer.');
        $this->fetch('/leer.ics');
    }

    public function testFetchIcsContentReportsUnreachableHost()
    {
        $this->expectExceptionMessage('nicht erreichbar');
        fetchIcsContent('http://127.0.0.1:1/x.ics', fn() => ['93.184.216.34']);
    }

    public static function forbiddenUrls(): array
    {
        return [
            'Datei' => ['file:///etc/passwd', 'Ungültige URL.'],
            'PHP-Stream' => ['php://filter/resource=/etc/passwd', 'Nur Adressen mit http://'],
            'FTP' => ['ftp://example.org/x.ics', 'Nur Adressen mit http://'],
            'localhost' => ['http://127.0.0.1/x.ics', 'Interne Adressen'],
            'privates Netz' => ['http://192.168.1.10/x.ics', 'Interne Adressen'],
            'IPv6 lokal' => ['http://[::1]/x.ics', 'Interne Adressen'],
        ];
    }

    /** @dataProvider forbiddenUrls */
    public function testValidateIcsUrlRejectsForbiddenTargets(string $url, string $message)
    {
        $this->expectExceptionMessage($message);
        validateIcsUrl($url);
    }

    public function testValidateIcsUrlRejectsHostsResolvingToInternalAddresses()
    {
        $this->expectExceptionMessage('Interne Adressen');
        validateIcsUrl('https://intern.example.org/x.ics', fn() => ['93.184.216.34', '10.0.0.5']);
    }

    public function testValidateIcsUrlRejectsUnknownHosts()
    {
        $this->expectExceptionMessage('nicht gefunden');
        validateIcsUrl('https://gibt-es-nicht.example/x.ics', fn() => []);
    }

    public function testValidateIcsUrlConvertsWebcal()
    {
        $this->assertSame('https://example.org/plan.ics', validateIcsUrl('webcal://example.org/plan.ics', fn() => ['93.184.216.34']));
        $this->assertSame('http://93.184.216.34/plan.ics', validateIcsUrl('http://93.184.216.34/plan.ics'));
    }

    public function testResolveIcsRedirect()
    {
        $base = 'https://example.org:8443/a/b/plan.ics';
        $this->assertSame('https://other.org/x', resolveIcsRedirect($base, 'https://other.org/x'));
        $this->assertSame('https://cdn.org/x', resolveIcsRedirect($base, '//cdn.org/x'));
        $this->assertSame('https://example.org:8443/neu.ics', resolveIcsRedirect($base, '/neu.ics'));
        $this->assertSame('https://example.org:8443/a/b/neu.ics', resolveIcsRedirect($base, 'neu.ics'));
    }

    public function testResponseHelpers()
    {
        $headers = ['HTTP/1.1 302 Found', 'Location: /a', 'HTTP/1.1 200 OK', 'Content-Type: text/calendar'];
        $this->assertSame(200, icsResponseStatus($headers));
        $this->assertSame('/a', icsResponseHeader($headers, 'location'));
        $this->assertNull(icsResponseHeader($headers, 'X-Fehlt'));
    }

    public function testFilterUpcomingMatches()
    {
        $matches = [['match_date' => '2030-04-30'], ['match_date' => '2030-05-01'], ['match_date' => '2030-05-02']];
        $this->assertSame([['match_date' => '2030-05-01'], ['match_date' => '2030-05-02']], filterUpcomingMatches($matches, '2030-05-01'));
    }

    public function testParseIcsMatchesHandlesAllDayTimezonesAndCancelledEvents()
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set('Europe/Berlin');
        try {
            $ics = "BEGIN:VCALENDAR\r\n"
                . "BEGIN:VEVENT\r\nDTSTART;VALUE=DATE:20300501\r\nSUMMARY:A - B\r\nEND:VEVENT\r\n"
                . "BEGIN:VEVENT\r\nDTSTART;TZID=America/New_York:20300502T120000\r\nSUMMARY:A - C\r\nEND:VEVENT\r\n"
                . "BEGIN:VEVENT\r\nDTSTART;TZID=\"Unbekannte Zone\":20300503T120000\r\nSUMMARY:A - D\r\nEND:VEVENT\r\n"
                . "BEGIN:VEVENT\r\nDTSTART:20300504T120000\r\nSTATUS:CANCELLED\r\nSUMMARY:A - E\r\nEND:VEVENT\r\n"
                . "END:VCALENDAR\r\n";
            $matches = parseIcsMatches($ics);
        } finally {
            date_default_timezone_set($previous);
        }

        $this->assertCount(3, $matches); // abgesagtes Spiel fehlt
        $this->assertSame(['2030-05-01', '00:00'], [$matches[0]['match_date'], $matches[0]['start_time']]); // ganztägig
        $this->assertSame(['2030-05-02', '18:00'], [$matches[1]['match_date'], $matches[1]['start_time']]); // New York → Berlin
        $this->assertSame('12:00', $matches[2]['start_time']); // unbekannte Zeitzone: Serverzeit
    }

    public function testParseIcsMatchesUnfoldsLinesAndSkipsEventsWithoutStart()
    {
        $ics = "BEGIN:VCALENDAR\r\n"
            . "BEGIN:VEVENT\r\nDTSTART;TZID=Europe/Berlin:20300501T1800\r\nSUMMARY:TV Musterstadt - SV\r\n  Beispiel\r\nLOCATION:Halle\\, Nord\r\nEND:VEVENT\r\n"
            . "BEGIN:VEVENT\r\nSUMMARY:Ohne Termin\r\nEND:VEVENT\r\n"
            . "BEGIN:VEVENT\r\nDTSTART:kaputt\r\nEND:VEVENT\r\n"
            . "END:VCALENDAR\r\n";

        $matches = parseIcsMatches($ics);

        $this->assertCount(1, $matches);
        $this->assertSame('2030-05-01', $matches[0]['match_date']);
        $this->assertSame('18:00', $matches[0]['start_time']);
        $this->assertSame('TV Musterstadt - SV Beispiel', $matches[0]['opponent']);
        $this->assertSame('Halle, Nord', $matches[0]['location']);
    }

    public function testParseIcsMatchesDetectsOwnTeamOverSeveralEvents()
    {
        $event = static fn (string $summary): string => "BEGIN:VEVENT\nDTSTART:20300501\nSUMMARY:$summary\nEND:VEVENT\n";
        $ics = "BEGIN:VCALENDAR\n"
            . $event('Nur ein Text')     // keine zwei Mannschaften
            . $event("Gast -\u{00A0}")     // leere Seite (geschütztes Leerzeichen)
            . $event('!!! - Gast')       // Name ohne Buchstaben
            . $event('TuS A - TuS A')    // zweimal dieselbe Mannschaft
            . $event('TuS A - Gegner 1 3:1')
            . $event('Gegner 2 - TuS A')
            . "END:VCALENDAR\n";

        $matches = parseIcsMatches($ics);

        $this->assertSame('Gegner 1', $matches[4]['opponent']);
        $this->assertTrue($matches[4]['is_home_game']);
        $this->assertSame('Gegner 2', $matches[5]['opponent']);
        $this->assertFalse($matches[5]['is_home_game']);
    }

    public function testDetectOwnTeamNameWithoutCommonTeam()
    {
        $events = [['SUMMARY' => 'A - B'], ['SUMMARY' => 'C - D']];
        $this->assertSame('', detectOwnTeamNameFromEvents($events));
        $this->assertSame('', detectOwnTeamNameFromEvents([['SUMMARY' => '']]));
    }

    public function testParseIcsDateTimeFormats()
    {
        $this->assertSame('2030-05-01', parseIcsDateTime('20300501T160000Z')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d'));
        $this->assertSame('16:00', parseIcsDateTime('20300501T1600Z')->setTimezone(new \DateTimeZone('UTC'))->format('H:i'));
        $this->assertSame('18:30', parseIcsDateTime('20300501T183000')->format('H:i'));
        $this->assertSame('2030-05-01', parseIcsDateTime('20300501')->format('Y-m-d'));
        $this->assertNull(parseIcsDateTime(''));
        $this->assertNull(parseIcsDateTime('1. Mai'));
    }

    public function testExtractOpponentFallbacks()
    {
        $this->assertSame('Importiertes Spiel', extractOpponentFromSummary(' 3:1'));
        $this->assertSame('Freundschaftsspiel', extractOpponentFromSummary('Freundschaftsspiel'));
        // trim() entfernt kein geschütztes Leerzeichen: eine Seite bleibt leer
        $this->assertSame("A -\u{00A0}", extractOpponentFromSummary("A -\u{00A0}", 'A'));
        $this->assertSame('A - B', extractOpponentFromSummary('A - B', ''));
    }

    public function testIsHomeGameFromKeywords()
    {
        $this->assertTrue(isHomeGameFromSummary('Heimspiel gegen B'));
        $this->assertTrue(isHomeGameFromSummary('Home match'));
        $this->assertFalse(isHomeGameFromSummary('Auswärtsspiel'));
        $this->assertFalse(isHomeGameFromSummary('X - Y', 'Z'));
    }

    public function testRemoveTrailingScoreWithSetScores()
    {
        $this->assertSame('A - B', removeTrailingScoreFromSummary('A - B [25-20]:[20-25]'));
    }
}
