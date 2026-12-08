# Architektur

Klassische PHP-Anwendung ohne Framework und ohne Build-Schritt: jede Seite ist eine PHP-Datei in `public/`,
gemeinsame Logik liegt in `public/includes/`. Datenbankzugriff direkt mit PDO.

## Verzeichnisse

```text
teamcontrol/
├── public/                  DocumentRoot – wird komplett auf den Webserver kopiert (Release-Zip)
│   ├── index.php            Weiterleitung: Installer, Login oder zuletzt besuchter Tab
│   ├── games.php            Tab „Spiele“
│   ├── trainings.php        Tab „Training“
│   ├── teams.php            Admin → Mannschaften
│   ├── players.php          Admin → Spieler
│   ├── import.php           Admin → Spiele importieren (ICS)
│   ├── settings.php         Admin → Konfiguration (nur Vereinsadmin)
│   ├── action.php           Einstieg für alle schreibenden Aktionen (POST, Feld "action")
│   ├── login.php/logout.php Anmeldung per Hash
│   ├── register_team.php    Selbstanmeldung über den Mannschafts-Link
│   ├── installer.php        Ersteinrichtung (nur ohne config.php erreichbar)
│   ├── config-template.php  Vorlage für config.php (Konstanten)
│   ├── includes/            Gemeinsamer Code, per .htaccess vor direktem Zugriff geschützt
│   │   ├── db.php           PDO-Verbindung ($pdo, global)
│   │   ├── auth.php         Session, Login, Rollenprüfung, CSRF
│   │   ├── functions.php    Datenzugriff und Fachlogik (Spiele, Trainings, Abstimmung, Rechte)
│   │   ├── actions.php      Schreibende Aktionen mit Rechteprüfung (handleAction), Logo-Upload
│   │   ├── ics_import.php   ICS laden und in Spiele umwandeln
│   │   ├── header.php       HTML-Kopf, einzeilige Kopfzeile, Navigation mit Admin-Unterseiten (printHeader)
│   │   ├── settings.php     Einstellungen aus Admin → Konfiguration (getSetting, saveSettings) in meta_info
│   │   ├── footer.php       Gemeinsames JavaScript (Dialoge, Meldungen, Abstimmung, QR-Code, Filter), Versionsnummer
│   │   ├── modal_functions.php  HTML der Dialoge (render…Modal)
│   │   ├── hash.php         createHash()
│   │   ├── install.php      Installer: config.php sicher erzeugen und schreiben
│   │   └── assets.php       assetUrl(): CSS/JS-URL mit Prüfwert des Inhalts (Cache-Busting)
│   ├── sql/schema.sql       Schema für Neuinstallationen (per .htaccess gesperrt)
│   ├── css/, js/, help/     Styles (inkl. verkleinertem Font Awesome), qrcode.min.js, Endanwender-Hilfe
│   └── uploads/             Team-Logos (nicht in Git; .htaccess legt saveTeamLogo() selbst an)
├── tests/                   PHPUnit (SQLite im Speicher) und tests/e2e/ (Playwright)
├── docker/, docker-compose.yml, dev.sh   Entwicklungsumgebung
└── docs/                    Dokumentation
```

## Request-Ablauf

1. Eine Seite (z. B. `games.php`) setzt `$title` und bindet `includes/header.php` ein; der lädt `auth.php`
   (Session-Start, DB-Verbindung) und `functions.php`.
2. `getLoggedInPlayer()` liefert den angemeldeten Spieler, sonst Weiterleitung auf `login.php?redirect=…`.
3. Die Seite lädt ihre Daten gesammelt (z. B. `getAttendanceBatchForMatches`, `loadVoterData`), um viele einzelne
   Abfragen zu vermeiden, und rendert HTML direkt.
4. Formulare und AJAX-Aufrufe gehen an `action.php`: CSRF prüfen → Spieler ermitteln → `handleAction()`
   (`includes/actions.php`: Rechte prüfen → Funktion aus `functions.php`). Gibt `handleAction()` Daten zurück,
   antwortet `action.php` mit JSON, sonst mit einer Weiterleitung zurück zur vorherigen Seite.
   `handleAction()` sendet selbst keine Header und beendet das Skript nicht – so ist es per PHPUnit testbar.
