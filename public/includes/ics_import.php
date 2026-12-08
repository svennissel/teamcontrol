<?php

const ICS_MAX_BYTES = 2 * 1024 * 1024;
const ICS_MAX_REDIRECTS = 3;

/**
 * Lädt eine ICS-Datei. Erlaubt sind nur http(s)- und webcal-Adressen zu öffentlichen Hosts (keine internen
 * Adressen wie localhost oder 192.168.x.x), höchstens ICS_MAX_REDIRECTS Weiterleitungen und ICS_MAX_BYTES.
 */
function fetchIcsContent(string $url, ?callable $resolve = null): string {
    $url = validateIcsUrl($url, $resolve);
    for ($redirects = 0; $redirects <= ICS_MAX_REDIRECTS; $redirects++) {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 12,
                'follow_location' => 0,
                'ignore_errors' => true,
                'user_agent' => 'TeamControl ICS Import',
            ],
        ]);
        $handle = @fopen($url, 'rb', false, $context);
        if ($handle === false) {
            throw new RuntimeException('Die Adresse ist nicht erreichbar. Bitte prüfe die URL.');
        }
        $headers = stream_get_meta_data($handle)['wrapper_data'] ?? [];
        $content = stream_get_contents($handle, ICS_MAX_BYTES + 1);
        fclose($handle);
        $status = icsResponseStatus(is_array($headers) ? $headers : []);
        if ($status >= 300 && $status < 400) {
            $location = icsResponseHeader(is_array($headers) ? $headers : [], 'Location');
            if ($location === null) {
                break;
            }
            $url = validateIcsUrl(resolveIcsRedirect($url, $location), $resolve);
            continue;
        }
        if ($status !== 200) {
            throw new RuntimeException("Die ICS-Datei konnte nicht geladen werden (Antwort des Servers: $status).");
        }
        if ($content === false || trim($content) === '') {
            throw new RuntimeException('Die ICS-Datei ist leer.');
        }
        if (strlen($content) > ICS_MAX_BYTES) {
            throw new RuntimeException('Die ICS-Datei ist zu groß (höchstens 2 MB).');
        }
        return $content;
    }
    throw new RuntimeException('Zu viele Weiterleitungen beim Laden der ICS-Datei.');
}

/**
 * Prüft eine ICS-Adresse und gibt sie (webcal:// als https://) zurück. Wirft RuntimeException bei anderen
 * Schemata und bei Hosts, die auf private oder reservierte Adressen zeigen.
 *
 * @param callable|null $resolve Hostname → Liste von IP-Adressen (Standard: DNS; in Tests ersetzt)
 */
function validateIcsUrl(string $url, ?callable $resolve = null): string {
    $url = trim($url);
    if (preg_match('#^webcals?://#i', $url)) {
        $url = preg_replace('#^webcals?://#i', 'https://', $url);
    }
    $parts = filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : false;
    if (!$parts || !isset($parts['host'])) {
        throw new RuntimeException('Ungültige URL.');
    }
    if (!in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
        throw new RuntimeException('Nur Adressen mit http://, https:// oder webcal:// sind erlaubt.');
    }
    $host = trim($parts['host'], '[]');
    $resolve ??= function (string $host): array {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $ips = [];
        foreach ($records as $record) {
            $ips[] = $record['ip'] ?? $record['ipv6'] ?? null;
        }
        return array_values(array_filter($ips));
    };
    $ips = $resolve($host);
    if (empty($ips)) {
        throw new RuntimeException('Der Server der Adresse wurde nicht gefunden.');
    }
    foreach ($ips as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new RuntimeException('Interne Adressen sind für den Import nicht erlaubt.');
        }
    }
    return $url;
}

/** HTTP-Status der letzten Antwort aus $http_response_header (bei Weiterleitungen mehrere Blöcke). */
function icsResponseStatus(array $headers): int {
    $status = 0;
    foreach ($headers as $header) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $m)) {
            $status = (int)$m[1];
        }
    }
    return $status;
}

function icsResponseHeader(array $headers, string $name): ?string {
    $value = null;
    foreach ($headers as $header) {
        if (stripos($header, $name . ':') === 0) {
            $value = trim(substr($header, strlen($name) + 1));
        }
    }
    return $value;
}

