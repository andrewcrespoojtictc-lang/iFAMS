<?php
include "../../system.php";
require_once __DIR__ . '/db.php';

// NOTE: adjust "$pdo" below to whatever your system.php actually exposes
// (e.g. $conn, $db, $pdo). This assumes a PDO connection object.

header('Content-Type: application/json');

try {
    $stmt = $pdo->query("
        SELECT account_code, account_name, account_type, normal_balance, status
        FROM bk_accounts
        ORDER BY account_code ASC
    ");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $data = [];
    foreach ($rows as $row) {
        $status_badge = $row['status'] === 'Active'
            ? '<span class="badge bg-success">Active</span>'
            : '<span class="badge bg-secondary">Inactive</span>';

        $data[] = [
            htmlspecialchars($row['account_code']),
            htmlspecialchars($row['account_name']),
            htmlspecialchars($row['account_type']),
            htmlspecialchars($row['normal_balance']),
            $status_badge
        ];
    }

    echo json_encode(['data' => $data]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch accounts.']);
}
