# Dokumentation – TeamControl

Einstiegspunkt für Menschen und KI. Jedes Dokument hat einen klar abgegrenzten Inhalt; beim Suchen zuerst hier
nachsehen, welches Dokument zuständig ist.

| Dokument | Inhalt |
|---|---|
| [umsetzungsstand.md](./umsetzungsstand.md) | Bekannte offene Punkte, Auffälligkeiten, Ideen. Einstieg vor jeder neuen Aufgabe. |
| [fachlichkeit.md](./fachlichkeit.md) | Was die Anwendung tut und warum: Zielbild, Begriffe, Rollen und Rechte, Termine, Abstimmung, Mannschaften, Spieler, Login, Installer |
| [architektur.md](./architektur.md) | Wie sie gebaut ist: Verzeichnisse, Seiten und Request-Ablauf, Sicherheit (Login, Session, CSRF), Konfiguration, Tests |
| [datenmodell.md](./datenmodell.md) | Tabellen, Spalten und Beziehungen |
| [testlaufzeiten.md](./testlaufzeiten.md) | Messungen und Optimierungen der Testlaufzeiten, Ansatzpunkte für weitere Optimierung |
| [../ENTWICKLUNG.md](../ENTWICKLUNG.md) | Einrichtung mit Docker, `dev.sh`, Tests, HTTPS, Debugging, Release |
| [../readme.md](../readme.md) | Produktbeschreibung mit Screenshots (für Besucher des Repositorys) |
| [../CLAUDE.md](../CLAUDE.md) | Arbeitsregeln für die KI |

Weitere Ordner:

- [`images/`](./images/) – Screenshots für die `readme.md`
- `public/help/index.html` – Hilfe für Endanwender (in der Anwendung verlinkt): erst Spiele, Training, Abstimmen und
  Fragen, danach getrennt der Teil „Für Trainer und Admins“. Screenshots unter `public/help/screenshots/` werden
  mit `./dev.sh help-screenshots` erzeugt (siehe ENTWICKLUNG.md). Bei Änderungen an der Bedienung die Hilfe mitpflegen.

## Pflege

- Die Dokumente beschreiben nur den **aktuellen Stand**. Überholtes wird ersetzt oder gelöscht, nicht markiert.
- Wird etwas umgesetzt oder geändert: zuständiges Dokument im selben Commit anpassen; erledigte Punkte aus
  `umsetzungsstand.md` entfernen.
- Status-Marker nur bei Offenem: ⬜ offen, 🟡 teilweise. Alles ohne Marker ist umgesetzt. Fachliche Soll-Regeln
  stehen in `fachlichkeit.md` mit Marker, die Aufgabe dazu in `umsetzungsstand.md`.
- Neues Thema, das in kein Dokument passt: neue Datei unter `docs/` anlegen und hier in der Tabelle eintragen.
  Lieber ein weiteres kurzes Dokument als ein unübersichtliches langes.
- Schreibstil: kurze Abschnitte, Tabellen und Listen, Datei- und Funktionsnamen in `Code`-Schrift, damit sie sich
  per Suche finden lassen. Verweise auf Code mit Pfad (z. B. `public/includes/auth.php`), nicht mit Zeilennummer.
