<?php
$title = "Spiele";
require_once './includes/header.php';

$player = getLoggedInPlayer();
if (!$player) {
    header('Location: login.php?redirect=' . urlencode(basename($_SERVER['REQUEST_URI'])));
    exit;
}
$player_id = $player['id'];
$isClubAdmin = $player['is_club_admin'];
$matches = getMatches($player_id);
$myAttendance = getPlayerAttendance($player_id);
$playerTeams = getPlayerTeams($player_id);
$teams = getTeams($player_id, $isClubAdmin);
$playerTeamRoles = getPlayerTeamRoles($player_id);
$matchPlayerTeamIds = array_column(array_filter($playerTeamRoles, fn($r) => $r['isMatchPlayer']), 'team_id');

// Batch: Alle Attendance-Daten und Voter-Daten vorladen
$matchIds = array_column($matches, 'id');
$allAttendance = getAttendanceBatchForMatches($matchIds);
$voterData = loadVoterData($player_id);

printHeader($player, $playerTeams, "games");
?>

<div id="player" class="tab-content active">
    <section>
        <div class="events">
            <?php foreach ($matches as $match): ?>
                <div class="event-card">
                    <div class="card-header">
                        <h3>
                            <?php echo htmlspecialchars($match['opponent']); ?>
                        </h3>

                        <?php
                        $canEditMatch = $isClubAdmin || isTeamAdmin($match['team_id'], $player_id);
                        if ($canEditMatch): ?>
                            <div class="club-admin-actions">
                                <button class="edit-btn" onclick="editMatch(<?php echo jsAttr($match); ?>)" title="Spiel bearbeiten" aria-label="Spiel gegen <?php echo htmlspecialchars($match['opponent']); ?> bearbeiten"><i class="fa-solid fa-pen"></i></button>
                                <form action="action.php" method="POST" class="inline-form" onsubmit="confirmDelete(event, this.dataset.confirm)"
                                      data-confirm="<?php echo htmlspecialchars('Spiel gegen „' . $match['opponent'] . '“ am ' . date('d.m.Y', strtotime($match['match_date'])) . ' wirklich löschen? Die Abstimmungen dazu gehen verloren.'); ?>">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="delete_match">
                                    <input type="hidden" name="match_id" value="<?php echo $match['id']; ?>">
                                    <button type="submit" class="delete-btn" title="Spiel löschen" aria-label="Spiel gegen <?php echo htmlspecialchars($match['opponent']); ?> löschen"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-subtitle">
                        <div class="event-type">
                            <?php echo $match['is_home_game'] ? 'Heim' : 'Auswärts'; ?>
                        </div>
                        <div class="event-teams">
                            <?php
                            foreach ($teams as $t) {
                                if ($t['id'] == $match['team_id']) {
                                    echo htmlspecialchars($t['name']);
                                    break;
                                }
                            }
                            ?>
                        </div>
                    </div>

                    <div class="card-details">
                        <div class="time-tiles">
                         <span class="event-date-inline">
                            <?php
                            $days = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
                            $timestamp = strtotime($match['match_date']);
                            echo $days[date('w', $timestamp)] . ' ' . date('d.m.y', $timestamp);
                            ?>
                        </span>
                            <?php if (!empty($match['meeting_time'])): ?>
                            <div class="time-tile">
                                <span class="label">Treffen</span>
                                <span class="time"><?php echo substr($match['meeting_time'], 0, 5); ?></span>
                            </div>
                            <?php endif; ?>
                            <div class="time-tile">
                                <span class="label">Beginn</span>
                                <span class="time"><?php echo substr($match['start_time'], 0, 5); ?></span>
                            </div>
                        </div>
                        <?php if (!$match['is_home_game'] && !empty($match['location'])): ?>
                        <div class="location-info">
                            <i class="fa-solid fa-location-dot"></i> <a href="https://www.google.com/maps/search/?api=1&query=<?php echo urlencode($match['location']); ?>" target="_blank" class="location-link"><?php echo htmlspecialchars($match['location']); ?></a>
                        </div>
                        <?php else: ?>
                            <div class="location-info location-info-empty">&nbsp;</div>
                        <?php endif; ?>


                    </div>

                    <?php
                    $attendance = $allAttendance[$match['id']] ?? [];
                    $counts = ['yes' => 0, 'no' => 0, 'maybe' => 0, 'none' => 0];
                    foreach ($attendance as $a) { $counts[$a['status']]++; }
                    ?>

                    <?php
                    $isMatchPlayerForThis = in_array($match['team_id'], $matchPlayerTeamIds);
                    ?>
                    <div class="vote-buttons">
                        <?php
                        $voteTargets = [];
                        $playerInMatchTeam = false;
                        if (!empty($playerTeams)) {
                            $playerTeamIds = array_column($playerTeams, 'id');
                            if (in_array($match['team_id'], $playerTeamIds)) {
                                $playerInMatchTeam = true;
                            }
                        }
                        if ($playerInMatchTeam && $isMatchPlayerForThis): ?>
                            <?php 
                            // Erlaubte Zielspieler (inkl. man selbst) für dieses Event ermitteln
                            $voteTargets = [];
                            foreach ($attendance as $a) {
                                if (canVoteForWithData($voterData, $a['player_id'])) {
                                    $voteTargets[] = $a;
                                }
                            }
                            ?>
                            <?php
                            $voteTargetsForJs = array_map(function($t) {
                                return ['id' => $t['player_id'], 'name' => $t['name']];
                            }, $voteTargets);
                            ?>
                            <form action="action.php" method="POST" class="vote-form" data-vote-targets='<?php echo htmlspecialchars(json_encode($voteTargetsForJs), ENT_QUOTES, 'UTF-8'); ?>' data-default-player-id="<?php echo $player_id; ?>" onsubmit="handleVote(event)">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="vote">
                                <input type="hidden" name="event_type" value="match">
                                <input type="hidden" name="event_id" value="<?php echo $match['id']; ?>">
                                <input type="hidden" name="target_player_id" value="<?php echo $player_id; ?>">
                                <?php $isActive = ($myAttendance['match'][$match['id']] ?? null) === 'yes'; ?>
                                <button type="submit" name="status" value="yes" title="Zusage" aria-label="Zusage" aria-pressed="<?php echo $isActive ? 'true' : 'false'; ?>" class="<?php echo $isActive ? 'active' : ''; ?>"><i class="fa-solid fa-thumbs-up" aria-hidden="true"></i> <span class="count"><?php echo $counts['yes']; ?></span></button>
                                <?php $isActive = ($myAttendance['match'][$match['id']] ?? null) === 'maybe'; ?>
                                <button type="submit" name="status" value="maybe" title="Vielleicht" aria-label="Vielleicht" aria-pressed="<?php echo $isActive ? 'true' : 'false'; ?>" class="<?php echo $isActive ? 'active' : ''; ?>"><i class="fa-solid fa-question" aria-hidden="true"></i> <span class="count"><?php echo $counts['maybe']; ?></span></button>
                                <?php $isActive = ($myAttendance['match'][$match['id']] ?? null) === 'no'; ?>
                                <button type="submit" name="status" value="no" title="Absage" aria-label="Absage" aria-pressed="<?php echo $isActive ? 'true' : 'false'; ?>" class="<?php echo $isActive ? 'active' : ''; ?>"><i class="fa-solid fa-thumbs-down" aria-hidden="true"></i> <span class="count"><?php echo $counts['no']; ?></span></button>
                            </form>
                        <?php endif; ?>
                        <?php if ($isMatchPlayerForThis): ?>
                        <?php
                        $attendanceVoteContext = null;
                        if ($playerInMatchTeam && !empty($voteTargets)) {
                            $attendanceVoteContext = [
                                'voteTargetIds' => array_map(fn($t) => $t['player_id'], $voteTargets),
                                'eventType' => 'match',
                                'eventId' => $match['id'],
                                'occurrenceDate' => '',
                                'defaultPlayerId' => $player_id
                            ];
                        }
                        ?>
                        <?php
                        $attendanceTitle = $match['opponent'] . ' (' . ($match['is_home_game'] ? 'Heim' : 'Auswärts') . ') '
                            . $days[date('w', strtotime($match['match_date']))] . ' ' . date('d.m.Y', strtotime($match['match_date']));
                        ?>
                        <button type="button" class="btn-attendance" title="Teilnehmerliste" aria-label="Teilnehmerliste: <?php echo htmlspecialchars($attendanceTitle); ?>"
                                data-attendance-title="<?php echo htmlspecialchars($attendanceTitle); ?>"
                                data-attendance="<?php echo jsAttr($attendance); ?>"
                                <?php if ($attendanceVoteContext): ?>data-vote-context="<?php echo jsAttr($attendanceVoteContext); ?>"<?php endif; ?>><i class="fa-solid fa-users" aria-hidden="true"></i></button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<?php include './includes/footer.php'; ?>
