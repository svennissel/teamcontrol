# Umsetzungsstand

Alles in [fachlichkeit.md](./fachlichkeit.md) ohne Marker ist umgesetzt. Hier stehen nur offene Punkte und
Auffälligkeiten. Erledigtes wird gelöscht.
Marker: ⬜ offen, 🟡 teilweise. Offenes finden: `grep -rn "⬜\|🟡" docs/*.md`.

## Offen

| Thema | Beschreibung |
|---|---|
| ⬜ Rechte beim Bearbeiten von Spielern (Fehler) | Soll: nur Spieler der eigenen Mannschaften. Ist: `actionEditPlayer` (`includes/actions.php`) prüft nur, ob der Mannschaftsadmin irgendwo Admin ist. |
| ⬜ Login-Link neu erzeugen | Admins sollen einen neuen Hash für einen Spieler erzeugen können, der alte wird ungültig. |
| ⬜ Mehrere Vereine | Ziel: mehrere getrennte Vereine je Installation, Spieler können vereinsübergreifend mit einem Link teilnehmen. Datenmodell kennt bisher keinen Verein. |
| 🟡 ICS-Import anderer Verbände | Sportartunabhängig gewollt, erprobt ist nur das Format des BFS-Ergebnisdienstes (Volleyball). |
| ⬜ ICS-Import lädt beliebige URLs | `fetchIcsContent` folgt jeder URL (auch interne Adressen). Für Mannschaftsadmins zugänglich → ggf. auf http/https und öffentliche Hosts beschränken. |
| Schema-Änderungen | Es gibt keine Migrationen (`meta_info.version` existiert, wird aber nicht ausgewertet). |
| E2E unter Last | Mit 10 s Limit je Test kann unter hoher Last (z. B. mehrere Umgebungen mit Xdebug) vereinzelt ein Test in eine Zeitüberschreitung laufen. `./dev.sh coverage` nutzt deshalb 20 s. |
