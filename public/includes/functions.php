<?php
require_once 'db.php';
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/hash.php';
require_once __DIR__ . '/settings.php';

function getMatches(?int $playerId = null): array {
    global $pdo;

    $sql = "SELECT m.* 
            FROM matches m 
            JOIN team_players tp ON m.team_id = tp.team_id 
           WHERE tp.player_id = ? 
             AND (tp.isMatchPlayer = 1 OR tp.isMatchViewer = 1) 
             AND (STR_TO_DATE(CONCAT(m.match_date, ' ', m.start_time), '%Y-%m-%d %H:%i:%s') >= ?)
           ORDER BY match_date ASC, start_time ASC";

    // Spiele bleiben nach Spielbeginn noch eine einstellbare Zeit sichtbar (Admin → Konfiguration)
    $visibleSince = date('Y-m-d H:i:s', time() - getSetting('match_visible_hours') * 3600);
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$playerId, $visibleSince]);
    $matches = $stmt->fetchAll();

    return $matches;
}

function getTrainings(?int $playerId): array {
    global $pdo;

    // Einmalige und Override-Trainings laden (nicht-wöchentlich)

    // Trainings bleiben nach Beginn noch eine einstellbare Zeit sichtbar (Admin → Konfiguration)
    $settings = getSettings();
    $visibleSince = new DateTime();
    $visibleSince->modify('-' . $settings['training_visible_hours'] . ' hours');

    $params = [];
    $params[] = $playerId;

    $sql = "SELECT t.* FROM trainings t WHERE (
        NOT EXISTS (SELECT 1 FROM training_teams tt WHERE tt.training_id = t.id)
        OR t.id IN (
            SELECT tt.training_id FROM training_teams tt
            JOIN team_players tp ON tt.team_id = tp.team_id
            WHERE tp.player_id = ?
        )
    ) AND t.is_weekly = 0 
        AND t.is_cancelled = 0
        AND STR_TO_DATE(CONCAT(t.training_date, ' ', t.training_time), '%Y-%m-%d %H:%i:%s') >= ?
        ORDER BY training_date ASC, training_time ASC";
    $params[] = $visibleSince->format('Y-m-d H:i:s');

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $singleTrainings = $stmt->fetchAll();

    // Wöchentliche Trainings laden
    $paramsWeekly = [];
    $paramsWeekly[] = $playerId;

    $sqlWeekly = "SELECT t.* FROM trainings t
           WHERE (
        NOT EXISTS (SELECT 1 FROM training_teams tt WHERE tt.training_id = t.id)
        OR t.id IN (
            SELECT tt.training_id FROM training_teams tt
            JOIN team_players tp ON tt.team_id = tp.team_id
            WHERE tp.player_id = ?
        )
    ) AND t.is_weekly = 1";

    $stmtWeekly = $pdo->prepare($sqlWeekly);
    $stmtWeekly->execute($paramsWeekly);
    $weeklyTrainings = $stmtWeekly->fetchAll();

    // Override-Dates sammeln (Daten, die durch Einzelbearbeitung ersetzt oder abgesagt wurden). Unabhängig vom
    // Zeitfenster laden: Ein auf einen früheren Tag verschobener Termin ersetzt das ursprüngliche Datum weiterhin.
    $overrideDates = loadTrainingOverrideDates(array_column($weeklyTrainings, 'id'));

    // Wöchentliche Trainings in virtuelle Einzeltermine expandieren (Anzahl laut Einstellung training_display_count)
    $expandedTrainings = [];
    $now = clone $visibleSince;

    foreach ($weeklyTrainings as $weekly) {
        $start = new DateTime($weekly['training_date']);
        $startWithTime = new DateTime($weekly['training_date'] . ' ' . $weekly['training_time']);
        
        // Wenn das Startdatum in der Vergangenheit liegt, ab heute starten
        if ($startWithTime < $now) {
            $start = new DateTime();
            $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
            if ($start->format('w') != $weekly['day_of_week']) {
                $start->modify('next ' . $days[$weekly['day_of_week']]);
            }
            // Prüfen ob der heutige Termin noch angezeigt wird (Anzeigedauer nach Beginn)
            $todayOccurrence = new DateTime($start->format('Y-m-d') . ' ' . $weekly['training_time']);
            if ($todayOccurrence < $now) {
                $start->modify('+1 week');
            }
        }

        $count = 0;
        $current = clone $start;
        while ($count < $settings['training_display_count']) {
            $dateStr = $current->format('Y-m-d');
            
            // Prüfen ob dieses Datum durch ein Override ersetzt wurde
            if (!isset($overrideDates[$weekly['id']]) || !in_array($dateStr, $overrideDates[$weekly['id']])) {
                $expandedTrainings[] = [
                    'id' => $weekly['id'],
                    'training_date' => $dateStr,
                    'training_time' => $weekly['training_time'],
                    'is_weekly' => 1,
                    'day_of_week' => $weekly['day_of_week'],
                    'parent_training_id' => null,
                    'override_date' => null,
                    'occurrence_date' => $dateStr,
                ];
            }
            $current->modify('+1 week');
            $count++;
        }
    }

    // Alle Trainings zusammenführen
    $allTrainings = array_merge($singleTrainings, $expandedTrainings);

    // Nach Datum und Zeit sortieren
    usort($allTrainings, function($a, $b) {
        $cmp = strcmp($a['training_date'], $b['training_date']);
        if ($cmp !== 0) return $cmp;
        return strcmp($a['training_time'], $b['training_time']);
    });

    // Teams zuordnen
    foreach ($allTrainings as &$training) {
        $training['teams'] = getEventTeams('training', $training['id']);
        if (!isset($training['occurrence_date'])) {
            $training['occurrence_date'] = null;
        }
    }
    return $allTrainings;
}

