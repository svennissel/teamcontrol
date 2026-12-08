# Entwickler-Anleitung

Alle Befehle werden im Projektverzeichnis ausgeführt. PHP, Composer, MariaDB, Apache und Node/Playwright laufen in
Docker – lokal wird nur **Docker mit Compose-Plugin** benötigt (für HTTPS ohne Browser-Warnung zusätzlich `mkcert`).

Alle Aktionen gibt es im interaktiven Menü `./dev.sh` oder direkt, z. B. `./dev.sh check`
(Übersicht: `./dev.sh help`).

## Erstmalige Einrichtung

```bash
cp .env.example .env    # optional: Ports und Passwörter anpassen
./dev.sh setup
```

`setup` erzeugt das HTTPS-Zertifikat, baut und startet die Container, erzeugt `public/config.php`, installiert die
PHP-Bibliotheken (`vendor/`) und npm-Pakete (`node_modules/`), legt das Schema an und einen Vereinsadmin. Am Ende
wird dessen Login-Link ausgegeben (später wieder mit `./dev.sh links`).

Danach läuft die Anwendung unter <https://localhost:8444> (und <http://localhost:8081>).

## Container

| Dienst | Aufgabe | Port (Host) |
|---|---|---|
| `apache` | httpd 2.4, DocumentRoot `public/`, HTTP und HTTPS | 8081 (HTTP), 8444 (HTTPS) |
| `php` | PHP 8.5-FPM mit pdo_mysql, gd, Xdebug, Composer (`docker/php/Dockerfile`) | – |
| `mariadb` | MariaDB 11, Datenbank `teamcontrol` (Volume `mariadb_data`) | 3307 |
| `*-e2e`, `e2e` | Eigener Stack für die E2E-Tests (Profil `e2e`), siehe unten | – |

Ports und Passwörter lassen sich in `.env` ändern (`APP_PORT`, `HTTPS_PORT`, `DB_PORT`, `DB_PASSWORD`,
`DB_ROOT_PASSWORD`). Datenbankzugang von außen (z. B. IDE): `localhost:3307`, Benutzer/Passwort `teamcontrol`.

Die Container führen Befehle mit der UID des Entwicklers aus (`vendor/`, `node_modules/`, Testberichte gehören
nicht root). PHP-Änderungen sind sofort wirksam, es gibt keinen Build-Schritt.

## Wichtige Aktionen

| Aufgabe | Befehl |
|---|---|
| Starten / Stoppen | `./dev.sh up` / `./dev.sh down` |
| Logs (php, apache) | `./dev.sh logs` |
| Shell im PHP-Container | `./dev.sh shell` |
| Dockerfile geändert | `./dev.sh rebuild` |
| Apache-Konfiguration geändert | `./dev.sh restart-apache` |
| Composer / npm | `./dev.sh composer-install`, `./dev.sh composer`, `./dev.sh npm-ci`, `./dev.sh npm` |
| SQL-Konsole | `./dev.sh sql` |
| Sichern / Wiederherstellen | `./dev.sh dump` (nach `var/`), `./dev.sh restore` |
| Datenbank neu aufsetzen | `./dev.sh wipe` |
| Weiteren Vereinsadmin / Login-Links | `./dev.sh admin`, `./dev.sh links` |
| `config.php` neu erzeugen | `./dev.sh config` |

## Tests

| Aufgabe | Befehl |
|---|---|
| Alles vor dem Commit (PHPUnit, PHPStan, E2E Chromium + Installer) | `./dev.sh check` |
| Dasselbe mit E2E in allen vier Browsern | `./dev.sh check-all` |
| Testabdeckung (PHPUnit + E2E, mindestens 80 % je Datei) | `./dev.sh coverage` |
| PHPUnit / gefiltert | `./dev.sh test` / `./dev.sh test-filter` |
| PHPStan | `./dev.sh analyse` |
| E2E in Chromium (optional einzelne Spec) | `./dev.sh e2e [tests/e2e/games.spec.ts]` |
| E2E in allen vier Browsern und Installer gleichzeitig | `./dev.sh e2e-all` |
| E2E in ausgewählten Browsern | `./dev.sh e2e-browser firefox safari-mobile -- --grep "Abstimmung"` |
| Nur den Installer-Test | `./dev.sh e2e-browser installer` |
| Reste abgebrochener E2E-Läufe entfernen | `./dev.sh e2e-stop` |
| Screenshots der Hilfe erneuern | `./dev.sh help-screenshots` |

