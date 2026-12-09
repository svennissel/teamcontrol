<?php
if (!file_exists(__DIR__ . '/../config.php')) {
    header('Location: installer.php');
    exit;
}

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/assets.php';

function printHeader($player, $playerTeams, $current_page) {
    global $title;
    $isClubAdmin = $player['is_club_admin'];
    $adminPages = adminPages($player);
    $inAdmin = isset($adminPages[$current_page]);
    setcookie('last_tab', $current_page, [
            'expires' => time() + COOKIE_LIFETIME,
            'path' => '/',
            "secure" => isSecureServer(),
            "httponly" => true,
            "samesite" => "Strict"
    ]);
    ?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TeamControl - <?php echo htmlspecialchars($title ?? 'Termine'); ?></title>
    <link rel="stylesheet" href="<?= assetUrl('css/style.css') ?>">
    <link rel="stylesheet" href="<?= assetUrl('css/fontawesome.min.css') ?>">
    <link rel="icon" type="image/png" href="favicon-96x96.png" sizes="96x96" />
    <link rel="icon" type="image/svg+xml" href="favicon.svg" />
    <link rel="shortcut icon" href="favicon.ico" />
    <link rel="apple-touch-icon" sizes="180x180" href="apple-touch-icon.png" />
    <meta name="apple-mobile-web-app-title" content="TeamControl" />
    <link rel="manifest" href="site.webmanifest" />
</head>
<body>
    <header>
        <nav>
            <div class="team-info-header">
                <?php if (!empty($playerTeams[0]['logo'])): ?>
                    <img src="uploads/logos/<?php echo htmlspecialchars($playerTeams[0]['logo']); ?>_30.webp" alt="" class="header-team-logo">
                <?php endif; ?>
                <?php foreach ($playerTeams as $team): ?>
                    <span class="team-name"><?php echo htmlspecialchars($team['name']); ?></span>
                <?php endforeach; ?>
            </div>
            <span class="player-name" title="<?php echo htmlspecialchars($player['name']); ?>"><?php echo htmlspecialchars($player['name']); ?></span>
            <button class="copy-link-btn" onclick="copyLoginLink(<?php echo jsAttr($player['hash']); ?>)" title="Eigenen Login-Link kopieren" aria-label="Eigenen Login-Link kopieren"><i class="fa-regular fa-clipboard"></i></button>
        </nav>
    </header>

    <main>
        <div class="main-nav">
        <div class="tab-dropdown">
            <select class="tab-select" aria-label="Bereich wählen" onchange="window.location.href=this.value">
                <option value="games.php" <?php echo $current_page === 'games' ? 'selected' : ''; ?>>Spiele</option>
                <option value="trainings.php" <?php echo $current_page === 'trainings' ? 'selected' : ''; ?>>Training</option>
                <?php if ($adminPages): ?>
                    <optgroup label="Admin">
                        <?php foreach ($adminPages as $key => $page): ?>
                            <option value="<?php echo $page['file']; ?>" <?php echo $current_page === $key ? 'selected' : ''; ?>><?php echo htmlspecialchars($page['label']); ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                <?php endif; ?>
            </select>
            <?php printTabActions($current_page, $isClubAdmin, $adminPages); ?>
        </div>

        <nav class="tabs" aria-label="Hauptnavigation">
            <a href="games.php" class="tab-btn <?php echo $current_page === 'games' ? 'active' : ''; ?>">Spiele</a>
            <a href="trainings.php" class="tab-btn <?php echo $current_page === 'trainings' ? 'active' : ''; ?>">Training</a>
            <?php if ($adminPages): ?>
                <a href="<?php echo reset($adminPages)['file']; ?>" class="tab-btn <?php echo $inAdmin ? 'active' : ''; ?>">Admin</a>
            <?php endif; ?>
            <?php if (!$inAdmin) printTabActions($current_page, $isClubAdmin, $adminPages); ?>
        </nav>

        <?php if ($inAdmin): ?>
        <nav class="subtabs" aria-label="Admin-Bereich">
            <?php foreach ($adminPages as $key => $page): ?>
                <a href="<?php echo $page['file']; ?>" class="subtab-btn <?php echo $current_page === $key ? 'active' : ''; ?>"<?php echo $current_page === $key ? ' aria-current="page"' : ''; ?>><?php echo htmlspecialchars($page['label']); ?></a>
            <?php endforeach; ?>
            <?php printTabActions($current_page, $isClubAdmin, $adminPages); ?>
        </nav>
        <?php endif; ?>
        </div>

        <div id="toastContainer" class="toast-container" role="status" aria-live="polite">
            <?php foreach (takeFlashMessages() as $flash): ?>
                <div class="toast toast-<?php echo $flash['type'] === 'error' ? 'error' : 'success'; ?>"><?php echo htmlspecialchars($flash['message']); ?></div>
            <?php endforeach; ?>
        </div>
<?php
}

/** Schaltflächen zum Anlegen (+) passend zur aktuellen Seite. */
function printTabActions(string $current_page, bool $isClubAdmin, array $adminPages): void {
    if (!$adminPages) {
        return;
    }
    ?>
            <div class="tab-actions">
                <?php if ($current_page === 'games'): ?>
                    <button id="add-match-btn" onclick="openModal('addMatchModal')" class="btn-add" title="Spiel hinzufügen" aria-label="Spiel hinzufügen"><i class="fa-solid fa-plus"></i></button>
                <?php elseif ($current_page === 'trainings'): ?>
                    <button id="add-training-btn" onclick="openModal('addTrainingModal')" class="btn-add" title="Training hinzufügen" aria-label="Training hinzufügen"><i class="fa-solid fa-plus"></i></button>
                <?php elseif ($current_page === 'teams' && $isClubAdmin): ?>
                    <button id="add-team-btn" onclick="openModal('addTeamModal')" class="btn-add" title="Mannschaft hinzufügen" aria-label="Mannschaft hinzufügen"><i class="fa-solid fa-plus"></i></button>
                <?php elseif ($current_page === 'players'): ?>
                    <button id="add-player-btn" onclick="openModal('addPlayerModal')" class="btn-add" title="Spieler hinzufügen" aria-label="Spieler hinzufügen"><i class="fa-solid fa-plus"></i></button>
                <?php endif; ?>
            </div>
<?php
}
