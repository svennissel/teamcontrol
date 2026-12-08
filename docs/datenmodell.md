# Datenmodell

Quelle der Wahrheit: `public/sql/schema.sql`. Kopien, die mitgepflegt werden müssen: `tests/e2e/seed.sql`
(E2E, mit Testdaten) und `tests/DatabaseTestCase.php` (SQLite für PHPUnit).

```text
players ──< team_players >── teams
   │  │                        │
   │  └──< voter_permissions   ├──< matches
   │        (voter → player)   └──< training_teams >── trainings ──┐
   └──< attendance (match | training)                      ▲       │ parent_training_id
                                                           └───────┘ (Ausnahme eines Serientermins)
```

## Tabellen

| Tabelle | Zweck | Wichtige Spalten |
|---|---|---|
| `players` | Spieler | `name`, `hash` (Login, eindeutig), `is_club_admin` |
| `teams` | Mannschaften | `name`, `logo` (Dateiname ohne Endung in `uploads/logos/`), `hash` (Mannschafts-Link) |
| `team_players` | Mitgliedschaft mit Rollen | PK (`team_id`, `player_id`), `isTeamAdmin`, `isMatchPlayer` (Spiele abstimmen), `isMatchViewer` (Spiele anzeigen) |
| `matches` | Spiele | `team_id`, `match_date`, `start_time`, `meeting_time`, `opponent`, `is_home_game`, `location` |
| `trainings` | Trainings, Serien und Ausnahmen | `training_date`, `training_time`, `is_weekly`, `day_of_week` (0 = Sonntag), `parent_training_id`, `override_date`, `is_cancelled` |
| `training_teams` | Training ↔ Mannschaft | PK (`training_id`, `team_id`); kein Eintrag = für alle sichtbar |
| `attendance` | Abstimmungen | `player_id`, `event_type` (`match`/`training`), `event_id`, `status` (`yes`/`no`/`maybe`), `occurrence_date` (Serientermin), eindeutig je Spieler/Termin |
| `voter_permissions` | Stellvertreter | PK (`voter_id`, `player_id`): `voter_id` darf für `player_id` abstimmen |
| `meta_info` | Schlüssel/Wert | `version` = Schema-Version (derzeit `1`); `setting_…` = Einstellungen aus Admin → Konfiguration (fehlt ein Eintrag, gilt der Standard) |

## Trainings im Detail

| Art | `is_weekly` | `parent_training_id` | `override_date` | `is_cancelled` |
|---|---|---|---|---|
| Einmalig | 0 | – | – | 0 |
| Serie | 1 | – | – | 0 |
| Geänderter Serientermin | 0 | Serie | ursprüngliches Datum | 0 |
| Abgesagter Serientermin | 0 | Serie | ursprüngliches Datum | 1 |

`attendance.event_id` verweist ohne Fremdschlüssel auf `matches.id` bzw. `trainings.id` (je nach `event_type`).