**E2E-Umgebung**: Jeder Browser wird in 2 Teile aufgeteilt (Playwright `--shard`, ändern mit `E2E_SHARDS=<n>`;
bei einzelnen Specs wird nicht aufgeteilt). Jeder Teil bekommt ein eigenes Compose-Projekt
(`teamcontrol-e2e-<browser>-<teil>`) mit MariaDB im Speicher (frisch aus `tests/e2e/seed.sql`), PHP und Apache;
es wird danach wieder entfernt. Alle Teile laufen gleichzeitig und beeinflussen sich nicht, die
Entwicklungsdatenbank bleibt unberührt. Der Playwright-Container teilt sich das Netzwerk mit dem Apache, die Tests
laufen also gegen `https://localhost/` (Zertifikat aus `docker/certs`, Zertifikatsfehler werden ignoriert).
Das Playwright-Image hat automatisch die Version aus `package-lock.json`.

Laufzeiten (24 Kerne): `./dev.sh check` ≈ 16 s, `./dev.sh e2e-all` ≈ 25 s, `./dev.sh coverage` ≈ 26 s. Mehr als 2
Teile bringen keinen Gewinn mehr und führen unter Last vereinzelt zu Zeitüberschreitungen. Messungen und Ideen zur
weiteren Optimierung: [docs/testlaufzeiten.md](docs/testlaufzeiten.md).

**Wartezeiten in Tests**: keine festen Pausen (`waitForTimeout`), sondern auf den erwarteten Zustand warten
(`expect(...)`). Zeitgesteuertes Verhalten (z. B. das Debounce der Spielersuche) mit `page.clock` vorspulen, siehe
`tests/e2e/player_search.spec.ts`.

**Testdaten** (`tests/e2e/seed.sql`): feste Spieler/Mannschaften mit bekannten Hashes (z. B. `testHash` = Admin);
Termine liegen relativ zum Testlauf in der Zukunft (`DATE_ADD(CURDATE(), INTERVAL 60 DAY)`), damit sie nicht
veralten. Jeder Browser startet mit einer frischen Datenbank.

**Installer-Test** (`tests/e2e/installer/`, Playwright-Projekt `installer`): eigene Umgebung mit einer Kopie von
`public/` ohne `config.php` (`var/installer/public`) und leerer Datenbank (`docker-compose.installer.yml`). Die
anderen Projekte ignorieren diesen Ordner.

**Screenshots der Hilfe** (`tests/e2e/help/`, Playwright-Projekt `help`): kein Test, sondern erzeugt die Bilder in
`public/help/screenshots/` neu (`./dev.sh help-screenshots`, z. B. nach Änderungen an der Oberfläche). Eigene
Umgebung (`docker-compose.help.yml`) mit den Vorlagedaten aus `tests/e2e/help/seed.sql` (Mannschaft „Hobby Mixed“,
10 ausgedachte Spieler, Termine relativ zum Datum) und dem Logo aus `tests/e2e/help/uploads/`. Aufgenommen wird als
Smartphone (390 px, doppelte Auflösung), gespeichert als WebP. Neue Bilder: Schritt in
`tests/e2e/help/screenshots.spec.ts` ergänzen und in `public/help/index.html` einbinden. Läuft nicht in `check`.

Ergebnisse je Teil: `playwright-report/<id>/index.html`, Screenshots/Traces in `test-results/<id>/`, die
Konsolenausgabe in `var/e2e/<id>.log` (`<id>` = z. B. `firefox-2`).

Lokal gegen die laufende Entwicklungsumgebung (Playwright im Host installiert):
`npx playwright test` nutzt `https://localhost:8444/` – Achtung, das verändert die Entwicklungsdatenbank und
erwartet die Seed-Daten.

## Testabdeckung

```bash
./dev.sh coverage                                  # alle Browser + Installer
COVERAGE_BROWSERS=chromium ./dev.sh coverage       # schneller beim Entwickeln
COVERAGE_UNCOVERED=1 ./dev.sh coverage             # zusätzlich die nicht ausgeführten Zeilen
```

Gemessen werden alle PHP-Dateien unter `public/` (ohne `config.php` und `config-template.php`), Zeilenabdeckung
mit Xdebug:

1. PHPUnit schreibt `var/coverage/php-unit.cov`.
2. In den E2E-Umgebungen lädt PHP `docker/coverage/prepend.php` vor jedem Request (`docker-compose.coverage.yml`)
   und schreibt je Request eine Datei nach `var/coverage/php-e2e/`.
3. `docker/coverage/merge.php` führt alles zusammen: HTML-Bericht `var/coverage/html/index.html` und eine
   Übersicht je Datei. Liegt eine Datei unter `COVERAGE_MIN` (Standard 80 %), schlägt die Aktion fehl.

Regel: **jede Datei mindestens 80 %**. Logik gehört in Funktionen unter `public/includes/` und wird per PHPUnit
getestet; die Seiten selbst (HTML, Weiterleitungen) decken die E2E-Tests ab.

## HTTPS lokal

`./dev.sh cert` erzeugt `docker/certs/cert.pem` und `key.pem` für `localhost`, `127.0.0.1`, `::1` und die LAN-IP
(für Tests mit dem Handy im WLAN: `https://<LAN-IP>:8444`). Apache aktiviert HTTPS, sobald die Dateien existieren.

- Mit **mkcert** (empfohlen) wird eine lokale CA im System und in den Browsern installiert, es gibt keine Warnung.
  Installation z. B. `sudo apt install mkcert libnss3-tools`. Für das Handy die CA (`mkcert -CAROOT`,
  `rootCA.pem`) dort als vertrauenswürdig installieren.
- Ohne mkcert wird mit openssl ein selbstsigniertes Zertifikat erzeugt (Browser-Warnung).

Die Zertifikate sind nicht in Git. Unter HTTPS setzt die Anwendung das Login-Cookie mit `Secure`.

## Debugging (Xdebug)

Xdebug ist im PHP-Container aktiv, startet aber nur auf Anforderung (`xdebug.start_with_request=trigger`): Browser-
Erweiterung „Xdebug Helper“ oder Parameter `?XDEBUG_TRIGGER=1`. Die IDE lauscht auf Port 9003; Pfad-Mapping
Projektverzeichnis → `/var/www/html`.

## Release

```bash
./dev.sh release
```

Fragt nach der Version (Vorschlag: aktuelle aus `public/includes/footer.php`), trägt sie im Footer ein und erstellt
`teamcontrol_<version>.zip` mit dem Inhalt von `public/` (ohne `config.php` und `uploads/`). Auf dem Webserver
entpacken, DocumentRoot auf den entpackten Ordner setzen; ohne `config.php` startet der Installer. Bei einem Update
`config.php` und `uploads/` auf dem Server behalten.

### Auf hb02.de veröffentlichen

```bash
./dev.sh publish
```

Warnt zuerst vor nicht committeten Änderungen und fragt, ob eine neue Versionsnummer vergeben werden soll
(Vorschlag: Patch-Version + 1). Die Version wird erst nach der letzten Rückfrage im Footer eingetragen; bei Abbruch
bleibt nichts geändert. Danach kopiert der Befehl den Inhalt von `public/` per `rsync` über SSH nach `hb02@hb02.de:/var/www/vhosts/hb02.de/httpdocs/`.
`config.php` und `uploads/` werden nicht übertragen, die Dateien auf dem Server bleiben also erhalten. Dateien, die
lokal gelöscht wurden, bleiben auf dem Server liegen und müssen dort von Hand entfernt werden. Voraussetzung: `rsync`
lokal und auf dem Server sowie ein SSH-Zugang (am besten per Schlüssel). Ein anderes Ziel lässt sich in `.env` über
`PUBLISH_HOST` und `PUBLISH_PATH` einstellen.

## Font Awesome

`public/css/fontawesome.min.css` enthält nur die genutzten Icons, die Schriften in `public/css/webfonts/` sind auf
diese Zeichen verkleinert. Neues Icon: Codepoint in `FA_UNICODES` in `dev.sh` und die CSS-Regel ergänzen, dann
`./dev.sh fontawesome`.
Der Befehl trägt außerdem den Prüfwert der Schriften in deren URLs im CSS ein (`?v=…`).

CSS und JS werden in den Seiten über `assetUrl()` (`public/includes/assets.php`) mit Prüfwert des Inhalts
eingebunden. Neue Stylesheets oder Skripte ebenfalls so einbinden, sonst sehen Benutzer nach einem Update die alte
Fassung aus dem Browser-Cache.
