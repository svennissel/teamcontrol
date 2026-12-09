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

- Ein Mannschaftsadmin bearbeitet **nur Spieler seiner eigenen Mannschaften**. Er ändert dabei nur deren
  Mitgliedschaften und Rollen in seinen Mannschaften und Stellvertreterrechte für Mitglieder seiner Mannschaften;
  alles andere (andere Mannschaften, Vereinsadmin-Rolle) bleibt unverändert.
- Ein Mannschaftsadmin kann keine Vereinsadmins ernennen und nur in eigenen Mannschaften Admin-Rechte vergeben.
- Admins sind zugleich normale Nutzer: Spiele und Trainings sehen sie nur für Mannschaften, in denen sie selbst
  Mitglied sind (gewollt – ein Vereinsadmin muss nicht alle Termine des Vereins sehen).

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
Mannschaftsadmin einer gemeinsamen Mannschaft. Abgestimmt werden kann nur für Termine, an denen der Spieler
teilnehmen kann (Spiele mit „Spiele abstimmen“, Trainings seiner Mannschaften oder offene Trainings).

## Login ohne Passwort

- Jeder Spieler hat einen zufälligen Hash (16 Byte, URL-sicheres Base64). Der Login-Link meldet an; er kann als
  QR-Code angezeigt, kopiert oder geteilt werden.
- Der Link ist **dauerhaft gültig** und läuft nicht ab (gewollt: geringe Einstiegshürde). Er ist wie ein Passwort
  zu behandeln.
- Nach dem Login merkt sich der Browser den Hash (Cookie, 1 Jahr gültig und bei jedem Besuch verlängert, und
  `localStorage`) und meldet beim nächsten Aufruf automatisch an – auch nach Monaten ohne Besuch. Man muss sich
  also nach dem ersten Öffnen des Links nie wieder anmelden.
- Es gibt **bewusst keinen Abmelde-Knopf**: Nutzer sollen sich weder um An- noch um Abmeldung kümmern müssen.
  `logout.php` existiert weiterhin (Aufruf von Hand).
- Die Startseite öffnet den zuletzt besuchten Tab.
- Soll-Regel: Gerät ein Link in falsche Hände, kann ein Admin einen **neuen Link erzeugen**; der alte wird
  ungültig. ⬜ Fehlt bisher – derzeit bleibt nur, den Spieler zu löschen und neu anzulegen.

## Termine

### Sichtbarkeit und Zeitfenster

- Termine sind sichtbar und abstimmbar **bis 6 Stunden nach Beginn** (für Spiele und Trainings getrennt
  einstellbar unter Admin → Konfiguration), danach verschwinden sie (gewollt: am Spieltag kann man noch nachsehen). Es gibt keine Abstimmungsfrist und keine Ansicht vergangener Termine.
- Spiele sieht, wer in der Mannschaft „Spiele anzeigen“ oder „Spiele abstimmen“ hat.
- Trainings sieht jedes Mitglied der zugeordneten Mannschaften. Ein Training **ohne Mannschaft ist ein offenes
  Training** und für alle sichtbar (gewollt).

### Spiele

- Felder: Datum, Anstoß, Treffzeit (optional), Gegner, Heim/Auswärts, Ort (nur bei Auswärtsspielen), Mannschaft.
- Anlegen/Bearbeiten/Löschen: Vereinsadmin oder Mannschaftsadmin der Mannschaft. Ein Mannschaftsadmin kann ein
  Spiel nicht in eine fremde Mannschaft verschieben.
- **ICS-Import** (Admin → Spiele importieren): Spiele aus einer ICS-Adresse (Spielplan des Verbands, auch `webcal://`) übernehmen – Vorschau,
  dann Import. Vergangene Termine erscheinen nicht in der Vorschau und werden nicht übernommen; abgesagte Termine
  (`STATUS:CANCELLED`) ebenso. In der Vorschau lässt sich jedes Spiel einzeln abwählen. Spiele, die es für die
  Mannschaft am selben Tag gegen denselben Gegner schon gibt, sind markiert und werden nicht doppelt angelegt.
  Zeitzonen (`TZID`) werden umgerechnet, ganztägige Termine beginnen um 00:00. Nur Adressen im Internet sind
  erlaubt (keine internen Netze), höchstens 2 MB. Die eigene Mannschaft wird als die Mannschaft erkannt, die in allen Terminen vorkommt; der Gegner ist die
  andere. Heimspiel = eigene Mannschaft zuerst genannt (sonst Stichwort „Heim“/„Home“). Ergebnisse im Titel
  (`3:1`, `[25-20]:[20-25]`) werden entfernt. Bei Heimspielen wird kein Ort übernommen.

### Trainings

- **Einmalig**: Datum und Uhrzeit.
- **Serie**: Wochentag, Uhrzeit, Startdatum – läuft **ohne Enddatum**, bis sie gelöscht wird (gewollt). Ferien und
  Hallensperrungen werden über einzelne Absagen abgebildet.
- Angezeigt werden die nächsten 10 Serientermine (einstellbar unter Admin → Konfiguration, 1–52). Sie werden
  nicht gespeichert, sondern beim Anzeigen berechnet.
- Bearbeiten/Löschen fragt: **nur dieser Termin** (eigener Datensatz als Ausnahme bzw. Absage) oder **ganze Serie**.
  Wird ein einzelner Termin geändert, gehen die Abstimmungen dafür auf den geänderten Termin über.
