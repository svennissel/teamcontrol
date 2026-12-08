<?php
$title = "Training";
require_once './includes/header.php';

$player = getLoggedInPlayer();
if (!$player) {
    header('Location: login.php?redirect=' . urlencode(basename($_SERVER['REQUEST_URI'])));
    exit;
}
$player_id = $player['id'];
$isClubAdmin = $player['is_club_admin'];

$playerTeams = getPlayerTeams($player_id);
$teams = getTeams($player_id, $isClubAdmin);
$trainings = getTrainings($player_id);
$myAttendance = getPlayerAttendance($player_id);

// Batch: Alle Attendance-Daten und Voter-Daten vorladen
$allTrainingAttendance = getAttendanceBatchForTrainings($trainings);
$voterData = loadVoterData($player_id);

// Teams sammeln, die in den Trainings vorkommen
$displayedTeamIds = [];
foreach ($trainings as $t) {
    if (!empty($t['teams'])) {
        foreach ($t['teams'] as $tid) {
            $displayedTeamIds[] = $tid;
        }
    }
}
$displayedTeamIds = array_unique($displayedTeamIds);

$displayedTeams = [];
if (count($displayedTeamIds) > 1) {
    foreach ($displayedTeamIds as $tid) {
        foreach ($teams as $t) {
            if ($t['id'] == $tid) {
                $displayedTeams[] = $t;
                break;
            }
        }
    }
}

printHeader($player, $playerTeams, "trainings");
?>

