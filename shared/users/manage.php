<?php
require_once dirname(__DIR__, 2) . '/system.php';
require_once dirname(__DIR__, 2) . '/BANKADVICE/apps/cac/db.php';
include dirname(__DIR__, 2) . '/BANKADVICE/apps/cac/flash_message.php';

$usersPageRole = get_user_module_role($_SESSION['user_id'] ?? 0, 'bank-advice');
if (!in_array($usersPageRole, ['admin', 'administrator'], true)) {
    header('Location: home.php?access_denied=bank-advice');
    exit;
}
$_SESSION['user_role'] = $usersPageRole;

$current_page = "users";
$current_section = "users";

$_SESSION['token'] ??= bin2hex(random_bytes(32));
$roleOptions = [
    'bank-advice' => ['drafter' => 'Drafter', 'reviewer' => 'Reviewer', 'approver' => 'Approver'],
    'book-keeping' => ['drafter' => 'Drafter'],
];

$parseModuleAssignments = static function () use ($roleOptions): array {
    $requestedModules = $_POST['module_access'] ?? [];
    $requestedRoles = $_POST['module_roles'] ?? [];
    if (!is_array($requestedModules)) {
        $requestedModules = [];
    }
    if (!is_array($requestedRoles)) {
        $requestedRoles = [];
    }

    $modules = array_values(array_unique(array_filter(
        $requestedModules,
        static fn($module) => is_string($module) && array_key_exists($module, $roleOptions)
    )));
    $roles = [];
    $errors = [];
    if (!$modules) {
        $errors[] = 'Select at least one module.';
    }
    foreach ($modules as $module) {
        $role = strtolower(trim((string) ($requestedRoles[$module] ?? '')));
        if (!array_key_exists($role, $roleOptions[$module])) {
            $errors[] = 'Select a valid ' . ($module === 'book-keeping' ? 'Book Keeping' : 'Bank Advice') . ' role.';
        } else {
            $roles[$module] = $role;
        }
    }

    return [$modules, $roles, $errors];
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        die('Invalid CSRF Token');
    }

    try {
    if (isset($_POST['btnAddUser'])) {
        $firstName = trim($_POST['first_name'] ?? '');
        $middleName = trim($_POST['middle_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        [$modules, $moduleRoles, $errors] = $parseModuleAssignments();

        if ($firstName === '') $errors[] = 'First Name is required.';
        if ($lastName === '') $errors[] = 'Last Name is required.';
        if ($username === '') $errors[] = 'Username is required.';
        if ($password === '') $errors[] = 'Password is required.';
        if ($confirmPassword === '') $errors[] = 'Confirm Password is required.';
        if ($password !== '' && $confirmPassword !== '' && $password !== $confirmPassword) $errors[] = 'Password and Confirm Password do not match.';

        if ($errors) {
            $_SESSION['flash_error'] = implode(' ', $errors);
            header('Location: users.php');
            exit;
        }

        $checkUser = $conn->prepare('SELECT 1 FROM public."user" WHERE username = :username LIMIT 1');
        $checkUser->execute([':username' => $username]);
        if ($checkUser->fetchColumn()) {
            $_SESSION['flash_error'] = 'Username already exists.';
            header('Location: users.php');
            exit;
        }

        $conn->beginTransaction();
        $stmt = $conn->prepare('SELECT COALESCE(MAX(user_id), 0) + 1 AS next_id FROM public."user"');
        $stmt->execute();
        $nextUserId = (int) $stmt->fetchColumn();

        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $insertUser = $conn->prepare('INSERT INTO public."user" (user_id, first_name, middle_name, last_name, username, password, user_role) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $insertUser->execute([
            $nextUserId,
            $firstName,
            $middleName !== '' ? $middleName : null,
            $lastName,
            $username,
            $hashedPassword,
            $moduleRoles['bank-advice'] ?? null,
        ]);
        $insertAccess = $conn->prepare('INSERT INTO public.user_module_access (user_id, module_code, module_role) VALUES (?, ?, ?)');
        foreach ($modules as $module) {
            $insertAccess->execute([$nextUserId, $module, $moduleRoles[$module]]);
        }
        $conn->commit();

        $_SESSION['flash_success'] = 'User added successfully.';
        header('Location: users.php');
        exit;
    }

    if (isset($_POST['btnUpdateUser'])) {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $firstName = trim($_POST['first_name'] ?? '');
        $middleName = trim($_POST['middle_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $newPassword = $_POST['password'] ?? '';
        [$modules, $moduleRoles, $errors] = $parseModuleAssignments();

        if ($userId <= 0 || $firstName === '' || $lastName === '' || $username === '' || $errors) {
            $_SESSION['flash_error'] = $errors ? implode(' ', $errors) : 'Please complete all required fields.';
            header('Location: users.php');
            exit;
        }

        $existingUser = $conn->prepare('SELECT 1 FROM public."user" WHERE user_id = :user_id');
        $existingUser->execute([':user_id' => $userId]);
        if (!$existingUser->fetchColumn()) {
            $_SESSION['flash_error'] = 'Select a valid user to update.';
            header('Location: users.php');
            exit;
        }

        $duplicate = $conn->prepare('SELECT user_id FROM public."user" WHERE username = :username AND user_id <> :user_id LIMIT 1');
        $duplicate->execute([':username' => $username, ':user_id' => $userId]);
        if ($duplicate->fetchColumn()) {
            $_SESSION['flash_error'] = 'Username already exists.';
            header('Location: users.php');
            exit;
        }

        $conn->beginTransaction();
        if ($newPassword !== '') {
            $updateUser = $conn->prepare('UPDATE public."user" SET first_name = ?, middle_name = ?, last_name = ?, user_role = ?, username = ?, password = ? WHERE user_id = ?');
            $updateUser->execute([
                $firstName,
                $middleName !== '' ? $middleName : null,
                $lastName,
                $moduleRoles['bank-advice'] ?? null,
                $username,
                password_hash($newPassword, PASSWORD_DEFAULT),
                $userId,
            ]);
        } else {
            $updateUser = $conn->prepare('UPDATE public."user" SET first_name = ?, middle_name = ?, last_name = ?, user_role = ?, username = ? WHERE user_id = ?');
            $updateUser->execute([
                $firstName,
                $middleName !== '' ? $middleName : null,
                $lastName,
                $moduleRoles['bank-advice'] ?? null,
                $username,
                $userId,
            ]);
        }
        $deleteAccess = $conn->prepare('DELETE FROM public.user_module_access WHERE user_id = ?');
        $deleteAccess->execute([$userId]);
        $insertAccess = $conn->prepare('INSERT INTO public.user_module_access (user_id, module_code, module_role) VALUES (?, ?, ?)');
        foreach ($modules as $module) {
            $insertAccess->execute([$userId, $module, $moduleRoles[$module]]);
        }
        $conn->commit();

        $_SESSION['flash_success'] = 'User updated successfully.';
        header('Location: users.php');
        exit;
    }
    } catch (PDOException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log('User management database error: ' . $e->getMessage());
        $_SESSION['flash_error'] = (string) $e->getCode() === '42P01'
            ? 'The module access migration is not installed yet. Ask your database administrator to apply it.'
            : 'Could not save the user. Check the database values and try again.';
        header('Location: users.php');
        exit;
    }
}

$usersStmt = $conn->query("SELECT u.user_id, u.first_name, u.middle_name, u.last_name, u.username, u.user_role, p.photo_path FROM public.\"user\" u LEFT JOIN public.user_profile_photos p ON p.user_id = u.user_id WHERE lower(COALESCE(u.user_role, '')) NOT IN ('admin', 'administrator') AND lower(u.username) <> 'admin' ORDER BY u.user_id ASC");
$users = $usersStmt->fetchAll(PDO::FETCH_ASSOC);
$moduleAccessByUser = [];
try {
    $accessRows = $conn->query('SELECT user_id, module_code, module_role FROM public.user_module_access ORDER BY user_id, module_code')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($accessRows as $accessRow) {
        $moduleAccessByUser[(int) $accessRow['user_id']][$accessRow['module_code']] = $accessRow['module_role'];
    }
} catch (PDOException $e) {
    if ((string) $e->getCode() !== '42P01') {
        throw $e;
    }
    foreach ($users as $user) {
        $legacyRole = strtolower(trim((string) ($user['user_role'] ?? '')));
        if (in_array($legacyRole, ['drafter', 'reviewer', 'approver'], true)) {
            $moduleAccessByUser[(int) $user['user_id']]['bank-advice'] = $legacyRole;
        }
    }
}
foreach ($users as &$user) {
    $user['module_access'] = $moduleAccessByUser[(int) $user['user_id']] ?? [];
}
unset($user);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User List - Bank Advice</title>
    <?php head(); ?>
    <style>
        .section-panel-card {
            border: 1px solid #c8c8c8;
            border-radius: 4px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, .2);
        }
        .card.section-panel-card > .card-header.page-section-header {
            padding-left: 15px !important;
        }
        .users-view-btn {
            box-sizing: border-box;
            font-size: 16px;
            background-color: #f8f9fa !important;
            border: 1px solid #dddddd !important;
            color: #545B62 !important;
            transition: none;
        }
        .users-view-btn + .users-view-btn {
            margin-left: -1px;
        }
        #listUsersButton,
        #addUserButton {
            border-top-right-radius: 0 !important;
            border-bottom-right-radius: 0 !important;
        }
        #addUserButton,
        #updateUserButton {
            border-top-left-radius: 0 !important;
            border-bottom-left-radius: 0 !important;
        }
        #addUserButton {
            border-left: 1px solid #dddddd !important;
            border-right: 1px solid #dddddd !important;
        }
        .users-view-btn:not(.active),
        .users-view-btn:not(.active) i {
            color: #545B62 !important;
        }
        .users-view-btn:hover {
            filter: brightness(0.92);
        }
        .users-view-btn:focus {
            filter: none;
        }
        .users-view-btn:focus {
            outline: 0;
            box-shadow: inset 0 0 0 2px rgba(84, 91, 98, .25) !important;
            position: relative;
            z-index: 1;
        }
        .users-view-btn.active,
        .users-view-btn.active i,
        .users-view-btn.active:hover,
        .users-view-btn.active:hover i,
        .users-view-btn.active:focus {
            background-color: #545B62 !important;
            border-color: #545B62 !important;
            color: #ffffff !important;
        }
        .users-form-panel {
            padding: 15px;
        }
        .users-form-panel[hidden],
        #usersList[hidden] {
            display: none !important;
        }
        .user-form-table {
            margin-bottom: 0;
            max-width: 100%;
            table-layout: fixed;
            width: 700px;
        }
        .user-form-table th,
        .user-form-table td {
            padding: 4px;
            vertical-align: middle;
        }
        .user-form-table thead th {
            background-color: #f7f4ed;
            color: #212529;
        }
        .user-form-table .user-field-label {
            background-color: #f8f6d8;
            font-weight: 400 !important;
            width: 190px;
        }
        .user-form-table .user-field-label label {
            font-weight: 400 !important;
            margin-bottom: 0;
        }
        .user-form-table .user-action-label {
            background-color: #f8f6d8;
        }

        .table-title { font-weight: 500; letter-spacing: .2px; }
        .eye-toggle {
            position: absolute;
            right: 11px;
            top: 50%;
            transform: translateY(-50%);
            background: transparent;
            border: 0;
            color: #6c757d;
            cursor: pointer;
            z-index: 2;
        }
        .password-wrap { position: relative; }
        .password-wrap .form-control { padding-right: 2.25rem; }
        .user-profile-photo { width: 36px; height: 36px; object-fit: cover; border-radius: 50%; border: 2px solid #fff; box-shadow: 0 0 0 1px #d8dee6; }
        .user-record { min-height: 74px; padding-top: .625rem !important; padding-bottom: .625rem !important; transition: background-color .15s ease; }
        .user-record + .user-record { border-top: 1px solid #dee2e6; }
        .user-record:hover { background-color: #f8f9fa; }
        .user-record .user-profile-photo { width: 48px; height: 48px; flex: 0 0 48px; }
        .user-record-details { min-width: 0; flex: 1 1 auto; }
        .user-record-details > div { font-size: 16px; }
        .user-record-details small { font-size: .85rem; }
        .user-record-details .badge { font-size: .75rem; }
        .user-module-access { color: #000; font-weight: 700; }
<<<<<<< HEAD
        .user-module-role-bank-advice { color: #28a745; }
        .user-module-role-book-keeping { color: #007bff; }
=======
<<<<<<< HEAD
        .user-module-role-bank-advice { color: #28a745; }
        .user-module-role-book-keeping { color: #007bff; }
=======
>>>>>>> ed47fd2143328b0e0c1d264999e65104b83cfbf1
>>>>>>> 7bdddabecb4d55d1f946adb64baddc9ab35b6349
        @media (max-width: 575.98px) {
            .user-record { padding-left: .75rem !important; padding-right: .75rem !important; }
            .user-record .user-profile-photo { margin-right: .625rem !important; }
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<div class="wrapper">
    <?php navbar(); ?>
    <?php sidebar(); ?>

    <div class="content-wrapper">
        <section class="content pt-4" style="min-height: 90vh;">
            <div class="container-fluid">
                <?php render_flash_messages(); ?>

                <h2 class="mb-3 ml-2" style="font-size:28px;">Users</h2>
                <div class="card section-panel-card">
                    <div class="card-header bg-white d-flex align-items-center page-section-header">
                        <button type="button" id="listUsersButton" class="btn users-view-btn active btn-sm px-3 mb-2 mt-2" onclick="showUsersView('list')" aria-current="page">
                            <i class="fas fa-list mr-1" aria-hidden="true"></i> List
                        </button>
                        <button type="button" id="addUserButton" class="btn users-view-btn btn-sm px-3 mb-2 mt-2" onclick="showAddUserForm()" aria-expanded="false" aria-controls="addUserForm">
                            <i class="fas fa-plus mr-1" aria-hidden="true"></i> Add
                        </button>
                        <button type="button" id="updateUserButton" class="btn users-view-btn btn-sm px-3 mb-2 mt-2" onclick="showUpdateUserForm()" aria-expanded="false" aria-controls="updateUserForm">
                            <i class="fas fa-edit mr-1" aria-hidden="true"></i> Update
                        </button>
                    </div>

                    <div class="border-bottom users-form-panel" id="addUserForm" hidden>
                        <form method="POST" action="users.php" autocomplete="off">
                            <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'], ENT_QUOTES, 'UTF-8') ?>">
                            <table class="table table-bordered table-sm user-form-table">
                                <thead>
                                    <tr><th colspan="2">Add User</th></tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <th scope="row" class="user-field-label"><label for="addFirstName">First Name <span class="text-danger">*</span></label></th>
                                        <td><input type="text" class="form-control form-control-sm" name="first_name" id="addFirstName" required></td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="user-field-label"><label for="addMiddleName">Middle Name</label></th>
                                        <td><input type="text" class="form-control form-control-sm" name="middle_name" id="addMiddleName"></td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="user-field-label"><label for="addLastName">Last Name <span class="text-danger">*</span></label></th>
                                        <td><input type="text" class="form-control form-control-sm" name="last_name" id="addLastName" required></td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="user-field-label">Module Access <span class="text-danger">*</span></th>
                                        <td>
                                            <div class="custom-control custom-checkbox custom-control-inline">
                                                <input type="checkbox" class="custom-control-input" name="module_access[]" value="bank-advice" id="addBankAdviceAccess" onchange="toggleModuleRoleFields('add')">
                                                <label class="custom-control-label" for="addBankAdviceAccess">Bank Advice</label>
                                            </div>
                                            <div class="custom-control custom-checkbox custom-control-inline">
                                                <input type="checkbox" class="custom-control-input" name="module_access[]" value="book-keeping" id="addBookKeepingAccess" onchange="toggleModuleRoleFields('add')">
                                                <label class="custom-control-label" for="addBookKeepingAccess">Book Keeping</label>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr id="addBankAdviceRoleRow" hidden>
                                        <th scope="row" class="user-field-label"><label for="addBankAdviceRole">Bank Advice Role <span class="text-danger">*</span></label></th>
                                        <td>
                                            <select class="form-control form-control-sm" name="module_roles[bank-advice]" id="addBankAdviceRole">
                                                <option value="">-- Select Role --</option>
                                                <option value="drafter">Drafter</option>
                                                <option value="reviewer">Reviewer</option>
                                                <option value="approver">Approver</option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr id="addBookKeepingRoleRow" hidden>
                                        <th scope="row" class="user-field-label"><label for="addBookKeepingRole">Book Keeping Role <span class="text-danger">*</span></label></th>
                                        <td>
                                            <select class="form-control form-control-sm" name="module_roles[book-keeping]" id="addBookKeepingRole">
                                                <option value="">-- Select Role --</option>
                                                <option value="drafter">Drafter</option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="user-field-label"><label for="addUsername">Username <span class="text-danger">*</span></label></th>
                                        <td><input type="text" class="form-control form-control-sm" name="username" id="addUsername" required></td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="user-field-label"><label for="addUserPassword">Password <span class="text-danger">*</span></label></th>
                                        <td>
                                            <div class="password-wrap">
                                                <input type="password" class="form-control form-control-sm" name="password" id="addUserPassword" required>
                                                <button type="button" class="eye-toggle" data-target="addUserPassword" aria-label="Show password"><i class="fas fa-eye" aria-hidden="true"></i></button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="user-field-label"><label for="addUserConfirmPassword">Confirm Password <span class="text-danger">*</span></label></th>
                                        <td>
                                            <div class="password-wrap">
                                                <input type="password" class="form-control form-control-sm" name="confirm_password" id="addUserConfirmPassword" required>
                                                <button type="button" class="eye-toggle" data-target="addUserConfirmPassword" aria-label="Show password"><i class="fas fa-eye" aria-hidden="true"></i></button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="user-action-label"></td>
                                        <td>
                                            <button type="reset" class="btn btn-secondary btn-sm mr-1">
                                                <i class="fas fa-redo mr-1" aria-hidden="true"></i> Clear
                                            </button>
                                            <button type="submit" class="btn btn-info btn-sm" name="btnAddUser">
                                                <i class="fas fa-save mr-1" aria-hidden="true"></i> Save
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </form>
                    </div>

                    <div class="border-bottom users-form-panel" id="updateUserForm" hidden>
                        <form method="POST" action="users.php" autocomplete="off">
                            <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'], ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="user_id" id="updateUserId">
                            <table class="table table-bordered table-sm user-form-table">
                                <thead>
                                    <tr><th colspan="2">Update User</th></tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <th scope="row" class="user-field-label"><label for="updateUserSelector">User <span class="text-danger">*</span></label></th>
                                        <td>
                                            <select class="form-control form-control-sm" id="updateUserSelector" required onchange="loadUserForUpdate()">
                                                <option value="">Select a user</option>
                                                <?php foreach ($users as $user): ?>
                                                    <?php $selectorName = trim(($user['first_name'] ?? '') . ' ' . ($user['middle_name'] ?? '') . ' ' . ($user['last_name'] ?? '')); ?>
                                                    <option value="<?= (int) $user['user_id'] ?>"
                                                            data-first-name="<?= htmlspecialchars($user['first_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                            data-middle-name="<?= htmlspecialchars($user['middle_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                            data-last-name="<?= htmlspecialchars($user['last_name'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                            data-bank-advice-role="<?= htmlspecialchars($user['module_access']['bank-advice'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                            data-book-keeping-role="<?= htmlspecialchars($user['module_access']['book-keeping'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                            data-username="<?= htmlspecialchars($user['username'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                                                        <?= htmlspecialchars($selectorName . ' - ' . ($user['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="user-field-label"><label for="updateFirstName">First Name <span class="text-danger">*</span></label></th>
                                        <td><input type="text" class="form-control form-control-sm" name="first_name" id="updateFirstName" required></td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="user-field-label"><label for="updateMiddleName">Middle Name</label></th>
                                        <td><input type="text" class="form-control form-control-sm" name="middle_name" id="updateMiddleName"></td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="user-field-label"><label for="updateLastName">Last Name <span class="text-danger">*</span></label></th>
                                        <td><input type="text" class="form-control form-control-sm" name="last_name" id="updateLastName" required></td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="user-field-label">Module Access <span class="text-danger">*</span></th>
                                        <td>
                                            <div class="custom-control custom-checkbox custom-control-inline">
                                                <input type="checkbox" class="custom-control-input" name="module_access[]" value="bank-advice" id="updateBankAdviceAccess" onchange="toggleModuleRoleFields('update')">
                                                <label class="custom-control-label" for="updateBankAdviceAccess">Bank Advice</label>
                                            </div>
                                            <div class="custom-control custom-checkbox custom-control-inline">
                                                <input type="checkbox" class="custom-control-input" name="module_access[]" value="book-keeping" id="updateBookKeepingAccess" onchange="toggleModuleRoleFields('update')">
                                                <label class="custom-control-label" for="updateBookKeepingAccess">Book Keeping</label>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr id="updateBankAdviceRoleRow" hidden>
                                        <th scope="row" class="user-field-label"><label for="updateBankAdviceRole">Bank Advice Role <span class="text-danger">*</span></label></th>
                                        <td>
                                            <select class="form-control form-control-sm" name="module_roles[bank-advice]" id="updateBankAdviceRole">
                                                <option value="">-- Select Role --</option>
                                                <option value="drafter">Drafter</option>
                                                <option value="reviewer">Reviewer</option>
                                                <option value="approver">Approver</option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr id="updateBookKeepingRoleRow" hidden>
                                        <th scope="row" class="user-field-label"><label for="updateBookKeepingRole">Book Keeping Role <span class="text-danger">*</span></label></th>
                                        <td>
                                            <select class="form-control form-control-sm" name="module_roles[book-keeping]" id="updateBookKeepingRole">
                                                <option value="">-- Select Role --</option>
                                                <option value="drafter">Drafter</option>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="user-field-label"><label for="updateUsername">Username <span class="text-danger">*</span></label></th>
                                        <td><input type="text" class="form-control form-control-sm" name="username" id="updateUsername" required></td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="user-field-label"><label for="updateUserPassword">New Password</label></th>
                                        <td>
                                            <div class="password-wrap">
                                                <input type="password" class="form-control form-control-sm" name="password" id="updateUserPassword">
                                                <button type="button" class="eye-toggle" data-target="updateUserPassword" aria-label="Show password"><i class="fas fa-eye" aria-hidden="true"></i></button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td class="user-action-label"></td>
                                        <td>
                                            <button type="button" class="btn btn-secondary btn-sm mr-1" onclick="clearUpdateUserForm()">
                                                <i class="fas fa-redo mr-1" aria-hidden="true"></i> Clear
                                            </button>
                                            <button type="submit" class="btn btn-info btn-sm" name="btnUpdateUser" value="1">
                                                <i class="fas fa-save mr-1" aria-hidden="true"></i> Update
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </form>
                    </div>

                    <div class="card-body p-0" id="usersList">
                        <?php if (empty($users)): ?>
                                <p class="text-center text-muted py-4 mb-0">No users found.</p>
                            <?php else: ?>
                                <?php foreach ($users as $user): ?>
                                    <?php
                                        $profilePhotoUrl = !empty($user['photo_path'])
                                            ? ROOT . ltrim($user['photo_path'], '/')
                                            : ASSET_ROOT . 'img/avatar5.png';
                                        $fullName = trim(($user['first_name'] ?? '') . ' ' . ($user['middle_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
                                    ?>
                                    <div class="user-record d-flex align-items-center px-3 py-2">
                                        <img src="<?= htmlspecialchars($profilePhotoUrl, ENT_QUOTES, 'UTF-8') ?>" class="user-profile-photo mr-3" alt="Profile photo for <?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="user-record-details">
                                            <div class="font-weight-bold text-truncate"><?= htmlspecialchars($fullName) ?></div>
                                            <small class="text-muted text-truncate d-block">Username: <?= htmlspecialchars($user['username'] ?? '') ?></small>
                                            <?php foreach (($user['module_access'] ?? []) as $moduleCode => $moduleRole): ?>
                                                <?php $moduleName = $moduleCode === 'book-keeping' ? 'Book Keeping' : 'Bank Advice'; ?>
<<<<<<< HEAD
=======
<<<<<<< HEAD
>>>>>>> 7bdddabecb4d55d1f946adb64baddc9ab35b6349
                                                <?php $moduleRoleClass = $moduleCode === 'book-keeping' ? 'user-module-role-book-keeping' : 'user-module-role-bank-advice'; ?>
                                                <small class="user-module-access d-block">
                                                    <span class="<?= $moduleRoleClass ?>"><?= htmlspecialchars($moduleName . ': ', ENT_QUOTES, 'UTF-8') ?></span><?= htmlspecialchars(ucfirst(strtolower((string) $moduleRole)), ENT_QUOTES, 'UTF-8') ?>
                                                </small>
<<<<<<< HEAD
=======
=======
                                                <small class="user-module-access d-block"><?= htmlspecialchars($moduleName . ': ' . ucfirst(strtolower((string) $moduleRole)), ENT_QUOTES, 'UTF-8') ?></small>
>>>>>>> ed47fd2143328b0e0c1d264999e65104b83cfbf1
>>>>>>> 7bdddabecb4d55d1f946adb64baddc9ab35b6349
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <?php footer(); ?>
</div>

<?php js(); ?>

<script>
    document.addEventListener('click', function (event) {
        const eyeButton = event.target.closest('.eye-toggle');
        if (!eyeButton) return;

        const targetId = eyeButton.getAttribute('data-target');
        const input = document.getElementById(targetId);
        if (!input) return;

        const isPassword = input.type === 'password';
        input.type = isPassword ? 'text' : 'password';
        const icon = eyeButton.querySelector('i');
        if (icon) {
            icon.classList.toggle('fa-eye', !isPassword);
            icon.classList.toggle('fa-eye-slash', isPassword);
        }
    });

    function showUsersView(view) {
        document.getElementById('usersList').hidden = view !== 'list';
        document.getElementById('addUserForm').hidden = view !== 'add';
        document.getElementById('updateUserForm').hidden = view !== 'update';

        document.getElementById('listUsersButton').classList.toggle('active', view === 'list');
        document.getElementById('addUserButton').classList.toggle('active', view === 'add');
        document.getElementById('updateUserButton').classList.toggle('active', view === 'update');
        document.getElementById('listUsersButton').setAttribute('aria-current', view === 'list' ? 'page' : 'false');
        document.getElementById('addUserButton').setAttribute('aria-expanded', view === 'add' ? 'true' : 'false');
        document.getElementById('updateUserButton').setAttribute('aria-expanded', view === 'update' ? 'true' : 'false');
    }

    function showAddUserForm() {
        showUsersView('add');
        document.getElementById('addFirstName').focus();
    }

    function showUpdateUserForm() {
        showUsersView('update');
        document.getElementById('updateUserSelector').focus();
    }

    function toggleModuleRoleFields(formName) {
        const bankAdviceChecked = document.getElementById(formName + 'BankAdviceAccess').checked;
        const bookKeepingChecked = document.getElementById(formName + 'BookKeepingAccess').checked;
        const bankAdviceRole = document.getElementById(formName + 'BankAdviceRole');
        const bookKeepingRole = document.getElementById(formName + 'BookKeepingRole');

        document.getElementById(formName + 'BankAdviceRoleRow').hidden = !bankAdviceChecked;
        document.getElementById(formName + 'BookKeepingRoleRow').hidden = !bookKeepingChecked;
        bankAdviceRole.required = bankAdviceChecked;
        bookKeepingRole.required = bookKeepingChecked;
        if (!bankAdviceChecked) bankAdviceRole.value = '';
        if (!bookKeepingChecked) bookKeepingRole.value = '';
    }

    function loadUserForUpdate() {
        const selector = document.getElementById('updateUserSelector');
        const selectedOption = selector.options[selector.selectedIndex];
        document.getElementById('updateUserId').value = selector.value;
        document.getElementById('updateFirstName').value = selectedOption.dataset.firstName || '';
        document.getElementById('updateMiddleName').value = selectedOption.dataset.middleName || '';
        document.getElementById('updateLastName').value = selectedOption.dataset.lastName || '';
        document.getElementById('updateUsername').value = selectedOption.dataset.username || '';
        const bankAdviceRole = (selectedOption.dataset.bankAdviceRole || '').toLowerCase();
        const bookKeepingRole = (selectedOption.dataset.bookKeepingRole || '').toLowerCase();
        document.getElementById('updateBankAdviceAccess').checked = bankAdviceRole !== '';
        document.getElementById('updateBookKeepingAccess').checked = bookKeepingRole !== '';
        document.getElementById('updateBankAdviceRole').value = bankAdviceRole;
        document.getElementById('updateBookKeepingRole').value = bookKeepingRole;
        toggleModuleRoleFields('update');
        document.getElementById('updateUserPassword').value = '';
    }

    function clearUpdateUserForm() {
        document.getElementById('updateUserSelector').value = '';
        document.getElementById('updateBankAdviceAccess').checked = false;
        document.getElementById('updateBookKeepingAccess').checked = false;
        loadUserForUpdate();
    }
</script>
</body>
</html>