/** Macht eine relative Weiterleitungsadresse absolut. */
function resolveIcsRedirect(string $base, string $location): string {
    if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location)) {
        return $location;
    }
    $parts = parse_url($base);
    $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    if (str_starts_with($location, '//')) {
        return $parts['scheme'] . ':' . $location;
    }
    if (str_starts_with($location, '/')) {
        return $origin . $location;
    }
    $path = isset($parts['path']) ? preg_replace('#/[^/]*$#', '/', $parts['path']) : '/';
    return $origin . $path . $location;
}

/** Nur Spiele ab heute (Datum >= $today, Format JJJJ-MM-TT). */
function filterUpcomingMatches(array $matches, string $today): array {
    return array_values(array_filter($matches, fn($match) => $match['match_date'] >= $today));
}

function parseIcsMatches(string $icsContent): array {
    $lines = preg_split('/\R/', $icsContent);
    if ($lines === false) {
        return [];
    }

    $unfolded = [];
    foreach ($lines as $line) {
        if (($line !== '') && (str_starts_with($line, ' ') || str_starts_with($line, "\t")) && !empty($unfolded)) {
            $unfolded[count($unfolded) - 1] .= substr($line, 1);
            continue;
        }
        $unfolded[] = $line;
    }

    $rawEvents = [];
    $current = null;
    foreach ($unfolded as $line) {
        if ($line === 'BEGIN:VEVENT') {
            $current = [];
            continue;
        }
        if ($line === 'END:VEVENT') {
            if (is_array($current)) {
                $rawEvents[] = $current;
            }
            $current = null;
            continue;
        }
        if ($current !== null && strpos($line, ':') !== false) {
            [$rawKey, $value] = explode(':', $line, 2);
            $keyParts = explode(';', $rawKey);
            $key = strtoupper(trim(array_shift($keyParts)));
            $current[$key] = trim($value);
            foreach ($keyParts as $param) {
                if (str_contains($param, '=')) {
                    [$paramName, $paramValue] = explode('=', $param, 2);
                    $current[$key . ';' . strtoupper(trim($paramName))] = trim($paramValue, " \"");
                }
            }
        }
    }

    $ownTeamName = detectOwnTeamNameFromEvents($rawEvents);

    $events = [];
    foreach ($rawEvents as $rawEvent) {
        $match = normalizeIcsEventToMatch($rawEvent, $ownTeamName);
        if ($match !== null) {
            $events[] = $match;
        }
    }

    return $events;
}

function detectOwnTeamNameFromEvents(array $events): string {
    $candidateTeams = null;
    $originalNames = [];

    foreach ($events as $event) {
        $summary = decodeIcsText($event['SUMMARY'] ?? '');
        $cleanSummary = trim(removeTrailingScoreFromSummary($summary));
        if ($cleanSummary === '') {
            continue;
        }

        $parts = splitTeamsFromSummary($cleanSummary);
        if ($parts === false || count($parts) !== 2) {
            continue;
        }

        $teamsInEvent = [];
        foreach ($parts as $part) {
            $team = trim($part);
            if ($team === '') {
                continue;
            }

            $normalized = normalizeTeamNameForComparison($team);
            if ($normalized === '') {
                continue;
            }

            $teamsInEvent[$normalized] = true;
            if (!isset($originalNames[$normalized])) {
                $originalNames[$normalized] = $team;
            }
        }

        if (count($teamsInEvent) !== 2) {
            continue;
        }

        if ($candidateTeams === null) {
            $candidateTeams = $teamsInEvent;
            continue;
        }

        $candidateTeams = array_intersect_key($candidateTeams, $teamsInEvent);
        if (count($candidateTeams) === 1) {
            break;
        }
    }

    if ($candidateTeams === null || count($candidateTeams) !== 1) {
        return '';
    }

    return $originalNames[array_key_first($candidateTeams)] ?? '';
}

function normalizeIcsEventToMatch(array $event, string $ownTeamName = ''): ?array {
    if (strtoupper($event['STATUS'] ?? '') === 'CANCELLED') {
        return null; // Abgesagte Spiele nicht übernehmen
    }
    $start = parseIcsDateTime($event['DTSTART'] ?? '', $event['DTSTART;TZID'] ?? null);
    if ($start === null) {
        return null;
    }

    $summary = decodeIcsText($event['SUMMARY'] ?? 'Importiertes Spiel');
    $location = decodeIcsText($event['LOCATION'] ?? '');

    $isHomeGame = isHomeGameFromSummary($summary, $ownTeamName);

    return [
        'match_date' => $start->format('Y-m-d'),
        'start_time' => $start->format('H:i'),
        'meeting_time' => '',
        'opponent' => mb_substr(extractOpponentFromSummary($summary, $ownTeamName), 0, 255),
        'is_home_game' => $isHomeGame,
        'location' => $isHomeGame ? '' : mb_substr($location, 0, 255)
    ];
}

