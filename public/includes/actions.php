<?php
/**
 * Schreibende Aktionen (Formulare und AJAX), aufgerufen von action.php.
 *
 * Die Funktionen arbeiten nur mit den übergebenen Daten ($post, $files, angemeldeter Spieler) und geben das
 * Ergebnis zurück, statt selbst Header zu senden oder das Skript zu beenden – so sind sie per PHPUnit testbar.
 * Rückmeldungen für Formulare werden mit flash() für die nächste Seite vorgemerkt.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/ics_import.php';

const ATTENDANCE_STATUSES = ['yes', 'no', 'maybe'];
const EVENT_TYPES = ['match', 'training'];
const TEAM_PLAYER_ROLES = ['isTeamAdmin', 'isMatchPlayer', 'isMatchViewer'];
const NO_PERMISSION = 'Dafür fehlt dir die Berechtigung.';

/**
 * Führt die Aktion $post['action'] für den angemeldeten Spieler aus.
 *
 * @param array $post      Formulardaten ($_POST)
 * @param array $files     Hochgeladene Dateien ($_FILES)
 * @param array $player    Angemeldeter Spieler (getLoggedInPlayer())
 * @param bool  $isAjax    Anfrage per XMLHttpRequest
 * @param string $uploadDir Verzeichnis für Team-Logos
 * @return array|null Antwort als JSON-Daten oder null für „zurück zur vorherigen Seite“
 */
function handleAction(array $post, array $files, array $player, bool $isAjax, string $uploadDir): ?array {
    $action = $post['action'] ?? '';

    if ($action === 'vote') {
        return actionVote($post, $player, $isAjax);
    }
    if (!$player['is_club_admin'] && !isAnyTeamAdmin($player['id'])) {
        return denied($isAjax);
    }

    switch ($action) {
        case 'preview_ics_matches':
            return actionPreviewIcsMatches($post, $player);
        case 'add_match':
            actionAddMatch($post, $player);
            break;
        case 'import_ics_matches':
            actionImportIcsMatches($post, $player);
            break;
        case 'edit_match':
            actionEditMatch($post, $player);
            break;
        case 'add_training':
            actionAddTraining($post, $player);
            break;
        case 'edit_training':
            actionEditTraining($post, $player);
            break;
        case 'delete_match':
            if (canManageEvent('match', (int)$post['match_id'], $player)) {
                deleteMatch((int)$post['match_id']);
                flash('success', 'Spiel gelöscht.');
            } else {
                flash('error', NO_PERMISSION);
            }
            break;
        case 'delete_training':
            actionDeleteTraining($post, $player);
            break;
        case 'save_settings':
            actionSaveSettings($post, $player);
            break;
        case 'add_team':
        case 'edit_team':
            if ($player['is_club_admin']) {
                actionSaveTeam($post, $files, $uploadDir);
            } else {
                flash('error', NO_PERMISSION);
            }
            break;
        case 'delete_team':
            if ($player['is_club_admin']) {
                deleteTeam((int)$post['team_id']);
                flash('success', 'Mannschaft gelöscht.');
            } else {
                flash('error', NO_PERMISSION);
            }
            break;
        case 'add_player':
            actionAddPlayer($post, $player);
            break;
        case 'edit_player':
            actionEditPlayer($post, $player);
            break;
        case 'remove_player':
            if (canManageTeam((int)$post['team_id'], $player)) {
                removePlayerFromTeam((int)$post['player_id'], (int)$post['team_id']);
                flash('success', 'Spieler aus der Mannschaft entfernt.');
            } else {
                flash('error', NO_PERMISSION);
            }
            break;
        case 'update_team_player_role':
            return actionUpdateTeamPlayerRole($post, $player, $isAjax);
        case 'assign_player':
            if (canManageTeam((int)$post['team_id'], $player)) {
                addPlayerToTeam((int)$post['team_id'], (int)$post['player_id']);
                flash('success', 'Spieler zur Mannschaft hinzugefügt.');
            } else {
                flash('error', NO_PERMISSION);
            }
            break;
        case 'delete_player':
            if ($player['is_club_admin']) {
                deletePlayer((int)$post['player_id']);
                flash('success', 'Spieler gelöscht.');
            } else {
                flash('error', NO_PERMISSION);
            }
            break;
    }
    return null;
}

