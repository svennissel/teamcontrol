#!/usr/bin/env bash
# ---------------------------------------------------------------------------
# Entwickler-Werkzeug für TeamControl.
#
#   ./dev.sh            interaktives Menü
#   ./dev.sh <aktion>   Aktion direkt ausführen (z. B. ./dev.sh check)
#   ./dev.sh help       alle Aktionen auflisten
#
# Alle Befehle laufen in Docker (siehe ENTWICKLUNG.md). Lokal wird nur Docker mit
# Compose-Plugin benötigt – kein PHP, keine Datenbank, kein Node.
# ---------------------------------------------------------------------------
set -uo pipefail

cd "$(dirname "$(readlink -f "$0")")" || exit 1

# Werte aus .env (optional), sonst die Standardwerte aus docker-compose.yml
env_value() { # env_value <Name> <Standard>
    local v=
    [[ -f .env ]] && v=$(grep -E "^$1=" .env | tail -1 | cut -d= -f2- || true)
    printf '%s' "${v:-$2}"
}
APP_PORT=$(env_value APP_PORT 8081)
HTTPS_PORT=$(env_value HTTPS_PORT 8444)
DB_PASS=$(env_value DB_PASSWORD teamcontrol)
DB_USER=teamcontrol
DB_NAME=teamcontrol
CERT_DIR=docker/certs
# HTTPS, sobald ein Zertifikat da ist (./dev.sh cert, legt auch ./dev.sh setup an)
if [[ -f $CERT_DIR/key.pem ]]; then APP_URL="https://localhost:$HTTPS_PORT"; else APP_URL="http://localhost:$APP_PORT"; fi

# Container schreiben Dateien (vendor/, node_modules/, Release) mit der UID des Entwicklers
export HOST_UID HOST_GID
HOST_UID=$(id -u)
HOST_GID=$(id -g)
# Playwright-Image passend zur installierten Version (package-lock.json)
export PLAYWRIGHT_VERSION
PLAYWRIGHT_VERSION=$(grep -A1 '"node_modules/@playwright/test"' package-lock.json 2>/dev/null \
    | grep -oE '[0-9]+\.[0-9]+\.[0-9]+' | head -1)
PLAYWRIGHT_VERSION=${PLAYWRIGHT_VERSION:-1.58.1}

DC=(docker compose)
DC_E2E=("${DC[@]}" --profile e2e)
CONFIG=public/config.php

# --- Ausgabe ---------------------------------------------------------------
if [[ -t 1 ]]; then
    B=$'\e[1m'; DIM=$'\e[2m'; RED=$'\e[31m'; GRN=$'\e[32m'; YEL=$'\e[33m'; CYN=$'\e[36m'; R=$'\e[0m'
else
    B= DIM= RED= GRN= YEL= CYN= R=
fi

info() { printf '%s==>%s %s\n' "$CYN$B" "$R" "$*"; }
ok()   { printf '%s✔%s %s\n' "$GRN$B" "$R" "$*"; }
warn() { printf '%s!%s %s\n' "$YEL$B" "$R" "$*"; }
err()  { printf '%s✘%s %s\n' "$RED$B" "$R" "$*" >&2; }

# Befehl anzeigen und ausführen
run() {
    printf '%s$ %s%s\n' "$DIM" "$*" "$R"
    "$@"
}

confirm() {
    local answer
    read -r -p "${YEL}?${R} $1 [j/N] " answer
    [[ $answer =~ ^[jJyY]$ ]]
}

ask() { # ask <Prompt> <Variable> [Default]
    local prompt=$1 var=$2 def=${3:-} value
    [[ -n $def ]] && prompt+=" [$def]"
    read -r -p "$prompt: " value
    printf -v "$var" '%s' "${value:-$def}"
}

require_docker() {
    if ! command -v docker >/dev/null 2>&1 || ! docker compose version >/dev/null 2>&1; then
        err "Docker mit Compose-Plugin wird benötigt."
        exit 1
    fi
}

# Startet die Container, falls der PHP-Container nicht läuft
ensure_up() {
    if [[ -z $("${DC[@]}" ps --status running -q php 2>/dev/null) ]]; then
        info "Container laufen nicht – starte sie …"
        run "${DC[@]}" up -d || return 1
    fi
}

# Befehl im PHP-Container mit der UID des Entwicklers (Dateien gehören danach nicht root)
php_exec() {
    local -a tty=()
    [[ -t 0 && -t 1 ]] || tty=(-T)
    ensure_up && run "${DC[@]}" exec "${tty[@]}" -u "$HOST_UID:$HOST_GID" -e HOME=/tmp -e XDEBUG_MODE=off php "$@"
}

