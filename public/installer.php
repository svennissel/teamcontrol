<?php

// Wenn config.php bereits existiert, zur index.php weiterleiten
if (file_exists(__DIR__ . '/config.php')) {
    header('Location: index.php');
    exit;
}

require_once __DIR__ . '/includes/hash.php';
require_once __DIR__ . '/includes/assets.php';
require_once __DIR__ . '/includes/install.php';

$error = '';
$success = false;
$databaseHost = $_POST['database_host'] ?? 'localhost';
$database = $_POST['database'] ?? '';
$databaseUser = $_POST['database_user'] ?? '';
$databasePassword = $_POST['database_password'] ?? '';
$playerName = $_POST['player_name'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Eingaben prüfen
    if (empty($database) || empty($databaseUser)) {
        $error = 'Datenbank und Datenbankbenutzer sind Pflichtfelder.';
    } else {
        // Datenbankverbindung testen
        try {
            $dsn = 'mysql:host=' . $databaseHost . ';dbname=' . $database . ';charset=utf8mb4';
            $pdo = new PDO($dsn, $databaseUser, $databasePassword, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => true
            ]);
            // Prüfen ob Tabelle meta_info existiert, falls nicht: Schema importieren
            $tableCheck = $pdo->query("SHOW TABLES LIKE 'meta_info'");
            if ($tableCheck->rowCount() === 0) {
                $schema = file_get_contents(__DIR__ . '/sql/schema.sql');
                $pdo->exec($schema);
            }

            // Ersten Vereinsadmin anlegen, falls es noch keinen gibt (auch bei einem zweiten Versuch,
            // wenn beim ersten config.php nicht geschrieben werden konnte)
            $adminHash = $pdo->query("SELECT hash FROM players WHERE is_club_admin = TRUE LIMIT 1")->fetchColumn();
            if (!$adminHash) {
                $adminHash = createHash();
                $stmt = $pdo->prepare("INSERT INTO players (name, hash, is_club_admin) VALUES (?, ?, TRUE)");
                $stmt->execute([$playerName, $adminHash]);
            }
            $pdo = null;

            // config-template.php lesen und Werte einsetzen
            $config = buildConfigFile(file_get_contents(__DIR__ . '/config-template.php'), [
                'DATABASE_HOST' => $databaseHost,
                'DATABASE' => $database,
                'DATABASE_USER' => $databaseUser,
                'DATABASE_PASSWORD' => $databasePassword,
                'CSRF_ENCRYPTION_KEY' => bin2hex(random_bytes(16)), // 32 Zeichen Hex-String
            ]);
            $error = writeConfigFile(__DIR__ . '/config.php', $config) ?? '';
            if ($error === '') {
                // Admin direkt anmelden
                session_start();
                $_SESSION['hash'] = $adminHash;
                header('Location: index.php');
                exit;
            }
        } catch (PDOException $e) {
            $error = 'Datenbankverbindung fehlgeschlagen: ' . htmlspecialchars($e->getMessage());
        }
    }
}

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TeamControl - Installation</title>
    <link rel="stylesheet" href="<?= assetUrl('css/style.css') ?>">
    <link rel="icon" type="image/png" href="favicon-96x96.png" sizes="96x96" />
    <link rel="icon" type="image/svg+xml" href="favicon.svg" />
    <link rel="shortcut icon" href="favicon.ico" />
    <link rel="apple-touch-icon" sizes="180x180" href="apple-touch-icon.png" />
    <meta name="apple-mobile-web-app-title" content="TeamControl" />
    <link rel="manifest" href="site.webmanifest" />
</head>
<body>
    <div class="login-container">
        <h2>Installation</h2>
        <?php if ($error): ?>
            <div class="error"><?= $error ?></div>
        <?php endif; ?>
        <form method="post">

            <div class="form-row">
                <label for="database_host">Datenbank Hostname/IP</label>
                <input type="text" id="database_host" name="database_host" value="<?= htmlspecialchars($databaseHost) ?>" required>
            </div>

            <div class="form-row">
                <label for="database">Datenbank</label>
                <input type="text" id="database" name="database" value="<?= htmlspecialchars($database) ?>" required>
            </div>

            <div class="form-row">
                <label for="database_user">Datenbankbenutzer</label>
                <input type="text" id="database_user" name="database_user" value="<?= htmlspecialchars($databaseUser) ?>" required>
            </div>

            <div class="form-row">
                <label for="database_password">Datenbank Passwort</label>
                <input type="password" id="database_password" name="database_password" value="<?= htmlspecialchars($databasePassword) ?>">
            </div>

            <div class="form-row">
                <label for="player_name">Dein Name (erster Vereinsadmin)</label>
                <input type="text" id="player_name" name="player_name" value="<?= htmlspecialchars($playerName) ?>" required>
            </div>

            <button type="submit" class="btn-confirm-ok">Speichern</button>
        </form>
    </div>
</body>
</html>
