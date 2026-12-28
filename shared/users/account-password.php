<?php
require_once dirname(__DIR__, 2) . '/system.php';
require_once dirname(__DIR__, 2) . '/BANKADVICE/apps/cac/db.php';
require_once dirname(__DIR__, 2) . '/BANKADVICE/apps/cac/flash_message.php';

$current_page = 'account-password';
$current_section = 'account-password';
$legacyRole = strtolower(trim((string) ($_SESSION['user_role'] ?? '')));
$isAdmin = in_array($legacyRole, ['admin', 'administrator'], true);
$hasModuleAccountAccess = has_module_access('bank-advice') || has_module_access('book-keeping');
if ($isAdmin || !$hasModuleAccountAccess) {
    header('Location: ' . ROOT . 'home.php');
    exit;
}

$_SESSION['token'] ??= bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        http_response_code(403);
        exit('Invalid CSRF Token');
    }

    $newPassword = (string) ($_POST['new_password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $targetUserId = (int) $_SESSION['user_id'];
    $errors = [];

    if (strlen($newPassword) < 8) $errors[] = 'New password must be at least 8 characters.';
    if ($newPassword !== $confirmPassword) $errors[] = 'New password and confirmation do not match.';

    $currentPassword = (string) ($_POST['current_password'] ?? '');
    $passwordStmt = $conn->prepare('SELECT password FROM public."user" WHERE user_id = ?');
    $passwordStmt->execute([$targetUserId]);
    $storedPassword = (string) ($passwordStmt->fetchColumn() ?: '');
    $validCurrentPassword = $storedPassword !== '' && password_verify($currentPassword, $storedPassword);
    if (!$validCurrentPassword) $errors[] = 'Current password is incorrect.';

    if ($errors) {
        $_SESSION['flash_error'] = implode(' ', $errors);
    } else {
        $updateStmt = $conn->prepare('UPDATE public."user" SET password = ? WHERE user_id = ?');
        $updateStmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $targetUserId]);
        $_SESSION['flash_success'] = 'Your password was updated successfully.';
    }

    header('Location: account-password.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>My.ILIGAN | Change Password</title>
    <?php head(); ?>
    <style>
        body, button, input, select, textarea,
        .settings-heading, .settings-tab, .password-panel,
        .password-panel-title, .content-wrapper {
            font-family: "Poppins", sans-serif !important;
        }
        .settings-heading { font-size: 1.75rem; font-weight: 400; color: #343a40; }
        .settings-tab { border: 1px solid #cbd5e1; border-radius: .45rem; padding: .75rem; background: #fff; }
        .settings-tab-label { display: block; padding: 1rem; border-radius: .35rem; background: #dfe5ff; color: #173b82; font-weight: 600; }
        .password-panel { border: 1px solid #cbd5e1; border-radius: .45rem; background: #fff; box-shadow: 0 .125rem .25rem rgba(0,0,0,.08); }
        .password-panel-title { color: #17a2b8; font-size: 1.35rem; font-weight: 400; }
        .password-panel .form-control { border-color: #b8c7d8; }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<div class="wrapper">
    <?php navbar(); ?>
    <?php sidebar(); ?>
    <div class="content-wrapper">
        <section class="content pt-3">
            <div class="container-fluid">
                <h1 class="settings-heading mb-3">Settings</h1>
                <?php render_flash_messages(); ?>
                <div class="row">
                    <div class="col-lg-3 mb-3">
                        <div class="settings-tab"><span class="settings-tab-label">Account</span></div>
                    </div>
                    <div class="col-lg-9">
                        <div class="password-panel">
                            <div class="px-4 py-3 border-bottom"><h2 class="password-panel-title mb-0">Change Password</h2></div>
                            <form method="POST" action="account-password.php" autocomplete="off">
                                <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'], ENT_QUOTES, 'UTF-8') ?>">
                                <div class="p-4">
                                    <div class="form-group mb-3">
                                        <label for="currentPassword">Current Password <span class="text-danger">*</span></label>
                                        <input class="form-control" id="currentPassword" type="password" name="current_password" required autocomplete="current-password">
                                    </div>
                                    <div class="form-group mb-3">
                                        <label for="newPassword">New Password <span class="text-danger">*</span></label>
                                        <input class="form-control" id="newPassword" type="password" name="new_password" minlength="8" required autocomplete="new-password">
                                    </div>
                                    <div class="form-group mb-3">
                                        <label for="confirmPassword">Retype New Password <span class="text-danger">*</span></label>
                                        <input class="form-control" id="confirmPassword" type="password" name="confirm_password" minlength="8" required autocomplete="new-password">
                                    </div>
                                    <button type="submit" class="btn btn-primary">Update Password</button>
                                    <a href="<?= htmlspecialchars(ROOT . 'apps/cac/index.php?ref=home', ENT_QUOTES, 'UTF-8') ?>" class="btn btn-default border">Cancel</a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
</div>
<?php js(); ?>
</body>
</html>
