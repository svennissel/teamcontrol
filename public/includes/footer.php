    </main>
    
    <?php 
    require_once __DIR__ . '/modal_functions.php';
    
    renderAttendanceModal();
    renderConfirmModal();

    $isClubAdmin = isClubAdmin();
    if ($isClubAdmin || isAnyTeamAdmin($player_id ?? 0)) {
        renderAddPlayerModal($teams ?? [], $player_id ?? 0);
        renderEditPlayerModal($teams ?? [], $player_id ?? 0);
        renderAddMatchModal($teams ?? []);
        renderAddTrainingModal($teams ?? []);
        renderEditMatchModal($teams ?? []);
        renderEditTrainingModal($teams ?? []);
    }
    
    if ($isClubAdmin) {
        renderAddTeamModal();
        renderEditTeamModal();
    }
    ?>

    <div id="voteTargetMenu" class="vote-target-menu" aria-hidden="true"></div>

    <dialog id="qrCodeModal" class="modal" aria-labelledby="qrCodeTitle">
        <div class="modal-content" style="text-align:center;">
            <button type="button" class="close" onclick="closeModal('qrCodeModal')" aria-label="Schließen">&times;</button>
            <h2 id="qrCodeTitle">QR-Code</h2>
            <div id="qrCodeContainer" style="display:flex;justify-content:center;"></div>
        </div>
    </dialog>

    <script src="<?= assetUrl('js/qrcode.min.js') ?>"></script>
    <script>
        const csrfToken = <?php echo json_encode(generateCsrfToken()); ?>;
        const playerHash = localStorage.getItem('playerHash') || '';

        // --- Meldungen -----------------------------------------------------------------------------
        // Kurze Meldung unten auf der Seite (role="status"). Liegt ein Dialog offen, erscheint sie darin,
        // weil der Rest der Seite dann verdeckt ist.
        function showToast(message, type = 'success') {
            let container = document.getElementById('toastContainer');
            const openDialog = document.querySelector('dialog[open]');
            if (openDialog) {
                container = openDialog.querySelector('.toast-container') || openDialog.appendChild(Object.assign(
                    document.createElement('div'), { className: 'toast-container', role: 'status' }));
                container.setAttribute('aria-live', 'polite');
            }
            if (!container) return;
            const toast = document.createElement('div');
            toast.className = 'toast toast-' + (type === 'error' ? 'error' : 'success');
            toast.textContent = message;
            container.appendChild(toast);
            scheduleToastRemoval(toast);
        }

        function scheduleToastRemoval(toast) {
            const remove = () => toast.remove();
            toast.addEventListener('click', remove);
            setTimeout(remove, toast.classList.contains('toast-error') ? 8000 : 4000);
        }
        document.querySelectorAll('#toastContainer .toast').forEach(scheduleToastRemoval);

        // Schickt eine Aktion per AJAX an action.php. Liefert die JSON-Antwort oder wirft einen Fehler mit
        // verständlicher Meldung. Ist die Anmeldung abgelaufen, geht es zur Login-Seite.
        async function postAction(body) {
            let response;
            try {
                response = await fetch('action.php', {
                    method: 'POST',
                    body: body,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
            } catch (error) {
                throw new Error('Keine Verbindung zum Server. Bitte prüfe deine Internetverbindung.');
            }
            if (response.status === 401) {
                window.location.href = 'login.php';
                throw new Error('Bitte melde dich erneut an.');
            }
            let data = null;
            try {
                data = await response.json();
            } catch (error) {
                data = null;
            }
            if (!response.ok || !data) {
                throw new Error('Das hat nicht geklappt. Bitte lade die Seite neu und versuche es noch einmal.');
            }
            if (data.success === false) {
                throw new Error(data.error || 'Das hat nicht geklappt.');
            }
            return data;
        }

        // --- Dialoge ------------------------------------------------------------------------------
        // Native <dialog>: Fokus bleibt im Dialog, Escape schließt. Der Zurück-Knopf des Handys schließt
        // den Dialog statt die Seite zu verlassen (Eintrag in der Browser-History).
        function openModal(modalId, useHistory = true) {
            const modal = document.getElementById(modalId);
            if (!modal || modal.open) return;
            modal.showModal();
            if (useHistory) {
                history.pushState({ modalId: modalId }, "");
            }
        }

        function closeModal(modalId, fromHistory = false) {
            const modal = document.getElementById(modalId);
            if (!modal || !modal.open) return;
            modal.dataset.closedByHistory = fromHistory ? '1' : '';
            modal.close();
        }

        document.querySelectorAll('dialog.modal').forEach(modal => {
            modal.addEventListener('close', () => {
                const fromHistory = modal.dataset.closedByHistory === '1';
                modal.dataset.closedByHistory = '';
                if (!fromHistory && history.state && history.state.modalId === modal.id) {
                    history.back();
                }
            });
            // Klick neben den Inhalt (auf den abgedunkelten Hintergrund) schließt
            modal.addEventListener('click', event => {
                if (event.target === modal) closeModal(modal.id);
            });
        });

        window.onpopstate = function() {
            document.querySelectorAll('dialog.modal[open]').forEach(modal => closeModal(modal.id, true));
        };

        // --- Teilnehmerliste ------------------------------------------------------------------------
        // voteContext: { voteTargetIds: [id,...], eventType, eventId, occurrenceDate, defaultPlayerId } oder null
        let _currentAttendanceVoteContext = null;

        function showAttendance(attendance, title, voteContext) {
            _currentAttendanceVoteContext = voteContext || null;
            document.getElementById('attendanceModalTitle').innerText = title;
            const lists = {
                yes: document.getElementById('list-yes'),
                maybe: document.getElementById('list-maybe'),
                no: document.getElementById('list-no'),
                none: document.getElementById('list-none')
            };
            Object.values(lists).forEach(list => list.innerHTML = '');
            const voteTargetIds = voteContext ? voteContext.voteTargetIds : [];
            const defaultPlayerId = voteContext ? String(voteContext.defaultPlayerId) : null;
            attendance.forEach(entry => {
                const li = document.createElement('li');
                li.dataset.playerId = entry.player_id;
                const nameSpan = document.createElement('span');
                nameSpan.textContent = entry.name;
                li.appendChild(nameSpan);
                // Mini-Vote-Buttons für andere Spieler, für die man abstimmen darf
                if (voteTargetIds.includes(entry.player_id) || String(entry.player_id) === defaultPlayerId) {
                    const btnGroup = document.createElement('span');
                    btnGroup.className = 'attendance-vote-btns';
                    [{status: 'yes', icon: 'fa-thumbs-up', title: 'Zusage'}, {status: 'maybe', icon: 'fa-question', title: 'Vielleicht'}, {status: 'no', icon: 'fa-thumbs-down', title: 'Absage'}].forEach(v => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'attendance-vote-btn attendance-vote-' + v.status;
                        btn.title = v.title;
                        btn.setAttribute('aria-label', v.title + ' für ' + entry.name);
                        btn.innerHTML = '<i class="fa-solid ' + v.icon + '" aria-hidden="true"></i>';
                        btn.addEventListener('click', () => attendanceVote(entry.player_id, v.status, btnGroup));
                        btnGroup.appendChild(btn);
                    });
                    li.appendChild(btnGroup);
                }
                if (lists[entry.status]) lists[entry.status].appendChild(li);
            });
            Object.keys(lists).forEach(status => {
                if (lists[status].children.length === 0) {
                    const li = document.createElement('li');
                    li.textContent = 'Keine Einträge';
                    li.classList.add('empty-list');
                    lists[status].appendChild(li);
                }
            });
            openModal('attendanceModal');
        }

        // Teilnehmerliste öffnen: Daten stehen als JSON in data-attendance / data-vote-context
        document.addEventListener('click', function(event) {
            const btn = event.target.closest('.btn-attendance');
            if (!btn) return;
            const attendance = JSON.parse(btn.dataset.attendance || '[]');
            const context = btn.dataset.voteContext ? JSON.parse(btn.dataset.voteContext) : null;
            showAttendance(attendance, btn.dataset.attendanceTitle || 'Teilnehmerliste', context);
        });

        function setBusy(buttons, busy) {
            buttons.forEach(btn => {
                btn.disabled = busy;
                btn.setAttribute('aria-busy', busy ? 'true' : 'false');
            });
        }

        async function attendanceVote(playerId, status, btnGroup) {
            const ctx = _currentAttendanceVoteContext;
            if (!ctx) return;
            const formData = new FormData();
            formData.append('action', 'vote');
            formData.append('event_type', ctx.eventType);
            formData.append('event_id', ctx.eventId);
            formData.append('target_player_id', playerId);
            formData.append('status', status);
            formData.append('csrf_token', csrfToken);
            formData.append('hash', playerHash);
            if (ctx.occurrenceDate) formData.append('occurrence_date', ctx.occurrenceDate);
            const buttons = btnGroup ? btnGroup.querySelectorAll('button') : [];
            setBusy(buttons, true);
            try {
                const data = await postAction(formData);
                // Liste mit neuen Daten aktualisieren
                const title = document.getElementById('attendanceModalTitle').innerText;
                showAttendance(data.attendance, title, ctx);
                updateCardAttendanceButton(ctx, data, String(playerId) === String(ctx.defaultPlayerId) ? status : null);
            } catch (error) {
                showToast(error.message, 'error');
                setBusy(buttons, false);
            }
        }

        // Zähler, eigenen Status und die Daten der Teilnehmerliste auf der Karte aktualisieren
        function updateCardAttendanceButton(ctx, data, ownStatus) {
            document.querySelectorAll('.vote-form').forEach(form => {
                const eventIdInput = form.querySelector('input[name="event_id"]');
                const eventTypeInput = form.querySelector('input[name="event_type"]');
                const occurrenceDateInput = form.querySelector('input[name="occurrence_date"]');
                if (!eventIdInput || !eventTypeInput) return;
                const formOccurrence = occurrenceDateInput ? occurrenceDateInput.value : '';
                if (eventIdInput.value !== String(ctx.eventId) || eventTypeInput.value !== ctx.eventType
                    || formOccurrence !== (ctx.occurrenceDate || '')) return;
                updateVoteForm(form, data, ownStatus);
            });
        }

        function updateVoteForm(form, data, ownStatus) {
            form.querySelectorAll('button[type="submit"]').forEach(btn => {
                if (ownStatus) {
                    const active = btn.value === ownStatus;
                    btn.classList.toggle('active', active);
                    btn.setAttribute('aria-pressed', active ? 'true' : 'false');
                }
                const countSpan = btn.querySelector('.count');
                if (countSpan && data.counts && data.counts[btn.value] !== undefined) {
                    countSpan.textContent = data.counts[btn.value];
                }
            });
            const voteButtonsDiv = form.closest('.vote-buttons');
            const attendanceBtn = voteButtonsDiv ? voteButtonsDiv.querySelector('.btn-attendance') : null;
            if (attendanceBtn && data.attendance) {
                attendanceBtn.dataset.attendance = JSON.stringify(data.attendance);
            }
        }

        async function performVote(form, status) {
            const formData = new FormData(form);
            formData.append('status', status);
            if (!formData.has('csrf_token')) formData.append('csrf_token', csrfToken);
            if (!formData.has('hash')) formData.append('hash', playerHash);
            const targetInput = form.querySelector('input[name="target_player_id"]');
            const defaultPlayerId = form.dataset.defaultPlayerId;
            const votedForSelf = !targetInput || !defaultPlayerId || targetInput.value === defaultPlayerId;
            const buttons = form.querySelectorAll('button[type="submit"]');
            setBusy(buttons, true);
            try {
                const data = await postAction(formData);
                updateVoteForm(form, data, votedForSelf ? status : null);
                if (!votedForSelf) {
                    showToast('Abstimmung gespeichert.');
                }
            } catch (error) {
                showToast(error.message, 'error');
            } finally {
                setBusy(buttons, false);
                // Nach dem Abstimmen für jemand anderen wieder für sich selbst abstimmen
                if (targetInput && defaultPlayerId) {
                    targetInput.value = defaultPlayerId;
                }
            }
        }

        async function handleVote(event) {
            event.preventDefault();
            const form = event.currentTarget;
            const status = event.submitter ? event.submitter.value : null;
            if (!status) {
                return; // Ohne Status (Browser ohne event.submitter) können wir nichts tun
            }
            await performVote(form, status);
        }

        function getVoteTargets(form) {
            if (!form || !form.dataset.voteTargets) return [];
            try {
                const parsed = JSON.parse(form.dataset.voteTargets);
                return Array.isArray(parsed) ? parsed : [];
            } catch (e) {
                return [];
            }
        }

        function hideVoteTargetMenu() {
            const menu = document.getElementById('voteTargetMenu');
            if (!menu) return;
            menu.classList.remove('open');
            menu.setAttribute('aria-hidden', 'true');
            menu.innerHTML = '';
        }

        function showVoteTargetMenu(button, form, status) {
            const targets = getVoteTargets(form);
            if (targets.length <= 1) return;

            const menu = document.getElementById('voteTargetMenu');
            if (!menu) return;

            menu.innerHTML = '';
            const title = document.createElement('div');
            title.className = 'vote-target-menu-title';
            title.textContent = 'Für wen abstimmen?';
            menu.appendChild(title);

            const list = document.createElement('ul');
            list.className = 'vote-target-menu-list';
            targets.forEach(target => {
                const item = document.createElement('li');
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'vote-target-menu-item';
                btn.textContent = target.name;
                btn.addEventListener('click', () => {
                    const targetInput = form.querySelector('input[name="target_player_id"]');
                    if (targetInput) targetInput.value = target.id;
                    hideVoteTargetMenu();
                    performVote(form, status);
                });
                item.appendChild(btn);
                list.appendChild(item);
            });
            menu.appendChild(list);

            menu.style.left = '50%';
            menu.style.top = '50%';
            menu.classList.add('open');
            menu.setAttribute('aria-hidden', 'false');
        }

        function toggleLocation(checkboxId, containerId) {
            const checkbox = document.getElementById(checkboxId);
            const container = document.getElementById(containerId);
            if (checkbox && container) {
                container.style.display = checkbox.checked ? 'none' : 'grid';
            }
        }

        // --- ICS-Import ---------------------------------------------------------------------------
        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        }

        function createIcsPreviewRow(match, index) {
            const id = 'ics_' + index + '_';
            const importChecked = !match.exists;
            return `<div class="ics-match-row${importChecked ? '' : ' ics-match-skipped'}">
                <input type="hidden" name="matches[${index}][is_home_game]" value="${match.is_home_game ? '1' : '0'}" class="ics-is-home-input">
                <input type="hidden" name="matches[${index}][import]" value="${importChecked ? '1' : '0'}" class="ics-import-input">
                <label class="ics-import-label"><input type="checkbox" class="ics-import-check" ${importChecked ? 'checked' : ''}> Übernehmen</label>
                ${match.exists ? '<p class="ics-match-hint">Dieses Spiel gibt es schon – es wird nicht noch einmal angelegt.</p>' : ''}
                <div class="form-row"><div>
                    <label for="${id}date">Datum:</label>
                    <input type="date" id="${id}date" name="matches[${index}][match_date]" value="${escapeHtml(match.match_date)}" required>
                </div></div>
                <div class="form-row"><div>
                    <label for="${id}start">Startzeit:</label>
                    <input type="time" id="${id}start" name="matches[${index}][start_time]" value="${escapeHtml(match.start_time)}" required>
                </div></div>
                <div class="form-row"><div>
                    <label for="${id}meeting">Treffen:</label>
                    <input type="time" id="${id}meeting" name="matches[${index}][meeting_time]" value="${escapeHtml(match.meeting_time)}">
                </div></div>
                <div class="form-row"><div>
                    <label for="${id}opponent">Gegner:</label>
                    <input type="text" id="${id}opponent" name="matches[${index}][opponent]" value="${escapeHtml(match.opponent)}" required>
                </div></div>
                <div class="form-row"><div>
                    <label for="${id}home">Heimspiel:</label>
                    <input type="checkbox" id="${id}home" class="ics-home-check" ${match.is_home_game ? 'checked' : ''}>
                </div></div>
                <div class="form-row ics-location-wrap ${match.is_home_game ? 'ics-location-hidden' : ''}"><div>
                    <label for="${id}location">Anschrift (für Auswärtsspiele):</label>
                    <input type="text" id="${id}location" name="matches[${index}][location]" value="${escapeHtml(match.location)}" placeholder="Straße, PLZ Ort">
                </div></div>
            </div>`;
        }

        // Abgewählte Zeilen: Felder nicht mehr Pflicht und ausgegraut, beim Import übersprungen
        function setIcsRowImport(row, enabled) {
            row.querySelector('.ics-import-input').value = enabled ? '1' : '0';
            row.classList.toggle('ics-match-skipped', !enabled);
            row.querySelectorAll('input[required], input[data-required]').forEach(input => {
                input.required = enabled;
                input.dataset.required = '1';
            });
        }

        function filterEvents(teamClass, btn) {
            const buttons = document.querySelectorAll('.filter-btn');
            buttons.forEach(b => {
                b.classList.remove('active');
                b.setAttribute('aria-pressed', 'false');
            });
            btn.classList.add('active');
            btn.setAttribute('aria-pressed', 'true');

            document.querySelectorAll('.event-card').forEach(card => {
                card.style.display = (teamClass === 'all' || card.classList.contains(teamClass)) ? 'block' : 'none';
            });
        }

        document.addEventListener('DOMContentLoaded', function() {
            const addHomeCheckbox = document.getElementById('add_match_is_home');
            if (addHomeCheckbox) {
                addHomeCheckbox.addEventListener('change', function() {
                    toggleLocation('add_match_is_home', 'add_location_container');
                });
                toggleLocation('add_match_is_home', 'add_location_container');
            }
            const editHomeCheckbox = document.getElementById('edit_match_is_home');
            if (editHomeCheckbox) {
                editHomeCheckbox.addEventListener('change', function() {
                    toggleLocation('edit_match_is_home', 'edit_location_container');
                });
            }

            const previewButton = document.getElementById('loadIcsPreviewBtn');
            const importForm = document.getElementById('importMatchForm');
            const previewContainer = document.getElementById('icsPreviewContainer');
            const previewMessage = document.getElementById('icsPreviewMessage');
            const submitIcsImportBtn = document.getElementById('submitIcsImportBtn');
            if (previewButton && importForm && previewContainer && previewMessage && submitIcsImportBtn) {
                previewButton.addEventListener('click', async function() {
                    const teamIdEl = document.getElementById('import_team_id');
                    const urlEl = document.getElementById('import_ics_url');
                    const teamId = teamIdEl ? teamIdEl.value : '';
                    const icsUrl = urlEl ? urlEl.value.trim() : '';

                    previewMessage.style.display = 'none';
                    previewContainer.style.display = 'none';
                    previewContainer.innerHTML = '';
                    submitIcsImportBtn.style.display = 'none';

                    if (!teamId || !icsUrl) {
                        previewMessage.textContent = 'Bitte zuerst URL und Mannschaft ausfüllen.';
                        previewMessage.className = 'ics-preview-message error';
                        previewMessage.style.display = 'block';
                        return;
                    }

                    previewButton.disabled = true;
                    previewButton.textContent = 'Lade …';

                    try {
                        const payload = new FormData();
                        payload.set('csrf_token', csrfToken);
                        payload.set('hash', playerHash);
                        payload.set('action', 'preview_ics_matches');
                        payload.set('team_id', teamId);
                        payload.set('ics_url', icsUrl);
                        const result = await postAction(payload);

                        if (!Array.isArray(result.matches) || result.matches.length === 0) {
                            previewMessage.textContent = 'Es wurden keine kommenden Spiele gefunden.';
                            previewMessage.className = 'ics-preview-message';
                            previewMessage.style.display = 'block';
                            return;
                        }

                        previewMessage.textContent = result.matches.length + ' kommende Spiele gefunden. Abgewählte Spiele werden nicht übernommen.';
                        previewMessage.className = 'ics-preview-message';
                        previewMessage.style.display = 'block';
                        previewContainer.innerHTML = result.matches.map((match, index) => createIcsPreviewRow(match, index)).join('');
                        previewContainer.style.display = 'block';
                        submitIcsImportBtn.style.display = 'inline-flex';
                        previewContainer.querySelectorAll('.ics-match-row').forEach(row => {
                            setIcsRowImport(row, row.querySelector('.ics-import-check').checked);
                        });

                        previewContainer.querySelectorAll('.ics-import-check').forEach(check => {
                            check.addEventListener('change', function() {
                                setIcsRowImport(check.closest('.ics-match-row'), check.checked);
                            });
                        });
                        previewContainer.querySelectorAll('.ics-home-check').forEach(check => {
                            check.addEventListener('change', function() {
                                const row = check.closest('.ics-match-row');
                                if (!row) return;
                                const hiddenIsHome = row.querySelector('.ics-is-home-input');
                                const locationWrap = row.querySelector('.ics-location-wrap');
                                if (hiddenIsHome) hiddenIsHome.value = check.checked ? '1' : '0';
                                if (locationWrap) {
                                    locationWrap.classList.toggle('ics-location-hidden', check.checked);
                                }
                            });
                        });
                    } catch (error) {
                        previewMessage.textContent = error.message || 'Import-Vorschau fehlgeschlagen.';
                        previewMessage.className = 'ics-preview-message error';
                        previewMessage.style.display = 'block';
                    } finally {
                        previewButton.disabled = false;
                        previewButton.textContent = 'Vorschau laden';
                    }
                });
            }

            const voteForms = document.querySelectorAll('.vote-form');
            voteForms.forEach(form => {
                const buttons = form.querySelectorAll('button[type="submit"]');
                buttons.forEach(button => {
                    button.addEventListener('contextmenu', function(event) {
                        event.preventDefault();
                        button.dataset.suppressClick = '1';
                        showVoteTargetMenu(button, form, button.value);
                    });

                    let pressTimer = null;
                    button.addEventListener('touchstart', function() {
                        pressTimer = setTimeout(() => {
                            button.dataset.suppressClick = '1';
                            showVoteTargetMenu(button, form, button.value);
                        }, 500);
                    }, { passive: true });

                    button.addEventListener('touchend', function() {
                        if (pressTimer) clearTimeout(pressTimer);
                    });

                    button.addEventListener('touchmove', function() {
                        if (pressTimer) clearTimeout(pressTimer);
                    });

                    button.addEventListener('click', function(event) {
                        if (button.dataset.suppressClick === '1') {
                            event.preventDefault();
                            event.stopPropagation();
                            button.dataset.suppressClick = '';
                        }
                    });
                });
            });

            document.addEventListener('click', function(event) {
                const menu = document.getElementById('voteTargetMenu');
                if (!menu || !menu.classList.contains('open')) return;
                if (!menu.contains(event.target)) {
                    hideVoteTargetMenu();
                }
            });

            document.addEventListener('keydown', function(event) {
                if (event.key === 'Escape') {
                    hideVoteTargetMenu();
                }
            });

            window.addEventListener('scroll', hideVoteTargetMenu, true);
            window.addEventListener('resize', hideVoteTargetMenu);
        });

        function editMatch(match) {
            document.getElementById('edit_match_id').value = match.id;
            document.getElementById('edit_match_date').value = match.match_date;
            document.getElementById('edit_match_start_time').value = match.start_time;
            document.getElementById('edit_match_meeting_time').value = match.meeting_time;
            document.getElementById('edit_match_opponent').value = match.opponent;
            document.getElementById('edit_match_is_home').checked = match.is_home_game === 1;
            document.getElementById('edit_match_location').value = match.location;
            document.getElementById('edit_match_team_id').value = match.team_id;
            toggleLocation('edit_match_is_home', 'edit_location_container');
            openModal('editMatchModal');
        }

        function editTraining(training) {
            document.getElementById('edit_training_id').value = training.id;
            document.getElementById('edit_training_date').value = training.training_date;
            document.getElementById('edit_training_time').value = training.training_time;
            const teamSelect = document.getElementById('edit_training_team_ids');
            Array.from(teamSelect.options).forEach(option => {
                option.selected = training.teams && training.teams.includes(parseInt(option.value));
            });

            const seriesChoice = document.getElementById('edit_training_series_choice');
            const singleFields = document.getElementById('edit_training_single_fields');
            const seriesFields = document.getElementById('edit_training_series_fields');
            const modeInput = document.getElementById('edit_training_mode');
            const occurrenceDateInput = document.getElementById('edit_training_occurrence_date');
            const dateInput = document.getElementById('edit_training_date');

            if (training.is_weekly == 1) {
                seriesChoice.style.display = 'block';
                occurrenceDateInput.value = training.occurrence_date || training.training_date;
                // Default: Nur diesen Termin
                const radioSingle = document.querySelector('input[name="edit_scope"][value="single_occurrence"]');
                if (radioSingle) radioSingle.checked = true;
                toggleEditTrainingScope('single_occurrence');
                // Wochentag setzen
                document.getElementById('edit_training_day_of_week').value = training.day_of_week;
            } else {
                seriesChoice.style.display = 'none';
                singleFields.style.display = 'block';
                seriesFields.style.display = 'none';
                modeInput.value = 'single';
                occurrenceDateInput.value = '';
                dateInput.required = true;
            }

            openModal('editTrainingModal');
        }

        function toggleEditTrainingScope(scope) {
            const singleFields = document.getElementById('edit_training_single_fields');
            const seriesFields = document.getElementById('edit_training_series_fields');
            const modeInput = document.getElementById('edit_training_mode');
            const dateInput = document.getElementById('edit_training_date');

            if (scope === 'series') {
                singleFields.style.display = 'none';
                seriesFields.style.display = 'block';
                modeInput.value = 'series';
                dateInput.required = false;
            } else {
                singleFields.style.display = 'block';
                seriesFields.style.display = 'none';
                modeInput.value = 'single_occurrence';
                dateInput.required = true;
            }
        }

        function editTeam(team) {
            document.getElementById('edit_team_id').value = team.id;
            document.getElementById('edit_team_name').value = team.name;
            openModal('editTeamModal');
        }

        function editPlayer(player) {
            document.getElementById('edit_player_id').value = player.id;
            document.getElementById('edit_player_name').value = player.name;
            const isClubAdminCheckbox = document.getElementById('edit_player_is_club_admin');
            if (isClubAdminCheckbox) isClubAdminCheckbox.checked = player.is_club_admin == 1;
            const rolesContainer = document.getElementById('edit_player_team_roles');
            if (rolesContainer) {
                rolesContainer.querySelectorAll('.team-role-item').forEach(item => {
                    const teamId = parseInt(item.dataset.teamId);
                    const isInTeam = player.team_ids && player.team_ids.includes(teamId);
                    const isAdmin = player.admin_team_ids && player.admin_team_ids.includes(teamId);
                    const isMatchPlayer = player.match_player_team_ids && player.match_player_team_ids.includes(teamId);
                    const isMatchViewer = player.match_viewer_team_ids && player.match_viewer_team_ids.includes(teamId);
                    item.querySelector('.team-training-cb').checked = isInTeam;
                    item.querySelector('.team-admin-cb').checked = isAdmin;
                    item.querySelector('.team-player-cb').checked = isMatchPlayer;
                    item.querySelector('.team-viewer-cb').checked = isMatchViewer;
                });
            }
            const voterPermSelect = document.getElementById('edit_player_voter_permissions');
            if (voterPermSelect) {
                Array.from(voterPermSelect.options).forEach(option => {
                    option.selected = player.voter_permission_player_ids && player.voter_permission_player_ids.includes(parseInt(option.value));
                });
            }
            openModal('editPlayerModal');
        }

        function toggleTrainingType(type) {
            const singleFields = document.getElementById('single_training_fields');
            const weeklyFields = document.getElementById('weekly_training_fields');
            const trainingDateInput = singleFields.querySelector('input[name="training_date"]');
            if (type === 'single') {
                singleFields.style.display = 'block';
                weeklyFields.style.display = 'none';
                trainingDateInput.required = true;
            } else {
                singleFields.style.display = 'none';
                weeklyFields.style.display = 'block';
                trainingDateInput.required = false;
            }
        }

        // Rückfrage vor dem Löschen bzw. Entfernen. message: vollständiger Text, okLabel: Beschriftung des Knopfs.
        function confirmDelete(event, message, okLabel = 'Löschen') {
            event.preventDefault();
            const form = event.target;
            document.getElementById('confirmModalMessage').textContent = message;
            document.getElementById('confirmModalButtons').style.display = '';
            document.getElementById('confirmModalSeriesButtons').style.display = 'none';
            const okButton = document.getElementById('confirmModalOk');
            okButton.textContent = okLabel;
            okButton.onclick = function() {
                closeConfirmModal();
                form.removeAttribute('onsubmit');
                form.submit();
            };
            // Ohne History-Eintrag: sonst würde history.back() beim Schließen das Absenden stören
            openModal('confirmModal', false);
        }

        function confirmDeleteTraining(event, isWeekly) {
            event.preventDefault();
            const form = event.target;
            if (!isWeekly) {
                confirmDelete(event, 'Soll dieses Training wirklich gelöscht werden? Die Abstimmungen dazu gehen verloren.');
                return;
            }
            document.getElementById('confirmModalMessage').textContent = 'Soll nur dieser Termin abgesagt oder die gesamte Trainingsserie gelöscht werden?';
            document.getElementById('confirmModalButtons').style.display = 'none';
            document.getElementById('confirmModalSeriesButtons').style.display = '';
            document.getElementById('confirmModalDeleteSingle').onclick = function() {
                closeConfirmModal();
                form.querySelector('input[name="delete_mode"]').value = 'single_occurrence';
                form.removeAttribute('onsubmit');
                form.submit();
            };
            document.getElementById('confirmModalDeleteSeries').onclick = function() {
                closeConfirmModal();
                form.querySelector('input[name="delete_mode"]').value = 'series';
                form.removeAttribute('onsubmit');
                form.submit();
            };
            openModal('confirmModal', false);
        }

        function closeConfirmModal() {
            closeModal('confirmModal');
        }

        function showQrCode(elementId, title) {
            const input = document.getElementById(elementId);
            if (!input) return;
            const container = document.getElementById('qrCodeContainer');
            container.innerHTML = '';
            new QRCode(container, {
                text: input.value,
                width: 200,
                height: 200,
                correctLevel: QRCode.CorrectLevel.H
            });
            document.getElementById('qrCodeTitle').innerText = title || 'QR-Code';
            openModal('qrCodeModal');
        }

        function copyToClipboard(elementId) {
            const copyText = document.getElementById(elementId);
            copyText.select();
            copyText.setSelectionRange(0, 99999);
            navigator.clipboard.writeText(copyText.value).then(() => {
                const btn = copyText.nextElementSibling;
                const originalTitle = btn.title;
                btn.innerHTML = '<i class="fa-solid fa-check"></i>';
                btn.title = 'Kopiert!';
                showToast('Link kopiert.');
                setTimeout(() => {
                    btn.innerHTML = '<i class="fa-regular fa-clipboard"></i>';
                    btn.title = originalTitle;
                }, 2000);
            }).catch(() => showToast('Der Link konnte nicht kopiert werden.', 'error'));
        }

        function copyLoginLink(hash) {
            const url = window.location.origin + window.location.pathname.replace(/\/[^\/]*$/, '/') + 'login.php?hash=' + hash;
            navigator.clipboard.writeText(url).then(() => {
                const btn = document.querySelector('.copy-link-btn');
                const originalContent = btn.innerHTML;
                btn.innerHTML = '<i class="fa-solid fa-check"></i>';
                btn.style.backgroundColor = '#2ecc71';
                btn.style.borderColor = '#2ecc71';
                showToast('Dein Login-Link wurde kopiert.');
                setTimeout(() => {
                    btn.innerHTML = originalContent;
                    btn.style.backgroundColor = '';
                    btn.style.borderColor = '';
                }, 2000);
            }).catch(() => showToast('Der Link konnte nicht kopiert werden.', 'error'));
        }

        // In Spieler-Modals: "Spiele abstimmen" aktiviert automatisch "Spiele anzeigen"
        document.querySelectorAll('input[name^="team_player["]').forEach(function(cb) {
            cb.addEventListener('change', function() {
                if (this.checked) {
                    const row = this.closest('.team-role-item');
                    if (row) {
                        const viewerCb = row.querySelector('input[name^="team_viewer["]');
                        if (viewerCb && !viewerCb.checked) {
                            viewerCb.checked = true;
                        }
                    }
                }
            });
        });

        // Rollen in der Mannschaftsliste speichern sofort; bei einem Fehler wird der Haken zurückgesetzt
        document.querySelectorAll('.role-checkbox').forEach(function(cb) {
            cb.addEventListener('change', async function() {
                const checkbox = this;
                // Wenn "Spiele abstimmen" aktiviert wird, auch "Spiele anzeigen" aktivieren
                if (checkbox.dataset.role === 'isMatchPlayer' && checkbox.checked) {
                    const row = checkbox.closest('.team-player-roles');
                    const viewerCb = row ? row.querySelector('[data-role="isMatchViewer"]') : null;
                    if (viewerCb && !viewerCb.checked) {
                        viewerCb.checked = true;
                    }
                }
                const data = new FormData();
                data.append('action', 'update_team_player_role');
                data.append('team_id', checkbox.dataset.team);
                data.append('player_id', checkbox.dataset.player);
                data.append('role', checkbox.dataset.role);
                data.append('value', checkbox.checked ? '1' : '0');
                data.append('csrf_token', csrfToken);
                data.append('hash', playerHash);
                checkbox.disabled = true;
                try {
                    await postAction(data);
                    showToast('Gespeichert.');
                } catch (error) {
                    checkbox.checked = !checkbox.checked;
                    showToast(error.message, 'error');
                } finally {
                    checkbox.disabled = false;
                }
            });
        });
    </script>
    <footer class="page-footer">
        <a href="help/"><i class="fa-solid fa-circle-question" aria-hidden="true"></i> Hilfe</a>
        &middot; Version 1.1.0
    </footer>
</body>
</html>
