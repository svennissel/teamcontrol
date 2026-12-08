<?php
/**
 * Schreibende Aktionen (Formulare und AJAX), aufgerufen von action.php.
 *
 * Die Funktionen arbeiten nur mit den übergebenen Daten ($post, $files, angemeldeter Spieler) und geben das
 * Ergebnis zurück, statt selbst Header zu senden oder das Skript zu beenden – so sind sie per PHPUnit testbar.
 */
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/ics_import.php';

const ATTENDANCE_STATUSES = ['yes', 'no', 'maybe'];
const EVENT_TYPES = ['match', 'training'];
const TEAM_PLAYER_ROLES = ['isTeamAdmin', 'isMatchPlayer', 'isMatchViewer'];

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
        return null;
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
            }
            break;
        case 'delete_training':
            actionDeleteTraining($post, $player);
            break;
        case 'add_team':
        case 'edit_team':
            if ($player['is_club_admin']) {
                actionSaveTeam($post, $files, $uploadDir);
            }
            break;
        case 'delete_team':
            if ($player['is_club_admin']) {
                deleteTeam((int)$post['team_id']);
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
            }
            break;
        case 'update_team_player_role':
            return actionUpdateTeamPlayerRole($post, $player, $isAjax);
        case 'assign_player':
            if (canManageTeam((int)$post['team_id'], $player)) {
                addPlayerToTeam((int)$post['team_id'], (int)$post['player_id']);
            }
            break;
        case 'delete_player':
            if ($player['is_club_admin']) {
                deletePlayer((int)$post['player_id']);
            }
            break;
    }
    return null;
}

/** IDs der Mannschaften, in denen der Spieler Mannschaftsadmin ist. */
function adminTeamIds(array $player): array {
    return array_column(getAdminTeams($player['id']), 'id');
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
    $targetPlayerId = isset($post['target_player_id']) ? (int)$post['target_player_id'] : $player['id'];
    $occurrenceDate = isset($post['occurrence_date']) && $post['occurrence_date'] !== '' ? $post['occurrence_date'] : null;
    $valid = in_array($status, ATTENDANCE_STATUSES) && in_array($eventType, EVENT_TYPES);

    if ($valid) {
        updateAttendance($player['id'], $targetPlayerId, $eventType, $eventId, $status, $occurrenceDate);
    }
    if (!$isAjax) {
        return null;
    }
    if (!$valid) {
        return ['success' => false, 'error' => 'Invalid parameters'];
    }
    $attendance = getAttendance($eventType, $eventId, $occurrenceDate);
    $counts = ['yes' => 0, 'no' => 0, 'maybe' => 0, 'none' => 0];
    foreach ($attendance as $a) {
        $counts[$a['status']]++;
    }
    return ['success' => true, 'counts' => $counts, 'attendance' => $attendance];
}

