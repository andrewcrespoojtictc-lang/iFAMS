<?php
require_once __DIR__ . '/../../includes/session.php';

$timeout = 1800; // 30 minutes of inactivity

if (isset($_SESSION['last_activity'])) {

    if (time() - $_SESSION['last_activity'] > $timeout) {

        session_unset();
        session_destroy();

        header('Location: ' . ROOT . 'index.php');
        exit;
    }
}

$_SESSION['last_activity'] = time();


if (!isset($_SESSION['user_id'])) {
    header('Location: ' . ROOT . 'index.php');
    exit;
}
?>