5. **Rückmeldungen**: Formular-Aktionen merken mit `flash()` eine Meldung in der Session vor; `printHeader()` zeigt
   sie auf der nächsten Seite als Toast (`role="status"`). AJAX-Aktionen antworten mit `success`/`error`, das
   JavaScript (`postAction()`, `showToast()` in `footer.php`) zeigt Fehler an. Ohne Anmeldung antwortet
   `action.php` bei AJAX mit 401, das JavaScript leitet dann zur Login-Seite.
6. **Dialoge** sind native `<dialog>`-Elemente (`showModal()`): Fokus bleibt im Dialog, Escape und Klick auf den
   Hintergrund schließen, der Zurück-Knopf des Handys schließt über einen History-Eintrag. Daten für JavaScript
   stehen in `data-*`-Attributen oder werden mit `jsAttr()` (JSON + `htmlspecialchars`) in `onclick` übergeben.

## Sicherheit

- **Login**: Der Spieler-Hash ist das einzige Geheimnis. Session speichert `hash`; Cookie `hash` (HttpOnly,
  SameSite=Strict, Secure bei HTTPS, ohne `Domain`, also nur für den eigenen Host) für die automatische
  Wiederanmeldung.
- **Dauerhafte Anmeldung**: Die PHP-Session läuft nach kurzer Zeit ab, die Anmeldung bleibt trotzdem: Seiten leiten
  ohne Session zu `login.php`, das den Hash aus dem Cookie `hash` (1 Jahr gültig, `getLoggedInPlayer()` verlängert
  es bei Besuchen höchstens einmal am Tag) oder ersatzweise aus dem `localStorage` (`playerHash`) nimmt. Aktionen
  schicken den Hash zusätzlich im POST mit. Wer also mindestens einmal im Jahr vorbeischaut, bleibt angemeldet
  (geprüft in `tests/e2e/persistent_login.spec.ts`).
- **Rechte**: `isClubAdmin()` (Seitenaufbau, Ergebnis 2 Minuten in der Session gecacht), `isTeamAdmin()`,
  `isAnyTeamAdmin()` in `auth.php` prüfen den übergebenen Spieler direkt in der Datenbank (unabhängig von der
  Session); `canVoteFor()`, `canAttendEvent()` (Termin gehört zu einer Mannschaft des Spielers) in `functions.php`;
  `canManageTeam()`, `canManageEvent()`, `canEditPlayer()` in `actions.php`. Jede Aktion prüft selbst.
  Mannschaftsadmins ändern über `updatePlayer()` nur Mitgliedschaften ihrer Mannschaften und Stellvertreterrechte
  für deren Mitglieder; die Vereinsadmin-Rolle bleibt unverändert. Login-Hashes anderer Spieler werden nur dort
  ausgegeben, wo der Login-Link angezeigt wird (nie für Vereinsadmins an Nicht-Vereinsadmins).
- **CSRF**: `csrfField()` in jedem Formular. Token = AES-256-CBC-verschlüsselter Zufallswert mit Zeitstempel
  (`CSRF_ENCRYPTION_KEY`); gültig, wenn er der Session entspricht oder sich entschlüsseln lässt und nicht älter als
  `COOKIE_LIFETIME` ist.
- **Ausgabe**: `htmlspecialchars` beim Rendern, `jsAttr()` für Werte in JavaScript-Attributen, `escapeHtml()`
  bzw. `textContent` im JavaScript, Prepared Statements für SQL.
- **Header**: `sendSecurityHeaders()` (`auth.php`) setzt `X-Content-Type-Options`, `X-Frame-Options`,
  `Referrer-Policy: same-origin` (der Hash in URLs geht nicht an fremde Seiten), eine CSP gegen Einbetten und bei
  HTTPS HSTS; `X-Powered-By` wird entfernt.
- **ICS-Abruf**: `validateIcsUrl()` erlaubt nur http(s)/webcal zu öffentlichen Adressen (keine privaten oder
  reservierten IPs, auch nicht nach Weiterleitungen), `fetchIcsContent()` folgt höchstens 3 Weiterleitungen und
  liest höchstens 2 MB.
