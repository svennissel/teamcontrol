<?php
// Admin → Spiele importieren: Spielplan aus einem iCalendar-Link übernehmen
$title = "Spiele importieren";
require_once './includes/header.php';
require_once './includes/modal_functions.php';

$player = getLoggedInPlayer();
if (!$player) {
    header('Location: login.php?redirect=' . urlencode(basename($_SERVER['REQUEST_URI'])));
    exit;
}
if (!isset(adminPages($player)['import'])) {
    header('Location: games.php');
    exit;
}
$player_id = $player['id'];
$isClubAdmin = $player['is_club_admin'];
$playerTeams = getPlayerTeams($player_id);
$teams = getTeams($player_id, $isClubAdmin);

printHeader($player, $playerTeams, "import");
renderIcsImportForm($teams);
include './includes/footer.php';
