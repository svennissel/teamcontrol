# Fachlichkeit

TeamControl verwaltet Spiele und Trainings von Mannschaften. Spieler sagen per Klick zu, ab oder „vielleicht“.
Leitidee: **so wenig Hürden wie möglich** – kein Benutzername, kein Passwort, ein persönlicher Link genügt.

## Zielbild

| Thema | Festlegung | Stand |
|---|---|---|
| Einsatz | Vereine mit mehreren Mannschaften (Jugend, Damen, Herren …) | umgesetzt für **einen** Verein je Installation |
| Mehrere Vereine | Eine Installation soll mehrere Vereine getrennt verwalten. Vereine sind voneinander getrennt, eine Person kann aber mit **einem** Link in mehreren Vereinen sein (z. B. Spielgemeinschaften). | ⬜ Ziel, noch nicht umgesetzt |
| Sportart | Sportartunabhängig. Entstanden für Volleyball; der ICS-Import ist auf den Spielplan des Volleyballverbands (Ergebnisdienst BFS Rheinland) zugeschnitten. | umgesetzt (ICS-Import 🟡 nur dieses Format erprobt) |

## Begriffe

| Begriff | Bedeutung |
|---|---|
| Spieler | Jede Person mit Login-Link – auch Trainer, Betreuer, Eltern oder Zuschauer. Name vereinsweit eindeutig. |
| Mannschaft | Gruppe von Spielern mit eigenen Spielen; Trainings können mehreren Mannschaften gehören. |
| Termin | Spiel oder Training. |
| Serie | Wöchentlich wiederkehrendes Training ohne Enddatum. |
| Serientermin | Ein einzelnes Datum einer Serie; kann einzeln geändert oder abgesagt werden. |
| Abstimmung | Zusage (`yes`), Absage (`no`), Vielleicht (`maybe`) eines Spielers für einen Termin bzw. Serientermin. |
| Login-Link | `login.php?hash=<hash>` – das einzige Geheimnis eines Spielers. |
| Mannschafts-Link | `register_team.php?hash=<team-hash>` – Einladung zur Selbstanmeldung in einer Mannschaft. |

## Rollen und Rechte

| Rolle | Woher | Darf |
|---|---|---|
| **Vereinsadmin** | `players.is_club_admin` | alles: Mannschaften anlegen/umbenennen/löschen, alle Spieler, Spiele und Trainings verwalten, Vereinsadmins ernennen, für jeden abstimmen |
| **Mannschaftsadmin** | `team_players.isTeamAdmin` je Mannschaft | Spiele und Trainings der eigenen Mannschaften verwalten, Spieler anlegen, Spieler der eigenen Mannschaften bearbeiten, Rollen in den eigenen Mannschaften setzen, Spieler hinzufügen/entfernen, für Mitglieder der eigenen Mannschaften abstimmen |
| **Spieler** | Eintrag in `team_players` | Termine der eigenen Mannschaften sehen und für sich selbst abstimmen |
| **Stellvertreter** | `voter_permissions` | darf zusätzlich für bestimmte andere Spieler abstimmen |

- Soll-Regel: Ein Mannschaftsadmin bearbeitet **nur Spieler seiner eigenen Mannschaften**. ⬜ Derzeit darf er jeden
  Spieler bearbeiten (Fehler, siehe [umsetzungsstand.md](./umsetzungsstand.md)).
- Ein Mannschaftsadmin kann keine Vereinsadmins ernennen und nur in eigenen Mannschaften Admin-Rechte vergeben.

### Spiele anzeigen und abstimmen

Pro Mannschaft hat jedes Mitglied zwei Schalter:

| Schalter | Wirkung | Typische Nutzer |
|---|---|---|
| **Spiele anzeigen** (`isMatchViewer`) | sieht die Spiele der Mannschaft (wann, wo, wer kommt) | Vereinsmitglieder und Zuschauer, Trainer/Betreuer, Eltern, Spieler anderer Mannschaften als Ersatz |
| **Spiele abstimmen** (`isMatchPlayer`) | sieht die Spiele, kann abstimmen und steht ohne Abstimmung als „keine Antwort“ in der Teilnehmerliste | Spieler der Mannschaft |

### Stellvertreter

Typische Fälle: Eltern stimmen für ihre Kinder ab, Partner oder Familienmitglieder füreinander, ein Kapitän oder
Organisator sammelt Zusagen für Spieler ohne Smartphone.

Wer für einen anderen abstimmen darf (`canVoteFor`): Vereinsadmin, Stellvertreter dieses Spielers oder
Mannschaftsadmin einer gemeinsamen Mannschaft.

## Login ohne Passwort

- Jeder Spieler hat einen zufälligen Hash (16 Byte, URL-sicheres Base64). Der Login-Link meldet an; er kann als
  QR-Code angezeigt, kopiert oder geteilt werden.
- Nach dem Login merkt sich der Browser den Hash (Cookie und `localStorage`) und meldet beim nächsten Aufruf
  automatisch an. Abmelden löscht beides.