<div id="training" class="tab-content active">
    <section>
        <?php if (!empty($displayedTeams)): ?>
            <div class="filter-container">
                <button class="filter-btn active" aria-pressed="true" onclick="filterEvents('all', this)">Alle</button>
                <?php foreach ($displayedTeams as $t): ?>
                    <button class="filter-btn" aria-pressed="false" onclick="filterEvents('team-<?php echo $t['id']; ?>', this)"><?php echo htmlspecialchars($t['name']); ?></button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="events">
            <?php foreach ($trainings as $training): ?>
                <?php
                $teamClasses = '';
                if (!empty($training['teams'])) {
                    foreach ($training['teams'] as $tid) {
                        $teamClasses .= ' team-' . $tid;
                    }
                }
                ?>
                <?php
                $occurrenceDate = $training['occurrence_date'] ?? null;
                $attendanceKey = $occurrenceDate ? $training['id'] . '_' . $occurrenceDate : $training['id'];
                $canEditTraining = $isClubAdmin;
                if (!$canEditTraining && isAnyTeamAdmin($player_id)) {
                    foreach ($training['teams'] as $tid) {
                        if (isTeamAdmin($tid, $player_id)) {
                            $canEditTraining = true;
                            break;
                        }
                    }
                }
                ?>
                <div class="event-card<?php echo $teamClasses; ?>">
                    <div class="card-header">
                        <h3>
                            <?php if (!empty($training['teams'])): ?>
                                <?php
                                $teamNames = [];
                                foreach ($training['teams'] as $tid) {
                                    foreach ($teams as $t) {
                                        if ($t['id'] == $tid) $teamNames[] = htmlspecialchars($t['name']);
                                    }
                                }
                                echo implode(', ', $teamNames);
                                ?>
                            <?php endif; ?>
                        </h3>
                        <?php if ($canEditTraining): ?>
                        <div class="club-admin-actions">
                            <button class="edit-btn" onclick="editTraining(<?php echo jsAttr($training); ?>)" title="Training bearbeiten" aria-label="Training am <?php echo date('d.m.Y', strtotime($training['training_date'])); ?> bearbeiten"><i class="fa-solid fa-pen"></i></button>
                            <form action="action.php" method="POST" class="inline-form" onsubmit="confirmDeleteTraining(event, <?php echo !empty($training['is_weekly']) ? 'true' : 'false'; ?>)">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="delete_training">
                                <input type="hidden" name="training_id" value="<?php echo $training['id']; ?>">
                                <input type="hidden" name="delete_mode" value="single">
                                <input type="hidden" name="occurrence_date" value="<?php echo htmlspecialchars($training['occurrence_date'] ?? ''); ?>">
                                <button type="submit" class="delete-btn" title="Training löschen" aria-label="Training am <?php echo date('d.m.Y', strtotime($training['training_date'])); ?> löschen"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="card-subtitle">

                    </div>
                    <div class="card-details">

                        <div class="time-tiles">
                        <span class="event-date-inline">
                            <?php
                            $days = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
                            $timestamp = strtotime($training['training_date']);
                            echo $days[date('w', $timestamp)] . ' ' . date('d.m.y', $timestamp);
                            ?>
                        </span>
                            <div class="time-tile">
                                <span class="label">Beginn</span>
                                <span class="time"><?php echo substr($training['training_time'], 0, 5); ?></span>
                            </div>
                        </div>
                    </div>

                    <?php
                    $trainingAttKey = $occurrenceDate ? $training['id'] . '_' . $occurrenceDate : (string) $training['id'];
                    $attendance = $allTrainingAttendance[$trainingAttKey] ?? [];
                    $counts = ['yes' => 0, 'no' => 0, 'maybe' => 0, 'none' => 0];
                    foreach ($attendance as $a) { $counts[$a['status']]++; }
                    ?>

                    <div class="vote-buttons">
                        <?php
                        $voteTargets = [];
                        $playerInTrainingTeam = false;
                        if (!empty($playerTeams) && !empty($training['teams'])) {
                            $playerTeamIds = array_column($playerTeams, 'id');
                            foreach ($training['teams'] as $ttid) {
                                if (in_array($ttid, $playerTeamIds)) {
                                    $playerInTrainingTeam = true;
                                    break;
                                }
                            }
                        }
                        if ($playerInTrainingTeam): ?>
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
                                <input type="hidden" name="event_type" value="training">
                                <input type="hidden" name="event_id" value="<?php echo $training['id']; ?>">
                                <input type="hidden" name="target_player_id" value="<?php echo $player_id; ?>">
                                <input type="hidden" name="occurrence_date" value="<?php echo htmlspecialchars($occurrenceDate ?? ''); ?>">
                                <?php $isActive = ($myAttendance['training'][$attendanceKey] ?? null) === 'yes'; ?>
                                <button type="submit" name="status" value="yes" title="Zusage" aria-label="Zusage" aria-pressed="<?php echo $isActive ? 'true' : 'false'; ?>" class="<?php echo $isActive ? 'active' : ''; ?>"><i class="fa-solid fa-thumbs-up" aria-hidden="true"></i> <span class="count"><?php echo $counts['yes']; ?></span></button>
                                <?php $isActive = ($myAttendance['training'][$attendanceKey] ?? null) === 'maybe'; ?>
                                <button type="submit" name="status" value="maybe" title="Vielleicht" aria-label="Vielleicht" aria-pressed="<?php echo $isActive ? 'true' : 'false'; ?>" class="<?php echo $isActive ? 'active' : ''; ?>"><i class="fa-solid fa-question" aria-hidden="true"></i> <span class="count"><?php echo $counts['maybe']; ?></span></button>
                                <?php $isActive = ($myAttendance['training'][$attendanceKey] ?? null) === 'no'; ?>
                                <button type="submit" name="status" value="no" title="Absage" aria-label="Absage" aria-pressed="<?php echo $isActive ? 'true' : 'false'; ?>" class="<?php echo $isActive ? 'active' : ''; ?>"><i class="fa-solid fa-thumbs-down" aria-hidden="true"></i> <span class="count"><?php echo $counts['no']; ?></span></button>
                            </form>
                        <?php endif; ?>
                        <?php
                        $attendanceVoteContext = null;
                        if ($playerInTrainingTeam && !empty($voteTargets)) {
                            $attendanceVoteContext = [
                                'voteTargetIds' => array_map(fn($t) => $t['player_id'], $voteTargets),
                                'eventType' => 'training',
                                'eventId' => $training['id'],
                                'occurrenceDate' => $occurrenceDate ?? '',
                                'defaultPlayerId' => $player_id
                            ];
                        }
                        ?>
                        <?php
                        $attendanceTitle = 'Training ' . $days[date('w', strtotime($training['training_date']))] . ' ' . date('d.m.Y', strtotime($training['training_date']));
                        ?>
                        <button type="button" class="btn-attendance" title="Teilnehmerliste" aria-label="Teilnehmerliste: <?php echo htmlspecialchars($attendanceTitle); ?>"
                                data-attendance-title="<?php echo htmlspecialchars($attendanceTitle); ?>"
                                data-attendance="<?php echo jsAttr($attendance); ?>"
                                <?php if ($attendanceVoteContext): ?>data-vote-context="<?php echo jsAttr($attendanceVoteContext); ?>"<?php endif; ?>><i class="fa-solid fa-users" aria-hidden="true"></i></button>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
</div>

<?php include './includes/footer.php'; ?>
