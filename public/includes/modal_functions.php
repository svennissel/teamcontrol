<?php

function renderAttendanceModal() {
    ?>
    <dialog id="attendanceModal" class="modal" aria-labelledby="attendanceModalTitle">
        <div class="modal-content">
            <button type="button" class="close" onclick="closeModal('attendanceModal')" aria-label="Schließen">&times;</button>
            <h2 id="attendanceModalTitle">Teilnehmerliste</h2>
            <div id="attendanceContent">
                <div class="attendance-group">
                    <h4><i class="fa-solid fa-thumbs-up" aria-hidden="true"></i> Zugesagt</h4>
                    <ul id="list-yes"></ul>
                </div>
                <div class="attendance-group">
                    <h4><i class="fa-solid fa-question" aria-hidden="true"></i> Vielleicht</h4>
                    <ul id="list-maybe"></ul>
                </div>
                <div class="attendance-group">
                    <h4><i class="fa-solid fa-thumbs-down" aria-hidden="true"></i> Abgesagt</h4>
                    <ul id="list-no"></ul>
                </div>
                <div class="attendance-group">
                    <h4><span aria-hidden="true">⚪</span> Noch offen</h4>
                    <ul id="list-none"></ul>
                </div>
            </div>
        </div>
    </dialog>
    <?php
}