/** Antwort, wenn die Berechtigung fehlt: JSON für AJAX, sonst Meldung auf der nächsten Seite. */
function denied(bool $isAjax): ?array {
    if ($isAjax) {
        return ['success' => false, 'error' => NO_PERMISSION];
    }
    flash('error', NO_PERMISSION);
    return null;
}

/** IDs der Mannschaften, in denen der Spieler Mannschaftsadmin ist. */
function adminTeamIds(array $player): array {
    return array_map('intval', array_column(getAdminTeams($player['id']), 'id'));
}

/** Darf der Spieler die Mannschaft verwalten (Vereinsadmin oder Mannschaftsadmin)? */
function canManageTeam(int $teamId, array $player): bool {
    return $player['is_club_admin'] || isTeamAdmin($teamId, $player['id']);
}

/** Darf der Spieler das Spiel bzw. Training bearbeiten (Admin einer der zugeordneten Mannschaften)? */
function canManageEvent(string $eventType, int $eventId, array $player): bool {
    if ($player['is_club_admin']) {
        return true;
    }
    foreach (getEventTeams($eventType, $eventId) as $teamId) {
        if (isTeamAdmin($teamId, $player['id'])) {
            return true;
        }
    }
    return false;
}

/** Darf der Spieler $targetId bearbeiten? Vereinsadmin: alle; Mannschaftsadmin: Mitglieder seiner Mannschaften. */
function canEditPlayer(int $targetId, array $player): bool {
    if ($player['is_club_admin']) {
        return true;
    }
    $targetTeams = array_map('intval', array_column(getPlayerTeams($targetId), 'id'));
    return !empty(array_intersect($targetTeams, adminTeamIds($player)));
}

/** IDs aller Mitglieder der Mannschaften, in denen der Spieler Mannschaftsadmin ist. */
function adminTeamMemberIds(array $player): array {
    $ids = [];
    foreach (adminTeamIds($player) as $teamId) {
        foreach (getTeamPlayers($teamId) as $member) {
            $ids[] = (int)$member['id'];
        }
    }
    return array_values(array_unique($ids));
}

/** Mannschaft für ein neues Spiel: Mannschaftsadmins nur eigene Mannschaften, sonst 0. */
function allowedMatchTeamId(array $post, array $player): int {
    $teamId = (int)($post['team_id'] ?? 0);
    if (!$player['is_club_admin'] && !in_array($teamId, adminTeamIds($player))) {
        return 0;
    }
    return $teamId;
}

function actionVote(array $post, array $player, bool $isAjax): ?array {
    $eventType = $post['event_type'] ?? '';
    $eventId = (int)($post['event_id'] ?? 0);
    $status = $post['status'] ?? '';
    $targetPlayerId = isset($post['target_player_id']) ? (int)$post['target_player_id'] : (int)$player['id'];
    $occurrenceDate = isset($post['occurrence_date']) && $post['occurrence_date'] !== '' ? (string)$post['occurrence_date'] : null;
    $valid = in_array($status, ATTENDANCE_STATUSES, true) && in_array($eventType, EVENT_TYPES, true)
        && ($occurrenceDate === null || parseIsoDate($occurrenceDate) !== null);

    $saved = $valid
        && canAttendEvent($targetPlayerId, $eventType, $eventId, $occurrenceDate)
        && updateAttendance($player['id'], $targetPlayerId, $eventType, $eventId, $status, $occurrenceDate);

    if (!$isAjax) {
        if (!$saved) {
            flash('error', 'Die Abstimmung konnte nicht gespeichert werden.');
        }
        return null;
    }
    if (!$valid) {
        return ['success' => false, 'error' => 'Ungültige Angaben.'];
    }
    if (!$saved) {
        return ['success' => false, 'error' => 'Für diesen Termin kannst du hier nicht abstimmen.'];
    }
    $attendance = getAttendance($eventType, $eventId, $occurrenceDate);
    $counts = ['yes' => 0, 'no' => 0, 'maybe' => 0, 'none' => 0];
    foreach ($attendance as $a) {
        $counts[$a['status']]++;
    }
    return ['success' => true, 'counts' => $counts, 'attendance' => $attendance];
}