# SQL in der Entwicklungsdatenbank; Abfrage über stdin oder als Argument
sql() {
    local -a tty=()
    [[ -t 0 && -t 1 ]] || tty=(-T)
    "${DC[@]}" exec "${tty[@]}" mariadb mariadb -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" "$@"
}

# Node-Befehle (npm, npx) im Playwright-Image – dort ist Node und die passende Browser-Version vorhanden
node_run() { run "${DC_E2E[@]}" run --rm --no-deps e2e "$@"; }

# --- Konfiguration ---------------------------------------------------------
# public/config.php für Docker: Datenbank-Zugang aus den Umgebungsvariablen des PHP-Containers
# (Entwicklung: teamcontrol, E2E: teamcontrol_test), sonst wie config-template.php.
write_config() {
    local key
    key=$(od -An -N16 -tx1 /dev/urandom | tr -d ' \n')
    sed -e "s|^const DATABASE_HOST = '{DATABASE_HOST}';|define('DATABASE_HOST', getenv('DB_HOST') ?: 'mariadb');|" \
        -e "s|^const DATABASE = '{DATABASE}';|define('DATABASE', getenv('DB_DATABASE') ?: 'teamcontrol');|" \
        -e "s|^const DATABASE_USER = '{DATABASE_USER}';|define('DATABASE_USER', getenv('DB_USERNAME') ?: 'teamcontrol');|" \
        -e "s|^const DATABASE_PASSWORD = '{DATABASE_PASSWORD}';|define('DATABASE_PASSWORD', getenv('DB_PASSWORD') ?: 'teamcontrol');|" \
        -e "s|{CSRF_ENCRYPTION_KEY}|$key|" \
        public/config-template.php >"$CONFIG"
    grep -q "getenv('DB_PASSWORD')" "$CONFIG" || { err "config-template.php hat ein unerwartetes Format."; return 1; }
    ok "$CONFIG für Docker erzeugt."
}

ensure_config() {
    if [[ ! -f $CONFIG ]]; then
        write_config
    elif ! grep -q "getenv('DB_HOST')" "$CONFIG"; then
        warn "$CONFIG stammt nicht aus dev.sh (z. B. alte lokale Installation)."
        if confirm "Sichern ($CONFIG.bak) und für Docker neu erzeugen?"; then
            mv "$CONFIG" "$CONFIG.bak" && write_config
        fi
    fi
}

# Zertifikat für https://localhost (und die LAN-IP, für Tests mit dem Handy im WLAN).
# Mit mkcert ist es im Browser des Rechners vertrauenswürdig (lokale CA), sonst selbstsigniert per openssl
# (Browser-Warnung). Die E2E-Tests nutzen dasselbe Zertifikat und ignorieren die CA (playwright.config.ts).
write_cert() {
    local lan_ip; lan_ip=$(hostname -I 2>/dev/null | awk '{print $1}')
    mkdir -p "$CERT_DIR"
    if command -v mkcert >/dev/null 2>&1; then
        run mkcert -install || return 1
        # shellcheck disable=SC2086
        run mkcert -cert-file "$CERT_DIR/cert.pem" -key-file "$CERT_DIR/key.pem" localhost 127.0.0.1 ::1 $lan_ip || return 1
    elif command -v openssl >/dev/null 2>&1; then
        warn "mkcert fehlt – erzeuge ein selbstsigniertes Zertifikat (der Browser warnt). Besser: mkcert installieren."
        run openssl req -x509 -newkey rsa:2048 -nodes -days 825 -subj "/CN=localhost" \
            -addext "subjectAltName=DNS:localhost,IP:127.0.0.1,IP:::1${lan_ip:+,IP:$lan_ip}" \
            -keyout "$CERT_DIR/key.pem" -out "$CERT_DIR/cert.pem" 2>/dev/null || return 1
    else
        err "Weder mkcert noch openssl gefunden – siehe ENTWICKLUNG.md, „HTTPS lokal“."
        return 1
    fi
    chmod 0644 "$CERT_DIR/key.pem"   # Apache im Container liest die Datei als anderer Benutzer
    APP_URL="https://localhost:$HTTPS_PORT"
    ok "Zertifikat in $CERT_DIR/ erzeugt: $APP_URL${lan_ip:+ und https://$lan_ip:$HTTPS_PORT}"
}
ensure_cert() { [[ -f $CERT_DIR/key.pem ]] || write_cert; }

ensure_node_modules() {
    [[ -d node_modules/@playwright/test ]] || act_npm_ci
}