- **Uploads**: `saveTeamLogo()` nimmt nur JPG, PNG, GIF, WebP und AVIF an, prüft jeden Schritt und legt in
  `uploads/logos/` eine `.htaccess` an (kein Ausführen, `nosniff`).
- **Installer**: Werte kommen per `var_export()` in `config.php` (`buildConfigFile()`), damit Sonderzeichen im
  Passwort keinen PHP-Code erzeugen; Schreibfehler werden gemeldet.
- **Datenintegrität**: Abstimmungen behalten bei gleichzeitigen Klicks nur die neueste Zeile
  (`updateAttendance()`); zusammengehörige Änderungen laufen in `runInTransaction()`.

## Konfiguration

`public/config.php` (aus `config-template.php`) definiert: `DATABASE_HOST`, `DATABASE`, `DATABASE_USER`,
`DATABASE_PASSWORD`, `CSRF_ENCRYPTION_KEY`, `TRAINING_DISPLAY_COUNT`, `COOKIE_LIFETIME`, `TIMEZONE`.
`TRAINING_DISPLAY_COUNT` ist nur noch der Standardwert der gleichnamigen Einstellung.

Fachliche Einstellungen ändert der Vereinsadmin in der Oberfläche (Admin → Konfiguration, `includes/settings.php`):
wie lange Spiele und Trainings nach Beginn sichtbar bleiben und wie viele Serientermine angezeigt werden. Sie
liegen in der vorhandenen Tabelle `meta_info` (Schlüssel `setting_…`), deshalb braucht es keine Schemaänderung;
fehlt ein Eintrag oder ist er ungültig, gilt der Standardwert aus `settingDefinitions()`. Technische Werte
(Datenbank, CSRF-Schlüssel, Zeitzone, Cookie-Lebensdauer) bleiben in `config.php`.
`TIMEZONE` (Standard `Europe/Berlin`, fehlt in älteren `config.php` und gilt dann trotzdem) setzt `db.php` für PHP
und per `SET time_zone` für die Datenbankverbindung, damit `NOW()` und PHP-Zeiten zusammenpassen.
In Docker erzeugt `./dev.sh` eine Variante, die den Datenbankzugang aus Umgebungsvariablen liest (`DB_HOST`,
`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`) – so nutzt dieselbe Datei die Entwicklungs- und die E2E-Datenbank.

## Tests

| Art | Wo | Wie |
|---|---|---|
| Unit (PHPUnit) | `tests/*Test.php` | `DatabaseTestCase` baut das Schema in SQLite (`sqlite::memory:`) nach und setzt das globale `$pdo`; jeder Test läuft in einer Transaktion mit Rollback. MySQL-spezifisches SQL (`STR_TO_DATE`, `NOW()`) läuft dort nicht – solche Funktionen decken die E2E-Tests ab |
| Statische Analyse | `phpstan.neon` | PHPStan Level 5 über `public/` |
| E2E (Playwright) | `tests/e2e/*.spec.ts` | Eigener Docker-Stack je Browser mit frischer MariaDB aus `tests/e2e/seed.sql`, Aufruf über `https://localhost/`. Anmeldung in den Tests über die festen Hashes aus dem Seed (z. B. `testHash` = Admin). Installer: `tests/e2e/installer/` in eigener Umgebung ohne `config.php`. Screenshots der Hilfe: `tests/e2e/help/` mit eigenen Vorlagedaten (`./dev.sh help-screenshots`) |
| Testabdeckung | `docker/coverage/` | PHPUnit und alle E2E-Requests zusammen, mindestens 80 % je Datei (`./dev.sh coverage`, siehe ENTWICKLUNG.md) |

## Betrieb

Produktiv: Apache mit PHP ≥ 8.5 (pdo_mysql, gd, openssl) und MySQL/MariaDB. Das Release-Zip
(`./dev.sh release`) enthält den Inhalt von `public/` ohne `config.php` und Uploads; beim ersten Aufruf startet der
Installer. `./dev.sh publish` kopiert `public/` (ebenfalls ohne `config.php` und Uploads) per rsync auf hb02.de.
CSS, JS und die Font-Awesome-Schriften werden mit `?v=<Prüfwert>` eingebunden, damit Browser nach einem Update die neue
Fassung laden statt der alten aus dem Cache.
