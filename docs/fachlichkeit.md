# Fachlichkeit

TeamControl verwaltet Spiele und Trainings eines Vereins mit mehreren Mannschaften. Spieler sagen per Klick zu,
ab oder „vielleicht“. Ziel ist eine Bedienung ohne Hürden: kein Benutzername, kein Passwort.

## Rollen und Rechte

| Rolle | Woher | Darf |
|---|---|---|
| **Vereinsadmin** | `players.is_club_admin` | alles: Mannschaften anlegen/löschen, alle Spieler, Spiele und Trainings verwalten, für jeden abstimmen |
| **Mannschaftsadmin** | `team_players.isTeamAdmin` je Mannschaft | Spiele und Trainings der eigenen Mannschaft verwalten, Spieler anlegen/bearbeiten und Rollen in der Mannschaft setzen, für Mitglieder der Mannschaft abstimmen |
| **Spieler** | Eintrag in `team_players` | Termine der eigenen Mannschaften sehen und für sich selbst abstimmen |
| **Stellvertreter** | `voter_permissions` | darf zusätzlich für bestimmte andere Spieler abstimmen (z. B. Eltern für Kinder) |

Pro Mannschaft hat ein Mitglied zusätzlich zwei Schalter für Spiele:

- **Spiele anzeigen** (`isMatchViewer`): sieht die Spiele der Mannschaft.
- **Spiele abstimmen** (`isMatchPlayer`): sieht die Spiele, kann abstimmen und erscheint ohne Abstimmung als „keine
  Antwort“ in der Teilnehmerliste.

Trainings sieht jedes Mitglied der zugeordneten Mannschaften (`training_teams`); ein Training ohne zugeordnete
Mannschaft sehen alle.

Abstimmungsrecht für einen anderen Spieler (`canVoteFor`, `public/includes/functions.php`): Vereinsadmin, delegierte
Berechtigung oder Mannschaftsadmin einer gemeinsamen Mannschaft.

## Login ohne Passwort

- Jeder Spieler hat einen zufälligen Hash (`createHash`, 16 Byte, URL-sicheres Base64). Der Link
  `login.php?hash=<hash>` meldet an; er kann als QR-Code angezeigt, kopiert oder geteilt werden.
- Nach dem Login merkt sich der Browser den Hash (Cookie und `localStorage`), ein späterer Aufruf meldet automatisch
  wieder an. `logout.php` löscht beides.
- Die Startseite leitet zum zuletzt besuchten Tab (Cookie `last_tab`) weiter.

## Spiele

- Felder: Datum, Anstoß, Treffpunkt (optional), Gegner, Heim/Auswärts, Ort (optional), Mannschaft.
- Angezeigt werden Spiele ab 6 Stunden vor jetzt, sortiert nach Datum.
- **ICS-Import**: Spiele lassen sich aus einer ICS-Adresse importieren (z. B. Spielplan des Verbands). Vorschau mit
  Auswahl, eigene Mannschaft und Gegner werden aus dem Termintitel erkannt, Heimspiel = eigene Mannschaft zuerst
  genannt (`public/includes/ics_import.php`).

## Trainings

- **Einmalig**: Datum und Uhrzeit.
- **Wöchentlich**: Serie mit Wochentag, Uhrzeit und Startdatum. Die Termine werden nicht gespeichert, sondern beim
  Anzeigen berechnet; angezeigt werden die nächsten `TRAINING_DISPLAY_COUNT` Termine (Konfiguration, Standard 10).
- Einen Termin einer Serie kann man einzeln ändern oder absagen: dafür entsteht ein eigener Datensatz mit
  `parent_training_id` und `override_date` (bzw. `is_cancelled`). Bearbeiten/Löschen fragt „nur dieser Termin“ oder
  „ganze Serie“.
- Abstimmungen für Serientermine gelten je Termin (`attendance.occurrence_date`).
- Filter nach Mannschaft, wenn Trainings mehrerer Mannschaften sichtbar sind.

## Abstimmung

- Status: `yes` (zugesagt), `no` (abgesagt), `maybe` (vielleicht); ohne Eintrag „keine Antwort“.
- Die Karte zeigt die Zahlen je Status, ein Klick öffnet die Teilnehmerliste. Wer für andere abstimmen darf, wählt
  die Person über ein Menü am Abstimmknopf bzw. direkt in der Teilnehmerliste.
- Die Abstimmung läuft per AJAX (`action.php`, `action=vote`) ohne Neuladen.

## Mannschaften

- Name, optionales Logo (Upload, als 30×30-WebP verkleinert, `public/uploads/logos/`).
- **Mannschafts-Link** `register_team.php?hash=<team-hash>`: Wer ihn öffnet, wählt sich aus der Spielerliste aus
  oder legt sich mit Namen neu an und wird der Mannschaft hinzugefügt. Angemeldete Spieler werden direkt
  hinzugefügt. Vereinsadmins können sich darüber nicht anmelden.
- Anlegen, Umbenennen und Löschen nur durch Vereinsadmins.

## Spieler

- Suchfeld in der Spielerliste, QR-Code mit dem Login-Link je Spieler.
- Beim Anlegen/Bearbeiten: Mannschaften mit Rollen (Training, Spiele anzeigen, Spiele abstimmen, Admin),
  Vereinsadmin (nur durch Vereinsadmins), Stellvertreter-Berechtigungen.
- Spielernamen sind eindeutig (Mannschafts-Link prüft auf gleichen Namen).

## Installer

Ohne `public/config.php` leitet jede Seite auf `installer.php`: Datenbankzugang eingeben, das Schema
(`public/sql/schema.sql`) wird importiert, ein erster Vereinsadmin angelegt und `config.php` aus
`config-template.php` geschrieben. In der Docker-Entwicklung übernimmt das `./dev.sh setup`.