function renderAddMatchModal($teams) {
    ?>
    <dialog id="addMatchModal" class="modal" aria-labelledby="addMatchModalTitle">
        <div class="modal-content">
            <button type="button" class="close" onclick="closeModal('addMatchModal')" aria-label="Schließen">&times;</button>
            <h2 id="addMatchModalTitle">Neues Spiel</h2>
            <form action="action.php" method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="add_match">
                <div class="form-row">
                    <div>
                        <label for="addMatchModal_match_date">Datum:</label>
                        <input id="addMatchModal_match_date" type="date" name="match_date" required>
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="addMatchModal_start_time">Startzeit:</label>
                        <input id="addMatchModal_start_time" type="time" name="start_time" required>
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="addMatchModal_meeting_time">Treffen:</label>
                        <input id="addMatchModal_meeting_time" type="time" name="meeting_time">
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="addMatchModal_opponent">Gegner:</label>
                        <input id="addMatchModal_opponent" type="text" name="opponent" required>
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="add_match_is_home">Heimspiel:</label>
                        <input type="checkbox" name="is_home_game" id="add_match_is_home">
                    </div>
                </div>
                <div class="form-row">
                    <div id="add_location_container">
                        <label for="addMatchModal_location">Anschrift:</label>
                        <input id="addMatchModal_location" type="text" name="location" placeholder="Straße, PLZ Ort">
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="addMatchModal_team_id">Mannschaft:</label>
                        <select id="addMatchModal_team_id" name="team_id" required>
                            <option value="">-- Mannschaft wählen --</option>
                            <?php foreach ($teams as $team): ?>
                                <option value="<?php echo $team['id']; ?>"><?php echo htmlspecialchars($team['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn-confirm-ok">Anlegen</button>
            </form>
        </div>
    </dialog>
    <?php
}

function renderEditMatchModal($teams) {
    ?>
    <dialog id="editMatchModal" class="modal" aria-labelledby="editMatchModalTitle">
        <div class="modal-content">
            <button type="button" class="close" onclick="closeModal('editMatchModal')" aria-label="Schließen">&times;</button>
            <h2 id="editMatchModalTitle">Spiel bearbeiten</h2>
            <form action="action.php" method="POST" id="editMatchForm">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="edit_match">
                <input type="hidden" name="match_id" id="edit_match_id">
                <div class="form-row">
                    <div>
                        <label for="edit_match_date">Datum:</label>
                        <input type="date" name="match_date" id="edit_match_date" required>
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="edit_match_start_time">Startzeit:</label>
                        <input type="time" name="start_time" id="edit_match_start_time" required>
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="edit_match_meeting_time">Treffen:</label>
                        <input type="time" name="meeting_time" id="edit_match_meeting_time">
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="edit_match_opponent">Gegner:</label>
                        <input type="text" name="opponent" id="edit_match_opponent" required>
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="edit_match_is_home">Heimspiel:</label>
                        <input type="checkbox" name="is_home_game" id="edit_match_is_home">
                    </div>
                </div>
                <div class="form-row">
                    <div id="edit_location_container">
                        <label for="edit_match_location">Anschrift (für Auswärtsspiele):</label>
                        <input type="text" name="location" id="edit_match_location" placeholder="Straße, PLZ Ort">
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="edit_match_team_id">Mannschaft:</label>
                        <select name="team_id" id="edit_match_team_id" required>
                            <option value="">-- Mannschaft wählen --</option>
                            <?php foreach ($teams as $team): ?>
                                <option value="<?php echo $team['id']; ?>"><?php echo htmlspecialchars($team['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn-confirm-ok">Speichern</button>
            </form>
        </div>
    </dialog>
    <?php
}

/** Formular für Admin → Spiele importieren (Vorschau und Import per JavaScript in footer.php). */
function renderIcsImportForm($teams) {
    ?>
    <section class="admin-panel" aria-labelledby="importMatchTitle">
        <h2 id="importMatchTitle">Spiele aus iCalendar importieren</h2>
        <p class="admin-intro">Viele Verbände bieten den Spielplan als Kalender-Link (ICS bzw. webcal) an. Füge den Link ein, prüfe die Vorschau und übernimm die gewünschten Spiele. Vergangene Spiele werden nicht angezeigt.</p>
        <form id="importMatchForm" action="action.php" method="POST">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="import_ics_matches">
            <div class="form-row">
                <div>
                    <label for="import_ics_url">ICS-URL:</label>
                    <input type="url" name="ics_url" id="import_ics_url" placeholder="https://.../spielplan.ics" required>
                </div>
            </div>
            <div class="form-row">
                <div>
                    <label for="import_team_id">Mannschaft:</label>
                    <select name="team_id" id="import_team_id" required>
                        <option value="">-- Mannschaft wählen --</option>
                        <?php foreach ($teams as $team): ?>
                            <option value="<?php echo $team['id']; ?>"><?php echo htmlspecialchars($team['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div>
                    <button type="button" id="loadIcsPreviewBtn" class="btn-confirm-ok">Vorschau laden</button>
                </div>
            </div>

            <div id="icsPreviewMessage" class="ics-preview-message" style="display:none"></div>
            <div id="icsPreviewContainer" class="ics-preview-container" style="display:none"></div>

            <button type="submit" id="submitIcsImportBtn" class="btn-confirm-ok" style="display:none">Importieren</button>
        </form>
    </section>
    <?php
}

function renderAddTrainingModal($teams) {
    ?>
    <dialog id="addTrainingModal" class="modal" aria-labelledby="addTrainingModalTitle">
        <div class="modal-content">
            <button type="button" class="close" onclick="closeModal('addTrainingModal')" aria-label="Schließen">&times;</button>
            <h2 id="addTrainingModalTitle">Neues Training</h2>
            <form action="action.php" method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="add_training">
                
                <div class="modal-section">
                    <label class="training-type-label">
                        <input type="radio" name="training_type" value="single" checked onclick="toggleTrainingType('single')"> Einmalig
                    </label>
                    <label class="training-type-label">
                        <input type="radio" name="training_type" value="weekly" onclick="toggleTrainingType('weekly')"> Wöchentlich
                    </label>
                </div>
                
                <div id="single_training_fields">
                    <div class="form-row">
                        <div>
                            <label for="addTrainingModal_training_date">Datum:</label>
                            <input id="addTrainingModal_training_date" type="date" name="training_date" required>
                        </div>
                    </div>
                </div>

                <div id="weekly_training_fields" class="weekly-fields">
                    <div class="form-row">
                        <div>
                            <label for="addTrainingModal_day_of_week">Wochentag:</label>
                            <select id="addTrainingModal_day_of_week" name="day_of_week">
                                <option value="1">Montag</option>
                                <option value="2">Dienstag</option>
                                <option value="3">Mittwoch</option>
                                <option value="4">Donnerstag</option>
                                <option value="5">Freitag</option>
                                <option value="6">Samstag</option>
                                <option value="0">Sonntag</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div>
                            <label for="addTrainingModal_start_date">Startdatum:</label>
                            <input id="addTrainingModal_start_date" type="date" name="start_date" value="<?php echo date('Y-m-d'); ?>">
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div>
                        <label for="addTrainingModal_training_time">Uhrzeit:</label>
                        <input id="addTrainingModal_training_time" type="time" name="training_time" required>
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="addTrainingModal_team_ids">Mannschaften:</label>
                        <select id="addTrainingModal_team_ids" name="team_ids[]" multiple required>
                            <?php foreach ($teams as $team): ?>
                                <option value="<?php echo $team['id']; ?>"><?php echo htmlspecialchars($team['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn-confirm-ok">Anlegen</button>
            </form>
        </div>
    </dialog>
    <?php
}

function renderEditTrainingModal($teams) {
    ?>
    <dialog id="editTrainingModal" class="modal" aria-labelledby="editTrainingModalTitle">
        <div class="modal-content">
            <button type="button" class="close" onclick="closeModal('editTrainingModal')" aria-label="Schließen">&times;</button>
            <h2 id="editTrainingModalTitle">Training bearbeiten</h2>
            <form action="action.php" method="POST" id="editTrainingForm">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="edit_training">
                <input type="hidden" name="training_id" id="edit_training_id">
                <input type="hidden" name="edit_mode" id="edit_training_mode" value="single">
                <input type="hidden" name="occurrence_date" id="edit_training_occurrence_date" value="">

                <div id="edit_training_series_choice" class="modal-section" style="display:none;">
                    <label class="training-type-label">
                        <input type="radio" name="edit_scope" value="single_occurrence" checked onclick="toggleEditTrainingScope('single_occurrence')"> Nur diesen Termin
                    </label>
                    <label class="training-type-label">
                        <input type="radio" name="edit_scope" value="series" onclick="toggleEditTrainingScope('series')"> Gesamte Serie
                    </label>
                </div>

                <div id="edit_training_single_fields">
                    <div class="form-row">
                        <div>
                            <label for="edit_training_date">Datum:</label>
                            <input type="date" name="training_date" id="edit_training_date" required>
                        </div>
                    </div>
                </div>

                <div id="edit_training_series_fields" style="display:none;">
                    <div class="form-row">
                        <div>
                            <label for="edit_training_day_of_week">Wochentag:</label>
                            <select name="day_of_week" id="edit_training_day_of_week">
                                <option value="1">Montag</option>
                                <option value="2">Dienstag</option>
                                <option value="3">Mittwoch</option>
                                <option value="4">Donnerstag</option>
                                <option value="5">Freitag</option>
                                <option value="6">Samstag</option>
                                <option value="0">Sonntag</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div>
                        <label for="edit_training_time">Uhrzeit:</label>
                        <input type="time" name="training_time" id="edit_training_time" required>
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="edit_training_team_ids">Mannschaften:</label>
                        <select name="team_ids[]" id="edit_training_team_ids" multiple required>
                            <?php foreach ($teams as $team): ?>
                                <option value="<?php echo $team['id']; ?>"><?php echo htmlspecialchars($team['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn-confirm-ok">Speichern</button>
            </form>
        </div>
    </dialog>
    <?php
}

/**
 * Spieler für „Darf abstimmen für“: Vereinsadmins alle, Mannschaftsadmins nur Mitglieder ihrer Mannschaften.
 */
function voterPermissionCandidates(int $player_id, bool $isClubAdmin): array {
    $players = getAllPlayers();
    if ($isClubAdmin) {
        return $players;
    }
    $memberIds = [];
    foreach (getAdminTeams($player_id) as $team) {
        foreach (getTeamPlayers($team['id']) as $member) {
            $memberIds[(int)$member['id']] = true;
        }
    }
    return array_values(array_filter($players, fn($p) => isset($memberIds[(int)$p['id']])));
}

function renderAddPlayerModal($teams, $player_id) {
    $isClubAdmin = isClubAdmin();
    $all_other_players = voterPermissionCandidates((int)$player_id, $isClubAdmin);
    ?>
    <dialog id="addPlayerModal" class="modal" aria-labelledby="addPlayerModalTitle">
        <div class="modal-content">
            <button type="button" class="close" onclick="closeModal('addPlayerModal')" aria-label="Schließen">&times;</button>
            <h2 id="addPlayerModalTitle">Neuer Spieler</h2>
            <form action="action.php" method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="add_player">
                <div class="form-row">
                    <div>
                        <label for="addPlayerModal_name">Name:</label>
                        <input id="addPlayerModal_name" type="text" name="name" required>
                    </div>
                </div>
                <?php if ($isClubAdmin || isAnyTeamAdmin($player_id)): ?>
                    <div class="form-row">
                        <div>
                            <label for="addPlayerModal_is_club_admin">Vereinsadmin:</label>
                            <input id="addPlayerModal_is_club_admin" type="checkbox" name="is_club_admin" <?php echo !$isClubAdmin? 'disabled' : ''; ?>>
                        </div>
                    </div>
                <?php endif; ?>
                <div class="form-row">
                    <div>
                        <span class="form-label" id="addPlayerTeamsLabel">Mannschaften:</span>
                        <div class="team-roles-list" role="group" aria-labelledby="addPlayerTeamsLabel">
                            <?php
                            $selectable_teams = $isClubAdmin ? $teams : getAdminTeams($player_id);
                            foreach ($selectable_teams as $team): ?>
                                <div class="team-role-item">
                                    <span class="team-role-name"><?php echo htmlspecialchars($team['name']); ?></span>
                                    <label><input type="checkbox" name="team_training[<?php echo $team['id']; ?>]" value="1"> Mitglied (Training)</label>
                                    <label><input type="checkbox" name="team_viewer[<?php echo $team['id']; ?>]" value="1"> Spiele anzeigen</label>
                                    <label><input type="checkbox" name="team_player[<?php echo $team['id']; ?>]" value="1"> Spiele abstimmen</label>
                                    <label><input type="checkbox" name="team_admin[<?php echo $team['id']; ?>]" value="1"> Admin</label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="add_player_voter_permissions">Darf abstimmen für:</label>
                        <select name="voter_permission_player_ids[]" id="add_player_voter_permissions" multiple>
                            <?php 
                            foreach ($all_other_players as $other_player): ?>
                                <option value="<?php echo $other_player['id']; ?>"><?php echo htmlspecialchars($other_player['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn-confirm-ok">Anlegen</button>
            </form>
        </div>
    </dialog>
    <?php
}

function renderEditPlayerModal($teams, $player_id) {
    $all_other_players = voterPermissionCandidates((int)$player_id, isClubAdmin());
    ?>
    <dialog id="editPlayerModal" class="modal" aria-labelledby="editPlayerModalTitle">
        <div class="modal-content">
            <button type="button" class="close" onclick="closeModal('editPlayerModal')" aria-label="Schließen">&times;</button>
            <h2 id="editPlayerModalTitle">Spieler bearbeiten</h2>
            <form action="action.php" method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="edit_player">
                <input type="hidden" name="player_id" id="edit_player_id">
                <div class="form-row">
                    <div>
                        <label for="edit_player_name">Name:</label>
                        <input type="text" name="name" id="edit_player_name" required>
                    </div>
                </div>
                <?php if (isClubAdmin()): ?>
                <div class="form-row">
                    <div>
                        <label for="edit_player_is_club_admin">Vereinsadmin:</label>
                        <input type="checkbox" name="is_club_admin" id="edit_player_is_club_admin">
                    </div>
                </div>
                <?php endif; ?>
                <div class="form-row">
                    <div>
                        <span class="form-label" id="editPlayerTeamsLabel">Mannschaften:</span>
                        <div class="team-roles-list" id="edit_player_team_roles" role="group" aria-labelledby="editPlayerTeamsLabel">
                            <?php
                            $selectable_teams = isClubAdmin() ? $teams : getAdminTeams($player_id);
                            foreach ($selectable_teams as $team): ?>
                                <div class="team-role-item" data-team-id="<?php echo $team['id']; ?>">
                                    <span class="team-role-name"><?php echo htmlspecialchars($team['name']); ?></span>
                                    <label><input type="checkbox" name="team_training[<?php echo $team['id']; ?>]" value="1" class="team-training-cb"> Mitglied (Training)</label>
                                    <label><input type="checkbox" name="team_viewer[<?php echo $team['id']; ?>]" value="1" class="team-viewer-cb"> Spiele anzeigen</label>
                                    <label><input type="checkbox" name="team_player[<?php echo $team['id']; ?>]" value="1" class="team-player-cb"> Spiele abstimmen</label>
                                    <label><input type="checkbox" name="team_admin[<?php echo $team['id']; ?>]" value="1" class="team-admin-cb"> Admin</label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="edit_player_voter_permissions">Darf abstimmen für:</label>
                        <select name="voter_permission_player_ids[]" id="edit_player_voter_permissions" multiple>
                            <?php 
                            foreach ($all_other_players as $other_player): ?>
                                <option value="<?php echo $other_player['id']; ?>"><?php echo htmlspecialchars($other_player['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <button type="submit" class="btn-confirm-ok">Speichern</button>
            </form>
        </div>
    </dialog>
    <?php
}

function renderAddTeamModal() {
    ?>
    <dialog id="addTeamModal" class="modal" aria-labelledby="addTeamModalTitle">
        <div class="modal-content">
            <button type="button" class="close" onclick="closeModal('addTeamModal')" aria-label="Schließen">&times;</button>
            <h2 id="addTeamModalTitle">Neue Mannschaft</h2>
            <form action="action.php" method="POST" enctype="multipart/form-data">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="add_team">
                <div class="form-row">
                    <div>
                        <label for="addTeamModal_name">Name:</label>
                        <input id="addTeamModal_name" type="text" name="name" required>
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="addTeamModal_logo">Logo:</label>
                        <input id="addTeamModal_logo" type="file" name="logo" accept="image/*">
                    </div>
                </div>
                <button type="submit" class="btn-confirm-ok">Anlegen</button>
            </form>
        </div>
    </dialog>
    <?php
}

function renderConfirmModal() {
    ?>
    <dialog id="confirmModal" class="modal" aria-labelledby="confirmModalTitle">
        <div class="modal-content confirm-modal-content">
            <h2 id="confirmModalTitle">Bestätigung</h2>
            <p id="confirmModalMessage"></p>
            <div class="confirm-modal-buttons" id="confirmModalButtons">
                <button type="button" class="btn-confirm-cancel" onclick="closeConfirmModal()">Abbrechen</button>
                <button type="button" class="btn-confirm-ok" id="confirmModalOk">Löschen</button>
            </div>
            <div class="confirm-modal-buttons" id="confirmModalSeriesButtons" style="display:none;">
                <button type="button" class="btn-confirm-cancel" onclick="closeConfirmModal()">Abbrechen</button>
                <button type="button" class="btn-confirm-ok" id="confirmModalDeleteSingle">Nur diesen Termin</button>
                <button type="button" class="btn-confirm-ok" id="confirmModalDeleteSeries">Gesamte Serie</button>
            </div>
        </div>
    </dialog>
    <?php
}

function renderEditTeamModal() {
    ?>
    <dialog id="editTeamModal" class="modal" aria-labelledby="editTeamModalTitle">
        <div class="modal-content">
            <button type="button" class="close" onclick="closeModal('editTeamModal')" aria-label="Schließen">&times;</button>
            <h2 id="editTeamModalTitle">Mannschaft bearbeiten</h2>
            <form action="action.php" method="POST" enctype="multipart/form-data">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="edit_team">
                <input type="hidden" name="team_id" id="edit_team_id">
                <div class="form-row">
                    <div>
                        <label for="edit_team_name">Name:</label>
                        <input type="text" name="name" id="edit_team_name" required>
                    </div>
                </div>
                <div class="form-row">
                    <div>
                        <label for="editTeamModal_logo">Logo (optional):</label>
                        <input id="editTeamModal_logo" type="file" name="logo" accept="image/*">
                    </div>
                </div>
                <button type="submit" class="btn-confirm-ok">Speichern</button>
            </form>
        </div>
    </dialog>
    <?php
}
