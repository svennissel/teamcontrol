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
    public function testFetchIcsContentReadsUrl()
    {
        $file = tempnam(sys_get_temp_dir(), 'ics');
        file_put_contents($file, "BEGIN:VCALENDAR\nEND:VCALENDAR\n");
        try {
            $this->assertStringContainsString('BEGIN:VCALENDAR', fetchIcsContent('file://' . $file));
        } finally {
            unlink($file);
        }
    }

    public function testFetchIcsContentRejectsInvalidUrl()
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Ungültige URL.');
        fetchIcsContent('keine url');
    }

    public function testFetchIcsContentRejectsEmptyContent()
    {
        $file = tempnam(sys_get_temp_dir(), 'ics');
        file_put_contents($file, "  \n");
        try {
            $this->expectExceptionMessage('ICS-Datei konnte nicht geladen werden.');
            fetchIcsContent('file://' . $file);
        } finally {
            unlink($file);
        }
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
