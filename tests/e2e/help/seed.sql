-- Testdaten für die Screenshots der Hilfe (./dev.sh help-screenshots, tests/e2e/help/screenshots.spec.ts).
-- Läuft nach public/sql/schema.sql in der leeren Datenbank teamcontrol_test (docker-compose.help.yml).
-- Vorlage: die Mannschaft „Hobby Mixed“ mit ihrem Spielplan; Spielernamen sind ausgedacht.
-- Alle Termine liegen relativ zum heutigen Datum, damit die Screenshots immer gleich aussehen.

INSERT INTO teams (id, name, logo, hash) VALUES (1, 'Hobby Mixed', 'hobby-mixed', 'helpTeamHash');

-- Lena ist Mannschaftsadmin (Admin-Screenshots), Jonas ein normaler Spieler (alle anderen Screenshots).
-- Jonas darf zusätzlich für Laura abstimmen (Stellvertreter).
INSERT INTO players (id, name, hash, is_club_admin) VALUES
    (1, 'Lena Hoffmann', 'helpLena', FALSE),
    (2, 'Jonas Becker', 'helpJonas', FALSE),
    (3, 'Mia Schröder', 'helpMia', FALSE),
    (4, 'Felix Wagner', 'helpFelix', FALSE),
    (5, 'Sophie Krämer', 'helpSophie', FALSE),
    (6, 'Lukas Neumann', 'helpLukas', FALSE),
    (7, 'Hannah Vogel', 'helpHannah', FALSE),
    (8, 'Tim Brandt', 'helpTim', FALSE),
    (9, 'Laura Kessler', 'helpLaura', FALSE),
    (10, 'Niklas Hartmann', 'helpNiklas', FALSE);

INSERT INTO team_players (team_id, player_id, isTeamAdmin, isMatchPlayer, isMatchViewer) VALUES
    (1, 1, TRUE, TRUE, TRUE),
    (1, 2, FALSE, TRUE, TRUE),
    (1, 3, FALSE, TRUE, TRUE),
    (1, 4, FALSE, TRUE, TRUE),
    (1, 5, FALSE, TRUE, TRUE),
    (1, 6, FALSE, TRUE, TRUE),
    (1, 7, FALSE, TRUE, TRUE),
    (1, 8, FALSE, TRUE, TRUE),
    (1, 9, FALSE, TRUE, TRUE),
    (1, 10, FALSE, TRUE, TRUE);

INSERT INTO voter_permissions (voter_id, player_id) VALUES (2, 9);

-- Spielplan
INSERT INTO matches (id, team_id, match_date, start_time, meeting_time, opponent, is_home_game, location) VALUES
    (1, 1, DATE_ADD(CURDATE(), INTERVAL 10 DAY), '20:15', '19:30', 'TV Hackenberg', FALSE, 'TH Hackenberg, Löhstr., 51702 Bergneustadt'),
    (2, 1, DATE_ADD(CURDATE(), INTERVAL 41 DAY), '20:00', NULL, 'TV Becketal', TRUE, NULL),
    (3, 1, DATE_ADD(CURDATE(), INTERVAL 55 DAY), '20:00', NULL, 'SV Frielingsdorf', TRUE, NULL),
    (4, 1, DATE_ADD(CURDATE(), INTERVAL 78 DAY), '19:45', NULL, 'SV Niederkassel', FALSE, 'Turnhalle der Gemeinschaftsgrundschule N, Martin-Buber-Straße, 53859 Niederkassel'),
    (5, 1, DATE_ADD(CURDATE(), INTERVAL 91 DAY), '20:00', NULL, 'TB Hückeswagen', FALSE, 'TBH-Halle, Schnabelsmühle 1, 42499 Hückeswagen'),
    (6, 1, DATE_ADD(CURDATE(), INTERVAL 118 DAY), '20:00', NULL, 'VC Wiehl 06', TRUE, NULL),
    (7, 1, DATE_ADD(CURDATE(), INTERVAL 134 DAY), '20:15', NULL, 'SV Hunsheim', FALSE, 'GGS Hunsheim, Dorner Weg 24, 51580 Reichshof-Hunsheim'),
    (8, 1, DATE_ADD(CURDATE(), INTERVAL 146 DAY), '20:00', NULL, 'TV Hackenberg', TRUE, NULL),
    (9, 1, DATE_ADD(CURDATE(), INTERVAL 161 DAY), '19:30', NULL, 'TV Becketal', FALSE, 'GHK Sporthalle (Am Gumbala), Singerbrinkstr. 31, 51643 Gummersbach');

-- Wöchentliches Training montags 20:00, beginnend am nächsten Montag (1–7 Tage in der Zukunft)
SET @monday = DATE_ADD(CURDATE(), INTERVAL (7 - WEEKDAY(CURDATE())) DAY);
INSERT INTO trainings (id, training_date, training_time, is_weekly, day_of_week) VALUES (1, @monday, '20:00', TRUE, 1);
INSERT INTO training_teams (training_id, team_id) VALUES (1, 1);

-- Abstimmungen: nächstes Spiel und die nächsten beiden Trainings (Laura hat noch nicht abgestimmt)
INSERT INTO attendance (player_id, event_type, event_id, status, occurrence_date) VALUES
    (1, 'match', 1, 'yes', NULL),
    (2, 'match', 1, 'yes', NULL),
    (3, 'match', 1, 'yes', NULL),
    (4, 'match', 1, 'maybe', NULL),
    (5, 'match', 1, 'no', NULL),
    (6, 'match', 1, 'yes', NULL),
    (7, 'match', 1, 'no', NULL),
    (8, 'match', 1, 'yes', NULL),
    (10, 'match', 1, 'maybe', NULL),
    (1, 'match', 2, 'yes', NULL),
    (3, 'match', 2, 'yes', NULL),
    (6, 'match', 2, 'no', NULL),
    (1, 'training', 1, 'yes', @monday),
    (2, 'training', 1, 'yes', @monday),
    (3, 'training', 1, 'yes', @monday),
    (4, 'training', 1, 'yes', @monday),
    (5, 'training', 1, 'maybe', @monday),
    (6, 'training', 1, 'no', @monday),
    (7, 'training', 1, 'yes', @monday),
    (10, 'training', 1, 'yes', @monday),
    (1, 'training', 1, 'yes', DATE_ADD(@monday, INTERVAL 7 DAY)),
    (4, 'training', 1, 'no', DATE_ADD(@monday, INTERVAL 7 DAY)),
    (8, 'training', 1, 'yes', DATE_ADD(@monday, INTERVAL 7 DAY));
