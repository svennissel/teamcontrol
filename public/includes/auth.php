<?php
require_once __DIR__ . '/../config.php';
require_once 'db.php';

function isSecureServer() : bool {
    if (isset($_SERVER['HTTPS']) &&
        ($_SERVER['HTTPS'] == 'on' || $_SERVER['HTTPS'] == 1) ||
        isset($_SERVER['HTTP_X_FORWARDED_PROTO']) &&
        $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https') {
        return true;
    }
    return false;
}



/**
 * Sicherheits-Header für alle Seiten: keine Einbettung in fremde Seiten, kein Raten des Dateityps, der Login-Hash
 * in URLs wird nicht als Referrer an fremde Seiten (z. B. Google Maps) weitergegeben.
 */
function sendSecurityHeaders(): void {
    if (headers_sent()) {
        return;
    }
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: frame-ancestors 'none'; object-src 'none'; base-uri 'self'");
    if (isSecureServer()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}
sendSecurityHeaders();

session_start([
    'cookie_lifetime' => COOKIE_LIFETIME,
    'cookie_httponly' => true,
    'cookie_samesite' => 'Strict',
    'cookie_secure' => isSecureServer() //Safari block session on localhost if it is secure but running on http
]);


function isLoggedIn() {
    return isset($_SESSION['hash']);
}

function getLoginHash() {
    return $_SESSION['hash'];
}

function isClubAdmin(): bool {
    global $pdo;
    if (!isLoggedIn()) return false;

    $twoMinutes = 120;
    if(isset($_SESSION['isClubAdmin']) && isset($_SESSION['isClubAdmin_update']) && $_SESSION['isClubAdmin_update'] + $twoMinutes > time() ) {
        return $_SESSION['isClubAdmin'];
    }
    $stmt = $pdo->prepare("SELECT 1 FROM players WHERE hash = ? AND is_club_admin = true");
    $stmt->execute([getLoginHash()]);

    $_SESSION['isClubAdmin'] = (bool)$stmt->fetch();
    $_SESSION['isClubAdmin_update'] = time();

    return $_SESSION['isClubAdmin'];
}

/**
 * Ist $playerId Admin der Mannschaft (oder Vereinsadmin)? Prüft den übergebenen Spieler selbst und nicht die
 * Session – Aktionen funktionieren so auch, wenn die Session abgelaufen ist und der Hash per POST kommt.
 */
function isTeamAdmin($teamId, $playerId): bool {
    global $pdo;
    $stmt = $pdo->prepare("SELECT 1 FROM players p
                           LEFT JOIN team_players tp ON tp.player_id = p.id AND tp.team_id = ? AND tp.isTeamAdmin = TRUE
                           WHERE p.id = ? AND (p.is_club_admin = TRUE OR tp.player_id IS NOT NULL)");
    $stmt->execute([$teamId, $playerId]);
    return (bool)$stmt->fetch();
}

/** Ist $player_id in irgendeiner Mannschaft Admin (oder Vereinsadmin)? */
function isAnyTeamAdmin($player_id) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT 1 FROM players p
                           LEFT JOIN team_players tp ON tp.player_id = p.id AND tp.isTeamAdmin = TRUE
                           WHERE p.id = ? AND (p.is_club_admin = TRUE OR tp.player_id IS NOT NULL)");
    $stmt->execute([$player_id]);
    return (bool)$stmt->fetch();
}

function loginByHash($hash) : bool {
    global $pdo;
    if (empty($hash)) return false;
    
    $stmt = $pdo->prepare("SELECT * FROM players WHERE hash = ?");
    $stmt->execute([$hash]);
    $player = $stmt->fetch();

    if ($player) {
        $_SESSION['hash'] = $player['hash'];
        setcookie('hash', $player['hash'], [
            "expires" => time() + COOKIE_LIFETIME,
            "path" => '/',
            "secure" => isSecureServer(),
            "httponly" => true,
            "samesite" => "Strict"
            ]);
        return true;
    }
    return false;
}

function logout() : void {
    session_destroy();
    unset($_COOKIE['hash']);
    setcookie('hash', '', 1, '/');
    setcookie('hash_lastupdate', '', 1, '/');
    setcookie('last_tab', '', 1, '/');
}

function generateCsrfToken(): string {
    $random = bin2hex(random_bytes(16));
    $timestamp = time();
    $payload = $random . '|' . $timestamp;

    $cipher = 'aes-256-cbc';
    $ivLength = openssl_cipher_iv_length($cipher);
    $iv = openssl_random_pseudo_bytes($ivLength);
    $encrypted = openssl_encrypt($payload, $cipher, CSRF_ENCRYPTION_KEY, 0, $iv);

    $token = base64_encode($iv . '::' . $encrypted);
    $_SESSION['csrf_token'] = $token;
    return $token;
}

function validateCsrfToken(?string $token): bool {
    if ($token === null) return false;

    if (isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token)) {
        return true;
    }

    $cipher = 'aes-256-cbc';

    $decoded = base64_decode($token, true);
    if ($decoded === false)
        return false;

    // Aufbau: IV (feste Länge, binär) . '::' . verschlüsselter Text. Nicht an '::' zerlegen – der zufällige IV kann
    // selbst '::' enthalten.
    $ivLength = openssl_cipher_iv_length($cipher);
    if (strlen($decoded) <= $ivLength + 2 || substr($decoded, $ivLength, 2) !== '::')
        return false;

    $iv = substr($decoded, 0, $ivLength);
    $encrypted = substr($decoded, $ivLength + 2);
    $decrypted = openssl_decrypt($encrypted, $cipher, CSRF_ENCRYPTION_KEY, 0, $iv);
    if ($decrypted === false)
        return false;

    $segments = explode('|', $decrypted, 2);
    if (count($segments) !== 2)
        return false;

    [$random, $timestamp] = $segments;

    if (strlen($random) !== 32)
        return false;

    if (!is_numeric($timestamp) || (time() - (int)$timestamp) > COOKIE_LIFETIME)
        return false;

    return true;
}

function csrfField(): string {
    $fields = '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(generateCsrfToken()) . '">';
    if (isLoggedIn()) {
        $fields .= '<input type="hidden" name="hash" value="' . htmlspecialchars(getLoginHash()) . '">';
    }
    return $fields;
}
?>
