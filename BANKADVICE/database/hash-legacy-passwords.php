<?php
// Run once from a trusted terminal after deploying the hash-only login code:
// php database/hash-legacy-passwords.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../apps/cac/db.php';

$conn->beginTransaction();
try {
    $users = $conn->query(
        "SELECT user_id, password FROM public.\"user\" " .
        "WHERE password IS NOT NULL AND password <> ''"
    )->fetchAll(PDO::FETCH_ASSOC);
    $update = $conn->prepare(
        'UPDATE public."user" SET password = :new_password ' .
        'WHERE user_id = :user_id AND password = :old_password'
    );

    $updated = 0;
    foreach ($users as $user) {
        $plainOrUnsupported = (string) $user['password'];
        $passwordInfo = password_get_info($plainOrUnsupported);
        if (($passwordInfo['algoName'] ?? 'unknown') !== 'unknown') {
            continue;
        }

        $update->execute([
            ':new_password' => password_hash($plainOrUnsupported, PASSWORD_DEFAULT),
            ':user_id' => $user['user_id'],
            ':old_password' => $plainOrUnsupported,
        ]);
        $updated += $update->rowCount();
    }

    $conn->commit();
    fwrite(STDOUT, "Hashed {$updated} legacy password(s).\n");
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    fwrite(STDERR, "Password migration failed; no changes were committed.\n");
    exit(1);
}