/**
 * Vorschau für den ICS-Import: vergangene Termine werden weggelassen, bereits vorhandene Spiele markiert.
 *
 * @param callable|null $fetch Lädt die ICS-Datei (Standard fetchIcsContent; in Tests ersetzt)
 */
function actionPreviewIcsMatches(array $post, array $player, ?callable $fetch = null, ?string $today = null): array {
    $fetch ??= 'fetchIcsContent';
    $teamId = allowedMatchTeamId($post, $player);
    if ($teamId <= 0) {
        return ['success' => false, 'error' => 'Ungültige Mannschaft.'];
    }
    try {
        $icsContent = $fetch(trim($post['ics_url'] ?? ''));
    } catch (Throwable $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
    $matches = filterUpcomingMatches(parseIcsMatches($icsContent), $today ?? date('Y-m-d'));
    foreach ($matches as &$match) {
        $match['exists'] = findMatch($teamId, $match['match_date'], $match['opponent']) !== null;
    }
    return ['success' => true, 'matches' => $matches];
}

function actionAddMatch(array $post, array $player): void {
    $teamId = allowedMatchTeamId($post, $player);
    if ($teamId > 0) {
        createMatch($post['match_date'], $post['start_time'], $post['meeting_time'], $post['opponent'],
            isset($post['is_home_game']), $post['location'] ?? '', $teamId);
        flash('success', 'Spiel angelegt.');
    } else {
        flash('error', NO_PERMISSION);
    }
}

/**
 * Übernimmt die Spiele aus der Vorschau. Übersprungen werden abgewählte Zeilen (import = 0), vergangene Termine
 * und Spiele, die es für die Mannschaft am selben Tag gegen denselben Gegner schon gibt.
 */
function actionImportIcsMatches(array $post, array $player, ?string $today = null): void {
    $today ??= date('Y-m-d');
    $teamId = allowedMatchTeamId($post, $player);
    $matches = $post['matches'] ?? [];
    if ($teamId <= 0 || !is_array($matches)) {
        flash('error', NO_PERMISSION);
        return;
    }
    $imported = 0;
    $skipped = 0;
    foreach ($matches as $match) {
        if (!is_array($match) || (string)($match['import'] ?? '1') === '0') {
            continue;
        }
        $date = trim($match['match_date'] ?? '');
        $start = trim($match['start_time'] ?? '');
        $opponent = trim($match['opponent'] ?? '');
        if (parseIsoDate($date) === null || $start === '' || $opponent === '' || $date < $today) {
            continue;
        }
        if (findMatch($teamId, $date, $opponent) !== null) {
            $skipped++;
            continue;
        }
        $isHome = isset($match['is_home_game']) && (string)$match['is_home_game'] === '1';
        createMatch($date, $start, trim($match['meeting_time'] ?? ''), $opponent, $isHome,
            trim($match['location'] ?? ''), $teamId);
        $imported++;
    }
    $message = $imported === 1 ? '1 Spiel importiert.' : "$imported Spiele importiert.";
    if ($skipped > 0) {
        $message .= " $skipped bereits vorhanden, nicht erneut angelegt.";
    }
    flash('success', $message);
}

function actionEditMatch(array $post, array $player): void {
    $matchId = (int)$post['match_id'];
    if (!canManageEvent('match', $matchId, $player)) {
        flash('error', NO_PERMISSION);
        return;
    }
    $teamId = (int)($post['team_id'] ?? 0);
    if (!$player['is_club_admin'] && !in_array($teamId, adminTeamIds($player))) {
        // Kein Admin der neu gewählten Mannschaft: bisherige Mannschaft behalten
        $currentTeams = getEventTeams('match', $matchId);
        $teamId = !empty($currentTeams) ? $currentTeams[0] : 0;
    }
    if ($teamId > 0) {
        updateMatch($matchId, $post['match_date'], $post['start_time'], $post['meeting_time'], $post['opponent'],
            isset($post['is_home_game']), $post['location'] ?? '', $teamId);
        flash('success', 'Spiel gespeichert.');
    }
}

function actionAddTraining(array $post, array $player): void {
    $teamIds = $post['team_ids'] ?? [];
    if (!$player['is_club_admin']) {
        $teamIds = array_intersect($teamIds, adminTeamIds($player));
    }
    if (empty($teamIds)) {
        flash('error', NO_PERMISSION);
        return;
    }
    if (($post['training_type'] ?? '') === 'weekly') {
        $startDate = ($post['start_date'] ?? '') ?: date('Y-m-d');
        createWeeklyTrainings((int)$post['day_of_week'], $post['training_time'], $startDate, $teamIds);
        flash('success', 'Trainingsserie angelegt.');
    } else {
        createTraining($post['training_date'], $post['training_time'], $teamIds);
        flash('success', 'Training angelegt.');
    }
}

function actionEditTraining(array $post, array $player): void {
    $trainingId = (int)$post['training_id'];
    if (!canManageEvent('training', $trainingId, $player)) {
        flash('error', NO_PERMISSION);
        return;
    }
    $teamIds = $post['team_ids'] ?? [];
    if (!$player['is_club_admin']) {
        // Mannschaftsadmins ändern nur die Zuordnung ihrer eigenen Mannschaften, fremde bleiben erhalten
        $myTeamIds = adminTeamIds($player);
        $otherTeams = array_diff(getEventTeams('training', $trainingId), $myTeamIds);
        $teamIds = array_unique(array_merge(array_intersect($teamIds, $myTeamIds), $otherTeams));
    }
    $editMode = $post['edit_mode'] ?? 'single';
    if ($editMode === 'series') {
        updateWeeklyTrainingSeries($trainingId, (int)$post['day_of_week'], $post['training_time'], $teamIds);
        flash('success', 'Trainingsserie gespeichert.');
    } elseif ($editMode === 'single_occurrence') {
        createTrainingOverride($trainingId, $post['occurrence_date'], $post['training_date'], $post['training_time'], $teamIds);
        flash('success', 'Termin gespeichert.');
    } else {
        updateTraining($trainingId, $post['training_date'], $post['training_time'], $teamIds);
        flash('success', 'Training gespeichert.');
    }
}

function actionDeleteTraining(array $post, array $player): void {
    $trainingId = (int)$post['training_id'];
    if (!canManageEvent('training', $trainingId, $player)) {
        flash('error', NO_PERMISSION);
        return;
    }
    $deleteMode = $post['delete_mode'] ?? 'single';
    if ($deleteMode === 'series') {
        deleteWeeklyTraining($trainingId);
        flash('success', 'Trainingsserie gelöscht.');
    } elseif ($deleteMode === 'single_occurrence') {
        if (!empty($post['occurrence_date'])) {
            cancelTrainingOccurrence($trainingId, $post['occurrence_date']);
            flash('success', 'Termin abgesagt.');
        }
    } else {
        deleteTraining($trainingId);
        flash('success', 'Training gelöscht.');
    }
}

function actionSaveTeam(array $post, array $files, string $uploadDir): void {
    $logo = '';
    $upload = $files['logo'] ?? null;
    if ($upload && $upload['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($upload['error'] === UPLOAD_ERR_OK) {
            $logo = saveTeamLogo($upload['tmp_name'], $uploadDir);
        }
        if ($logo === '') {
            flash('error', 'Das Logo konnte nicht übernommen werden. Erlaubt sind Bilder im Format JPG, PNG, GIF, WebP oder AVIF.');
        }
    }
    if ($post['action'] === 'add_team') {
        createTeam($post['name'], $logo);
        flash('success', 'Mannschaft angelegt.');
    } else {
        updateTeam((int)$post['team_id'], $post['name'], $logo);
        flash('success', 'Mannschaft gespeichert.');
    }
}

/**
 * Speichert ein hochgeladenes Logo unter einem neuen Namen in $uploadDir und erzeugt die kleine Version
 * <name>_30.webp. Gibt den Namen (ohne Endung) zurück, oder '' wenn die Datei kein unterstütztes Bild ist oder
 * nicht gespeichert werden konnte.
 *
 * @param callable $move Verschiebt die Datei (Standard move_uploaded_file; in Tests rename/copy)
 */
function saveTeamLogo(string $tmpName, string $uploadDir, ?callable $move = null): string {
    $move ??= 'move_uploaded_file';
    $imageInfo = @getimagesize($tmpName);
    if (!$imageInfo || !in_array($imageInfo['mime'], ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'], true)) {
        return '';
    }
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true)) {
        return '';
    }
    protectUploadDir($uploadDir);
    $logo = uniqid();
    $logoPath = $uploadDir . '/' . $logo;
    if (!$move($tmpName, $logoPath)) {
        return '';
    }
    if (!createLogoThumbnail($logoPath, $uploadDir . '/' . $logo . '_30.webp')) {
        @unlink($logoPath);
        return '';
    }
    return $logo;
}

