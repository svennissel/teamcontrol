<?php
// Alle schreibenden Aktionen (POST mit Feld "action"). Die Logik steht in includes/actions.php.
require_once './includes/auth.php';
require_once './includes/actions.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $isAjax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
    if (!validateCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        if ($isAjax) {
            header('Content-Type: application/json');
            exit(json_encode(['success' => false, 'error' => 'Die Seite ist veraltet. Bitte lade sie neu.']));
        }
        exit('Ungültiges CSRF-Token. Bitte lade die Seite neu.');
    }
    $player = getLoggedInPlayer();
    if (!$player) {
        // Nicht (mehr) angemeldet: AJAX bekommt 401 (das JavaScript leitet zur Login-Seite), Formulare direkt
        if ($isAjax) {
            http_response_code(401);
            header('Content-Type: application/json');
            exit(json_encode(['success' => false, 'error' => 'Bitte melde dich erneut an.']));
        }
        header('Location: login.php');
        exit;
    }
    $response = handleAction($_POST, $_FILES, $player, $isAjax, __DIR__ . '/uploads/logos');
    if ($response !== null) {
        header('Content-Type: application/json');
        echo json_encode($response);
        exit;
    }
    header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? 'index.php'));
    exit;
}
