# Umsetzungsstand

Alle Funktionen aus [fachlichkeit.md](./fachlichkeit.md) sind umgesetzt. Hier stehen nur offene Punkte und
Auffälligkeiten. Erledigtes wird gelöscht.

## Offen

| Thema | Beschreibung |
|---|---|
| Rechte beim Bearbeiten von Spielern | `includes/actions.php`, `actionEditPlayer`: Ein Mannschaftsadmin darf jeden Spieler bearbeiten – geprüft wird, ob er irgendwo Admin ist, nicht ob der bearbeitete Spieler in seiner Mannschaft ist. |
| ICS-Import lädt beliebige URLs | `fetchIcsContent` folgt jeder URL (auch interne Adressen). Für Mannschaftsadmins zugänglich → ggf. auf http/https und öffentliche Hosts beschränken. |
| Schema-Änderungen | Es gibt keine Migrationen (`meta_info.version` existiert, wird aber nicht ausgewertet). |
| E2E unter Last | Mit 10 s Limit je Test kann unter hoher Last (z. B. mehrere Umgebungen mit Xdebug) vereinzelt ein Test in eine Zeitüberschreitung laufen. `./dev.sh coverage` nutzt deshalb 20 s. |
