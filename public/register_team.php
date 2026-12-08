<?php
require_once './includes/auth.php';
require_once './includes/functions.php';
require_once './includes/assets.php';

$error = '';
$success = false;
$team = null;
$loggedInPlayer = null;

if (isset($_GET['hash'])) {
    $team = getTeamByHash($_GET['hash']);
}

if (!$team) {
    showInvalidTeamLink();
}

/** Seite für einen ungültigen Mannschafts-Link und Ende. */
function showInvalidTeamLink(): never {
    http_response_code(404);
    ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TeamControl - Ungültiger Link</title>
    <link rel="stylesheet" href="<?= assetUrl('css/style.css') ?>">
</head>
<body>
    <div class="login-container">
        <h2>Mannschaftsanmeldung</h2>
        <div class="error" role="alert">Ungültiger Link.</div>
        <p>Dieser Mannschafts-Link ist nicht (mehr) gültig. Frag deinen Trainer oder Mannschaftsadmin nach dem
            aktuellen Link.</p>
        <p><a href="help/">Hilfe zu TeamControl</a></p>
    </div>
</body>
</html>
    <?php
    exit;
}

if (isLoggedIn()) {
    $loggedInPlayer = getLoggedInPlayer();
    if ($loggedInPlayer) {
        addPlayerToTeam($team['id'], $loggedInPlayer['id']);
        $success = true;
    }
}

if (!$success && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrfToken($_POST['csrf_token'] ?? null)) {
        $error = 'Ungültiges CSRF-Token. Bitte lade die Seite neu und versuche es noch einmal.';
    } else {
    $name = isset($_POST['name']) ? trim($_POST['name']) : '';

    $team = null;
    if (isset($_POST['hash'])) {
        $team = getTeamByHash($_POST['hash']);
    }
    if (!$team) {
        showInvalidTeamLink();
    }

    $player_id = isset($_POST['player_id']) ? trim($_POST['player_id']) : '';
    $player = getPlayer($player_id);

    if ($player) {
        // Bestehender Spieler
        if ($player['is_club_admin']) {
            $error = 'Dieser Spieler ist ein Vereinsadmin und kann sich hier nicht anmelden.';
        } else {
            // Prüfen ob der Spieler in der Mannschaft ist
            $playerTeams = getPlayerTeams($player['id']);
            $inTeam = false;
            foreach ($playerTeams as $pt) {
                if ($pt['id'] == $team['id']) {
                    $inTeam = true;
                    break;
                }
            }
            
            if (!$inTeam) {
                // Wenn nicht in der Mannschaft, hinzufügen
                addPlayerToTeam($team['id'], $player['id']);
            }

            if (loginByHash($player['hash'])) {
                header('Location: games.php?hash=' . $player['hash']);
                exit;
            } else {
                $error = 'Fehler beim Login.';
            }
        }
    } elseif (!empty($name)) {
        // Neuer Spieler
        $player = getPlayerByName($name);
        if (!$player) {
            createPlayer($name, false, [$team['id']]);
            $player = getPlayerByName($name);
            if ($player && loginByHash($player['hash'])) {
                header('Location: games.php?hash=' . $player['hash']);
                exit;
            }
            $error = 'Fehler beim Erstellen des Spielers.';
        } else {
            $error = 'Es gibt bereits einen Spieler mit diesem Namen. Wenn du das bist, wähle dich oben aus der Liste aus – sonst ergänze z. B. den Nachnamen.';
        }
    }
    }
}

$teamPlayers = getTeamPlayers($team['id']);
// Filtere Vereinsadmins aus der Liste
$selectablePlayers = array_filter($teamPlayers, function($p) {
    return !$p['is_club_admin'];
});
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <title>TeamControl - Mannschaftsanmeldung</title>
    <link rel="icon" type="image/svg+xml" href="favicon.svg" />
    <link rel="stylesheet" href="<?= assetUrl('css/style.css') ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
</head>
<body>
    <div class="login-container">
        <h2>Anmeldung für <?php echo htmlspecialchars($team['name']); ?></h2>
        <?php if ($error): ?>
            <div class="error" role="alert"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="success register-success">
                Du bist jetzt Mitglied dieser Mannschaft (oder warst es schon).
            </div>
            <a href="games.php?hash=<?php echo htmlspecialchars($loggedInPlayer['hash']); ?>" class="btn-add register-link-btn">Zu den Spielen</a>
        <?php else: ?>
            <?php if (!empty($selectablePlayers)): ?>
                <p>Bist du schon dabei? Dann wähle deinen Namen:</p>
                <div class="register-player-grid">
                    <?php foreach ($selectablePlayers as $p): ?>
                        <form method="POST" class="register-player-form">
                            <?php echo csrfField(); ?>
                            <input type="hidden" name="player_id" value="<?php echo $p['id']; ?>">
                            <input type="hidden" name="hash" value="<?php echo htmlspecialchars($team['hash']); ?>">
                            <button type="submit" class="register-player-btn">
                                <?php echo htmlspecialchars($p['name']); ?>
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>
                <p>Noch nicht in der Liste? Dann melde dich mit deinem Namen neu an:</p>
            <?php else: ?>
                <p>Willkommen! Gib deinen Namen ein, um dich für die Mannschaft anzumelden.</p>
            <?php endif; ?>

            <form method="POST">
                <?php echo csrfField(); ?>
                <input type="hidden" name="hash" value="<?php echo htmlspecialchars($team['hash']); ?>">
                <input type="text" name="name" placeholder="Dein Name" aria-label="Dein Name" required class="register-input" autocomplete="name">
                <button type="submit" class="btn-add register-submit">Anmelden</button>
            </form>
        <?php endif; ?>
    </div>
</body>
</html>
