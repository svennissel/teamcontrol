<?php

namespace Tests;

require_once __DIR__ . '/../public/includes/actions.php';

/**
 * Schreibende Aktionen (public/includes/actions.php, aufgerufen von action.php) inklusive der Rechteprüfung.
 */
class ActionsTest extends DatabaseTestCase
{
    private array $clubAdmin;
    private array $teamAdmin;
    private array $member;
    private int $ownTeam;
    private int $foreignTeam;

    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $this->ownTeam = $this->createTeamRow('Eigene Mannschaft');
        $this->foreignTeam = $this->createTeamRow('Fremde Mannschaft');
        $this->clubAdmin = $this->createPlayerRow('Vereinsadmin', true);
        $this->teamAdmin = $this->createPlayerRow('Mannschaftsadmin');
        $this->member = $this->createPlayerRow('Mitglied');
        $this->join($this->ownTeam, $this->teamAdmin['id'], admin: true);
        $this->join($this->ownTeam, $this->member['id']);
    }

    // --- Hilfsfunktionen ----------------------------------------------------

    private function createTeamRow(string $name): int
    {
        createTeam($name, null);
        return (int)self::$pdo->lastInsertId();
    }

    private function createPlayerRow(string $name, bool $clubAdmin = false): array
    {
        $stmt = self::$pdo->prepare('INSERT INTO players (name, hash, is_club_admin) VALUES (?, ?, ?)');
        $stmt->execute([$name, 'hash-' . $name, $clubAdmin ? 1 : 0]);
        return getPlayer((int)self::$pdo->lastInsertId());
    }

    private function join(int $teamId, int $playerId, bool $admin = false): void
    {
        addPlayerToTeam($teamId, $playerId, true, true);
        if ($admin) {
            addTeamAdmin($teamId, $playerId);
        }
    }

    /** Führt eine Aktion als $player aus (Session wie nach dem Login, damit isClubAdmin() passt). */
    private function act(array $player, array $post, bool $ajax = false, array $files = [], string $uploadDir = '/tmp'): ?array
    {
        $_SESSION = ['hash' => $player['hash'], 'flash' => $_SESSION['flash'] ?? []];
        return handleAction($post, $files, $player, $ajax, $uploadDir);
    }

    private function countRows(string $sql, array $params = []): int
    {
        $stmt = self::$pdo->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    }

    private function matchPost(array $overrides = []): array
    {
        return $overrides + [
            'action' => 'add_match', 'team_id' => $this->ownTeam, 'match_date' => '2030-05-01',
            'start_time' => '18:00', 'meeting_time' => '17:30', 'opponent' => 'Gegner', 'location' => 'Halle',
        ];
    }

    private function createMatchFor(int $teamId): int
    {
        createMatch('2030-05-01', '18:00', null, 'Gegner', true, '', $teamId);
        return (int)self::$pdo->lastInsertId();
    }

    private function writeIcsFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'ics');
        file_put_contents($file, "BEGIN:VCALENDAR\nBEGIN:VEVENT\nDTSTART:20300501T180000\nSUMMARY:A - B\nEND:VEVENT\nEND:VCALENDAR\n");
        return $file;
    }

    // --- Abstimmung ---------------------------------------------------------

    public function testVoteAjaxReturnsCounts()
    {
        $matchId = $this->createMatchFor($this->ownTeam);
        $response = $this->act($this->member, ['action' => 'vote', 'event_type' => 'match', 'event_id' => $matchId, 'status' => 'yes'], true);

        $this->assertTrue($response['success']);
        $this->assertSame(1, $response['counts']['yes']);
        $this->assertSame(1, $response['counts']['none']); // Mannschaftsadmin hat noch nicht abgestimmt
    }

    public function testVoteWithoutAjaxReturnsNullAndSaves()
    {
        $matchId = $this->createMatchFor($this->ownTeam);
        $this->assertNull($this->act($this->member, ['action' => 'vote', 'event_type' => 'match', 'event_id' => $matchId, 'status' => 'no']));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM attendance WHERE status = 'no'"));
    }

    public function testVoteForOtherPlayerAndOccurrence()
    {
        $trainingId = createWeeklyTrainings(1, '18:00', '2030-05-06', [$this->ownTeam]);
        $this->act($this->teamAdmin, ['action' => 'vote', 'event_type' => 'training', 'event_id' => $trainingId,
            'status' => 'maybe', 'target_player_id' => $this->member['id'], 'occurrence_date' => '2030-05-13']);

        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM attendance WHERE player_id = ? AND occurrence_date = ?', [$this->member['id'], '2030-05-13']));
    }

    public function testVoteWithInvalidParameters()
    {
        $response = $this->act($this->member, ['action' => 'vote', 'event_type' => 'party', 'event_id' => 1, 'status' => 'yes'], true);
        $this->assertSame(['success' => false, 'error' => 'Ungültige Angaben.'], $response);
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM attendance'));
    }

    public function testMemberCannotUseAdminActions()
    {
        $this->assertNull($this->act($this->member, $this->matchPost()));
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM matches'));
    }

    // --- Spiele -------------------------------------------------------------

    public function testAddMatchAsClubAdminForAnyTeam()
    {
        $this->act($this->clubAdmin, $this->matchPost(['team_id' => $this->foreignTeam, 'is_home_game' => '1']));
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM matches WHERE team_id = ? AND is_home_game = 1', [$this->foreignTeam]));
    }

    public function testAddMatchAsTeamAdminOnlyForOwnTeam()
    {
        $this->act($this->teamAdmin, $this->matchPost());
        $this->act($this->teamAdmin, $this->matchPost(['team_id' => $this->foreignTeam]));

        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM matches WHERE team_id = ?', [$this->ownTeam]));
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM matches WHERE team_id = ?', [$this->foreignTeam]));
    }

    public function testImportIcsMatchesSkipsIncompleteRows()
    {
        $this->act($this->teamAdmin, ['action' => 'import_ics_matches', 'team_id' => $this->ownTeam, 'matches' => [
            ['match_date' => '2030-05-01', 'start_time' => '18:00', 'opponent' => 'A', 'is_home_game' => '1', 'location' => ' Halle '],
            ['match_date' => '2030-05-08', 'start_time' => '18:00', 'opponent' => 'B'],
            ['match_date' => '', 'start_time' => '18:00', 'opponent' => 'C'],
        ]]);

        $this->assertSame(2, $this->countRows('SELECT COUNT(*) FROM matches'));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM matches WHERE opponent = 'A' AND is_home_game = 1 AND location = 'Halle'"));
    }

    public function testImportIcsMatchesForForeignTeamIsIgnored()
    {
        $this->act($this->teamAdmin, ['action' => 'import_ics_matches', 'team_id' => $this->foreignTeam,
            'matches' => [['match_date' => '2030-05-01', 'start_time' => '18:00', 'opponent' => 'A']]]);
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM matches'));
    }

    public function testPreviewIcsMatchesSkipsPastAndMarksExisting()
    {
        createMatch('2030-05-08', '18:00', null, 'C', false, '', $this->foreignTeam);
        $ics = "BEGIN:VCALENDAR\nBEGIN:VEVENT\nDTSTART:20300401T180000\nSUMMARY:A - B\nEND:VEVENT\n"
            . "BEGIN:VEVENT\nDTSTART:20300501T180000\nSUMMARY:A - B\nEND:VEVENT\n"
            . "BEGIN:VEVENT\nDTSTART:20300508T180000\nSUMMARY:A - C\nEND:VEVENT\nEND:VCALENDAR\n";
        $_SESSION = ['hash' => $this->clubAdmin['hash']];
        $response = actionPreviewIcsMatches(['team_id' => $this->foreignTeam, 'ics_url' => 'https://example.org/plan.ics'],
            $this->clubAdmin, fn() => $ics, '2030-04-15');

        $this->assertTrue($response['success']);
        $this->assertSame(['2030-05-01', '2030-05-08'], array_column($response['matches'], 'match_date'));
        $this->assertSame([false, true], array_column($response['matches'], 'exists'));
    }

    public function testPreviewIcsMatchesReportsFetchErrors()
    {
        $_SESSION = ['hash' => $this->teamAdmin['hash']];
        $response = actionPreviewIcsMatches(['team_id' => $this->ownTeam, 'ics_url' => 'x'], $this->teamAdmin,
            fn() => throw new \RuntimeException('Fehler beim Laden'));
        $this->assertSame(['success' => false, 'error' => 'Fehler beim Laden'], $response);
    }

    public function testImportIcsMatchesSkipsDeselectedPastAndExisting()
    {
        createMatch('2030-05-08', '18:00', null, 'Vorhanden', false, '', $this->ownTeam);
        $_SESSION = ['hash' => $this->teamAdmin['hash']];
        actionImportIcsMatches(['team_id' => $this->ownTeam, 'matches' => [
            ['match_date' => '2030-04-01', 'start_time' => '18:00', 'opponent' => 'Vergangen'],
            ['match_date' => '2030-05-01', 'start_time' => '18:00', 'opponent' => 'Abgewählt', 'import' => '0'],
            ['match_date' => '2030-05-08', 'start_time' => '18:00', 'opponent' => 'vorhanden', 'import' => '1'],
            ['match_date' => '2030-05-15', 'start_time' => '18:00', 'opponent' => 'Neu', 'import' => '1'],
            'kaputt',
        ]], $this->teamAdmin, '2030-04-15');

        $this->assertSame(['Neu', 'Vorhanden'], self::$pdo->query('SELECT opponent FROM matches ORDER BY opponent')->fetchAll(\PDO::FETCH_COLUMN));
        $this->assertSame([['type' => 'success', 'message' => '1 Spiel importiert. 1 bereits vorhanden, nicht erneut angelegt.']], takeFlashMessages());
    }

    public function testPreviewIcsMatchesForForeignTeam()
    {
        $response = $this->act($this->teamAdmin, ['action' => 'preview_ics_matches', 'team_id' => $this->foreignTeam, 'ics_url' => 'https://example.org']);
        $this->assertSame(['success' => false, 'error' => 'Ungültige Mannschaft.'], $response);
    }

    public function testPreviewIcsMatchesWithInvalidUrl()
    {
        $response = $this->act($this->teamAdmin, ['action' => 'preview_ics_matches', 'team_id' => $this->ownTeam, 'ics_url' => 'kein link']);
        $this->assertSame(['success' => false, 'error' => 'Ungültige URL.'], $response);
    }

    public function testEditMatchAsClubAdmin()
    {
        $matchId = $this->createMatchFor($this->ownTeam);
        $this->act($this->clubAdmin, $this->matchPost(['action' => 'edit_match', 'match_id' => $matchId, 'team_id' => $this->foreignTeam, 'opponent' => 'Neu']));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM matches WHERE team_id = ? AND opponent = 'Neu'", [$this->foreignTeam]));
    }

    public function testEditMatchAsTeamAdminKeepsTeamWhenForeignTeamChosen()
    {
        $matchId = $this->createMatchFor($this->ownTeam);
        $this->act($this->teamAdmin, $this->matchPost(['action' => 'edit_match', 'match_id' => $matchId, 'team_id' => $this->foreignTeam, 'opponent' => 'Neu']));
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM matches WHERE team_id = ? AND opponent = 'Neu'", [$this->ownTeam]));
    }

    public function testEditMatchOfForeignTeamIsDenied()
    {
        $matchId = $this->createMatchFor($this->foreignTeam);
        $this->act($this->teamAdmin, $this->matchPost(['action' => 'edit_match', 'match_id' => $matchId, 'opponent' => 'Neu']));
        $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM matches WHERE opponent = 'Neu'"));
    }

    public function testEditMatchWithoutTeamIsIgnored()
    {
        $this->act($this->clubAdmin, $this->matchPost(['action' => 'edit_match', 'match_id' => 999, 'team_id' => 0]));
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM matches'));
    }

    public function testDeleteMatch()
    {
        $own = $this->createMatchFor($this->ownTeam);
        $foreign = $this->createMatchFor($this->foreignTeam);
        $this->act($this->teamAdmin, ['action' => 'delete_match', 'match_id' => $own]);
        $this->act($this->teamAdmin, ['action' => 'delete_match', 'match_id' => $foreign]);

        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM matches WHERE id = ?', [$own]));
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM matches WHERE id = ?', [$foreign]));
    }

    // --- Trainings ----------------------------------------------------------

    public function testAddSingleTrainingOnlyForOwnTeams()
    {
        $this->act($this->teamAdmin, ['action' => 'add_training', 'team_ids' => [$this->ownTeam, $this->foreignTeam],
            'training_date' => '2030-05-01', 'training_time' => '18:00']);

        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM trainings WHERE is_weekly = 0'));
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM training_teams WHERE team_id = ?', [$this->ownTeam]));
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM training_teams WHERE team_id = ?', [$this->foreignTeam]));
    }

    public function testAddWeeklyTrainingStartsTodayWithoutStartDate()
    {
        $this->act($this->clubAdmin, ['action' => 'add_training', 'team_ids' => [$this->foreignTeam], 'training_type' => 'weekly',
            'day_of_week' => (int)date('w'), 'training_time' => '19:00', 'start_date' => '']);
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM trainings WHERE is_weekly = 1 AND training_date = ?', [date('Y-m-d')]));
    }

    public function testAddTrainingWithoutAllowedTeamIsIgnored()
    {
        $this->act($this->teamAdmin, ['action' => 'add_training', 'team_ids' => [$this->foreignTeam], 'training_date' => '2030-05-01', 'training_time' => '18:00']);
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM trainings'));
    }

    public function testEditTrainingSingleKeepsForeignTeamsOfTeamAdmin()
    {
        $trainingId = createTraining('2030-05-01', '18:00', [$this->ownTeam, $this->foreignTeam]);
        $this->act($this->teamAdmin, ['action' => 'edit_training', 'training_id' => $trainingId, 'team_ids' => [],
            'training_date' => '2030-05-02', 'training_time' => '19:00']);

        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM trainings WHERE training_date = '2030-05-02'"));
        $this->assertEquals([$this->foreignTeam], getEventTeams('training', $trainingId));
    }

    public function testEditTrainingSeries()
    {
        $trainingId = createWeeklyTrainings(1, '18:00', '2030-05-06', [$this->ownTeam]);
        $this->act($this->clubAdmin, ['action' => 'edit_training', 'training_id' => $trainingId, 'team_ids' => [$this->ownTeam],
            'edit_mode' => 'series', 'day_of_week' => 3, 'training_time' => '20:00']);
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM trainings WHERE day_of_week = 3 AND training_time = '20:00'"));
    }

    public function testEditTrainingSingleOccurrenceCreatesOverride()
    {
        $trainingId = createWeeklyTrainings(1, '18:00', '2030-05-06', [$this->ownTeam]);
        $this->act($this->teamAdmin, ['action' => 'edit_training', 'training_id' => $trainingId, 'team_ids' => [$this->ownTeam],
            'edit_mode' => 'single_occurrence', 'occurrence_date' => '2030-05-13', 'training_date' => '2030-05-14', 'training_time' => '18:00']);
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM trainings WHERE parent_training_id = ? AND override_date = '2030-05-13'", [$trainingId]));
    }

    public function testEditTrainingOfForeignTeamIsDenied()
    {
        $trainingId = createTraining('2030-05-01', '18:00', [$this->foreignTeam]);
        $this->act($this->teamAdmin, ['action' => 'edit_training', 'training_id' => $trainingId, 'team_ids' => [],
            'training_date' => '2030-05-02', 'training_time' => '19:00']);
        $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM trainings WHERE training_date = '2030-05-02'"));
    }

    public function testDeleteTrainingModes()
    {
        $single = createTraining('2030-05-01', '18:00', [$this->ownTeam]);
        $series = createWeeklyTrainings(1, '18:00', '2030-05-06', [$this->ownTeam]);
        $other = createWeeklyTrainings(2, '18:00', '2030-05-07', [$this->ownTeam]);

        $this->act($this->teamAdmin, ['action' => 'delete_training', 'training_id' => $single]);
        $this->act($this->teamAdmin, ['action' => 'delete_training', 'training_id' => $other, 'delete_mode' => 'single_occurrence', 'occurrence_date' => '2030-05-14']);
        $this->act($this->teamAdmin, ['action' => 'delete_training', 'training_id' => $other, 'delete_mode' => 'single_occurrence']);
        $this->act($this->teamAdmin, ['action' => 'delete_training', 'training_id' => $series, 'delete_mode' => 'series']);

        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM trainings WHERE id IN (?, ?)', [$single, $series]));
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM trainings WHERE parent_training_id = ? AND is_cancelled = 1', [$other]));
    }

    public function testDeleteTrainingOfForeignTeamIsDenied()
    {
        $trainingId = createTraining('2030-05-01', '18:00', [$this->foreignTeam]);
        $this->act($this->teamAdmin, ['action' => 'delete_training', 'training_id' => $trainingId]);
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM trainings'));
    }

    // --- Mannschaften -------------------------------------------------------

    public function testAddEditAndDeleteTeamOnlyAsClubAdmin()
    {
        $this->act($this->teamAdmin, ['action' => 'add_team', 'name' => 'Verboten']);
        $this->act($this->clubAdmin, ['action' => 'add_team', 'name' => 'Neu']);
        $this->assertSame(0, $this->countRows("SELECT COUNT(*) FROM teams WHERE name = 'Verboten'"));
        $teamId = $this->countRows("SELECT id FROM teams WHERE name = 'Neu'");

        $this->act($this->clubAdmin, ['action' => 'edit_team', 'team_id' => $teamId, 'name' => 'Umbenannt']);
        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM teams WHERE name = 'Umbenannt'"));

        $this->act($this->teamAdmin, ['action' => 'delete_team', 'team_id' => $teamId]);
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM teams WHERE id = ?', [$teamId]));
        $this->act($this->clubAdmin, ['action' => 'delete_team', 'team_id' => $teamId]);
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM teams WHERE id = ?', [$teamId]));
    }

    public function testAddTeamWithUploadedLogo()
    {
        $dir = sys_get_temp_dir() . '/tc-logos-' . uniqid();
        $image = tempnam(sys_get_temp_dir(), 'logo');
        imagepng(imagecreatetruecolor(60, 40), $image);
        try {
            // move_uploaded_file verweigert Dateien, die nicht hochgeladen wurden: Mannschaft ohne Logo, mit Hinweis
            $this->act($this->clubAdmin, ['action' => 'add_team', 'name' => 'Mit Logo'], false,
                ['logo' => ['error' => UPLOAD_ERR_OK, 'tmp_name' => $image]], $dir);
            $this->assertEmpty(self::$pdo->query("SELECT logo FROM teams WHERE name = 'Mit Logo'")->fetchColumn());
            $this->assertDirectoryExists($dir);
            $this->assertFileExists($dir . '/.htaccess');
            $this->assertStringContainsString('Logo konnte nicht übernommen werden', $_SESSION['flash'][0]['message']);
        } finally {
            array_map('unlink', glob($dir . '/{,.}[!.]*', GLOB_BRACE) ?: []);
            @rmdir($dir);
            @unlink($image);
        }
    }

    public function testSaveTeamLogoRejectsNonImagesAndFailedMoves()
    {
        $dir = sys_get_temp_dir() . '/tc-logos-' . uniqid();
        $text = tempnam(sys_get_temp_dir(), 'txt');
        file_put_contents($text, '<?php echo 1;');
        $image = tempnam(sys_get_temp_dir(), 'logo');
        imagepng(imagecreatetruecolor(10, 10), $image);
        try {
            $this->assertSame('', saveTeamLogo($text, $dir, 'rename'));
            $this->assertDirectoryDoesNotExist($dir);
            $this->assertSame('', saveTeamLogo($image, $dir, fn() => false));
        } finally {
            array_map('unlink', glob($dir . '/{,.}[!.]*', GLOB_BRACE) ?: []);
            @rmdir($dir);
            @unlink($text);
            @unlink($image);
        }
    }

    public function testSaveTeamLogoCreatesThumbnail()
    {
        $dir = sys_get_temp_dir() . '/tc-logos-' . uniqid();
        $image = tempnam(sys_get_temp_dir(), 'logo');
        imagepng(imagecreatetruecolor(60, 40), $image);
        try {
            $logo = saveTeamLogo($image, $dir, 'rename');
            $this->assertFileExists($dir . '/' . $logo);
            [$width, $height] = getimagesize($dir . '/' . $logo . '_30.webp');
            $this->assertSame([30, 20], [$width, $height]);
        } finally {
            array_map('unlink', glob($dir . '/{,.}[!.]*', GLOB_BRACE) ?: []);
            rmdir($dir);
        }
    }

    public static function imageFormats(): array
    {
        return [
            'JPEG' => ['imagejpeg'],
            'GIF' => ['imagegif'],
            'WebP' => ['imagewebp'],
            'AVIF' => ['imageavif'],
        ];
    }

    /** @dataProvider imageFormats */
    public function testCreateLogoThumbnailSupportsFormat(string $writer)
    {
        $source = tempnam(sys_get_temp_dir(), 'img');
        $target = $source . '.webp';
        $writer(imagecreatetruecolor(10, 10), $source);
        try {
            $this->assertTrue(createLogoThumbnail($source, $target));
            $this->assertSame(10, getimagesize($target)[0]); // kleine Bilder werden nicht vergrößert
        } finally {
            @unlink($source);
            @unlink($target);
        }
    }

    public function testCreateLogoThumbnailRejectsUnknownFiles()
    {
        $source = tempnam(sys_get_temp_dir(), 'txt');
        file_put_contents($source, 'kein Bild');
        $bmp = tempnam(sys_get_temp_dir(), 'bmp');
        imagebmp(imagecreatetruecolor(5, 5), $bmp);
        try {
            $this->assertFalse(createLogoThumbnail($source, $source . '.webp'));
            $this->assertFalse(createLogoThumbnail($bmp, $bmp . '.webp'));
        } finally {
            unlink($source);
            unlink($bmp);
        }
    }

    // --- Spieler ------------------------------------------------------------

    public function testAddPlayerAsClubAdmin()
    {
        $this->act($this->clubAdmin, ['action' => 'add_player', 'name' => 'Neuer Admin', 'is_club_admin' => '1',
            'team_training' => [$this->foreignTeam => '1'], 'team_admin' => [$this->foreignTeam => '1']]);

        $player = getPlayerByName('Neuer Admin');
        $this->assertEquals(1, $player['is_club_admin']);
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM team_players WHERE player_id = ? AND isTeamAdmin = 1', [$player['id']]));
    }

    public function testAddPlayerAsTeamAdminRestrictsRoles()
    {
        $this->act($this->teamAdmin, ['action' => 'add_player', 'name' => 'Neu', 'is_club_admin' => '1',
            'team_admin' => [$this->ownTeam => '1', $this->foreignTeam => '1'],
            'team_player' => [$this->ownTeam => '1'], 'team_viewer' => [$this->ownTeam => '1']]);

        $player = getPlayerByName('Neu');
        $this->assertEquals(0, $player['is_club_admin']);
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM team_players WHERE player_id = ? AND isTeamAdmin = 1', [$player['id']]));
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM team_players WHERE player_id = ? AND team_id = ? AND isMatchPlayer = 1', [$player['id'], $this->ownTeam]));
    }

    public function testEditPlayer()
    {
        $this->act($this->clubAdmin, ['action' => 'edit_player', 'player_id' => $this->member['id'], 'name' => 'Umbenannt',
            'is_club_admin' => '1', 'team_training' => [$this->foreignTeam => '1']]);
        $player = getPlayer($this->member['id']);
        $this->assertSame('Umbenannt', $player['name']);
        $this->assertEquals(1, $player['is_club_admin']);
        $this->assertEquals([$this->foreignTeam], array_column(getPlayerTeams($this->member['id']), 'id'));
    }

    public function testEditPlayerAsTeamAdminCannotGrantClubAdmin()
    {
        $this->act($this->teamAdmin, ['action' => 'edit_player', 'player_id' => $this->member['id'], 'name' => 'Neu', 'is_club_admin' => '1']);
        $player = getPlayer($this->member['id']);
        $this->assertSame('Neu', $player['name']);
        $this->assertEquals(0, $player['is_club_admin']);
    }

    public function testEditPlayerWithoutAdminRightsIsIgnored()
    {
        $_SESSION = ['hash' => $this->member['hash']];
        actionEditPlayer(['player_id' => $this->member['id'], 'name' => 'Neu'], $this->member);
        $this->assertSame('Mitglied', getPlayer($this->member['id'])['name']);
    }

    public function testRemoveAndAssignPlayer()
    {
        $this->act($this->teamAdmin, ['action' => 'remove_player', 'team_id' => $this->ownTeam, 'player_id' => $this->member['id']]);
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM team_players WHERE player_id = ?', [$this->member['id']]));

        $this->act($this->teamAdmin, ['action' => 'assign_player', 'team_id' => $this->ownTeam, 'player_id' => $this->member['id']]);
        $this->act($this->teamAdmin, ['action' => 'assign_player', 'team_id' => $this->foreignTeam, 'player_id' => $this->member['id']]);
        $this->assertEquals([$this->ownTeam], array_column(getPlayerTeams($this->member['id']), 'id'));
    }

    public function testUpdateTeamPlayerRole()
    {
        $post = ['action' => 'update_team_player_role', 'team_id' => $this->ownTeam, 'player_id' => $this->member['id'], 'role' => 'isTeamAdmin', 'value' => '1'];
        $this->assertSame(['success' => true], $this->act($this->teamAdmin, $post, true));
        $this->assertTrue(isTeamAdmin($this->ownTeam, $this->member['id']));

        $this->assertNull($this->act($this->teamAdmin, ['role' => 'is_club_admin'] + $post));
        $this->assertEquals(0, getPlayer($this->member['id'])['is_club_admin']);
    }

    public function testDeletePlayerOnlyAsClubAdmin()
    {
        $this->act($this->teamAdmin, ['action' => 'delete_player', 'player_id' => $this->member['id']]);
        $this->assertNotFalse(getPlayer($this->member['id']));
        $this->act($this->clubAdmin, ['action' => 'delete_player', 'player_id' => $this->member['id']]);
        $this->assertFalse(getPlayer($this->member['id']));
    }

    // --- Rechte (Review 1.1.0) -----------------------------------------------

    public function testVoteForForeignEventIsDenied()
    {
        $foreignMatch = $this->createMatchFor($this->foreignTeam);
        $response = $this->act($this->member, ['action' => 'vote', 'event_type' => 'match', 'event_id' => $foreignMatch, 'status' => 'yes'], true);

        $this->assertFalse($response['success']);
        $this->assertArrayNotHasKey('attendance', $response); // keine fremden Teilnehmerlisten
        $this->assertSame(0, $this->countRows('SELECT COUNT(*) FROM attendance'));
    }

    public function testVoteChecksOccurrenceDate()
    {
        $series = createWeeklyTrainings(1, '18:00', '2030-05-06', [$this->ownTeam]); // Montag
        $base = ['action' => 'vote', 'event_type' => 'training', 'event_id' => $series, 'status' => 'yes'];

        $this->assertFalse($this->act($this->member, $base + ['occurrence_date' => '2030-05-07'], true)['success']); // Dienstag
        $this->assertFalse($this->act($this->member, $base + ['occurrence_date' => '07.05.2030'], true)['success']);
        $this->assertFalse($this->act($this->member, $base, true)['success']); // Serie ohne Datum
        $this->assertTrue($this->act($this->member, $base + ['occurrence_date' => '2030-05-13'], true)['success']);
    }

    public function testVoteWithoutAjaxShowsErrorOnFailure()
    {
        $this->act($this->member, ['action' => 'vote', 'event_type' => 'match', 'event_id' => 999, 'status' => 'yes']);
        $this->assertSame('error', takeFlashMessages()[0]['type']);
    }

    public function testVoteForOpenTraining()
    {
        $open = createTraining('2030-05-01', '18:00', []);
        $response = $this->act($this->member, ['action' => 'vote', 'event_type' => 'training', 'event_id' => $open, 'status' => 'yes'], true);
        $this->assertTrue($response['success']);
    }

    public function testMemberGetsJsonErrorForAdminActionsViaAjax()
    {
        $this->assertSame(['success' => false, 'error' => NO_PERMISSION], $this->act($this->member, $this->matchPost(), true));
    }

    public function testTeamAdminEditKeepsForeignMembershipsAndClubAdminRole()
    {
        $other = $this->createPlayerRow('Anderer Vereinsadmin', true);
        $this->join($this->ownTeam, $other['id']);
        $this->join($this->foreignTeam, $other['id'], admin: true);
        addVoterPermission($other['id'], $this->clubAdmin['id']); // Stellvertretung außerhalb der eigenen Mannschaft

        $this->act($this->teamAdmin, ['action' => 'edit_player', 'player_id' => $other['id'], 'name' => 'Neu',
            'team_admin' => [$this->ownTeam => '1', $this->foreignTeam => '1'], 'voter_permission_player_ids' => [$this->member['id']]]);

        $player = getPlayer($other['id']);
        $this->assertSame('Neu', $player['name']);
        $this->assertEquals(1, $player['is_club_admin']);                // Rolle bleibt
        $this->assertTrue(isTeamAdmin($this->foreignTeam, $other['id'])); // fremde Mannschaft unverändert
        $this->assertSame(1, $this->countRows('SELECT COUNT(*) FROM team_players WHERE player_id = ? AND team_id = ? AND isTeamAdmin = 1', [$other['id'], $this->ownTeam]));
        $this->assertEqualsCanonicalizing([$this->clubAdmin['id'], $this->member['id']], getVoterPermissions($other['id']));
    }

    public function testTeamAdminCannotEditPlayersOutsideOwnTeams()
    {
        $outsider = $this->createPlayerRow('Außenstehend');
        $this->join($this->foreignTeam, $outsider['id']);
        $this->act($this->teamAdmin, ['action' => 'edit_player', 'player_id' => $outsider['id'], 'name' => 'Geändert',
            'team_training' => [$this->ownTeam => '1']]);

        $this->assertSame('Außenstehend', getPlayer($outsider['id'])['name']);
        $this->assertEquals([$this->foreignTeam], array_column(getPlayerTeams($outsider['id']), 'id'));
    }

    public function testTeamAdminCannotGrantVoterPermissionsForOutsiders()
    {
        $this->act($this->teamAdmin, ['action' => 'edit_player', 'player_id' => $this->teamAdmin['id'], 'name' => 'Mannschaftsadmin',
            'team_admin' => [$this->ownTeam => '1'], 'voter_permission_player_ids' => [$this->clubAdmin['id'], $this->member['id']]]);
        $this->assertEquals([$this->member['id']], getVoterPermissions($this->teamAdmin['id']));
    }

    public function testTeamAdminAddsPlayersOnlyToOwnTeams()
    {
        $this->act($this->teamAdmin, ['action' => 'add_player', 'name' => 'Neu',
            'team_training' => [$this->ownTeam => '1', $this->foreignTeam => '1'], 'voter_permission_player_ids' => [$this->clubAdmin['id']]]);
        $player = getPlayerByName('Neu');
        $this->assertEquals([$this->ownTeam], array_column(getPlayerTeams($player['id']), 'id'));
        $this->assertSame([], getVoterPermissions($player['id']));
    }

    public function testDuplicatePlayerNamesAreRejected()
    {
        $this->act($this->clubAdmin, ['action' => 'add_player', 'name' => ' mitglied ']);
        $this->act($this->clubAdmin, ['action' => 'edit_player', 'player_id' => $this->teamAdmin['id'], 'name' => 'MITGLIED']);

        $this->assertSame(1, $this->countRows("SELECT COUNT(*) FROM players WHERE LOWER(name) = 'mitglied'"));
        $this->assertSame('Mannschaftsadmin', getPlayer($this->teamAdmin['id'])['name']);
        $messages = takeFlashMessages();
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('bereits einen Spieler', $messages[0]['message']);

        // Eigener Name bleibt erlaubt
        $this->act($this->clubAdmin, ['action' => 'edit_player', 'player_id' => $this->member['id'], 'name' => 'Mitglied']);
        $this->assertSame('success', takeFlashMessages()[0]['type']);
    }

    public function testUpdateTeamPlayerRoleDeniedReturnsError()
    {
        $post = ['action' => 'update_team_player_role', 'team_id' => $this->foreignTeam, 'player_id' => $this->member['id'], 'role' => 'isTeamAdmin', 'value' => '1'];
        $this->assertSame(['success' => false, 'error' => NO_PERMISSION], $this->act($this->teamAdmin, $post, true));
    }

    public function testFormActionsLeaveMessages()
    {
        $this->act($this->teamAdmin, $this->matchPost());
        $this->act($this->teamAdmin, $this->matchPost(['team_id' => $this->foreignTeam]));
        $this->act($this->teamAdmin, ['action' => 'delete_team', 'team_id' => $this->ownTeam]);
        $this->assertSame(['success', 'error', 'error'], array_column(takeFlashMessages(), 'type'));
    }

    public function testUnknownActionIsIgnored()
    {
        $this->assertNull($this->act($this->clubAdmin, ['action' => 'gibt_es_nicht']));
    }
}
