<?php
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
require_once dirname(__DIR__) . '/includes/session.php';
require_once dirname(__DIR__, 2) . '/BANKADVICE/apps/cac/db.php'; // your PostgreSQL PDO connection

$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $loginAttemptKey = hash('sha256', strtolower($username) . "\0" . $remoteAddress);

    // Login throttling uses a table created by the database migration.
    // The application role therefore needs no schema-creation privileges.
    $lockCheck = $conn->prepare(
        'SELECT locked_until > CURRENT_TIMESTAMP ' .
        'FROM public.login_attempts WHERE attempt_key = :attempt_key'
    );
    $lockCheck->execute([':attempt_key' => $loginAttemptKey]);
    $lockValue = $lockCheck->fetchColumn();
    $isLocked = in_array($lockValue, [true, 't', '1', 1], true);

    if ($isLocked) {
        $message = 'Too many failed attempts. Please try again in 15 minutes.';
    } else {

    $sql = 'SELECT user_id, first_name, middle_name, last_name, username, password, user_role
            FROM public."user"
            WHERE username = :username
            LIMIT 1';

    $stmt = $conn->prepare($sql);
    $stmt->execute([
        ":username" => $username
    ]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    $moduleRoles = [];
    if ($user) {
        try {
            $moduleAccessStmt = $conn->prepare(
                'SELECT module_code, module_role FROM public.user_module_access WHERE user_id = :user_id'
            );
            $moduleAccessStmt->execute([':user_id' => $user['user_id']]);
            foreach ($moduleAccessStmt->fetchAll(PDO::FETCH_ASSOC) as $moduleAccess) {
                $moduleRoles[$moduleAccess['module_code']] = strtolower(trim((string) $moduleAccess['module_role']));
            }
        } catch (PDOException $e) {
            // Allow staged rollout before the module-access migration is installed.
            if ((string) $e->getCode() === '42P01') {
                $legacyRole = strtolower(trim((string) ($user['user_role'] ?? '')));
                if (in_array($legacyRole, ['drafter', 'reviewer', 'approver', 'admin', 'administrator'], true)) {
                    $moduleRoles['bank-advice'] = $legacyRole;
                }
            } else {
                error_log('Login module access lookup failed.');
            }
        }
    }

    $storedPassword = (string) ($user['password'] ?? '');
    // Only password_hash() credentials are accepted. Legacy plaintext values
    // must be reset by an administrator before the account can sign in.
    $passwordValid = $storedPassword !== '' && password_verify($password, $storedPassword);

    if (
        $user
        && $passwordValid
    ) {
        $clearAttempts = $conn->prepare(
            'DELETE FROM public.login_attempts WHERE attempt_key = :attempt_key'
        );
        $clearAttempts->execute([':attempt_key' => $loginAttemptKey]);

        if (password_needs_rehash($storedPassword, PASSWORD_DEFAULT)) {
            $upgradePassword = $conn->prepare(
                'UPDATE public."user" SET password = :password WHERE user_id = :user_id AND password = :old_password'
            );
            $upgradePassword->execute([
                ':password' => password_hash($password, PASSWORD_DEFAULT),
                ':user_id' => $user['user_id'],
                ':old_password' => $storedPassword,
            ]);
        }

        session_regenerate_id(true);

        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['fullname'] = trim(implode(' ', array_filter([
            trim($user['first_name'] ?? ''),
            trim($user['middle_name'] ?? ''),
            trim($user['last_name'] ?? ''),
        ], static function ($part) {
            return $part !== '';
        })));
        $_SESSION['user_role'] = $moduleRoles['bank-advice'] ?? null;
        $_SESSION['bk_role'] = $moduleRoles['book-keeping'] ?? null;

        header("Location: home.php");
        exit;

    } else {
        $recordFailure = $conn->prepare(
            "INSERT INTO public.login_attempts " .
            "(attempt_key, failed_attempts, window_started_at, locked_until) " .
            "VALUES (:attempt_key, 1, CURRENT_TIMESTAMP, NULL) " .
            "ON CONFLICT (attempt_key) DO UPDATE SET " .
            "failed_attempts = CASE " .
            "WHEN public.login_attempts.window_started_at <= CURRENT_TIMESTAMP - INTERVAL '15 minutes' THEN 1 " .
            "ELSE public.login_attempts.failed_attempts + 1 END, " .
            "window_started_at = CASE " .
            "WHEN public.login_attempts.window_started_at <= CURRENT_TIMESTAMP - INTERVAL '15 minutes' THEN CURRENT_TIMESTAMP " .
            "ELSE public.login_attempts.window_started_at END, " .
            "locked_until = CASE " .
            "WHEN public.login_attempts.window_started_at <= CURRENT_TIMESTAMP - INTERVAL '15 minutes' THEN NULL " .
            "WHEN public.login_attempts.failed_attempts + 1 >= 10 THEN CURRENT_TIMESTAMP + INTERVAL '15 minutes' " .
            "ELSE NULL END"
        );
        $recordFailure->execute([':attempt_key' => $loginAttemptKey]);

        $message = 'Invalid username or password';
    }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Bank Advice System</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

<style>
* {
    box-sizing: border-box;
}

body {
    min-height: 100vh;
    margin: 0;
    padding: 32px 24px;
    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    background: #f1f5fb;
    color: #17243b;
    font-family: "Poppins", "Segoe UI", Arial, sans-serif;
}

.login-shell {
    display: grid;
    grid-template-columns: 1.08fr 1fr;
    width: min(864px, 100%);
    min-height: 478px;
    overflow: hidden;
    background: #fff;
    border: 1px solid #d8e1ef;
    border-radius: 16px;
    box-shadow: 0 18px 48px rgba(22, 42, 75, .09);
}

.brand-panel {
    position: relative;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    min-height: 478px;
    padding: 24px 28px;
    overflow: hidden;
    color: #fff;
    background: url("assets/img/city-hall.png") center / cover no-repeat;
}

.brand-panel::after {
    position: absolute;
    inset: 0;
    background: linear-gradient(180deg, rgba(12, 27, 55, .28), transparent 38%, rgba(7, 18, 48, .85));
    content: "";
}

.brand-header,
.brand-story,
.brand-bottom {
    position: relative;
    z-index: 1;
}

.brand-header {
    display: flex;
    align-items: center;
    gap: 12px;
}

.brand-mark {
    width: 44px;
    height: 44px;
    flex: 0 0 44px;
    border-radius: 50%;
    background: #fff;
    object-fit: contain;
}

.brand-name {
    font-size: 16px;
    font-weight: 700;
}

.brand-caption {
    margin-top: 3px;
    color: rgba(255, 255, 255, .82);
    font-size: 10px;
    letter-spacing: .08em;
    text-transform: uppercase;
}

.brand-story {
    margin-top: auto;
    margin-bottom: 12px;
}

.brand-kicker,
.eyebrow {
    color: #f4d94f;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: .12em;
    text-transform: uppercase;
}

.brand-story h1 {
    max-width: 340px;
    margin: 12px 0 10px;
    font-size: clamp(24px, 3vw, 32px);
    line-height: 1.18;
}

.brand-story p {
    margin: 0;
    color: rgba(255, 255, 255, .9);
    font-size: 12px;
}

.brand-bottom {
    padding-top: 16px;
    border-top: 1px solid rgba(255, 255, 255, .35);
    font-size: 12px;
    font-weight: 600;
}

.login-panel {
    display: flex;
    flex-direction: column;
    justify-content: flex-start;
    padding: 20px 26px;
}

.eyebrow {
    color: #102b86;
}

.login-panel h2 {
    margin: 8px 0 5px;
    color: #162541;
    font-size: 22px;
    line-height: 1.3;
}

.subtitle {
    margin: 0 0 18px;
    color: #68758a;
    font-size: 12px;
}

.field {
    margin-bottom: 13px;
}

.field label {
    display: block;
    margin-bottom: 6px;
    color: #17243b;
    font-size: 11px;
    font-weight: 700;
}

.input-wrap {
    position: relative;
}

.input-wrap input {
    width: 100%;
    height: 40px;
    padding: 0 12px 0 36px;
    border: 1px solid #c5d1e2;
    border-radius: 7px;
    outline: none;
    background: #eaf1fd;
    color: #17243b;
    font: inherit;
    font-size: 12px;
}

.input-wrap input:focus {
    border-color: #2440b2;
    box-shadow: 0 0 0 3px rgba(36, 64, 178, .12);
}

.input-icon {
    position: absolute;
    top: 50%;
    left: 12px;
    width: 14px;
    height: 14px;
    transform: translateY(-50%);
    color: #74839b;
    pointer-events: none;
}

.forgot-link {
    display: block;
    margin: -1px 0 15px;
    color: #102b86;
    font-size: 11px;
    font-weight: 600;
    text-align: right;
    text-decoration: none;
}

.forgot-link:hover,
.account-links a:hover {
    text-decoration: underline;
}

.msg {
    margin-bottom: 13px;
    padding: 10px 12px;
    border: 1px solid #f1b8b8;
    border-radius: 6px;
    background: #fff0f0;
    color: #a32121;
    font-size: 12px;
}

.sign-in-button {
    width: 100%;
    min-height: 40px;
    border: 0;
    border-radius: 7px;
    background: #102b9a;
    color: #fff;
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
    transition: background .2s ease;
}

.sign-in-button:hover {
    background: #0c237e;
}

.account-links {
    margin-top: 15px;
    padding-top: 13px;
    border-top: 1px solid #dce4ef;
    color: #68758a;
    font-size: 11px;
    line-height: 1.8;
    text-align: center;
}

.account-links a {
    color: #102b86;
    font-weight: 600;
    text-decoration: none;
}

.footer {
    display: flex;
    justify-content: space-between;
    width: min(864px, 100%);
    margin-top: 12px;
    color: #74839b;
    font-size: 10px;
}

@media (max-width: 760px) {
    body {
        padding: 20px 14px;
    }

    .login-shell {
        grid-template-columns: 1fr;
    }

    .brand-panel {
        min-height: 210px;
        padding: 20px 22px;
    }

    .brand-story {
        margin: 24px 0 0;
    }

    .brand-story h1 {
        margin: 7px 0;
        font-size: 23px;
    }

    .brand-bottom {
        display: none;
    }

    .login-panel {
        padding: 28px 24px;
    }

    .footer {
        gap: 12px;
        line-height: 1.5;
    }
}
</style>
</head>

<body>

<main class="login-shell">
    <section class="brand-panel" aria-label="Bank Advice System introduction">
        <div class="brand-header">
            <img class="brand-mark" src="assets/img/logo-iligan.png" alt="City of Iligan seal">
            <div>
                <div class="brand-name">My.ILIGAN</div>
                <div class="brand-caption">CITY GOVERNMENT OF ILIGAN</div>
            </div>
        </div>

        <div class="brand-story">
            <div class="brand-kicker">MyIligan.App</div>
            <h1>Bank Advice System</h1>
            <p>Public Service, My.ILIGAN.</p>
        </div>

        <div class="brand-bottom">Iligan City Hall</div>
    </section>

    <section class="login-panel" aria-labelledby="login-title">
        <div class="eyebrow">Welcome back</div>
        <h2 id="login-title">Sign in to your account</h2>
        <p class="subtitle">Use your assigned account to continue.</p>

        <?php if (!empty($message)): ?>
            <div class="msg" role="alert"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="field">
                <label for="username">Username</label>
                <div class="input-wrap">
                    <svg class="input-icon" aria-hidden="true" viewBox="0 0 24 24" fill="currentColor"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm0 2c-4.42 0-8 2.24-8 5v1h16v-1c0-2.76-3.58-5-8-5Z"/></svg>
                    <input id="username" type="text" name="username" placeholder="Enter your username" autocomplete="username" required>
                </div>
            </div>

            <div class="field">
                <label for="password">Password</label>
                <div class="input-wrap">
                    <svg class="input-icon" aria-hidden="true" viewBox="0 0 24 24" fill="currentColor"><path d="M18 8h-1V6a5 5 0 0 0-10 0v2H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V10a2 2 0 0 0-2-2ZM9 6a3 3 0 0 1 6 0v2H9V6Zm3 11a2 2 0 1 1 0-4 2 2 0 0 1 0 4Z"/></svg>
                    <input id="password" type="password" name="password" placeholder="Enter your password" autocomplete="current-password" required>
                </div>
            </div>

            <a class="forgot-link" href="#">Forgot your password?</a>
            <button class="sign-in-button" type="submit">Sign in <span aria-hidden="true">&nbsp;→</span></button>
        </form>

        <div class="account-links">
            Need an account? <a href="#">Create account</a>
        </div>
        <p>Password123!</p>
    </section>
</main>

<footer class="footer">
    <span>© <?= date('Y') ?> City Government of Iligan</span>
    <span>Account assistance &amp; system information</spanm>
</footer>

</body>
</html>