/** Legt im Upload-Verzeichnis eine .htaccess an, die Dateien nur als Download/Bild ausliefert. */
function protectUploadDir(string $uploadDir): void {
    $file = $uploadDir . '/.htaccess';
    if (!file_exists($file)) {
        @file_put_contents($file, "# Von TeamControl angelegt: hochgeladene Dateien nie als Skript ausführen\n"
            . "<IfModule mod_headers.c>\n    Header set X-Content-Type-Options nosniff\n</IfModule>\n"
            . "<FilesMatch \"\\.(php|phtml|phar|html?)$\">\n    Deny from all\n</FilesMatch>\n");
    }
}

/** Erzeugt eine höchstens 30×30 Pixel große WebP-Version des Bildes; false bei unbekanntem Format. */
function createLogoThumbnail(string $sourcePath, string $targetPath): bool {
    $imageInfo = @getimagesize($sourcePath);
    if (!$imageInfo) {
        return false;
    }
    [$srcWidth, $srcHeight] = $imageInfo;
    $srcImage = match ($imageInfo['mime']) {
        'image/jpeg' => imagecreatefromjpeg($sourcePath),
        'image/png' => imagecreatefrompng($sourcePath),
        'image/gif' => imagecreatefromgif($sourcePath),
        'image/webp' => imagecreatefromwebp($sourcePath),
        'image/avif' => imagecreatefromavif($sourcePath),
        default => false,
    };
    if (!$srcImage) {
        return false;
    }
    $scale = min(30 / $srcWidth, 30 / $srcHeight, 1);
    $newWidth = max(1, (int)round($srcWidth * $scale));
    $newHeight = max(1, (int)round($srcHeight * $scale));
    $thumb = imagecreatetruecolor($newWidth, $newHeight);
    imagealphablending($thumb, false);
    imagesavealpha($thumb, true);
    imagecopyresampled($thumb, $srcImage, 0, 0, 0, 0, $newWidth, $newHeight, $srcWidth, $srcHeight);
    return imagewebp($thumb, $targetPath, 50);
}

