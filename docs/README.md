# Dokumentation – TeamControl

Einstiegspunkt für Menschen und KI. Jedes Dokument hat einen klar abgegrenzten Inhalt; beim Suchen zuerst hier
nachsehen, welches Dokument zuständig ist.

| Dokument | Inhalt |
|---|---|
| [umsetzungsstand.md](./umsetzungsstand.md) | Bekannte offene Punkte, Auffälligkeiten, Ideen. Einstieg vor jeder neuen Aufgabe. |
| [fachlichkeit.md](./fachlichkeit.md) | Was die Anwendung tut: Rollen, Rechte, Spiele, Trainings, Abstimmung, Mannschaften, Spieler, Login, Installer |
| [architektur.md](./architektur.md) | Wie sie gebaut ist: Verzeichnisse, Seiten und Request-Ablauf, Sicherheit (Login, Session, CSRF), Konfiguration, Tests |
| [datenmodell.md](./datenmodell.md) | Tabellen, Spalten und Beziehungen |
| [../ENTWICKLUNG.md](../ENTWICKLUNG.md) | Einrichtung mit Docker, `dev.sh`, Tests, HTTPS, Debugging, Release |
| [../readme.md](../readme.md) | Produktbeschreibung mit Screenshots (für Besucher des Repositorys) |
| [../CLAUDE.md](../CLAUDE.md) | Arbeitsregeln für die KI |

Weitere Ordner:

- [`images/`](./images/) – Screenshots für die `readme.md`
- `public/help/index.html` – Hilfe für Endanwender (in der Anwendung verlinkt), eigene Screenshots unter `public/help/screenshots/`

## Pflege

- Die Dokumente beschreiben nur den **aktuellen Stand**. Überholtes wird ersetzt oder gelöscht, nicht markiert.
- Wird etwas umgesetzt oder geändert: zuständiges Dokument im selben Commit anpassen; erledigte Punkte aus
  `umsetzungsstand.md` entfernen.
- Neues Thema, das in kein Dokument passt: neue Datei unter `docs/` anlegen und hier in der Tabelle eintragen.
  Lieber ein weiteres kurzes Dokument als ein unübersichtliches langes.
- Schreibstil: kurze Abschnitte, Tabellen und Listen, Datei- und Funktionsnamen in `Code`-Schrift, damit sie sich
  per Suche finden lassen. Verweise auf Code mit Pfad (z. B. `public/includes/auth.php`), nicht mit Zeilennummer.
