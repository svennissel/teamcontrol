<?php

namespace Tests;

require_once __DIR__ . '/../public/includes/actions.php';

/**
 * Admin → Konfiguration (public/includes/settings.php) und Admin-Bereich (adminPages in functions.php).
 */
class SettingsTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
    }

    private function createPlayerRow(string $name, bool $clubAdmin = false): array
    {
        $stmt = self::$pdo->prepare('INSERT INTO players (name, hash, is_club_admin) VALUES (?, ?, ?)');
        $stmt->execute([$name, 'hash-' . $name, $clubAdmin ? 1 : 0]);
        return getPlayer((int)self::$pdo->lastInsertId());
    }

    private function createTeamRow(string $name): int
    {
        createTeam($name, null);
        return (int)self::$pdo->lastInsertId();
    }

    // --- Einstellungen --------------------------------------------------------

    public function testDefaultsWithoutStoredValues()
    {
        $this->assertSame(
            ['match_visible_hours' => 6, 'training_visible_hours' => 6, 'training_display_count' => TRAINING_DISPLAY_COUNT],
            getSettings()
        );
        $this->assertSame(6, getSetting('match_visible_hours'));
    }

    public function testUnknownSettingThrows()
    {
        $this->expectException(\InvalidArgumentException::class);
        getSetting('gibt_es_nicht');
    }

    public function testSaveSettingsStoresValues()
    {
        $this->assertSame([], saveSettings(['match_visible_hours' => '2', 'training_display_count' => ' 20 ']));
        $this->assertSame(2, getSetting('match_visible_hours'));
        $this->assertSame(20, getSetting('training_display_count'));
        $this->assertSame(6, getSetting('training_visible_hours'));

        // Erneutes Speichern überschreibt statt doppelt anzulegen
        $this->assertSame([], saveSettings(['match_visible_hours' => 0]));
        $this->assertSame(0, getSetting('match_visible_hours'));
        $stmt = self::$pdo->query("SELECT COUNT(*) FROM meta_info WHERE `key` = 'setting_match_visible_hours'");
        $this->assertSame(1, (int)$stmt->fetchColumn());
    }

    public function testSaveSettingsRejectsInvalidValuesAndSavesNothing()
    {
        $errors = saveSettings(['match_visible_hours' => '4', 'training_display_count' => '0', 'training_visible_hours' => 'abc']);

        $this->assertSame(['training_visible_hours', 'training_display_count'], array_keys($errors));
        $this->assertStringContainsString('von 1 bis 52', $errors['training_display_count']);
        $this->assertSame(6, getSetting('match_visible_hours'), 'Bei einem Fehler wird nichts gespeichert');
    }

    public function testInvalidStoredValueFallsBackToDefault()
    {
        self::$pdo->exec("INSERT INTO meta_info (`key`, `value`) VALUES ('setting_training_display_count', '500')");
        self::$pdo->exec("INSERT INTO meta_info (`key`, `value`) VALUES ('setting_match_visible_hours', 'x')");
        self::$pdo->exec("INSERT INTO meta_info (`key`, `value`) VALUES ('setting_training_visible_hours', '3')");

        $this->assertSame(TRAINING_DISPLAY_COUNT, getSetting('training_display_count'));
        $this->assertSame(6, getSetting('match_visible_hours'));
        $this->assertSame(3, getSetting('training_visible_hours'));
    }

    public function testIsValidSettingValue()
    {
        $def = ['min' => 1, 'max' => 5];
        $this->assertTrue(isValidSettingValue('1', $def));
        $this->assertTrue(isValidSettingValue(5, $def));
        $this->assertFalse(isValidSettingValue('6', $def));
        $this->assertFalse(isValidSettingValue('-1', $def));
        $this->assertFalse(isValidSettingValue('2.5', $def));
        $this->assertFalse(isValidSettingValue(null, $def));
        $this->assertFalse(isValidSettingValue(['1'], $def));
    }

    // --- Wirkung auf die Terminlisten -------------------------------------------

    public function testMatchVisibleHoursControlsHowLongStartedMatchesAreShown()
    {
        $team = $this->createTeamRow('Mannschaft');
        $player = $this->createPlayerRow('Spieler');
        addPlayerToTeam($team, $player['id'], true, true);
        $started = time() - 3 * 3600;
        self::$pdo->prepare('INSERT INTO matches (team_id, match_date, start_time, opponent, is_home_game) VALUES (?, ?, ?, ?, 1)')
            ->execute([$team, date('Y-m-d', $started), date('H:i:s', $started), 'Vor drei Stunden']);

        $this->assertCount(1, getMatches($player['id']), 'Standard: 6 Stunden nach Spielbeginn noch sichtbar');

        saveSettings(['match_visible_hours' => '2']);
        $this->assertCount(0, getMatches($player['id']));
    }

    public function testTrainingSettingsControlListOfTrainings()
    {
        $player = $this->createPlayerRow('Spieler');
        $started = time() - 3 * 3600;
        // Einmaliges Training für alle (ohne Mannschaft), vor drei Stunden begonnen
        self::$pdo->prepare('INSERT INTO trainings (training_date, training_time, is_weekly) VALUES (?, ?, 0)')
            ->execute([date('Y-m-d', $started), date('H:i:s', $started)]);
        // Wöchentliches Training, das in einer Woche beginnt
        $nextWeek = strtotime('+7 days');
        self::$pdo->prepare('INSERT INTO trainings (training_date, training_time, is_weekly, day_of_week) VALUES (?, ?, 1, ?)')
            ->execute([date('Y-m-d', $nextWeek), '18:00:00', (int)date('w', $nextWeek)]);

        $weekly = fn() => array_filter(getTrainings($player['id']), fn($t) => $t['is_weekly']);
        $single = fn() => array_filter(getTrainings($player['id']), fn($t) => !$t['is_weekly']);

        $this->assertCount(TRAINING_DISPLAY_COUNT, $weekly());
        $this->assertCount(1, $single());

        saveSettings(['training_display_count' => '3', 'training_visible_hours' => '1']);
        $this->assertCount(3, $weekly());
        $this->assertCount(0, $single());
    }

    // --- Admin-Bereich -----------------------------------------------------------

    public function testAdminPagesDependOnRights()
    {
        $team = $this->createTeamRow('Mannschaft');
        $clubAdmin = $this->createPlayerRow('Vereinsadmin', true);
        $teamAdmin = $this->createPlayerRow('Mannschaftsadmin');
        $member = $this->createPlayerRow('Mitglied');
        addPlayerToTeam($team, $teamAdmin['id'], true, true);
        addTeamAdmin($team, $teamAdmin['id']);
        addPlayerToTeam($team, $member['id'], true, true);

        $this->assertSame(['teams', 'players', 'import', 'settings'], array_keys(adminPages($clubAdmin)));
        $this->assertSame(['teams', 'players', 'import'], array_keys(adminPages($teamAdmin)));
        $this->assertSame([], adminPages($member));
        $this->assertSame('settings.php', adminPages($clubAdmin)['settings']['file']);
    }

    public function testSaveSettingsActionOnlyForClubAdmin()
    {
        $team = $this->createTeamRow('Mannschaft');
        $clubAdmin = $this->createPlayerRow('Vereinsadmin', true);
        $teamAdmin = $this->createPlayerRow('Mannschaftsadmin');
        addPlayerToTeam($team, $teamAdmin['id'], true, true);
        addTeamAdmin($team, $teamAdmin['id']);
        $post = ['action' => 'save_settings', 'settings' => ['match_visible_hours' => '9']];

        handleAction($post, [], $teamAdmin, false, '/tmp');
        $this->assertSame(6, getSetting('match_visible_hours'));
        $this->assertSame('Dafür fehlt dir die Berechtigung.', takeFlashMessages()[0]['message']);

        handleAction($post, [], $clubAdmin, false, '/tmp');
        $this->assertSame(9, getSetting('match_visible_hours'));
        $this->assertSame('Konfiguration gespeichert.', takeFlashMessages()[0]['message']);

        handleAction(['action' => 'save_settings', 'settings' => ['match_visible_hours' => '100']], [], $clubAdmin, false, '/tmp');
        $this->assertSame(9, getSetting('match_visible_hours'));
        $flash = takeFlashMessages();
        $this->assertSame('error', $flash[0]['type']);
        $this->assertStringContainsString('von 0 bis 72', $flash[0]['message']);

        handleAction(['action' => 'save_settings'], [], $clubAdmin, false, '/tmp');
        $this->assertSame('Konfiguration gespeichert.', takeFlashMessages()[0]['message']);
    }
}