- Beim Bearbeiten der ganzen Serie bleibt ein Startdatum in der Zukunft erhalten (z. B. nach der Winterpause).
  Ändert sich der Wochentag, werden die Absagen der Serie gelöscht (sie gehörten zum alten Wochentag).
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
- Abstimmen geht ohne Neuladen der Seite. Während des Speicherns sind die Knöpfe gesperrt; schlägt es fehl
  (keine Verbindung, abgelaufene Anmeldung), erscheint eine Meldung.
- Gleichzeitige Abstimmungen (Doppelklick, zwei Geräte) ergeben trotzdem nur eine Abstimmung je Spieler und Termin.

## Navigation und Admin-Bereich

- Kopfzeile in **einer Zeile**: links Logo und Mannschaften, rechtsbündig der eigene Name und der Knopf zum
  Kopieren des eigenen Login-Links. Fehlt der Platz, wird zuerst der Name gekürzt (bis auf wenige Buchstaben),
  danach die Mannschaftsliste; beide enden dann mit „…“.
- Reiter: **Spiele**, **Training** und – nur mit Rechten auf mindestens eine Unterseite – **Admin**. Der Admin-Reiter
  öffnet die erste erlaubte Unterseite; die Unterseiten stehen als zweite Zeile darunter:

  | Unterseite | Wer sieht sie |
  |---|---|
  | Mannschaften | Vereinsadmin, Mannschaftsadmin |
  | Spieler | Vereinsadmin, Mannschaftsadmin |
  | Spiele importieren | Vereinsadmin, Mannschaftsadmin (für die eigenen Mannschaften) |
  | Konfiguration | nur Vereinsadmin |

- Beim Scrollen verschwindet die Kopfzeile, die Reiter (samt Admin-Unterseiten, Plus-Knopf bzw. Auswahlliste auf
  kleinen Displays) bleiben oben am Bildschirmrand stehen.

- **Konfiguration** (für den ganzen Verein): Spiele nach Spielbeginn noch anzeigen (Stunden, Standard 6), Trainings
  nach Beginn noch anzeigen (Stunden, Standard 6), angezeigte Termine je wöchentlichem Training (Standard 10).
  Ungültige Werte werden mit Meldung abgelehnt, dann wird nichts gespeichert.
- Kleine Displays: Die drei Reiter bleiben bis 264 px Breite sichtbar (Schrift ab 336 px etwas kleiner, mindestens
  16 px); darunter ersetzt eine Auswahlliste die Reiter, die Admin-Unterseiten stehen darin als Gruppe „Admin“.

## Rückmeldungen

- Nach jeder Aktion (anlegen, speichern, löschen, importieren) erscheint eine kurze Meldung, bei Fehlern mit
  Hinweis, was zu tun ist.
- Löschen und Entfernen fragen vorher nach und nennen, was betroffen ist (Name, Folgen wie „Spiele der Mannschaft
  werden ebenfalls gelöscht“).
- Ansprache in der Oberfläche: **du**.

## Mannschaften

- Name und optionales Logo (verkleinert auf 30×30 Pixel, im Header und in der Mannschaftsliste).
- Anlegen, Umbenennen, Löschen nur durch Vereinsadmins. Löschen entfernt auch die Spiele und Mitgliedschaften.
- **Mannschafts-Link**: Wer ihn öffnet, wählt sich aus der Spielerliste der Mannschaft aus oder legt sich mit
  Namen neu an und ist danach angemeldet. Wer bereits angemeldet ist, wird direkt hinzugefügt. Vereinsadmins
  erscheinen nicht in der Auswahl und können sich darüber nicht anmelden. Doppelte Namen werden abgelehnt.
- **Vertrauensmodell (gewollt)**: Der Mannschafts-Link ist dafür gedacht, z. B. in der WhatsApp-Gruppe der
  Mannschaft gepostet zu werden, damit jeder die App ohne Hürde nutzen kann. Innerhalb der Mannschaft wird den
  Personen vertraut: Wer den Link hat, kann sich als jeder Spieler der Auswahl anmelden und erhält dessen
  Login-Link. Technisch nimmt `register_team.php` jede Spieler-ID an, die kein Vereinsadmin ist (auch von Spielern
  anderer Mannschaften, die dabei der Mannschaft hinzugefügt werden). Der Link sollte deshalb nur in der
  Mannschaft geteilt werden.

## Spieler

- Suche in der Spielerliste (filtert nach Namen), QR-Code und Kopieren des Login-Links je Spieler.
- Spielerkarte kompakt: „Vereinsadmin“ als eigene Zeile (nur wenn zutreffend), Mannschaften mit „(Admin)“ hinter
  denen, in denen der Spieler Mannschaftsadmin ist.
- Anlegen/Bearbeiten: Name, Mannschaften mit Rollen (Mitglied/Training, Spiele anzeigen, Spiele abstimmen, Admin),
  Vereinsadmin (nur durch Vereinsadmins), Stellvertreter-Berechtigungen.
- Spielernamen sind **vereinsweit eindeutig** (gewollt, Groß-/Kleinschreibung egal); Anlegen oder Umbenennen auf
  einen vorhandenen Namen wird mit einer Meldung abgelehnt.
- Löschen nur durch Vereinsadmins.

## Installer

Ohne `public/config.php` führt jede Seite zum Installer: Datenbankzugang eingeben, das Schema wird angelegt, ein
erster Vereinsadmin erstellt und direkt angemeldet, `config.php` geschrieben. Danach ist der Installer gesperrt.
Kann `config.php` nicht geschrieben werden, meldet der Installer das; ein zweiter Versuch legt keinen weiteren
Admin an.
In der Docker-Entwicklung übernimmt das `./dev.sh setup`.