function actionPreviewIcsMatches(array $post, array $player): array {
    if (!$player['is_club_admin'] && allowedMatchTeamId($post, $player) === 0) {
        return ['success' => false, 'error' => 'Ungültige Mannschaft.'];
    }
    try {
        $icsContent = fetchIcsContent(trim($post['ics_url'] ?? ''));
        return ['success' => true, 'matches' => parseIcsMatches($icsContent)];
    } catch (Throwable $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

function actionAddMatch(array $post, array $player): void {
    $teamId = allowedMatchTeamId($post, $player);
    if ($teamId > 0) {
        createMatch($post['match_date'], $post['start_time'], $post['meeting_time'], $post['opponent'],
            isset($post['is_home_game']), $post['location'] ?? '', $teamId);
    }
}

function actionImportIcsMatches(array $post, array $player): void {
    $teamId = allowedMatchTeamId($post, $player);
    $matches = $post['matches'] ?? [];
    if ($teamId <= 0 || !is_array($matches)) {
        return;
    }
    foreach ($matches as $match) {
        $date = trim($match['match_date'] ?? '');
        $start = trim($match['start_time'] ?? '');
        $opponent = trim($match['opponent'] ?? '');
        if ($date === '' || $start === '' || $opponent === '') {
            continue;
        }
        $isHome = isset($match['is_home_game']) && (string)$match['is_home_game'] === '1';
        createMatch($date, $start, trim($match['meeting_time'] ?? ''), $opponent, $isHome,
            trim($match['location'] ?? ''), $teamId);
    }
}

function actionEditMatch(array $post, array $player): void {
    $matchId = (int)$post['match_id'];
    if (!canManageEvent('match', $matchId, $player)) {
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
    }
}

function actionAddTraining(array $post, array $player): void {
    $teamIds = $post['team_ids'] ?? [];
    if (!$player['is_club_admin']) {
        $teamIds = array_intersect($teamIds, adminTeamIds($player));
    }
    if (empty($teamIds)) {
        return;
    }
    if (($post['training_type'] ?? '') === 'weekly') {
        $startDate = ($post['start_date'] ?? '') ?: date('Y-m-d');
        createWeeklyTrainings((int)$post['day_of_week'], $post['training_time'], $startDate, $teamIds);
    } else {
        createTraining($post['training_date'], $post['training_time'], $teamIds);
    }
}

function actionEditTraining(array $post, array $player): void {
    $trainingId = (int)$post['training_id'];
    if (!canManageEvent('training', $trainingId, $player)) {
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
    } elseif ($editMode === 'single_occurrence') {
        createTrainingOverride($trainingId, $post['occurrence_date'], $post['training_date'], $post['training_time'], $teamIds);
    } else {
        updateTraining($trainingId, $post['training_date'], $post['training_time'], $teamIds);
    }
}

function actionDeleteTraining(array $post, array $player): void {
    $trainingId = (int)$post['training_id'];
    if (!canManageEvent('training', $trainingId, $player)) {
        return;
    }
    $deleteMode = $post['delete_mode'] ?? 'single';
    if ($deleteMode === 'series') {
        deleteWeeklyTraining($trainingId);
    } elseif ($deleteMode === 'single_occurrence') {
        if (!empty($post['occurrence_date'])) {
            cancelTrainingOccurrence($trainingId, $post['occurrence_date']);
        }
    } else {
        deleteTraining($trainingId);
    }
}

function actionSaveTeam(array $post, array $files, string $uploadDir): void {
    $logo = '';
    if (isset($files['logo']) && $files['logo']['error'] === UPLOAD_ERR_OK) {
        $logo = saveTeamLogo($files['logo']['tmp_name'], $uploadDir);
    }
    if ($post['action'] === 'add_team') {
        createTeam($post['name'], $logo);
    } else {
        updateTeam((int)$post['team_id'], $post['name'], $logo);
    }
}

/**
 * Speichert ein hochgeladenes Logo unter einem neuen Namen in $uploadDir und erzeugt die kleine Version
 * <name>_30.webp. Gibt den Namen (ohne Endung) zurück.
 *
 * @param callable $move Verschiebt die Datei (Standard move_uploaded_file; in Tests rename/copy)
 */
function saveTeamLogo(string $tmpName, string $uploadDir, ?callable $move = null): string {
    $move ??= 'move_uploaded_file';
    $logo = uniqid();
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }
    $logoPath = $uploadDir . '/' . $logo;
    $move($tmpName, $logoPath);
    createLogoThumbnail($logoPath, $uploadDir . '/' . $logo . '_30.webp');
    return $logo;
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

function actionAddPlayer(array $post, array $player): void {
    $teams = playerFormTeams($post);
    $isClubAdmin = isset($post['is_club_admin']) && $player['is_club_admin'];
    $adminTeamIds = $teams['admin_team_ids'];
    if (!$player['is_club_admin']) {
        $adminTeamIds = array_intersect($adminTeamIds, adminTeamIds($player));
    }
    createPlayer($post['name'], $isClubAdmin, $teams['team_ids'], $adminTeamIds,
        $post['voter_permission_player_ids'] ?? [], $teams['match_player_team_ids'], $teams['match_viewer_team_ids']);
}

function actionEditPlayer(array $post, array $player): void {
    // Vereinsadmin oder Mannschaftsadmin (siehe docs/umsetzungsstand.md: Mannschaft des Spielers wird nicht geprüft)
    if (!$player['is_club_admin'] && empty(adminTeamIds($player))) {
        return;
    }
    $teams = playerFormTeams($post);
    $isClubAdmin = $player['is_club_admin'] && !empty($post['is_club_admin']) ? 1 : 0;
    updatePlayer((int)$post['player_id'], $post['name'], $isClubAdmin, $teams['team_ids'], $teams['admin_team_ids'],
        $post['voter_permission_player_ids'] ?? [], $teams['match_player_team_ids'], $teams['match_viewer_team_ids']);
}

function actionUpdateTeamPlayerRole(array $post, array $player, bool $isAjax): ?array {
    $role = $post['role'] ?? '';
    if (canManageTeam((int)$post['team_id'], $player) && in_array($role, TEAM_PLAYER_ROLES)) {
        updateTeamPlayerRole((int)$post['team_id'], (int)$post['player_id'], $role, ($post['value'] ?? '') === '1');
    }
    return $isAjax ? ['success' => true] : null;
}