/** Mannschafts-IDs aus den Checkbox-Gruppen des Spieler-Formulars (team_training[id], team_admin[id], …). */
function playerFormTeams(array $post): array {
    $training = array_keys($post['team_training'] ?? []);
    $admin = array_keys($post['team_admin'] ?? []);
    $player = array_keys($post['team_player'] ?? []);
    $viewer = array_keys($post['team_viewer'] ?? []);
    return [
        'team_ids' => array_values(array_unique(array_merge($training, $admin, $player, $viewer))),
        'admin_team_ids' => $admin,
        'match_player_team_ids' => $player,
        'match_viewer_team_ids' => $viewer,
    ];
}

/** Gibt es bereits einen anderen Spieler mit diesem Namen? Dann Meldung vormerken und true. */
function playerNameTaken(string $name, ?int $exceptId = null): bool {
    $existing = getPlayerByName(trim($name));
    if ($existing && (int)$existing['id'] !== $exceptId) {
        flash('error', 'Es gibt bereits einen Spieler mit dem Namen „' . trim($name) . '“. Namen müssen eindeutig sein.');
        return true;
    }
    return false;
}

function actionAddPlayer(array $post, array $player): void {
    $name = trim($post['name'] ?? '');
    if ($name === '' || playerNameTaken($name)) {
        return;
    }
    $teams = playerFormTeams($post);
    $isClubAdmin = isset($post['is_club_admin']) && $player['is_club_admin'];
    $voterIds = $post['voter_permission_player_ids'] ?? [];
    if (!$player['is_club_admin']) {
        // Mannschaftsadmins: nur eigene Mannschaften und Stellvertretung für deren Mitglieder
        $own = adminTeamIds($player);
        foreach ($teams as $key => $ids) {
            $teams[$key] = array_values(array_intersect(array_map('intval', $ids), $own));
        }
        $voterIds = array_values(array_intersect(array_map('intval', $voterIds), adminTeamMemberIds($player)));
    }
    createPlayer($name, $isClubAdmin, $teams['team_ids'], $teams['admin_team_ids'],
        $voterIds, $teams['match_player_team_ids'], $teams['match_viewer_team_ids']);
    flash('success', "Spieler „{$name}“ angelegt.");
}

