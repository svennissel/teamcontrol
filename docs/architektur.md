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
│   ├── teams.php            Tab „Mannschaften“
│   ├── players.php          Tab „Spieler“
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
│   │   ├── header.php       HTML-Kopf, Navigation (printHeader)
│   │   ├── footer.php       Gemeinsames JavaScript (Modals, Abstimmung, QR-Code, Filter), Versionsnummer
│   │   ├── modal_functions.php  HTML der Dialoge (render…Modal)
│   │   ├── hash.php         createHash()
│   │   └── assets.php       assetUrl(): CSS/JS-URL mit Prüfwert des Inhalts (Cache-Busting)
│   ├── sql/schema.sql       Schema für Neuinstallationen
│   ├── css/, js/, help/     Styles (inkl. verkleinertem Font Awesome), qrcode.min.js, Endanwender-Hilfe
│   └── uploads/             Team-Logos (nicht in Git)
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

## Sicherheit

- **Login**: Der Spieler-Hash ist das einzige Geheimnis. Session speichert `hash`; Cookie `hash` (HttpOnly,
  SameSite=Strict, Secure bei HTTPS, ohne `Domain`, also nur für den eigenen Host) für die automatische
  Wiederanmeldung.
- **Rechte**: `isClubAdmin()` (Ergebnis 2 Minuten in der Session gecacht), `isTeamAdmin()`, `isAnyTeamAdmin()`
  in `auth.php`; `canVoteFor()` / `canVoteForWithData()` in `functions.php`; `canManageTeam()` /
  `canManageEvent()` in `actions.php`. Jede Aktion prüft selbst.
- **CSRF**: `csrfField()` in jedem Formular. Token = AES-256-CBC-verschlüsselter Zufallswert mit Zeitstempel
  (`CSRF_ENCRYPTION_KEY`); gültig, wenn er der Session entspricht oder sich entschlüsseln lässt und nicht älter als
  `COOKIE_LIFETIME` ist.
- **Ausgabe**: `htmlspecialchars` beim Rendern, Prepared Statements für SQL.

## Konfiguration

`public/config.php` (aus `config-template.php`) definiert: `DATABASE_HOST`, `DATABASE`, `DATABASE_USER`,
`DATABASE_PASSWORD`, `CSRF_ENCRYPTION_KEY`, `TRAINING_DISPLAY_COUNT`, `COOKIE_LIFETIME`.
In Docker erzeugt `./dev.sh` eine Variante, die den Datenbankzugang aus Umgebungsvariablen liest (`DB_HOST`,
`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`) – so nutzt dieselbe Datei die Entwicklungs- und die E2E-Datenbank.

## Tests

| Art | Wo | Wie |
|---|---|---|
| Unit (PHPUnit) | `tests/*Test.php` | `DatabaseTestCase` baut das Schema in SQLite (`sqlite::memory:`) nach und setzt das globale `$pdo`; jeder Test läuft in einer Transaktion mit Rollback. MySQL-spezifisches SQL (`STR_TO_DATE`, `NOW()`, `INSERT IGNORE`) läuft dort nicht – solche Funktionen decken die E2E-Tests ab |
| Statische Analyse | `phpstan.neon` | PHPStan Level 5 über `public/` |
| E2E (Playwright) | `tests/e2e/*.spec.ts` | Eigener Docker-Stack je Browser mit frischer MariaDB aus `tests/e2e/seed.sql`, Aufruf über `https://localhost/`. Anmeldung in den Tests über die festen Hashes aus dem Seed (z. B. `testHash` = Admin). Installer: `tests/e2e/installer/` in eigener Umgebung ohne `config.php` |
| Testabdeckung | `docker/coverage/` | PHPUnit und alle E2E-Requests zusammen, mindestens 80 % je Datei (`./dev.sh coverage`, siehe ENTWICKLUNG.md) |

## Betrieb

Produktiv: Apache mit PHP ≥ 8.5 (pdo_mysql, gd, openssl) und MySQL/MariaDB. Das Release-Zip
(`./dev.sh release`) enthält den Inhalt von `public/` ohne `config.php` und Uploads; beim ersten Aufruf startet der
Installer. `./dev.sh publish` kopiert `public/` (ebenfalls ohne `config.php` und Uploads) per rsync auf hb02.de.
CSS, JS und die Font-Awesome-Schriften werden mit `?v=<Prüfwert>` eingebunden, damit Browser nach einem Update die neue
Fassung laden statt der alten aus dem Cache.