# --- Aktionen: Einrichtung & Umgebung --------------------------------------
act_setup() {
    ensure_cert || return 1
    info "Container bauen und starten"
    run "${DC[@]}" up -d --build || return 1
    ensure_config || return 1
    info "PHP-Bibliotheken installieren"
    php_exec composer install || return 1
    info "npm-Pakete installieren (Playwright)"
    act_npm_ci || return 1
    act_db_init || return 1
    ok "Fertig – $APP_URL"
}
act_up() {
    ensure_config || return 1
    run "${DC[@]}" up -d || return 1
    ok "Läuft unter $APP_URL"
}
act_down()           { run "${DC[@]}" down; }
act_rebuild()        { run "${DC[@]}" up -d --build; }
act_cert() {
    write_cert || return 1
    if [[ -n $("${DC[@]}" ps --status running -q apache 2>/dev/null) ]]; then act_restart_apache; fi
}
act_restart_apache() { run "${DC[@]}" restart apache; }
act_status()         { run "${DC[@]}" ps; }
act_logs()           { run "${DC[@]}" logs -f --tail=100 php apache; }
act_shell()          { php_exec bash; }
act_open() {
    if command -v xdg-open >/dev/null; then xdg-open "$APP_URL" >/dev/null 2>&1 & else echo "$APP_URL"; fi
}
act_config() {
    if [[ -f $CONFIG ]] && ! confirm "$CONFIG überschreiben (neuer CSRF-Schlüssel)?"; then return 0; fi
    write_config
}

# --- Aktionen: Abhängigkeiten ----------------------------------------------
act_composer_install() { php_exec composer install; }
act_composer() {
    local cmd; ask "composer-Befehl (ohne 'composer', z. B. 'require foo/bar')" cmd
    [[ -n $cmd ]] || return 0
    # shellcheck disable=SC2086
    php_exec composer $cmd
}
act_npm_ci() { node_run npm ci; }
act_npm() {
    local cmd; ask "npm-Befehl (ohne 'npm', z. B. 'install jsqr')" cmd
    [[ -n $cmd ]] || return 0
    # shellcheck disable=SC2086
    node_run npm $cmd
}

# --- Aktionen: Datenbank ---------------------------------------------------
# Legt das Schema (public/sql/schema.sql) an, falls die Datenbank leer ist, und einen Vereinsadmin
act_db_init() {
    ensure_up || return 1
    if [[ -n $(sql -N -e "SHOW TABLES LIKE 'meta_info'" </dev/null) ]]; then
        ok "Datenbank '$DB_NAME' ist bereits eingerichtet."
    else
        info "Schema importieren (public/sql/schema.sql)"
        sql <public/sql/schema.sql || return 1
        act_admin_create || return 1
    fi
    act_admin_links
}
act_admin_create() {
    local name hash
    ask "Name des Vereinsadmins" name Admin
    hash=$(head -c16 /dev/urandom | base64 | tr '+/' '-_' | tr -d '=')
    sql -e "INSERT INTO players (name, hash, is_club_admin) VALUES ('${name//\'/\'\'}', '$hash', TRUE)" </dev/null || return 1
    ok "Vereinsadmin '$name' angelegt."
}
act_admin_links() {
    info "Login-Links der Vereinsadmins"
    sql -N -e "SELECT name, hash FROM players WHERE is_club_admin = TRUE ORDER BY id" </dev/null |
        while IFS=$'\t' read -r name hash; do
            printf '  %-20s %s/login.php?hash=%s\n' "$name" "$APP_URL" "$hash"
        done
}
act_sql() { ensure_up && sql; }
act_db_dump() {
    local file="var/dump-$(date +%Y%m%d-%H%M%S).sql"
    mkdir -p var
    ensure_up || return 1
    printf '%s$ mariadb-dump … > %s%s\n' "$DIM" "$file" "$R"
    "${DC[@]}" exec -T mariadb mariadb-dump -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" >"$file" \
        && ok "Gesichert: $file"
}
act_db_restore() {
    local file dumps
    mapfile -t dumps < <(ls -1t var/dump-*.sql 2>/dev/null)
    if ((${#dumps[@]})); then
        echo "Vorhandene Sicherungen:"; printf '  %s\n' "${dumps[@]}"
        ask "Datei" file "${dumps[0]}"
    else
        ask "Pfad zur SQL-Datei" file
    fi
    [[ -f $file ]] || { err "Datei nicht gefunden: $file"; return 1; }
    confirm "Entwicklungsdatenbank '$DB_NAME' mit $file überschreiben?" || return 0
    ensure_up || return 1
    "${DC[@]}" exec -T mariadb mariadb -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" <"$file" && ok "Wiederhergestellt."
}
act_db_wipe() {
    warn "Löscht das Docker-Volume mit der Entwicklungsdatenbank und richtet sie neu ein."
    confirm "Wirklich alles löschen?" || return 0
    run "${DC[@]}" down -v || return 1
    run "${DC[@]}" up -d || return 1
    act_db_init
}

# --- Aktionen: Tests & Qualität --------------------------------------------
act_test() { php_exec composer test; }
act_test_filter() {
    local f; ask "PHPUnit-Filter (Klasse oder Methode)" f
    [[ -n $f ]] || return 0
    php_exec vendor/bin/phpunit --filter "$f"
}
act_analyse() { php_exec composer analyse; }

# Browser-Kürzel → Playwright-Projekt (playwright.config.ts)
e2e_project() {
    case $1 in
        chromium) echo chromium ;;
        firefox) echo firefox ;;
        chrome-mobile) echo "Mobile Chrome" ;;
        safari-mobile) echo "Mobile Safari" ;;
        installer) echo installer ;;
        help) echo help ;;
        *) return 1 ;;
    esac
}