- Die Startseite öffnet den zuletzt besuchten Tab.
- Soll-Regel: Gerät ein Link in falsche Hände, kann ein Admin einen **neuen Link erzeugen**; der alte wird
  ungültig. ⬜ Fehlt bisher – derzeit bleibt nur, den Spieler zu löschen und neu anzulegen.

## Termine

### Sichtbarkeit und Zeitfenster

- Termine sind sichtbar und abstimmbar **bis 6 Stunden nach Beginn**, danach verschwinden sie (gewollt: am Spieltag
  kann man noch nachsehen). Es gibt keine Abstimmungsfrist und keine Ansicht vergangener Termine.
- Spiele sieht, wer in der Mannschaft „Spiele anzeigen“ oder „Spiele abstimmen“ hat.
- Trainings sieht jedes Mitglied der zugeordneten Mannschaften. Ein Training **ohne Mannschaft ist ein offenes
  Training** und für alle sichtbar (gewollt).

### Spiele

- Felder: Datum, Anstoß, Treffzeit (optional), Gegner, Heim/Auswärts, Ort (nur bei Auswärtsspielen), Mannschaft.
- Anlegen/Bearbeiten/Löschen: Vereinsadmin oder Mannschaftsadmin der Mannschaft. Ein Mannschaftsadmin kann ein
  Spiel nicht in eine fremde Mannschaft verschieben.
- **ICS-Import**: Spiele aus einer ICS-Adresse (Spielplan des Verbands) übernehmen – Vorschau mit Auswahl, dann
  Import. Die eigene Mannschaft wird als die Mannschaft erkannt, die in allen Terminen vorkommt; der Gegner ist die
  andere. Heimspiel = eigene Mannschaft zuerst genannt (sonst Stichwort „Heim“/„Home“). Ergebnisse im Titel
  (`3:1`, `[25-20]:[20-25]`) werden entfernt. Bei Heimspielen wird kein Ort übernommen.

### Trainings

- **Einmalig**: Datum und Uhrzeit.
- **Serie**: Wochentag, Uhrzeit, Startdatum – läuft **ohne Enddatum**, bis sie gelöscht wird (gewollt). Ferien und
  Hallensperrungen werden über einzelne Absagen abgebildet.
- Angezeigt werden die nächsten `TRAINING_DISPLAY_COUNT` Serientermine (Konfiguration, Standard 10). Sie werden
  nicht gespeichert, sondern beim Anzeigen berechnet.
- Bearbeiten/Löschen fragt: **nur dieser Termin** (eigener Datensatz als Ausnahme bzw. Absage) oder **ganze Serie**.
- Ein Mannschaftsadmin ändert nur die Zuordnung seiner eigenen Mannschaften; Zuordnungen fremder Mannschaften
  bleiben erhalten.
- Filter nach Mannschaft, wenn Trainings mehrerer Mannschaften sichtbar sind.

## Abstimmung

- Status: Zusage, Absage, Vielleicht; ohne Eintrag „keine Antwort“.
- Bei Serien gilt die Abstimmung je Serientermin.
- Die Karte zeigt die Anzahl je Status, ein Klick öffnet die Teilnehmerliste. Wer für andere abstimmen darf, wählt
  die Person über ein Menü am Abstimmknopf oder direkt in der Teilnehmerliste.
- „Keine Antwort“: bei Spielen alle mit „Spiele abstimmen“, bei Trainings alle Mitglieder der zugeordneten
  Mannschaften, die noch nicht abgestimmt haben.
- Abstimmen geht ohne Neuladen der Seite.

## Mannschaften

- Name und optionales Logo (verkleinert auf 30×30 Pixel, im Header und in der Mannschaftsliste).
- Anlegen, Umbenennen, Löschen nur durch Vereinsadmins. Löschen entfernt auch die Spiele und Mitgliedschaften.
- **Mannschafts-Link**: Wer ihn öffnet, wählt sich aus der Spielerliste der Mannschaft aus oder legt sich mit
  Namen neu an und ist danach angemeldet. Wer bereits angemeldet ist, wird direkt hinzugefügt. Vereinsadmins
  erscheinen nicht in der Auswahl und können sich darüber nicht anmelden. Doppelte Namen werden abgelehnt.

## Spieler

- Suche in der Spielerliste (filtert nach Namen), QR-Code und Kopieren des Login-Links je Spieler.
- Anlegen/Bearbeiten: Name, Mannschaften mit Rollen (Training, Spiele anzeigen, Spiele abstimmen, Admin),
  Vereinsadmin (nur durch Vereinsadmins), Stellvertreter-Berechtigungen.
- Spielernamen sind **vereinsweit eindeutig** (gewollt).
- Löschen nur durch Vereinsadmins.

## Installer

Ohne `public/config.php` führt jede Seite zum Installer: Datenbankzugang eingeben, das Schema wird angelegt, ein
erster Vereinsadmin erstellt und direkt angemeldet, `config.php` geschrieben. Danach ist der Installer gesperrt.
In der Docker-Entwicklung übernimmt das `./dev.sh setup`.