function extractOpponentFromSummary(string $summary, string $ownTeamName = ''): string {
    $cleanSummary = trim(removeTrailingScoreFromSummary($summary));
    if ($cleanSummary === '') {
        return 'Importiertes Spiel';
    }

    $parts = splitTeamsFromSummary($cleanSummary);
    if ($parts === false || count($parts) !== 2) {
        return $cleanSummary;
    }

    $left = trim($parts[0]);
    $right = trim($parts[1]);
    if ($left === '' || $right === '') {
        return $cleanSummary;
    }

    $normalizedOwnTeam = normalizeTeamNameForComparison($ownTeamName);
    if ($normalizedOwnTeam !== '') {
        if (normalizeTeamNameForComparison($left) === $normalizedOwnTeam) {
            return $right;
        }
        if (normalizeTeamNameForComparison($right) === $normalizedOwnTeam) {
            return $left;
        }
    }

    return $cleanSummary;
}

function removeTrailingScoreFromSummary(string $summary): string {
    $withoutBracketScore = preg_replace('/\s*\[\d+\s*-\s*\d+\]\s*:\s*\[\d+\s*-\s*\d+\]\s*$/u', '', $summary);
    if ($withoutBracketScore === null) {
        return $summary;
    }

    return preg_replace('/\s+\d+\s*:\s*\d+\s*$/u', '', $withoutBracketScore) ?? $withoutBracketScore;
}

function normalizeTeamNameForComparison(string $teamName): string {
    $lower = mb_strtolower(trim($teamName));
    return preg_replace('/[^\p{L}\p{N}]+/u', '', $lower) ?? '';
}

/**
 * Liest DTSTART. Zeiten mit Z sind UTC, mit TZID in dieser Zeitzone, sonst in der Zeitzone des Servers.
 * Ganztägige Termine (nur Datum) beginnen um 00:00.
 */
function parseIcsDateTime(string $raw, ?string $tzid = null): ?DateTimeImmutable {
    $value = trim($raw);
    if ($value === '') {
        return null;
    }

    $timezone = new DateTimeZone(date_default_timezone_get());
    $eventTimezone = $timezone;
    if ($tzid !== null && $tzid !== '') {
        try {
            $eventTimezone = new DateTimeZone($tzid);
        } catch (Exception) {
            // Unbekannte Zeitzone (z. B. Outlook-Namen): Zeitzone des Servers
        }
    }

    $formats = [
        '!Ymd\\THis\\Z' => new DateTimeZone('UTC'),
        '!Ymd\\THi\\Z' => new DateTimeZone('UTC'),
        '!Ymd\\THis' => $eventTimezone,
        '!Ymd\\THi' => $eventTimezone,
        '!Ymd' => $eventTimezone
    ];

    foreach ($formats as $format => $tz) {
        $dt = DateTimeImmutable::createFromFormat($format, $value, $tz);
        if ($dt instanceof DateTimeImmutable) {
            return $dt->setTimezone($timezone);
        }
    }

    return null;
}

function decodeIcsText(string $value): string {
    $decoded = str_replace(['\\\\', '\\,', '\\;', '\\n', '\\N'], ['\\', ',', ';', "\n", "\n"], $value);
    return trim($decoded);
}

function isHomeGameFromSummary(string $summary, string $ownTeamName = ''): bool {
    $parts = splitTeamsFromSummary(trim(removeTrailingScoreFromSummary($summary)));
    if ($parts !== false && count($parts) === 2) {
        $normalizedOwnTeam = normalizeTeamNameForComparison($ownTeamName);
        if ($normalizedOwnTeam !== '') {
            $left = trim($parts[0]);
            $right = trim($parts[1]);
            if (normalizeTeamNameForComparison($left) === $normalizedOwnTeam) {
                return true;
            }
            if (normalizeTeamNameForComparison($right) === $normalizedOwnTeam) {
                return false;
            }
        }
    }

    $lower = mb_strtolower($summary);
    return str_contains($lower, 'heim') || str_contains($lower, 'home');
}

function splitTeamsFromSummary(string $summary): array|false {
    return preg_split('/\s+[\-\x{2013}\x{2014}]\s+/u', $summary, 2);
}
