<?php
// Alle schreibenden Aktionen (POST mit Feld "action"). Die Logik steht in includes/actions.php.
require_once './includes/auth.php';
require_once './includes/actions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!validateCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Ungültiges CSRF-Token.');
    }
    $player = getLoggedInPlayer();
    if (!$player) {
        exit;
    }
    $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    $response = handleAction($_POST, $_FILES, $player, $isAjax, __DIR__ . '/uploads/logos');
    if ($response !== null) {
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }
    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'index.php'));
    exit;
}
