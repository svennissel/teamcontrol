# Testlaufzeiten

Messungen, Ursachen und Optimierungen der Testlaufzeiten – Grundlage für weitere Optimierungen.
Gemessen am 08.12.2026 auf dem Entwicklungsrechner (24 Kerne, 62 GB RAM), 41 E2E-Tests je Browser + 4 Installer-Tests.

## Aktueller Stand

| Aufruf | vorher | jetzt |
|---|---|---|
| PHPUnit (128 Tests) | 0,03 s | 0,03 s – kein Handlungsbedarf |
| `./dev.sh e2e-browser chromium` | 22–27 s | 13 s |
| `./dev.sh e2e-all` (4 Browser + Installer) | 34–40 s | 23–28 s |
| `./dev.sh coverage` | 41 s | 26 s |
| `./dev.sh check` | – | 16 s |

Die Gesamtdauer von `e2e-all` und `coverage` bestimmen **Firefox und Safari mobil**: Sie brauchen für dieselben
Tests etwa doppelt so lange wie Chromium (je Teil ≈ 14–16 s gegenüber ≈ 8 s).

## Woraus sich die Zeit zusammensetzt

| Anteil | Dauer | Bemerkung |
|---|---|---|
| Umgebung starten (MariaDB mit Seed, PHP, Apache, Playwright-Container) | ≈ 4,3 s (vorher 5,3 s) | je Umgebung, läuft parallel |
| Umgebung abbauen | ≈ 1,6 s | |
| PHP-Image prüfen (`docker compose build --quiet php`) | ≈ 0,8 s | einmal je Lauf |
| Tests | Rest | |

## Umgesetzte Optimierungen

1. **Feste Wartezeiten entfernt.** `player_search.spec.ts` wartete nach jeder Eingabe 600 ms auf das Debounce
   (500 ms). Jetzt hält `page.clock` die Uhr der Seite an und spult gezielt vor (`page.clock.runFor`). Die
   Suchtests dauern ≈ 0,2 s statt 0,75–1,6 s und prüfen die Debounce-Grenze sogar genauer (499 ms → noch nichts
   gefiltert, 500 ms → gefiltert). In `trainings.spec.ts` ersetzt ein `expect(...).toHaveCount(0)` eine feste Pause.
2. **Aufteilung je Browser (Shards).** Jeder Browser läuft in `E2E_SHARDS` Teilen (Standard 2), jeder Teil in einer
   eigenen Umgebung mit eigener Datenbank – die Tests beeinflussen sich nicht. Messung `e2e-all`:

   | `E2E_SHARDS` | Dauer | Bemerkung |
   |---|---|---|
   | 1 | 34 s | |
   | 2 | 23 s | **Standard** |
   | 3 | 25 s | kein Gewinn mehr |
   | 4 | 25 s | vereinzelt Zeitüberschreitungen (17 Umgebungen gleichzeitig) |

   Bei einem einzelnen Browser bringen 2 Teile fast den vollen Gewinn (22 s → 13 s, 3–4 Teile ebenfalls ≈ 13 s).
3. **Schnellerer Health-Check der E2E-Datenbank** (`start_interval: 250ms` in `docker-compose.yml`): Die Tests
   beginnen, sobald MariaDB bereit ist, statt bis zu 2 s auf die nächste Prüfung zu warten (≈ –1 s je Umgebung).
4. **Coverage-Läufe mit 20 s Limit je Test** (statt 10 s): Mit Xdebug misst PHP jeden Request; unter dieser Last
   lief vorher vereinzelt ein Test in eine Zeitüberschreitung.

## Langsamste Tests (nach der Optimierung)