function actionEditPlayer(array $post, array $player): void {
    $targetId = (int)($post['player_id'] ?? 0);
    $name = trim($post['name'] ?? '');
    if (!canEditPlayer($targetId, $player)) {
        flash('error', NO_PERMISSION);
        return;
    }
    if ($name === '' || playerNameTaken($name, $targetId)) {
        return;
    }
    $teams = playerFormTeams($post);
    $voterIds = $post['voter_permission_player_ids'] ?? [];
    if ($player['is_club_admin']) {
        updatePlayer($targetId, $name, !empty($post['is_club_admin']) ? 1 : 0, $teams['team_ids'], $teams['admin_team_ids'],
            $voterIds, $teams['match_player_team_ids'], $teams['match_viewer_team_ids']);
    } else {
        // Mannschaftsadmins ändern nur ihre Mannschaften; Vereinsadmin-Rolle und Übriges bleiben unverändert
        updatePlayer($targetId, $name, null, $teams['team_ids'], $teams['admin_team_ids'],
            $voterIds, $teams['match_player_team_ids'], $teams['match_viewer_team_ids'],
            adminTeamIds($player), adminTeamMemberIds($player));
    }
    flash('success', "Spieler „{$name}“ gespeichert.");
}

function actionUpdateTeamPlayerRole(array $post, array $player, bool $isAjax): ?array {
    $role = $post['role'] ?? '';
    $allowed = canManageTeam((int)$post['team_id'], $player) && in_array($role, TEAM_PLAYER_ROLES, true);
    if ($allowed) {
        updateTeamPlayerRole((int)$post['team_id'], (int)$post['player_id'], $role, ($post['value'] ?? '') === '1');
    }
    if (!$isAjax) {
        return null;
    }
    return $allowed ? ['success' => true] : ['success' => false, 'error' => NO_PERMISSION];
}

/** Admin → Konfiguration speichern (nur Vereinsadmin). */
function actionSaveSettings(array $post, array $player): void {
    if (!$player['is_club_admin']) {
        flash('error', NO_PERMISSION);
        return;
    }
    $errors = saveSettings(is_array($post['settings'] ?? null) ? $post['settings'] : []);
    if ($errors) {
        foreach ($errors as $message) {
            flash('error', $message);
        }
        return;
    }
    flash('success', 'Konfiguration gespeichert.');
}
