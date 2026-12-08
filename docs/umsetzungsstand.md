# Umsetzungsstand

Alles in [fachlichkeit.md](./fachlichkeit.md) ohne Marker ist umgesetzt. Hier stehen nur offene Punkte und
Auffälligkeiten. Erledigtes wird gelöscht.
Marker: ⬜ offen, 🟡 teilweise. Offenes finden: `grep -rn "⬜\|🟡" docs/*.md`.

## Offen

| Thema | Beschreibung |
|---|---|
| ⬜ Login-Link neu erzeugen | Admins sollen einen neuen Hash für einen Spieler erzeugen können, der alte wird ungültig. |
| ⬜ Mehrere Vereine | Ziel: mehrere getrennte Vereine je Installation, Spieler können vereinsübergreifend mit einem Link teilnehmen. Datenmodell kennt bisher keinen Verein. |
| 🟡 ICS-Import anderer Verbände | Sportartunabhängig gewollt, erprobt ist nur das Format des BFS-Ergebnisdienstes (Volleyball). |
| 🟡 ICS-Import: Grenzen | Wiederkehrende Termine (`RRULE`) werden nicht ausgewertet (nur der erste Termin). Die Prüfung auf interne Adressen löst den Namen vor dem Abruf auf; ein Server, der beim Abruf anders antwortet (DNS-Rebinding), wird nicht erkannt. |
| ⬜ Session-Handling (Review 1.1.0) | Kein `session_regenerate_id` nach dem Login, CSRF-Token nicht an die Session gebunden (gilt ein Jahr), der 2-Minuten-Cache von `isClubAdmin()` wird beim Wechsel auf einen anderen Login-Link nicht zurückgesetzt (bis zu 2 Minuten falsche Navigation), `register_team.php` fügt angemeldete Spieler per GET hinzu. Vorsicht: Das zustandslose CSRF-Token wurde eingeführt, weil abgelaufene Sessions Probleme machten – vor Änderungen klären. |
| ⬜ Für andere abstimmen ist versteckt | Das Menü öffnet sich nur bei langem Drücken oder Rechtsklick auf einen Abstimmknopf, ohne Hinweis und nicht per Tastatur (`showVoteTargetMenu` in `includes/footer.php`). Alternative: in der Teilnehmerliste. |
| Schema-Änderungen | Es gibt keine Migrationen (`meta_info.version` existiert, wird aber nicht ausgewertet). |
| E2E unter Last | Mit 10 s Limit je Test kann unter hoher Last (z. B. mehrere Umgebungen mit Xdebug) vereinzelt ein Test in eine Zeitüberschreitung laufen. `./dev.sh coverage` nutzt deshalb 20 s. |
