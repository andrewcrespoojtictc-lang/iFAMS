<?php
require_once dirname(__DIR__) . '/shared/system.php';

$bookKeepingRole = get_user_module_role($_SESSION['user_id'] ?? 0, 'book-keeping');
if ($bookKeepingRole === null) {
    if (basename($_SERVER['SCRIPT_NAME'] ?? '') === 'get_accounts.php') {
        http_response_code(403);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['error' => module_access_denied_message()]);
    } else {
        header('Location: ' . ROOT . 'home.php?access_denied=book-keeping');
    }
    exit;
}

$_SESSION['bk_role'] = $bookKeepingRole;
?>