| Test | Chromium | Firefox | Safari mobil | Ursache |
|---|---|---|---|---|
| `trainings.spec.ts` – Zwei wöchentliche Trainingsserien | 1,3–1,8 s | 2,7 s | 1,8 s | viele Seitenwechsel: anlegen, als anderer Spieler abstimmen, neu laden, aufräumen |
| `games.spec.ts` – Kompletter Spiel-Lebenszyklus | 1,4 s | 2,3 s | 2,9 s | anlegen, bearbeiten, abstimmen, löschen über die Oberfläche |
| `trainings.spec.ts` – Kompletter Trainings-Lebenszyklus | 1,0 s | 2,0 s | 1,3 s | wie oben |
| `trainings.spec.ts` – Wöchentliches Training, Termine einzeln abstimmen | 1,1 s | 1,7 s | 1,2 s | wie oben |
| `attendance_modal_title.spec.ts` – Titel nach Abstimmung | 0,7 s | 1,0 s | 1,7 s | Login + Dialoge |

Alle übrigen Tests liegen unter 1 s. Die langen Tests sind echte Abläufe über mehrere Seiten – sie sind nicht
durch Wartezeiten, sondern durch die Zahl der Seitenaufrufe langsam.

## Ansatzpunkte für weitere Optimierung

Nach erwartetem Nutzen geordnet, noch nicht umgesetzt:

| Idee | Erwartung | Zu beachten |
|---|---|---|
| **Firefox/Safari gezielt stärker aufteilen** (z. B. Chromium 1 Teil, Firefox/Safari 3 Teile) | `e2e-all` könnte auf ≈ 18–20 s sinken, weil die langsamen Browser die Dauer bestimmen | `E2E_SHARDS` ist derzeit für alle Browser gleich; in `e2e_run` (`dev.sh`) je Browser festlegen |
| **Login über gespeicherten Zustand** statt `login.php` in jedem Test (Playwright `storageState` bzw. Session-Cookie setzen) | spart je Test 1–2 Seitenaufrufe (Login leitet per JavaScript weiter) | Login selbst bleibt in `login.spec.ts` getestet; Sessions sind je Umgebung, der Zustand muss pro Teil erzeugt werden |
| **Testdaten direkt anlegen** statt über die Oberfläche (z. B. Termine für Abstimmungstests im Seed) | Abstimmungstests würden deutlich kürzer | Anlegen/Bearbeiten muss trotzdem je einmal über die Oberfläche getestet bleiben |
| **Umgebungen wiederverwenden** statt je Lauf neu starten (Datenbank vor jedem Lauf aus einem Abzug zurücksetzen) | spart ≈ 4–6 s je Lauf | Komplexer; Gefahr von Zustandsresten zwischen Läufen |
| **Mehrere Worker in einer Umgebung** (`workers > 1`) | weniger Umgebungen nötig | Tests teilen sich dann eine Datenbank: Testdaten müssten je Test eindeutig sein. Die Shards vermeiden das bewusst. |

Nicht lohnend: PHPUnit (0,03 s) und mehr als 2 Shards bei allen Browsern gleichzeitig.

## So misst man nach

```bash
./dev.sh e2e-browser firefox > /tmp/e2e.log 2>&1      # ein Browser, ein Teil (Ausgabe direkt)
E2E_SHARDS=1 ./dev.sh e2e-browser firefox             # ohne Aufteilung
# die 10 langsamsten Tests aller Teile (Dauer in Sekunden)
sed 's/\x1b\[[0-9;]*m//g' var/e2e/*.log | grep -E '✓|✘' \
  | sed -E 's/.*› (tests[^ ]+) › (.*) \(([0-9.]+)(m?s)\)$/\3 \4 \1 \2/' \
  | awk '{ t = $2 == "ms" ? $1 / 1000 : $1; $1 = $2 = ""; printf "%6.2f s %s\n", t, $0 }' | sort -rn | head
time E2E_SHARDS=3 ./dev.sh e2e-all                    # Gesamtdauer mit anderer Aufteilung
```

Die Playwright-Ausgabe (`list`) zeigt die Dauer je Test in Klammern; bei mehreren Teilen steht sie in
`var/e2e/<id>.log`.

Regeln für neue Tests: keine festen Pausen (`waitForTimeout`), sondern auf den erwarteten Zustand warten
(`expect(...)`); zeitgesteuertes Verhalten mit `page.clock` vorspulen; Tests unabhängig voneinander halten, damit
die Aufteilung in Shards funktioniert.
