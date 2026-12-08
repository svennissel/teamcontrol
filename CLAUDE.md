# Projektvorgaben

TeamControl: Webanwendung für Sportmannschaften – Spiele und Trainings planen, Spieler stimmen ihre Teilnahme ab.
Login ohne Passwort über einen persönlichen Hash-Link. PHP 8.5 ohne Framework, MariaDB/MySQL, Vanilla CSS/JS.

Einstieg: [docs/README.md](./docs/README.md) (Übersicht aller Dokumente) ·
Entwickler-Anleitung: [ENTWICKLUNG.md](./ENTWICKLUNG.md) ·
Offenes: [docs/umsetzungsstand.md](./docs/umsetzungsstand.md)

## Arbeitsweise

- Alles läuft in Docker über `./dev.sh` (Übersicht: `./dev.sh help`). Lokal wird kein PHP, MariaDB oder Node
  vorausgesetzt. Keine Skripte für Windows.
- Vor dem Commit: `./dev.sh check` (PHPUnit, PHPStan, E2E in Chromium + Installer). E2E in allen Browsern: `./dev.sh e2e-all`.
- Neue Funktionen bekommen Tests: Logik in `public/includes/` → PHPUnit (`tests/`), Oberfläche → Playwright
  (`tests/e2e/`, Testdaten in `tests/e2e/seed.sql`, Termine relativ zum Datum). Unit-Tests bevorzugen:
  Logik nicht in Seiten-Skripte schreiben, sondern als Funktion ohne `header()`/`exit` in `public/includes/`.
- Testabdeckung: jede Datei mindestens 80 % (PHPUnit + E2E zusammen), prüfen mit `./dev.sh coverage`.
- Sprache: Oberfläche, Kommentare und Doku auf Deutsch.

## Dokumentation pflegen

- Bei jeder Änderung die betroffenen Dokumente unter `docs/` im selben Commit anpassen (Regeln: docs/README.md).
- Neue Tabellen/Spalten: `public/sql/schema.sql`, `tests/e2e/seed.sql`, `tests/DatabaseTestCase.php` (SQLite)
  und [docs/datenmodell.md](./docs/datenmodell.md) gemeinsam ändern.

## Grenzen

- `public/config.php` ist lokal erzeugt (Installer bzw. `./dev.sh config`) und nicht in Git.
- Es gibt keine Migrationen: `schema.sql` beschreibt den Stand einer Neuinstallation. Ändert sich das Schema, muss
  der Weg für bestehende Installationen mit dem Benutzer abgestimmt werden.
- Produktivserver und Releases: nur `./dev.sh release` erzeugt das Zip, das Hochladen macht der Benutzer selbst
  (auch `./dev.sh publish` startet nur der Benutzer).