# e2e_run <browser…> [-- playwright-argumente…]
# Jeder Browser wird in E2E_SHARDS Teile aufgeteilt (Standard 2, gemessen am schnellsten; werden einzelne Specs
# angegeben, nur 1). Jeder Teil läuft in einer eigenen Umgebung (Compose-Projekt teamcontrol-e2e-<browser>[-<teil>]:
# MariaDB im Speicher mit tests/e2e/seed.sql, PHP, Apache), die danach entfernt wird – die Teile beeinflussen sich
# also nicht. Alle Teile laufen gleichzeitig, ihre Ausgabe steht in var/e2e/<id>.log; läuft nur ein Teil, erscheint
# sie direkt. Berichte: playwright-report/<id>/, Screenshots/Traces: test-results/<id>/.
e2e_run() {
    local -a browsers=() extra=() failed=() pids=() ids=()
    while (($#)); do
        if [[ $1 == -- ]]; then shift; extra=("$@"); break; fi
        browsers+=("$1"); shift
    done
    local b
    for b in "${browsers[@]}"; do e2e_project "$b" >/dev/null || { err "Unbekannter Browser: $b"; return 2; }; done
    ensure_config || return 1
    ensure_cert || return 1
    ensure_node_modules || return 1
    # Gemeinsames PHP-Image einmal bauen, sonst bauen es die parallelen Projekte gleichzeitig
    run "${DC[@]}" build --quiet php || return 1

    local shards=${E2E_SHARDS:-2} arg
    for arg in "${extra[@]}"; do [[ $arg == -* ]] || shards=1; done   # einzelne Specs: nicht aufteilen

    e2e_one() { # e2e_one <browser> <id> <teil> <teile>
        local browser=$1 id=$2 shard=$3 count=$4 rc
        local -a files=("${E2E_FILES[@]}") shard_args=()
        ((count > 1)) && shard_args=(--shard="$shard/$count" --pass-with-no-tests)
        if [[ $browser == installer ]]; then
            # Kopie von public/ ohne config.php, in die der Installer (PHP als www-data) schreiben darf
            rm -rf var/installer && mkdir -p var/installer && cp -a public var/installer/ || return 1
            rm -f var/installer/public/config.php && chmod -R a+rwX var/installer/public
            ((${#files[@]})) || files=(-f docker-compose.yml)
            files+=(-f docker-compose.installer.yml)
        elif [[ $browser == help ]]; then
            ((${#files[@]})) || files=(-f docker-compose.yml)
            files+=(-f docker-compose.help.yml)
        fi
        local -a project=(docker compose "${files[@]}" -p "teamcontrol-e2e-$id" --profile e2e)
        "${project[@]}" run --rm \
            -e PLAYWRIGHT_HTML_OUTPUT_DIR="playwright-report/$id" e2e \
            npx playwright test --project="$(e2e_project "$browser")" --output="test-results/$id" \
            --reporter=list,html "${shard_args[@]}" "${extra[@]}"
        rc=$?
        "${project[@]}" down --remove-orphans >/dev/null 2>&1
        return $rc
    }

    # Aufträge: <browser> <id> <teil> <teile>; der Installer-Test (4 aufeinander aufbauende Tests) wird nicht geteilt
    local -a jobs=()
    local n count
    for b in "${browsers[@]}"; do
        count=$shards
        [[ $b == installer || $b == help ]] && count=1
        for ((n = 1; n <= count; n++)); do
            if ((count == 1)); then jobs+=("$b $b 1 1"); else jobs+=("$b $b-$n $n $count"); fi
        done
    done

    if ((${#jobs[@]} == 1)); then
        info "E2E-Tests in ${browsers[0]}"
        # shellcheck disable=SC2086
        e2e_one ${jobs[0]} || { err "Bericht: playwright-report/${browsers[0]}/index.html"; return 1; }
        return 0
    fi

    mkdir -p var/e2e
    rm -f var/e2e/*.log
    local job id
    for job in "${jobs[@]}"; do
        read -r b id n count <<<"$job"
        e2e_one "$b" "$id" "$n" "$count" >"var/e2e/$id.log" 2>&1 &
        pids+=($!); ids+=("$id")
    done
    info "E2E-Tests in ${browsers[*]}: ${#jobs[@]} Umgebungen gleichzeitig (Ausgabe in var/e2e/) …"
    local i rc summary
    for i in "${!ids[@]}"; do
        id=${ids[$i]}
        rc=0; wait "${pids[$i]}" || rc=$?
        summary=$(grep -E '^ +[0-9]+ (passed|failed|flaky|skipped|did not run)' "var/e2e/$id.log" | xargs)
        if ((rc == 0)); then
            ok "$id: ${summary:-ohne Ergebnis}"
        else
            err "$id: ${summary:-Exit $rc} – var/e2e/$id.log, playwright-report/$id/index.html"
            grep -E '✘|^ +[0-9]+\) ' "var/e2e/$id.log" | sed 's/^/    /' >&2
            failed+=("$id")
        fi
    done
    ((${#failed[@]} == 0))
}
# Weitere Compose-Dateien aller E2E-Projekte (act_coverage: docker-compose.coverage.yml)
E2E_FILES=()
E2E_ALL=(chromium firefox chrome-mobile safari-mobile installer)
act_e2e()     { e2e_run chromium -- "$@"; }
act_e2e_all() { e2e_run "${E2E_ALL[@]}" -- "$@"; }
act_e2e_browser() { # ./dev.sh e2e-browser <browser…|installer> [-- playwright-argumente]
    if (($# == 0)); then
        local list; ask "Browser (${E2E_ALL[*]})" list chromium
        # shellcheck disable=SC2086
        set -- $list
    fi
    e2e_run "$@"
}
act_e2e_stop() { # Umgebungen abgebrochener Läufe entfernen
    local project
    for project in $(docker compose ls -a --format json | grep -oE '"Name":"teamcontrol-e2e-[^"]+"' | cut -d'"' -f4); do
        run docker compose -p "$project" down --remove-orphans
    done
}

# Testabdeckung von PHPUnit und E2E (alle vier Browser) zusammen: HTML-Bericht var/coverage/html/ und Übersicht je
# Datei. Schlägt fehl, wenn eine Datei unter COVERAGE_MIN Prozent (Standard 80) liegt. Siehe docker/coverage/.
# Schneller beim Entwickeln: COVERAGE_BROWSERS=chromium ./dev.sh coverage
act_coverage() {
    local -a failed=()
    ensure_up || return 1
    info "Alte Messdaten löschen (var/coverage/)"
    rm -rf var/coverage || return 1
    # PHP-FPM läuft als www-data und schreibt die Messdaten der E2E-Requests
    mkdir -p var/coverage/php-e2e var/coverage/cache && chmod 0777 var/coverage/php-e2e var/coverage/cache

    info "PHPUnit mit Abdeckung"
    php_exec env XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-php var/coverage/php-unit.cov \
        || failed+=("PHPUnit")
    info "E2E-Tests mit Abdeckung"
    E2E_FILES=(-f docker-compose.yml -f docker-compose.coverage.yml)
    # shellcheck disable=SC2206
    local -a browsers=(${COVERAGE_BROWSERS:-${E2E_ALL[*]}})
    # Xdebug misst jeden Request und alle Umgebungen laufen gleichzeitig: mehr Zeit je Test
    e2e_run "${browsers[@]}" -- --timeout=20000 || failed+=("E2E-Tests")
    E2E_FILES=()

    info "Abdeckung zusammenführen"
    php_exec env COVERAGE_MIN="${COVERAGE_MIN:-80}" COVERAGE_UNCOVERED="${COVERAGE_UNCOVERED:-}" \
        php docker/coverage/merge.php || failed+=("Mindestabdeckung")
    if ((${#failed[@]} > 0)); then
        err "Fehlgeschlagen: ${failed[*]}"
        return 1
    fi
}

# act_check [browser…]: alle Prüfungen, E2E in den angegebenen Browsern (Standard chromium und installer)
act_check() {
    (($#)) || set -- chromium installer
    local -a names=() results=() browsers=("$@")
    step() { # step <Name> <Funktion…>
        local name=$1; shift
        info "$name"
        if "$@"; then results+=("${GRN}✔${R}"); else results+=("${RED}✘${R}"); fi
        names+=("$name")
    }
    step "PHP-Tests (PHPUnit)"        act_test
    step "Statische Analyse (PHPStan)" act_analyse
    step "E2E-Tests (${browsers[*]})" e2e_run "${browsers[@]}"
    echo; echo "${B}Zusammenfassung${R}"
    local i failed=0
    for i in "${!names[@]}"; do
        printf '  %s %s\n' "${results[$i]}" "${names[$i]}"
        [[ ${results[$i]} == *✘* ]] && failed=1
    done
    ((failed == 0)) && ok "Alles grün – bereit zum Commit." || { err "Es gibt Fehler."; return 1; }
}
act_check_all() { act_check "${E2E_ALL[@]}"; }

# Screenshots der Hilfe (public/help/screenshots/) neu erzeugen: tests/e2e/help/screenshots.spec.ts in einer eigenen
# E2E-Umgebung mit den Vorlagedaten aus tests/e2e/help/seed.sql (docker-compose.help.yml), als Smartphone in Chromium.
act_help_screenshots() {
    mkdir -p public/uploads   # Einhängepunkt für das Logo aus tests/e2e/help/uploads
    e2e_run help -- "$@" || return 1
    ok "Screenshots erneuert: public/help/screenshots/"
}

# --- Aktionen: Release & Pflege --------------------------------------------
# Die Versionsnummer steht im Footer (public/includes/footer.php)
FOOTER=public/includes/footer.php
current_version() { grep -oE 'Version [0-9]+\.[0-9]+\.[0-9]+' "$FOOTER" | head -1 | cut -d' ' -f2; }
set_version() { # set_version <x.y.z>
    [[ $1 =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { err "Version im Format x.y.z angeben."; return 1; }
    sed -i "s/Version [0-9]\+\.[0-9]\+\.[0-9]\+/Version $1/" "$FOOTER"
    [[ $(current_version) == "$1" ]] || { err "Version konnte in $FOOTER nicht gesetzt werden."; return 1; }
    ok "Version in $FOOTER: $1"
}
# Warnt vor nicht committeten Änderungen; Rückgabe 1, wenn der Entwickler abbricht
confirm_clean_tree() { # confirm_clean_tree <Ziel, z. B. "ins Release">
    [[ -z $(git status --porcelain 2>/dev/null) ]] && return 0
    warn "Es gibt nicht committete Änderungen – sie kommen mit $1."
    confirm "Trotzdem fortfahren?"
}

# Erstellt teamcontrol_<version>.zip aus public/ (ohne config.php und Uploads) und trägt die Version in
# public/includes/footer.php ein. Installation auf dem Webserver: siehe ENTWICKLUNG.md, „Release“.
act_release() {
    local current version file
    current=$(current_version)
    info "Aktuelle Version: ${current:-unbekannt}"
    ask "Version des Releases" version "$current"
    [[ $version =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { err "Version im Format x.y.z angeben."; return 1; }
    confirm_clean_tree "ins Release" || return 0
    set_version "$version" || return 1
    file="teamcontrol_${version}.zip"
    rm -f "$file"
    php_exec sh -c "cd public && zip -qr ../$file . -x config.php -x config.php.bak -x 'uploads/*' -x '*.DS_Store'" \
        || return 1
    ok "Release erstellt: $file"
}

# Veröffentlicht public/ per rsync über SSH auf hb02.de. Fragt vorher, ob eine neue Versionsnummer vergeben werden
# soll. CSS, JS und Schriften werden mit Prüfwert in der URL eingebunden (assetUrl(), ./dev.sh fontawesome), damit
# Browser nach einem Update nicht die alte Fassung aus dem Cache nehmen. config.php und uploads/ auf dem Server bleiben unangetastet; auf dem Server gelöschte Dateien werden nicht
# entfernt (im Webverzeichnis können weitere Dateien liegen). Ziel änderbar über PUBLISH_HOST/PUBLISH_PATH in .env.
PUBLISH_HOST=$(env_value PUBLISH_HOST hb02@hb02.de)
PUBLISH_PATH=$(env_value PUBLISH_PATH /var/www/vhosts/hb02.de/httpdocs/)
act_publish() {
    local current version major minor patch
    current=$(current_version)
    info "Aktuelle Version: ${current:-unbekannt}"
    # Erst alles abfragen und prüfen, die Version erst kurz vor dem Kopieren eintragen: so warnt
    # confirm_clean_tree nicht über die eigene Versionsänderung, und bei Abbruch bleibt nichts geändert.
    command -v rsync >/dev/null 2>&1 || { err "rsync wird benötigt (z. B. apt install rsync)."; return 1; }
    confirm_clean_tree "auf den Server" || return 0
    version=$current
    if confirm "Neue Versionsnummer vergeben?"; then
        version=
        if [[ -n $current ]]; then
            IFS=. read -r major minor patch <<<"$current"
            version="$major.$minor.$((patch + 1))"
        fi
        ask "Neue Version" version "$version"
        [[ $version =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { err "Version im Format x.y.z angeben."; return 1; }
    fi
    confirm "Version ${version:-unbekannt} nach $PUBLISH_HOST:$PUBLISH_PATH kopieren?" || return 0
    if [[ -n $version && $version != "$current" ]]; then
        set_version "$version" || return 1
    fi
    run rsync -rltz --itemize-changes --chmod=D755,F644 \
        --exclude=/config.php --exclude=/config.php.bak --exclude=/uploads/ --exclude=.DS_Store \
        public/ "$PUBLISH_HOST:${PUBLISH_PATH%/}/" || return 1
    ok "Version ${version:-unbekannt} auf $PUBLISH_HOST veröffentlicht."
}

# Font Awesome verkleinern: nur die in public/css/fontawesome.min.css genutzten Zeichen
# (Download von jsDelivr, pyftsubset aus fonttools in einem Python-Container)
FA_VERSION=7.2.0
FA_UNICODES="U+F00C,U+F059,U+F328,U+F56F,U+F3C5,U+F304,U+F165,U+F164,U+F1F8,U+F2ED,U+F0C0,U+002B,U+003F,U+0046"
act_fontawesome() {
    local base="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@$FA_VERSION/webfonts" tmp font rc=0
    tmp=$(mktemp -d) || return 1
    info "Lade Font Awesome $FA_VERSION"
    for font in fa-solid-900 fa-regular-400; do
        run curl -fsSL "$base/$font.woff2" -o "$tmp/$font.woff2" || { rm -rf "$tmp"; return 1; }
    done
    mkdir -p public/css/webfonts
    info "Erzeuge verkleinerte WOFF2-Dateien"
    run docker run --rm -u "$HOST_UID:$HOST_GID" -e HOME=/tmp -v "$tmp:/in:ro" -v "$PWD/public/css/webfonts:/out" \
        python:3-slim sh -c '
            pip install -q --user --disable-pip-version-check --no-warn-script-location fonttools brotli && export PATH=/tmp/.local/bin:$PATH
            for f in fa-solid-900 fa-regular-400; do
                pyftsubset /in/$f.woff2 --output-file=/out/$f.woff2 --flavor=woff2 --unicodes="$0" \
                    --layout-features="*" --glyph-names --symbol-cmap --legacy-cmap --notdef-glyph \
                    --notdef-outline --recommended-glyphs --name-IDs="*" --name-legacy --name-languages="*" || exit 1
            done' "$FA_UNICODES" || rc=1
    rm -rf "$tmp"
    ((rc == 0)) || return 1
    # Prüfwert der Schriften in die URLs im CSS (Cache-Busting wie assetUrl() in public/includes/assets.php)
    local css=public/css/fontawesome.min.css hash
    for font in fa-solid-900 fa-regular-400; do
        hash=$(md5sum "public/css/webfonts/$font.woff2" | cut -c1-8)
        sed -i -E "s#webfonts/$font\.woff2(\?v=[0-9a-f]+)?\"#webfonts/$font.woff2?v=$hash\"#" "$css"
    done
    grep -q 'woff2?v=' "$css" || { err "$css: Schrift-URLs nicht gefunden."; return 1; }
    ok "public/css/webfonts und $css aktualisiert."
}

# --- Menü-Definition -------------------------------------------------------
# Format: "schlüssel|Beschreibung|funktion"   Zeilen mit "#" sind Überschriften
MENU=(
    "#Einrichtung & Umgebung"
    "setup|Erstmalige Einrichtung (Container, Abhängigkeiten, Datenbank)|act_setup"
    "up|Container starten|act_up"
    "down|Container stoppen|act_down"
    "rebuild|Container neu bauen (Dockerfile geändert)|act_rebuild"
    "restart-apache|Apache neu starten (Konfiguration geändert)|act_restart_apache"
    "cert|HTTPS-Zertifikat für localhost erzeugen (mkcert)|act_cert"
    "status|Container-Status|act_status"
    "logs|Logs ansehen (php, apache)|act_logs"
    "shell|Shell im PHP-Container|act_shell"
    "open|Anwendung im Browser öffnen|act_open"
    "config|public/config.php für Docker neu erzeugen|act_config"
    "#Abhängigkeiten"
    "composer-install|PHP-Bibliotheken installieren|act_composer_install"
    "composer|Beliebigen composer-Befehl ausführen|act_composer"
    "npm-ci|npm-Pakete installieren (npm ci)|act_npm_ci"
    "npm|Beliebigen npm-Befehl ausführen|act_npm"
    "#Datenbank"
    "db-init|Schema anlegen und Vereinsadmin erstellen (falls leer)|act_db_init"
    "admin|Weiteren Vereinsadmin anlegen|act_admin_create"
    "links|Login-Links der Vereinsadmins anzeigen|act_admin_links"
    "sql|SQL-Konsole (teamcontrol)|act_sql"
    "dump|Datenbank sichern (var/)|act_db_dump"
    "restore|Datenbank aus Sicherung wiederherstellen|act_db_restore"
    "wipe|Datenbank löschen & neu einrichten|act_db_wipe"
    "#Tests & Code-Qualität"
    "check|ALLES vor dem Commit prüfen (E2E in Chromium + Installer)|act_check"
    "check-all|ALLES prüfen, E2E in allen vier Browsern + Installer|act_check_all"
    "test|PHP-Tests (PHPUnit)|act_test"
    "test-filter|PHP-Tests gefiltert|act_test_filter"
    "analyse|Statische Analyse (PHPStan)|act_analyse"
    "e2e|E2E-Tests in Chromium (Playwright, ohne Installer)|act_e2e"
    "e2e-all|E2E-Tests in allen vier Browsern und Installer gleichzeitig|act_e2e_all"
    "e2e-browser|E2E-Tests in ausgewählten Browsern|act_e2e_browser"
    "e2e-stop|E2E-Umgebungen abgebrochener Läufe entfernen|act_e2e_stop"
    "help-screenshots|Screenshots der Hilfe erneuern (public/help/screenshots/)|act_help_screenshots"
    "coverage|Testabdeckung PHPUnit + E2E (≥ 80 % je Datei) → var/coverage/html/|act_coverage"
    "#Release & Pflege"
    "release|Release-Zip erstellen (teamcontrol_<version>.zip)|act_release"
    "publish|Auf hb02.de veröffentlichen (rsync über SSH)|act_publish"
    "fontawesome|Font-Awesome-Schriften neu verkleinern|act_fontawesome"
)

print_help() {
    echo "${B}Aufruf:${R} ./dev.sh [aktion] [argumente]"
    local entry key desc
    for entry in "${MENU[@]}"; do
        if [[ $entry == \#* ]]; then printf '\n%s%s%s\n' "$B" "${entry#\#}" "$R"; continue; fi
        IFS='|' read -r key desc _ <<<"$entry"
        printf '  %-18s %s\n' "$key" "$desc"
    done
    cat <<EOF

${B}Beispiele${R}
  ./dev.sh e2e tests/e2e/games.spec.ts         einzelne Spec in Chromium
  ./dev.sh e2e-browser firefox safari-mobile    E2E in ausgewählten Browsern
  ./dev.sh e2e-all -- --grep "Abstimmung"       Playwright-Argumente nach --
EOF
}

run_action() { # run_action <schlüssel|nummer> [argumente der aktion]
    local wanted=$1 entry key desc fn n=0
    shift
    for entry in "${MENU[@]}"; do
        [[ $entry == \#* ]] && continue
        n=$((n + 1))
        IFS='|' read -r key desc fn <<<"$entry"
        if [[ $wanted == "$key" || $wanted == "$n" ]]; then
            local start=$SECONDS
            "$fn" "$@"; local rc=$?
            if ((rc == 0)); then ok "$desc ($((SECONDS - start))s)"; else err "$desc fehlgeschlagen (Exit $rc)"; fi
            return $rc
        fi
    done
    err "Unbekannte Aktion: $wanted (Übersicht: ./dev.sh help)"
    return 2
}

menu() {
    local entry key desc n choice
    while true; do
        echo
        printf '%s┌─ TeamControl · Entwickler-Menü ─────────────────────%s\n' "$CYN$B" "$R"
        n=0
        for entry in "${MENU[@]}"; do
            if [[ $entry == \#* ]]; then printf '%s│%s %s%s%s\n' "$CYN" "$R" "$B" "${entry#\#}" "$R"; continue; fi
            n=$((n + 1))
            IFS='|' read -r key desc _ <<<"$entry"
            printf '%s│%s  %2d) %-58s %s%s%s\n' "$CYN" "$R" "$n" "$desc" "$DIM" "$key" "$R"
        done
        printf '%s│%s   q) Beenden\n' "$CYN" "$R"
        printf '%s└─────────────────────────────────────────────────────%s\n' "$CYN$B" "$R"
        read -r -p "Auswahl (Nummer oder Name): " choice || exit 0
        case $choice in
            q | Q | exit | quit) exit 0 ;;
            '') continue ;;
            *) run_action "$choice"; read -r -p "${DIM}[Enter] zurück zum Menü${R}" _ || exit 0 ;;
        esac
    done
}

# --- Einstieg --------------------------------------------------------------
case ${1:-} in
    -h | --help | help) print_help ;;
    '') require_docker; menu ;;
    *) require_docker; run_action "$@" ;;
esac
