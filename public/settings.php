<?php
// Admin → Konfiguration: Einstellungen, die früher fest im Code standen (nur Vereinsadmin)
$title = "Konfiguration";
require_once './includes/header.php';

$player = getLoggedInPlayer();
if (!$player) {
    header('Location: login.php?redirect=' . urlencode(basename($_SERVER['REQUEST_URI'])));
    exit;
}
if (!isset(adminPages($player)['settings'])) {
    header('Location: games.php');
    exit;
}
$player_id = $player['id'];
$playerTeams = getPlayerTeams($player_id);
$values = getSettings();

printHeader($player, $playerTeams, "settings");
?>
<section class="admin-panel" aria-labelledby="settingsTitle">
    <h2 id="settingsTitle">Konfiguration</h2>
    <p class="admin-intro">Diese Einstellungen gelten für den ganzen Verein. Nur Vereinsadmins können sie ändern.</p>
    <form action="action.php" method="POST" class="settings-form">
        <?php echo csrfField(); ?>
        <input type="hidden" name="action" value="save_settings">
        <?php foreach (settingDefinitions() as $key => $def): $id = 'setting_' . $key; ?>
            <div class="setting-item">
                <label for="<?php echo $id; ?>"><?php echo htmlspecialchars($def['label']); ?></label>
                <div class="setting-input">
                    <input type="number" id="<?php echo $id; ?>" name="settings[<?php echo $key; ?>]"
                           value="<?php echo $values[$key]; ?>" min="<?php echo $def['min']; ?>" max="<?php echo $def['max']; ?>"
                           step="1" required aria-describedby="<?php echo $id; ?>_help">
                    <span><?php echo htmlspecialchars($def['unit']); ?></span>
                </div>
                <p class="setting-help" id="<?php echo $id; ?>_help"><?php echo htmlspecialchars($def['help']); ?> Standard: <?php echo $def['default']; ?>.</p>
            </div>
        <?php endforeach; ?>
        <button type="submit" class="btn-confirm-ok">Speichern</button>
    </form>
</section>
<?php include './includes/footer.php'; ?>
