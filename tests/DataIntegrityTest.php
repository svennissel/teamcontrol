<?php

namespace Tests;

require_once __DIR__ . '/../public/includes/actions.php';
require_once __DIR__ . '/../public/includes/install.php';

/**
 * Datenintegrität und Hilfsfunktionen (public/includes/functions.php, auth.php, install.php): gleichzeitige
 * Abstimmungen, Serien und ihre Ausnahmen, Logos, Rechteprüfung ohne Session, Konfiguration des Installers.
 */
class DataIntegrityTest extends DatabaseTestCase
{
    private function createPlayerRow(string $name, bool $clubAdmin = false): int
    {
        $stmt = self::$pdo->prepare('INSERT INTO players (name, hash, is_club_admin) VALUES (?, ?, ?)');
        $stmt->execute([$name, 'hash-' . $name, $clubAdmin ? 1 : 0]);
        return (int)self::$pdo->lastInsertId();
    }

    private function createTeamRow(string $name, ?string $logo = null): int
    {
        createTeam($name, $logo);
        return (int)self::$pdo->lastInsertId();
    }

    private function countRows(string $sql, array $params = []): int
    {
        $stmt = self::$pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    // --- Abstimmung -----------------------------------------------------------

    public function testUpdateAttendanceRemovesDuplicatesFromConcurrentVotes()
    {
        $player = $this->createPlayerRow('Spieler');
        // Zustand nach zwei gleichzeitigen Abstimmungen (occurrence_date NULL: eindeutiger Schlüssel greift nicht)
        self::$pdo->exec("INSERT INTO attendance (player_id, event_type, event_id, status) VALUES ($player, 'match', 7, 'yes')");
        self::$pdo->exec("INSERT INTO attendance (player_id, event_type, event_id, status) VALUES ($player, 'match', 7, 'no')");

        $this->assertTrue(updateAttendance($player, $player, 'match', 7, 'maybe'));

        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM attendance WHERE player_id = ?", [$player]));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM attendance WHERE status = 'maybe'"));
    }

    public function testUpdateAttendanceKeepsOccurrencesApart()
    {
        $player = $this->createPlayerRow('Spieler');
        updateAttendance($player, $player, 'training', 3, 'yes', '2030-05-06');
        updateAttendance($player, $player, 'training', 3, 'no', '2030-05-13');
        updateAttendance($player, $player, 'training', 3, 'maybe', '2030-05-06');

        $this->assertSame(2, $this->countRows("SELECT COUNT(*) FROM attendance WHERE player_id = ?", [$player]));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM attendance WHERE occurrence_date = '2030-05-06' AND status = 'maybe'"));
    }

    public function testCanAttendEvent()
    {
        $team = $this->createTeamRow('Team');
        $member = $this->createPlayerRow('Mitglied');
        $viewer = $this->createPlayerRow('Zuschauer');
        addPlayerToTeam($team, $member, true, true);
        addPlayerToTeam($team, $viewer, false, true);
        $match = (int)createMatch('2030-05-01', '18:00', null, 'Gegner', true, '', $team);
        $single = (int)createTraining('2030-05-01', '18:00', [$team]);
        $open = (int)createTraining('2030-05-01', '18:00', []);
        $series = (int)createWeeklyTrainings(1, '18:00', '2030-05-06', [$team]);

        $this->assertTrue(canAttendEvent($member, 'match', $match));
        $this->assertFalse(canAttendEvent($viewer, 'match', $match));        // nur „Spiele anzeigen“
        $this->assertFalse(canAttendEvent($member, 'match', $match, '2030-05-01'));
        $this->assertTrue(canAttendEvent($viewer, 'training', $single));
        $this->assertFalse(canAttendEvent($this->createPlayerRow('Fremd'), 'training', $single));
        $this->assertTrue(canAttendEvent($this->createPlayerRow('Gast'), 'training', $open));
        $this->assertFalse(canAttendEvent($member, 'training', $single, '2030-05-01'));
        $this->assertTrue(canAttendEvent($member, 'training', $series, '2030-05-13'));
        $this->assertFalse(canAttendEvent($member, 'training', $series, '2030-05-14'));
        $this->assertFalse(canAttendEvent($member, 'training', $series));
        $this->assertFalse(canAttendEvent($member, 'training', 999));
        $this->assertFalse(canAttendEvent($member, 'party', 1));
    }

    public function testParseIsoDate()
    {
        $this->assertSame('2030-05-01', parseIsoDate('2030-05-01')->format('Y-m-d'));
        $this->assertNull(parseIsoDate('2030-02-30'));
        $this->assertNull(parseIsoDate('01.05.2030'));
        $this->assertNull(parseIsoDate(null));
    }

    // --- Trainingsserien ------------------------------------------------------

    public function testTrainingOverrideTakesOverVotes()
    {
        $player = $this->createPlayerRow('Spieler');
        $series = (int)createWeeklyTrainings(1, '18:00', '2030-05-06', []);
        updateAttendance($player, $player, 'training', $series, 'yes', '2030-05-13');
        updateAttendance($player, $player, 'training', $series, 'no', '2030-05-20');

        $override = (int)createTrainingOverride($series, '2030-05-13', '2030-05-14', '19:00');

        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM attendance WHERE event_id = ? AND occurrence_date IS NULL AND status = 'yes'", [$override]));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM attendance WHERE event_id = ? AND occurrence_date = '2030-05-20'", [$series]));
    }

    public function testUpdateSeriesKeepsFutureStartDate()
    {
        $series = (int)createWeeklyTrainings(1, '18:00', '2031-01-06', []); // Montag nach der Winterpause
        updateWeeklyTrainingSeries($series, 1, '19:00', [], '2030-12-01');
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM trainings WHERE id = ? AND training_date = '2031-01-06'", [$series]));

        // Neuer Wochentag: nächster Mittwoch ab dem geplanten Beginn
        updateWeeklyTrainingSeries($series, 3, '19:00', [], '2030-12-01');
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM trainings WHERE id = ? AND training_date = '2031-01-08'", [$series]));
    }

    public function testUpdateSeriesStartsTodayWhenStartIsPast()
    {
        $series = (int)createWeeklyTrainings(1, '18:00', '2030-05-06', []);
        updateWeeklyTrainingSeries($series, 1, '18:00', [], '2030-06-03'); // Montag
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM trainings WHERE id = ? AND training_date = '2030-06-03'", [$series]));
    }

    public function testChangingWeekdayRemovesOldCancellations()
    {
        $series = (int)createWeeklyTrainings(1, '18:00', '2030-05-06', []);
        cancelTrainingOccurrence($series, '2030-05-13');
        createTrainingOverride($series, '2030-05-20', '2030-05-21', '18:00');

        updateWeeklyTrainingSeries($series, 1, '20:00', [], '2030-05-01');
        $this->assertSame(2, $this->countRows('SELECT COUNT(*) FROM trainings WHERE parent_training_id = ?', [$series]));

        updateWeeklyTrainingSeries($series, 2, '20:00', [], '2030-05-01');
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM trainings WHERE parent_training_id = ? AND is_cancelled = 1', [$series]));
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM trainings WHERE parent_training_id = ?', [$series]));
    }

    public function testLoadTrainingOverrideDatesIgnoresTimeWindow()
    {
        $series = (int)createWeeklyTrainings(4, '18:00', '2020-01-02', []);
        createTrainingOverride($series, '2020-01-09', '2020-01-07', '18:00'); // längst vergangen
        cancelTrainingOccurrence($series, '2030-05-02');

        $dates = loadTrainingOverrideDates([$series]);
        $this->assertEqualsCanonicalizing(['2020-01-09', '2030-05-02'], $dates[$series]);
        $this->assertSame([], loadTrainingOverrideDates([]));
    }

    // --- Mannschaften und Spiele ----------------------------------------------

    public function testUpdateTeamKeepsLogoFilesWithoutNewUpload()
    {
        $dir = sys_get_temp_dir() . '/tc-logos-' . uniqid();
        mkdir($dir);
        $logo = 'test-' . uniqid();
        touch("$dir/$logo");
        touch("$dir/{$logo}_30.webp");
        $team = $this->createTeamRow('Team', $logo);
        try {
            updateTeam($team, 'Umbenannt', '', $dir);
            $this->assertFileExists("$dir/{$logo}_30.webp");

            updateTeam($team, 'Umbenannt', 'neu', $dir);
            $this->assertFileDoesNotExist("$dir/{$logo}_30.webp");
            $this->assertFileDoesNotExist("$dir/$logo");
        } finally {
            @unlink("$dir/$logo");
            @unlink("$dir/{$logo}_30.webp");
            rmdir($dir);
        }
    }

    public function testFindMatch()
    {
        $team = $this->createTeamRow('Team');
        $match = (int)createMatch('2030-05-01', '18:00', null, 'SV Beispiel', true, '', $team);

        $this->assertSame($match, findMatch($team, '2030-05-01', ' sv beispiel '));
        $this->assertNull(findMatch($team, '2030-05-02', 'SV Beispiel'));
        $this->assertNull(findMatch($team + 1, '2030-05-01', 'SV Beispiel'));
    }

    // --- Hilfsfunktionen --------------------------------------------------------

    public function testJsAttrEscapesQuotesForHtmlAttributes()
    {
        $value = jsAttr(['name' => "O'Brien \"<script>\""]);
        $this->assertStringNotContainsString("'", $value);
        $this->assertStringNotContainsString('"', $value);
        $this->assertStringNotContainsString('<', $value);
        $this->assertSame(['name' => "O'Brien \"<script>\""], json_decode(html_entity_decode($value, ENT_QUOTES), true));
    }

    public function testRunInTransactionCommitsAndRollsBack()
    {
        self::$pdo->rollBack(); // Testtransaktion beenden, damit runInTransaction eine eigene startet
        try {
            $this->assertSame('ok', runInTransaction(fn() => 'ok'));
            try {
                runInTransaction(function () {
                    self::$pdo->exec("INSERT INTO teams (name) VALUES ('Wird zurückgerollt')");
                    throw new \RuntimeException('Abbruch');
                });
                $this->fail('Exception erwartet');
            } catch (\RuntimeException $e) {
                $this->assertSame('Abbruch', $e->getMessage());
            }
            $this->assertFalse(self::$pdo->inTransaction());
            $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM teams WHERE name = 'Wird zurückgerollt'"));
        } finally {
            self::$pdo->beginTransaction();
        }
    }

    public function testFlashMessages()
    {
        $_SESSION = [];
        flash('success', 'Gespeichert.');
        flash('error', 'Fehler.');
        $this->assertSame([['type' => 'success', 'message' => 'Gespeichert.'], ['type' => 'error', 'message' => 'Fehler.']], takeFlashMessages());
        $this->assertSame([], takeFlashMessages());
    }

    public function testAdminChecksWorkWithoutSession()
    {
        $_SESSION = []; // z. B. abgelaufene Session, Spieler kommt über den Hash im POST
        $team = $this->createTeamRow('Team');
        $admin = $this->createPlayerRow('Admin');
        $clubAdmin = $this->createPlayerRow('Vereinsadmin', true);
        $member = $this->createPlayerRow('Mitglied');
        addPlayerToTeam($team, $admin);
        addTeamAdmin($team, $admin);
        addPlayerToTeam($team, $member);

        $this->assertTrue(isTeamAdmin($team, $admin));
        $this->assertTrue(isTeamAdmin($team, $clubAdmin));
        $this->assertFalse(isTeamAdmin($team, $member));
        $this->assertTrue(isAnyTeamAdmin($admin));
        $this->assertTrue(isAnyTeamAdmin($clubAdmin));
        $this->assertFalse(isAnyTeamAdmin($member));
        $this->assertFalse(isClubAdmin());
    }

    // --- Installer --------------------------------------------------------------

    public function testBuildConfigFileEscapesValues()
    {
        $template = "<?php\nconst DATABASE = '{DATABASE}';\nconst DATABASE_PASSWORD = '{DATABASE_PASSWORD}';\n";
        $config = buildConfigFile($template, ['DATABASE' => 'tc', 'DATABASE_PASSWORD' => "a'b\\"]);

        $file = tempnam(sys_get_temp_dir(), 'cfg');
        file_put_contents($file, str_replace('const ', 'const TEST_' . uniqid() . '_', $config));
        try {
            $this->assertStringContainsString("const DATABASE = 'tc';", $config);
            $this->assertStringContainsString("'a\\'b\\\\'", $config);
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($file), $output, $exitCode);
            $this->assertSame(0, $exitCode, implode("\n", $output)); // gültiges PHP trotz ' und \ im Passwort
        } finally {
            unlink($file);
        }
    }

    public function testWriteConfigFile()
    {
        $dir = sys_get_temp_dir() . '/tc-config-' . uniqid();
        mkdir($dir);
        try {
            $this->assertNull(writeConfigFile($dir . '/config.php', '<?php'));
            $this->assertFileExists($dir . '/config.php');
            chmod($dir, 0555);
            $this->assertStringContainsString('nicht beschreibbar', writeConfigFile($dir . '/neu.php', '<?php'));
        } finally {
            chmod($dir, 0775);
            @unlink($dir . '/config.php');
            rmdir($dir);
        }
    }

    // --- CSRF-Token ------------------------------------------------------------

    public function testCsrfTokenWithColonsInIvIsAccepted()
    {
        $_SESSION = [];
        // IV mit '::' darin: früher wurde das Token an der falschen Stelle zerlegt (Warnung + Ablehnung)
        $iv = 'ab::cdefghijklmn';
        $this->assertSame(16, strlen($iv));
        $encrypted = openssl_encrypt(str_repeat('a', 32) . '|' . time(), 'aes-256-cbc', CSRF_ENCRYPTION_KEY, 0, $iv);
        $token = base64_encode($iv . '::' . $encrypted);

        $this->assertTrue(validateCsrfToken($token));
    }

    public function testCsrfTokenValidation()
    {
        $_SESSION = [];
        $token = generateCsrfToken();
        $_SESSION = [];
        $this->assertTrue(validateCsrfToken($token), 'Gilt auch ohne Session (zustandslos)');

        $this->assertFalse(validateCsrfToken(null));
        $this->assertFalse(validateCsrfToken('kein base64!'));
        $this->assertFalse(validateCsrfToken(base64_encode('zu kurz')));
        $this->assertFalse(validateCsrfToken(base64_encode(str_repeat('x', 16) . '--' . 'abc')));
        $this->assertFalse(validateCsrfToken(base64_encode(str_repeat('x', 16) . '::' . 'kaputt')));

        $old = openssl_encrypt(str_repeat('a', 32) . '|' . (time() - COOKIE_LIFETIME - 10), 'aes-256-cbc', CSRF_ENCRYPTION_KEY, 0, str_repeat('i', 16));
        $this->assertFalse(validateCsrfToken(base64_encode(str_repeat('i', 16) . '::' . $old)), 'Abgelaufen');
    }
}