function updateAttendance(int $voterId, int $playerId, string $eventType, int $eventId, string $status, ?string $occurrenceDate = null): bool {
    if (!canVoteFor($voterId, $playerId, $eventType, $eventId)) {
        return false;
    }
    
    global $pdo;

    // Gleichzeitige Abstimmungen (Doppelklick, zwei Geräte) können zwei Zeilen erzeugen, weil der eindeutige
    // Schlüssel bei occurrence_date = NULL nicht greift. Deshalb: neueste Zeile behalten, ältere löschen.
    $occurrenceCondition = $occurrenceDate ? 'occurrence_date = ?' : 'occurrence_date IS NULL';
    $keyParams = $occurrenceDate ? [$playerId, $eventType, $eventId, $occurrenceDate] : [$playerId, $eventType, $eventId];
    $where = "player_id = ? AND event_type = ? AND event_id = ? AND $occurrenceCondition";

    $stmt = $pdo->prepare("SELECT MAX(id) FROM attendance WHERE $where");
    $stmt->execute($keyParams);
    $existingId = $stmt->fetchColumn();

    if (!$existingId) {
        try {
            $stmt = $pdo->prepare("INSERT INTO attendance (player_id, event_type, event_id, status, occurrence_date) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$playerId, $eventType, $eventId, $status, $occurrenceDate]);
            $existingId = $pdo->lastInsertId();
        } catch (PDOException $e) {
            // Eine gleichzeitige Abstimmung war schneller (eindeutiger Schlüssel bei Serienterminen)
            $stmt = $pdo->prepare("SELECT MAX(id) FROM attendance WHERE $where");
            $stmt->execute($keyParams);
            $existingId = $stmt->fetchColumn();
            if (!$existingId) {
                throw $e;
            }
        }
    }
    $stmt = $pdo->prepare("UPDATE attendance SET status = ? WHERE id = ?");
    $result = $stmt->execute([$status, $existingId]);

    $stmt = $pdo->prepare("DELETE FROM attendance WHERE $where AND id < ?");
    $stmt->execute(array_merge($keyParams, [$existingId]));
    return $result;
}

/**
 * Darf $playerId an dem Termin teilnehmen (abstimmen)? Spiele: Mitglied der Mannschaft mit „Spiele abstimmen“.
 * Trainings: Mitglied einer zugeordneten Mannschaft oder offenes Training. Bei Serien muss $occurrenceDate ein
 * Datum am Wochentag der Serie sein, bei Einzelterminen leer.
 */
function canAttendEvent(int $playerId, string $eventType, int $eventId, ?string $occurrenceDate = null): bool {
    global $pdo;
    if ($eventType === 'match') {
        if ($occurrenceDate !== null) {
            return false;
        }
        $stmt = $pdo->prepare("SELECT 1 FROM matches m JOIN team_players tp ON tp.team_id = m.team_id
                               WHERE m.id = ? AND tp.player_id = ? AND tp.isMatchPlayer = 1");
        $stmt->execute([$eventId, $playerId]);
        return (bool)$stmt->fetch();
    }
    if ($eventType !== 'training') {
        return false;
    }
    $stmt = $pdo->prepare("SELECT is_weekly, day_of_week FROM trainings WHERE id = ?");
    $stmt->execute([$eventId]);
    $training = $stmt->fetch();
    if (!$training) {
        return false;
    }
    if ($training['is_weekly']) {
        $date = parseIsoDate($occurrenceDate);
        if ($date === null || (int)$date->format('w') !== (int)$training['day_of_week']) {
            return false;
        }
    } elseif ($occurrenceDate !== null) {
        return false;
    }
    $teams = getEventTeams('training', $eventId);
    if (empty($teams)) {
        return true; // Offenes Training
    }
    $placeholders = implode(',', array_fill(0, count($teams), '?'));
    $stmt = $pdo->prepare("SELECT 1 FROM team_players WHERE player_id = ? AND team_id IN ($placeholders)");
    $stmt->execute(array_merge([$playerId], $teams));
    return (bool)$stmt->fetch();
}

/** Datum im Format JJJJ-MM-TT als DateTimeImmutable, sonst null. */
function parseIsoDate(?string $value): ?DateTimeImmutable {
    if ($value === null) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return ($date && $date->format('Y-m-d') === $value) ? $date : null;
}

/**
 * Wert für ein JavaScript-Argument in einem HTML-Attribut (z. B. onclick="editTeam(<?= jsAttr($team) ?>)").
 * JSON ist gültiges JavaScript; htmlspecialchars sorgt dafür, dass Anführungszeichen das Attribut nicht beenden.
 */
function jsAttr(mixed $value): string {
    return htmlspecialchars(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8');
}

/**
 * Führt $callback in einer Transaktion aus. Läuft bereits eine (z. B. in Tests), wird sie mitbenutzt.
 */
/**
 * Unterseiten des Admin-Bereichs, die der Spieler öffnen darf (Reihenfolge = Reihenfolge der Navigation).
 * Ist die Liste leer, wird der Admin-Bereich nicht angezeigt.
 *
 * @return array<string, array{file: string, label: string}> Seitenschlüssel => Datei und Beschriftung
 */
function adminPages(array $player): array {
    $pages = [];
    if ($player['is_club_admin'] || isAnyTeamAdmin($player['id'])) {
        $pages['teams'] = ['file' => 'teams.php', 'label' => 'Mannschaften'];
        $pages['players'] = ['file' => 'players.php', 'label' => 'Spieler'];
        $pages['import'] = ['file' => 'import.php', 'label' => 'Spiele importieren'];
    }
    if ($player['is_club_admin']) {
        $pages['settings'] = ['file' => 'settings.php', 'label' => 'Konfiguration'];
    }
    return $pages;
}

function runInTransaction(callable $callback): mixed {
    global $pdo;
    if ($pdo->inTransaction()) {
        return $callback();
    }
    $pdo->beginTransaction();
    try {
        $result = $callback();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Merkt eine Meldung für die nächste Seite vor (Anzeige in printHeader()). $type: success oder error. */
function flash(string $type, string $message): void {
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** Liefert die vorgemerkten Meldungen und löscht sie. */
function takeFlashMessages(): array {
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/**
 * @throws Exception if the event type is invalid
 */
function getAttendance(string $eventType, int $eventId, ?string $occurrenceDate = null): array {
    global $pdo;
    
    if($eventType === 'match') {
        return getAttendanceForMatches($eventId);
    } else if ($eventType === 'training') {
        return getAttendanceForTraining($eventId, $occurrenceDate);
    }
    throw new Exception("Invalid event type: $eventType");
}

function getAttendanceForMatches(int $matchId): array
{
    global $pdo;
    //First select alls votes
    //Then select all players that not voted for the match and are a match player
    $stmt = $pdo->prepare("SELECT a.player_id, p.name, a.status 
                            FROM attendance a 
                            JOIN players p ON a.player_id = p.id
                            WHERE a.event_id = ?
                            AND a.event_type = 'match'
                            
                            UNION
                            
                            SELECT p.id AS player_id, p.name, 'none' AS status 
                            FROM matches m
                            JOIN team_players tp ON m.team_id = tp.team_id 
                            JOIN players p ON tp.player_id = p.id 
                            LEFT JOIN attendance a ON a.event_id = m.id AND a.event_type = 'match' AND a.player_id = p.id
                            WHERE m.id = ?
                            AND tp.isMatchPlayer = true
                            AND a.player_id IS NULL");
    $stmt->execute([$matchId, $matchId]);
    return $stmt->fetchAll();
}

function getAttendanceForTraining(int $trainingId, ?string $occurrenceDate = null): array {
    global $pdo;
    //First select alls votes
    //Then select all players that not voted for the training and are a team member

    //If the training is a single event, then the occurrence_date is not set.
    $occurrenceCondition = $occurrenceDate != null ? "AND occurrence_date = ?" : "";
    $stmt = $pdo->prepare("SELECT a.player_id, p.name, a.status
                            FROM attendance a 
                            JOIN players p ON a.player_id = p.id
                            WHERE a.event_id = ?
                            $occurrenceCondition
                            AND a.event_type = 'training'
                            
                            UNION
                            
                            SELECT p.id AS player_id, p.name, 'none' AS status
                            FROM trainings t
                            JOIN training_teams tt ON tt.training_id = t.id
                            JOIN team_players tp ON tt.team_id = tp.team_id 
                            JOIN players p ON tp.player_id = p.id 
                            LEFT JOIN attendance a ON a.event_id = t.id AND a.event_type = 'training' AND a.player_id = p.id $occurrenceCondition
                            WHERE t.id = ?
                            AND a.player_id IS NULL");
    if($occurrenceDate != null)
        $stmt->execute([$trainingId, $occurrenceDate, $occurrenceDate, $trainingId]);
    else
        $stmt->execute([$trainingId, $trainingId]);
    return $stmt->fetchAll();
}

function getPlayerAttendance($playerId) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM attendance WHERE player_id = ?");
    $stmt->execute([$playerId]);
    $results = $stmt->fetchAll();
    
    $attendance = [];
    foreach ($results as $row) {
        $key = $row['event_id'];
        if (!empty($row['occurrence_date'])) {
            $key = $row['event_id'] . '_' . $row['occurrence_date'];
        }
        $attendance[$row['event_type']][$key] = $row['status'];
    }
    return $attendance;
}

function createMatch($date, $start, $meeting, $opponent, $isHome, $location, $teamId) {
    global $pdo;
    $meeting = !empty($meeting) ? $meeting : null;
    $stmt = $pdo->prepare("INSERT INTO matches (match_date, start_time, meeting_time, opponent, is_home_game, location, team_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$date, $start, $meeting, $opponent, $isHome ? 1 : 0, $location, $teamId]);
    return $pdo->lastInsertId();
}

/** ID des Spiels der Mannschaft am Datum gegen den Gegner (Groß-/Kleinschreibung egal), sonst null. */
function findMatch(int $teamId, string $date, string $opponent): ?int {
    global $pdo;
    $stmt = $pdo->prepare("SELECT id FROM matches WHERE team_id = ? AND match_date = ? AND LOWER(opponent) = LOWER(?) LIMIT 1");
    $stmt->execute([$teamId, $date, trim($opponent)]);
    $id = $stmt->fetchColumn();
    return $id ? (int)$id : null;
}

function updateMatch($id, $date, $start, $meeting, $opponent, $isHome, $location, $teamId) {
    global $pdo;
    $meeting = !empty($meeting) ? $meeting : null;
    $stmt = $pdo->prepare("UPDATE matches SET match_date = ?, start_time = ?, meeting_time = ?, opponent = ?, is_home_game = ?, location = ?, team_id = ? WHERE id = ?");
    return $stmt->execute([$date, $start, $meeting, $opponent, $isHome ? 1 : 0, $location, $teamId, $id]);
}

function createTraining($date, $time, $teamIds = []) {
    global $pdo;
    $stmt = $pdo->prepare("INSERT INTO trainings (training_date, training_time) VALUES (?, ?)");
    $stmt->execute([$date, $time]);
    $trainingId = $pdo->lastInsertId();
    if (!empty($teamIds)) {
        assignTeamsToEvent($trainingId, 'training', $teamIds);
    }
    return $trainingId;
}

function createWeeklyTrainings($dayOfWeek, $time, $startDate, $teamIds = []) {
    global $pdo;
    
    $start = new DateTime($startDate);
    // Wenn das Startdatum nicht der gewünschte Wochentag ist, zum nächsten vorkommen springen
    if ($start->format('w') != $dayOfWeek) {
        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        $start->modify('next ' . $days[$dayOfWeek]);
    }
    
    $stmt = $pdo->prepare("INSERT INTO trainings (training_date, training_time, is_weekly, day_of_week) VALUES (?, ?, 1, ?)");
    $stmt->execute([$start->format('Y-m-d'), $time, $dayOfWeek]);
    $trainingId = $pdo->lastInsertId();
    if (!empty($teamIds)) {
        assignTeamsToEvent($trainingId, 'training', $teamIds);
    }
    return $trainingId;
}

function updateTraining($id, $date, $time, $teamIds = []) {
    global $pdo;
    $stmt = $pdo->prepare("UPDATE trainings SET training_date = ?, training_time = ? WHERE id = ?");
    $result = $stmt->execute([$date, $time, $id]);
    assignTeamsToEvent($id, 'training', $teamIds);
    return $result;
}

/**
 * Ursprüngliche Daten der geänderten oder abgesagten Serientermine je Serie: [serien_id => ['2030-05-06', …]].
 */
function loadTrainingOverrideDates(array $seriesIds): array {
    global $pdo;
    if (empty($seriesIds)) {
        return [];
    }
    $placeholders = implode(',', array_fill(0, count($seriesIds), '?'));
    $stmt = $pdo->prepare("SELECT parent_training_id, override_date FROM trainings
                           WHERE parent_training_id IN ($placeholders) AND override_date IS NOT NULL");
    $stmt->execute(array_values($seriesIds));
    $overrideDates = [];
    foreach ($stmt->fetchAll() as $row) {
        $overrideDates[$row['parent_training_id']][] = $row['override_date'];
    }
    return $overrideDates;
}

function updateWeeklyTrainingSeries($id, $dayOfWeek, $time, $teamIds = [], ?string $today = null) {
    global $pdo;

    $stmt = $pdo->prepare("SELECT training_date, day_of_week FROM trainings WHERE id = ?");
    $stmt->execute([$id]);
    $current = $stmt->fetch();

    // Ein Beginn in der Zukunft (z. B. nach der Winterpause) bleibt erhalten, sonst ab heute
    $today ??= date('Y-m-d');
    $base = ($current && $current['training_date'] > $today) ? $current['training_date'] : $today;
    $start = new DateTime($base);
    if ($start->format('w') != $dayOfWeek) {
        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        $start->modify('next ' . $days[$dayOfWeek]);
    }

    return runInTransaction(function () use ($pdo, $id, $dayOfWeek, $time, $teamIds, $start, $current) {
        $stmt = $pdo->prepare("UPDATE trainings SET training_date = ?, training_time = ?, day_of_week = ? WHERE id = ?");
        $result = $stmt->execute([$start->format('Y-m-d'), $time, $dayOfWeek, $id]);
        if ($current && (int)$current['day_of_week'] !== (int)$dayOfWeek) {
            // Absagen beziehen sich auf den alten Wochentag und haben keine Bedeutung mehr
            $stmt = $pdo->prepare("DELETE FROM trainings WHERE parent_training_id = ? AND is_cancelled = 1");
            $stmt->execute([$id]);
        }
        assignTeamsToEvent($id, 'training', $teamIds);
        return $result;
    });
}

function createTrainingOverride($parentId, $overrideDate, $newDate, $time, $teamIds = []) {
    global $pdo;
    return runInTransaction(function () use ($pdo, $parentId, $overrideDate, $newDate, $time, $teamIds) {
        $stmt = $pdo->prepare("INSERT INTO trainings (training_date, training_time, is_weekly, parent_training_id, override_date) VALUES (?, ?, 0, ?, ?)");
        $stmt->execute([$newDate, $time, $parentId, $overrideDate]);
        $trainingId = $pdo->lastInsertId();
        if (!empty($teamIds)) {
            assignTeamsToEvent($trainingId, 'training', $teamIds);
        }
        // Bisherige Abstimmungen für diesen Serientermin gehen auf den geänderten Termin über
        $stmt = $pdo->prepare("UPDATE attendance SET event_id = ?, occurrence_date = NULL
                               WHERE event_type = 'training' AND event_id = ? AND occurrence_date = ?");
        $stmt->execute([$trainingId, $parentId, $overrideDate]);
        return $trainingId;
    });
}

function deleteWeeklyTraining($id) {
    global $pdo;
    // Löscht das wöchentliche Training und alle Overrides (CASCADE)
    $stmt = $pdo->prepare("DELETE FROM trainings WHERE id = ?");
    return $stmt->execute([$id]);
}

function cancelTrainingOccurrence($parentId, $occurrenceDate) {
    global $pdo;
    $stmt = $pdo->prepare("INSERT INTO trainings (training_date, training_time, is_weekly, parent_training_id, override_date, is_cancelled) VALUES (?, '00:00:00', 0, ?, ?, 1)");
    return $stmt->execute([$occurrenceDate, $parentId, $occurrenceDate]);
}

function assignTeamsToEvent($eventId, $eventType, $teamIds) {
    global $pdo;
    $table = ($eventType === 'match') ? 'match_teams' : 'training_teams';
    $idCol = ($eventType === 'match') ? 'match_id' : 'training_id';

    // Bestehende Zuordnungen löschen
    $stmt = $pdo->prepare("DELETE FROM $table WHERE $idCol = ?");
    $stmt->execute([$eventId]);

    // Neue Zuordnungen hinzufügen
    if (!empty($teamIds)) {
        $stmt = $pdo->prepare("INSERT INTO $table ($idCol, team_id) VALUES (?, ?)");
        foreach ($teamIds as $teamId) {
            $stmt->execute([$eventId, $teamId]);
        }
    }
}

function getEventTeams($eventType, $eventId) {
    global $pdo;
    if ($eventType === 'match') {
        $stmt = $pdo->prepare("SELECT team_id FROM matches WHERE id = ?");
        $stmt->execute([$eventId]);
        $teamId = $stmt->fetchColumn();
        return $teamId ? [$teamId] : [];
    }
    
    $table = 'training_teams';
    $idCol = 'training_id';

    $stmt = $pdo->prepare("SELECT team_id FROM $table WHERE $idCol = ?");
    $stmt->execute([$eventId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function deleteMatch($id) {
    global $pdo;
    $stmt = $pdo->prepare("DELETE FROM matches WHERE id = ?");
    return $stmt->execute([$id]);
}

function deleteTraining($id) {
    global $pdo;
    $stmt = $pdo->prepare("DELETE FROM trainings WHERE id = ?");
    return $stmt->execute([$id]);
}

// Teams
function getTeams($playerId, $isClubAdmin = false) {
    global $pdo;
    
    if ($isClubAdmin) {
        $stmt = $pdo->query("SELECT * FROM teams ORDER BY name ASC");
        return $stmt->fetchAll();
    } else {
        $stmt = $pdo->prepare("SELECT t.* FROM teams t 
                                JOIN team_players tp ON t.id = tp.team_id 
                                WHERE tp.player_id = ?
                                ORDER BY t.name ASC");
        $stmt->execute([$playerId]);
        return $stmt->fetchAll();
    }
}

function createTeam($name, $logo) {
    global $pdo;
    $teamHash = createHash();
    $stmt = $pdo->prepare("INSERT INTO teams (name, logo, hash) VALUES (?, ?, ?)");
    return $stmt->execute([$name, $logo, $teamHash]);
}

function updateTeam($id, $name, $logo, ?string $logoDir = null) {
    global $pdo;
    if ($logo) {
        // Altes Logo nur löschen, wenn ein neues hochgeladen wurde
        deleteTeamLogoFromFileSystem($id, $logoDir);
        $stmt = $pdo->prepare("UPDATE teams SET name = ?, logo = ? WHERE id = ?");
        return $stmt->execute([$name, $logo, $id]);
    } else {
        $stmt = $pdo->prepare("UPDATE teams SET name = ? WHERE id = ?");
        return $stmt->execute([$name, $id]);
    }
}

function deleteTeam($id) {
    global $pdo;
    deleteTeamLogoFromFileSystem($id);
    $stmt = $pdo->prepare("DELETE FROM teams WHERE id = ?");
    return $stmt->execute([$id]);
}

/**
 * Delete the logo from a team from filesystem.
 *
 * @param $teamId
 * @return void
 */
function deleteTeamLogoFromFileSystem($teamId, ?string $logoDir = null): void {
    global $pdo;
    $stmt = $pdo->prepare("SELECT logo FROM teams WHERE id = ?");
    $stmt->execute([$teamId]);
    $logo = $stmt->fetchColumn();
    if ($logo) {
        $logoPath = ($logoDir ?? __DIR__ . '/../uploads/logos') . '/' . $logo;
        if (file_exists($logoPath)) {
            unlink($logoPath);
        }
        if (file_exists($logoPath . "_30.webp")) {
            unlink($logoPath . "_30.webp");
        }
    }
}

function getTeamByHash($hash) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM teams WHERE hash = ?");
    $stmt->execute([$hash]);
    return $stmt->fetch();
}

function getTeamPlayers($teamId) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT p.*, tp.isTeamAdmin, tp.isMatchPlayer, tp.isMatchViewer FROM players p JOIN team_players tp ON p.id = tp.player_id WHERE tp.team_id = ?");
    $stmt->execute([$teamId]);
    return $stmt->fetchAll();
}

function updateTeamPlayerRole($teamId, $playerId, $role, $value) {
    global $pdo;
    if ($role === 'isTeamAdmin') {
        $stmt = $pdo->prepare("UPDATE team_players SET isTeamAdmin = ? WHERE team_id = ? AND player_id = ?");
    } elseif ($role === 'isMatchPlayer') {
        // isMatchPlayer impliziert isMatchViewer
        if ($value) {
            $stmt = $pdo->prepare("UPDATE team_players SET isMatchPlayer = 1, isMatchViewer = 1 WHERE team_id = ? AND player_id = ?");
            return $stmt->execute([$teamId, $playerId]);
        }
        $stmt = $pdo->prepare("UPDATE team_players SET isMatchPlayer = ? WHERE team_id = ? AND player_id = ?");
    } elseif ($role === 'isMatchViewer') {
        $stmt = $pdo->prepare("UPDATE team_players SET isMatchViewer = ? WHERE team_id = ? AND player_id = ?");
    } else {
        return false;
    }
    return $stmt->execute([$value ? 1 : 0, $teamId, $playerId]);
}

function addPlayerToTeam($teamId, $playerId,  $isMatchPlayer = false, $isMatchViewer = false) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT 1 FROM team_players WHERE team_id = ? AND player_id = ?");
    $stmt->execute([$teamId, $playerId]);
    if ($stmt->fetch()) return true;

    $stmt = $pdo->prepare("INSERT INTO team_players (team_id, player_id, isTeamAdmin, isMatchPlayer, isMatchViewer) VALUES (?, ?, FALSE, ?, ?)");
    return $stmt->execute([$teamId, $playerId, $isMatchPlayer ? 1 : 0, $isMatchViewer ? 1 : 0]);
}

function removePlayerFromTeam($playerId, $teamId) {
    global $pdo;
    $stmt = $pdo->prepare("DELETE FROM team_players WHERE player_id = ? AND team_id = ?");
    return $stmt->execute([$playerId, $teamId]);
}

function getAllPlayers() {
    global $pdo;
    $stmt = $pdo->query("SELECT * FROM players ORDER BY name ASC");
    return $stmt->fetchAll();
}

function createPlayer($name, $is_club_admin, $teamIds = [], $adminTeamIds = [], $voterPermissionPlayerIds = [], $matchPlayerTeamIds = [], $matchViewerTeamIds = []) {
    global $pdo;
    $playerHash = createHash();
    $stmt = $pdo->prepare("INSERT INTO players (name, hash, is_club_admin) VALUES (?, ?, ?)");
    if ($stmt->execute([$name, $playerHash, $is_club_admin ? 1 : 0])) {
        $playerId = $pdo->lastInsertId();
        foreach ($teamIds as $teamId) {
            addPlayerToTeam($teamId, $playerId, false, true);
        }
        foreach ($adminTeamIds as $teamId) {
            addTeamAdmin($teamId, $playerId);
        }
        foreach ($matchPlayerTeamIds as $teamId) {
            setMatchPlayer($teamId, $playerId);
        }
        foreach ($matchViewerTeamIds as $teamId) {
            setMatchViewer($teamId, $playerId);
        }
        foreach ($voterPermissionPlayerIds as $targetPlayerId) {
            addVoterPermission($playerId, $targetPlayerId);
        }
        return true;
    }
    return false;
}



/**
 * Speichert einen Spieler. Mit $manageableTeamIds bzw. $manageableVoterTargetIds (Mannschaftsadmin) werden nur
 * Mitgliedschaften dieser Mannschaften und Stellvertreterrechte für diese Spieler geändert, alles andere bleibt.
 * $is_club_admin = null lässt die Vereinsadmin-Rolle unverändert.
 */
function updatePlayer($id, $name, $is_club_admin, $teamIds = [], $adminTeamIds = [], $voterPermissionPlayerIds = [], $matchPlayerTeamIds = [], $matchViewerTeamIds = [], ?array $manageableTeamIds = null, ?array $manageableVoterTargetIds = null) {
    global $pdo;
    $limit = function (array $ids, ?array $allowed): array {
        $ids = array_map('intval', $ids);
        return $allowed === null ? $ids : array_values(array_intersect($ids, array_map('intval', $allowed)));
    };
    $teamIds = $limit($teamIds, $manageableTeamIds);
    $adminTeamIds = array_intersect($limit($adminTeamIds, $manageableTeamIds), $teamIds);
    $matchPlayerTeamIds = array_intersect($limit($matchPlayerTeamIds, $manageableTeamIds), $teamIds);
    $matchViewerTeamIds = array_intersect($limit($matchViewerTeamIds, $manageableTeamIds), $teamIds);
    $voterPermissionPlayerIds = $limit($voterPermissionPlayerIds, $manageableVoterTargetIds);

    return runInTransaction(function () use ($pdo, $id, $name, $is_club_admin, $teamIds, $adminTeamIds, $voterPermissionPlayerIds, $matchPlayerTeamIds, $matchViewerTeamIds, $manageableTeamIds, $manageableVoterTargetIds) {
        if ($is_club_admin === null) {
            $stmt = $pdo->prepare("UPDATE players SET name = ? WHERE id = ?");
            $result = $stmt->execute([$name, $id]);
        } else {
            $stmt = $pdo->prepare("UPDATE players SET name = ?, is_club_admin = ? WHERE id = ?");
            $result = $stmt->execute([$name, $is_club_admin ? 1 : 0, $id]);
        }

        // Mitgliedschaften mit Rollen neu setzen (nur im erlaubten Bereich)
        if ($manageableTeamIds === null || !empty($manageableTeamIds)) {
            $scope = '';
            $params = [$id];
            if ($manageableTeamIds !== null) {
                $scope = ' AND team_id IN (' . implode(',', array_fill(0, count($manageableTeamIds), '?')) . ')';
                $params = array_merge($params, array_values($manageableTeamIds));
            }
            $stmt = $pdo->prepare("DELETE FROM team_players WHERE player_id = ?$scope");
            $stmt->execute($params);
            foreach ($teamIds as $teamId) {
                addPlayerToTeam($teamId, $id);
            }
            foreach ($adminTeamIds as $teamId) {
                addTeamAdmin($teamId, $id);
            }
            foreach ($matchPlayerTeamIds as $teamId) {
                setMatchPlayer($teamId, $id);
            }
            foreach ($matchViewerTeamIds as $teamId) {
                setMatchViewer($teamId, $id);
            }
        }

        // Stellvertreterrechte (nur im erlaubten Bereich)
        if ($manageableVoterTargetIds === null || !empty($manageableVoterTargetIds)) {
            $scope = '';
            $params = [$id];
            if ($manageableVoterTargetIds !== null) {
                $scope = ' AND player_id IN (' . implode(',', array_fill(0, count($manageableVoterTargetIds), '?')) . ')';
                $params = array_merge($params, array_values($manageableVoterTargetIds));
            }
            $stmt = $pdo->prepare("DELETE FROM voter_permissions WHERE voter_id = ?$scope");
            $stmt->execute($params);
            foreach ($voterPermissionPlayerIds as $targetPlayerId) {
                addVoterPermission($id, $targetPlayerId);
            }
        }

        return $result;
    });
}

function addTeamAdmin($teamId, $playerId) {
    global $pdo;
    // Spieler muss bereits im Team sein
    $stmt = $pdo->prepare("UPDATE team_players SET isTeamAdmin = TRUE WHERE team_id = ? AND player_id = ?");
    return $stmt->execute([$teamId, $playerId]);
}

function setMatchPlayer($teamId, $playerId) {
    global $pdo;
    // Spieler muss bereits im Team sein; isMatchPlayer impliziert isMatchViewer
    $stmt = $pdo->prepare("UPDATE team_players SET isMatchPlayer = TRUE, isMatchViewer = TRUE WHERE team_id = ? AND player_id = ?");
    return $stmt->execute([$teamId, $playerId]);
}

function setMatchViewer($teamId, $playerId) {
    global $pdo;
    // Spieler muss bereits im Team sein
    $stmt = $pdo->prepare("UPDATE team_players SET isMatchViewer = TRUE WHERE team_id = ? AND player_id = ?");
    return $stmt->execute([$teamId, $playerId]);
}

function getTeamAdmins($teamId) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT p.* FROM players p JOIN team_players tp ON p.id = tp.player_id WHERE tp.team_id = ? AND tp.isTeamAdmin = TRUE");
    $stmt->execute([$teamId]);
    return $stmt->fetchAll();
}

function getPlayerByName($name) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM players WHERE LOWER(name) = LOWER(?)");
    $stmt->execute([$name]);
    return $stmt->fetch();
}

function getLoggedInPlayer() {
    global $pdo;

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hash'])) {
        $hash = $_POST['hash'];
    } else if (isset($_SESSION['hash'])) {
        $hash = $_SESSION['hash'];
    } else {
        return false;
    }

    $stmt = $pdo->prepare("SELECT * FROM players WHERE hash = ?");
    $stmt->execute([$hash]);
    $player = $stmt->fetch();

    //Cookie einmal am Tag aktualisieren
    $hash_lastupdate = $_COOKIE['hash_lastupdate'] ?? 0;
    $one_day_in_seconds = 86400;
    if($player != null && $hash_lastupdate < time() - $one_day_in_seconds) {
        setcookie('hash', $player['hash'], [
            "expires" => time() + COOKIE_LIFETIME,
            "path" => '/',
            "secure" => isSecureServer(),
            "httponly" => true,
            "samesite" => "Strict"
        ]);
        setcookie('hash_lastupdate', (string)time(), [
            "expires" => time() + COOKIE_LIFETIME,
            "path" => '/',
            "secure" => isSecureServer(),
            "httponly" => true,
            "samesite" => "Strict"
        ]);
    }

    return $player;
}

function getPlayer($id) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM players WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch();
}

function deletePlayer($id) {
    global $pdo;
    $stmt = $pdo->prepare("DELETE FROM players WHERE id = ?");
    return $stmt->execute([$id]);
}

function getPlayerTeams($playerId) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT t.* FROM teams t JOIN team_players tp ON t.id = tp.team_id WHERE tp.player_id = ?");
    $stmt->execute([$playerId]);
    return $stmt->fetchAll();
}

function getPlayerTeamRoles($playerId) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT team_id, isTeamAdmin, isMatchPlayer, isMatchViewer FROM team_players WHERE player_id = ?");
    $stmt->execute([$playerId]);
    return $stmt->fetchAll();
}

function getAdminTeams($playerId) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT t.* FROM teams t JOIN team_players tp ON t.id = tp.team_id WHERE tp.player_id = ? AND tp.isTeamAdmin = TRUE");
    $stmt->execute([$playerId]);
    return $stmt->fetchAll();
}

function addVoterPermission($voterId, $playerId) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT 1 FROM voter_permissions WHERE voter_id = ? AND player_id = ?");
    $stmt->execute([$voterId, $playerId]);
    if ($stmt->fetch()) {
        return true;
    }
    $stmt = $pdo->prepare("INSERT INTO voter_permissions (voter_id, player_id) VALUES (?, ?)");
    return $stmt->execute([$voterId, $playerId]);
}

function getVoterPermissions($voterId) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT player_id FROM voter_permissions WHERE voter_id = ?");
    $stmt->execute([$voterId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function canVoteFor($voterId, $playerId, $eventType = null, $eventId = null) {
    if ($voterId == $playerId) return true;
    
    global $pdo;
    // Vereinsadmin darf alles
    $stmt = $pdo->prepare("SELECT is_club_admin FROM players WHERE id = ?");
    $stmt->execute([$voterId]);
    if ($stmt->fetchColumn()) return true;

    // Delegierte Berechtigung
    $stmt = $pdo->prepare("SELECT 1 FROM voter_permissions WHERE voter_id = ? AND player_id = ?");
    $stmt->execute([$voterId, $playerId]);
    if ($stmt->fetch()) return true;

    // Mannschaftsadmin darf für seine Mannschaftsmitglieder abstimmen
    // Wir prüfen, ob voterId Admin in einem Team ist, in dem playerId Mitglied ist.
    $stmt = $pdo->prepare("
        SELECT 1 FROM team_players ta
        JOIN team_players tp ON ta.team_id = tp.team_id
        WHERE ta.player_id = ? AND ta.isTeamAdmin = TRUE AND tp.player_id = ?
    ");
    $stmt->execute([$voterId, $playerId]);
    if ($stmt->fetch()) return true;

    return false;
}

/**
 * Lädt die Voter-Berechtigungsdaten für einen Voter vor,
 * damit canVoteForWithData() ohne weitere Queries arbeiten kann.
 */
function loadVoterData(int $voterId): array {
    global $pdo;

    // Ist der Voter ein Vereinsadmin?
    $stmt = $pdo->prepare("SELECT is_club_admin FROM players WHERE id = ?");
    $stmt->execute([$voterId]);
    $isClubAdmin = (bool) $stmt->fetchColumn();

    // Delegierte Berechtigungen
    $stmt = $pdo->prepare("SELECT player_id FROM voter_permissions WHERE voter_id = ?");
    $stmt->execute([$voterId]);
    $voterPermissions = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Team-Mitglieder der Teams, in denen der Voter Admin ist
    $stmt = $pdo->prepare("
        SELECT DISTINCT tp.player_id FROM team_players ta
        JOIN team_players tp ON ta.team_id = tp.team_id
        WHERE ta.player_id = ? AND ta.isTeamAdmin = TRUE
    ");
    $stmt->execute([$voterId]);
    $teamMembers = $stmt->fetchAll(PDO::FETCH_COLUMN);

    return [
        'voterId' => $voterId,
        'isClubAdmin' => $isClubAdmin,
        'voterPermissions' => array_flip($voterPermissions),
        'teamMembers' => array_flip($teamMembers),
    ];
}

/**
 * Prüft die Abstimmungsberechtigung anhand vorgeladener Daten (keine DB-Queries).
 */
function canVoteForWithData(array $voterData, int $playerId): bool {
    if ($voterData['voterId'] == $playerId) return true;
    if ($voterData['isClubAdmin']) return true;
    if (isset($voterData['voterPermissions'][$playerId])) return true;
    if (isset($voterData['teamMembers'][$playerId])) return true;
    return false;
}

/**
 * Lädt Attendance-Daten für alle Matches auf einmal (Batch).
 */
function getAttendanceBatchForMatches(array $matchIds): array {
    global $pdo;
    if (empty($matchIds)) return [];

    $placeholders = implode(',', array_fill(0, count($matchIds), '?'));

    $stmt = $pdo->prepare("
        SELECT a.player_id, p.name, a.status, a.event_id
        FROM attendance a
        JOIN players p ON a.player_id = p.id
        WHERE a.event_type = 'match' AND a.event_id IN ($placeholders)

        UNION

        SELECT p.id AS player_id, p.name, 'none' AS status, m.id AS event_id
        FROM matches m
        JOIN team_players tp ON m.team_id = tp.team_id
        JOIN players p ON tp.player_id = p.id
        LEFT JOIN attendance a ON a.event_id = m.id AND a.event_type = 'match' AND a.player_id = p.id
        WHERE m.id IN ($placeholders)
        AND tp.isMatchPlayer = true
        AND a.player_id IS NULL
    ");
    $stmt->execute(array_merge($matchIds, $matchIds));

    $results = [];
    foreach ($stmt->fetchAll() as $row) {
        $results[$row['event_id']][] = $row;
    }
    return $results;
}

/**
 * Lädt Attendance-Daten für alle Trainings auf einmal (Batch).
 */
function getAttendanceBatchForTrainings(array $trainings): array {
    global $pdo;
    if (empty($trainings)) return [];

    // Trainings mit und ohne occurrence_date getrennt behandeln
    $withOccurrence = [];
    $withoutOccurrence = [];
    foreach ($trainings as $t) {
        $occ = $t['occurrence_date'] ?? null;
        if ($occ !== null) {
            $withOccurrence[] = $t;
        } else {
            $withoutOccurrence[] = $t;
        }
    }

    $results = [];

    // Trainings ohne occurrence_date
    if (!empty($withoutOccurrence)) {
        $ids = array_column($withoutOccurrence, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $pdo->prepare("
            SELECT a.player_id, p.name, a.status, a.event_id
            FROM attendance a
            JOIN players p ON a.player_id = p.id
            WHERE a.event_id IN ($placeholders)
            AND a.event_type = 'training'

            UNION

            SELECT p.id AS player_id, p.name, 'none' AS status, t.id AS event_id
            FROM trainings t
            JOIN training_teams tt ON tt.training_id = t.id
            JOIN team_players tp ON tt.team_id = tp.team_id
            JOIN players p ON tp.player_id = p.id
            LEFT JOIN attendance a ON a.event_id = t.id AND a.event_type = 'training' AND a.player_id = p.id
            WHERE t.id IN ($placeholders)
            AND a.player_id IS NULL
        ");
        $stmt->execute(array_merge($ids, $ids));
        foreach ($stmt->fetchAll() as $row) {
            $key = (string) $row['event_id'];
            $results[$key][] = $row;
        }
    }

    // Trainings mit occurrence_date – einzeln laden (verschiedene Dates pro ID)
    foreach ($withOccurrence as $t) {
        $key = $t['id'] . '_' . $t['occurrence_date'];
        $results[$key] = getAttendanceForTraining($t['id'], $t['occurrence_date']);
    }

    return $results;
}
?>
