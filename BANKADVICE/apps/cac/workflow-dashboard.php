<?php
include "../../system.php";
require_once "db.php";

$current_page = "workflow-dashboard";
$current_section = "workflow-dashboard";
$role = strtolower($_SESSION['user_role'] ?? '');
$isApprover = $role === 'approver';

$dashboardCards = [];
if ($role === 'reviewer') {
    $statuses = [
        'Forwarded for Review',
        'Pending-Reviewer',
        'Forwarded for Approval',
        'Pending-Approval',
        'Approved',
        'Disapproved',
    ];
    $dashboardCards = [
        [
            'label' => 'Pending',
            'status' => 'Forwarded for Review',
            'color' => 'bg-warning',
            'icon' => 'fas fa-inbox',
        ],
        [
            'label' => 'Received',
            'status' => 'Pending-Reviewer',
            'color' => 'bg-info',
            'icon' => 'fas fa-clipboard-check',
        ],
        [
            'label' => 'Forwarded to Approver',
            'status' => ['Forwarded for Approval', 'Pending-Approval', 'Approved', 'Disapproved'],
            'color' => 'bg-success',
            'icon' => 'fas fa-share-square',
        ],
    ];
    $transactionsUrl = 'reviewer-transactions.php';
} else {
    $statuses = [
        'Forwarded for Approval',
        'Pending-Approval',
        'Approved',
        'Disapproved',
    ];
    $dashboardCards = [
        [
            'label' => 'Pending',
            'status' => 'Forwarded for Approval',
            'color' => 'bg-warning',
            'icon' => 'fas fa-inbox',
        ],
        [
            'label' => 'Received',
            'status' => 'Pending-Approval',
            'color' => 'bg-info',
            'icon' => 'fas fa-clipboard-check',
        ],
        [
            'label' => 'Approved',
            'status' => 'Approved',
            'color' => 'bg-success',
            'icon' => 'fas fa-check-circle',
        ],
        [
            'label' => 'Disapproved',
            'status' => 'Disapproved',
            'color' => 'bg-danger',
            'icon' => 'fas fa-times-circle',
        ],
    ];
    $transactionsUrl = 'approver-transactions.php';
}

$statusCounts = array_fill_keys($statuses, 0);
$placeholders = implode(', ', array_map(static fn($i) => ':status_' . $i, range(0, count($statuses) - 1)));
$scopeClause = '';
$scopeParams = [];
$userId = (int) ($_SESSION['user_id'] ?? 0);
if ($role === 'reviewer') {
    $scopeClause = " AND (
        s.status = 'Forwarded for Review'
        OR EXISTS (
            SELECT 1 FROM ada_transmittalhistory h
            WHERE h.advice_id = s.advice_id AND h.user_id = :scope_user_id
        )
    )";
    $scopeParams[':scope_user_id'] = $userId;
} elseif ($role === 'approver') {
    $scopeClause = " AND (
        s.status = 'Forwarded for Approval'
        OR (
            s.status = 'Pending-Approval'
            AND EXISTS (
                SELECT 1 FROM ada_transmittalhistory h
                WHERE h.advice_id = s.advice_id
                  AND h.user_id = :scope_user_id
                  AND h.destination = 'Approver'
                  AND h.transaction = 'Receive'
            )
        )
        OR (
            s.status = 'Approved'
            AND EXISTS (
                SELECT 1 FROM ada_transmittalhistory h
                WHERE h.advice_id = s.advice_id
                  AND h.user_id = :scope_user_id
                  AND h.destination = 'Approver'
                  AND h.transaction = 'Approve'
                  AND h.transmittal_id = (
                      SELECT MAX(final_h.transmittal_id)
                      FROM ada_transmittalhistory final_h
                      WHERE final_h.advice_id = s.advice_id
                        AND final_h.destination = 'Approver'
                        AND final_h.transaction IN ('Approve', 'Disapprove')
                  )
            )
        )
        OR (
            s.status = 'Disapproved'
            AND EXISTS (
                SELECT 1 FROM ada_transmittalhistory h
                WHERE h.advice_id = s.advice_id
                  AND h.user_id = :scope_user_id
                  AND h.destination = 'Approver'
                  AND h.transaction = 'Disapprove'
                  AND h.transmittal_id = (
                      SELECT MAX(final_h.transmittal_id)
                      FROM ada_transmittalhistory final_h
                      WHERE final_h.advice_id = s.advice_id
                        AND final_h.destination = 'Approver'
                        AND final_h.transaction IN ('Approve', 'Disapprove')
                  )
            )
        )
    )";
    $scopeParams[':scope_user_id'] = $userId;
}
$stmt = $conn->prepare("
    SELECT status, COUNT(*) AS record_count
    FROM ada_bankadvice s
    WHERE s.status IN ($placeholders)
    {$scopeClause}
    GROUP BY status
");
$statusParams = [];
foreach (array_values($statuses) as $i => $status) {
    $statusParams[':status_' . $i] = $status;
}
$stmt->execute(array_merge($statusParams, $scopeParams));
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $statusCounts[$row['status']] = (int) $row['record_count'];
}

foreach ($dashboardCards as &$card) {
    $cardStatuses = (array) $card['status'];
    $card['count'] = array_sum(array_map(
        static fn($status) => $statusCounts[$status] ?? 0,
        $cardStatuses
    ));
}
unset($card);

$selectedStatus = $isApprover ? 'Approved' : 'Forwarded to Approver';
$recordStatuses = $isApprover ? ['Approved'] : ['Forwarded for Approval', 'Pending-Approval', 'Approved', 'Disapproved'];
$dashboardRecords = [];
if ($isApprover || $role === 'reviewer') {
    $validDashboardStatuses = $isApprover
        ? ['Received', 'Approved', 'Disapproved']
        : ['Received', 'Forwarded to Approver'];
    if (isset($_GET['status']) && is_string($_GET['status']) && in_array($_GET['status'], $validDashboardStatuses, true)) {
        $selectedStatus = $_GET['status'];
    }
    if ($selectedStatus === 'Received') {
        $recordStatuses = [$isApprover ? 'Pending-Approval' : 'Pending-Reviewer'];
    } elseif ($isApprover) {
        $recordStatuses = [$selectedStatus];
    }

    $recordPlaceholders = implode(', ', array_map(static fn($i) => ':record_status_' . $i, range(0, count($recordStatuses) - 1)));

    $recordsStmt = $conn->prepare("
        SELECT b.bank_name,
               an.account_number,
               s.check_number,
               p.payee,
               s.amount,
               s.check_date,
               s.advice_date,
               s.status
        FROM ada_bankadvice s
        LEFT JOIN ada_bank b ON s.bank_id = b.bank_id
        LEFT JOIN ada_bankaccountnumber an ON s.bank_account_id = an.bankaccountnumber_id
        LEFT JOIN ada_payeeindividualinfo p ON s.payee_id = p.payee_id
        WHERE s.status IN ($recordPlaceholders)
        {$scopeClause}
        ORDER BY s.advice_id DESC
    ");
    $recordParams = [];
    foreach ($recordStatuses as $i => $status) {
        $recordParams[':record_status_' . $i] = $status;
    }
    $recordsStmt->execute(array_merge($recordParams, $scopeParams));
    $dashboardRecords = $recordsStmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Dashboard - Bank Advice</title>
    <?php head(); ?>
    <style>
        .dashboard-status-badge {
            font-size: .75rem;
            line-height: 1.5;
            padding: 0 .25rem;
            font-weight: 700;
        }
        .dashboard-panel {
            border: 1px solid #c8c8c8;
            border-radius: 4px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, .2);
        }
        .card.workflow-records-panel > .card-body {
            padding-left: 15px !important;
            padding-right: 15px !important;
        }
        .card.workflow-records-panel > .card-header.page-section-header {
            padding-left: 15px !important;
        }
        .dashboard-summary-card .dashboard-summary-row {
            margin: 0;
        }
        .dashboard-summary-card .dashboard-summary-row > [class*="col-"] {
            padding: 5px;
        }
        .dashboard-summary-card .small-box {
            margin-bottom: 0;
        }
        .dashboard-summary-card .small-box > .inner {
            padding: 8px 10px;
        }
        .dashboard-summary-card .small-box h3 {
            font-size: 30px;
            margin-bottom: 8px;
        }
        .dashboard-summary-card .small-box .icon {
            font-size: 60px;
            right: 10px;
            top: 12px;
        }
        .workflow-records-panel .table tbody tr:nth-of-type(odd) {
            background-color: #ffffff;
        }
        .workflow-records-panel .table tbody tr:nth-of-type(even) {
            background-color: #f2f2f2;
        }
        .workflow-records-panel .table tbody tr:hover {
            background-color: #e5e5e5;
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<div class="wrapper">
    <?php navbar(); ?>
    <?php sidebar_app("eedmo"); ?>
    <div class="content-wrapper">
        <div class="content-header py-3">
            <div class="container-fluid">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <h2 class="mb-1" style="font-size:28px;">
                            Dashboard
                        </h2>
                    </div>
                    <div class="col-md-6">
                        <ol class="breadcrumb float-md-right bg-transparent mb-0">
                            <li class="breadcrumb-item"><a href="#"><i class="fas fa-home"></i> Home</a></li>
                            <li class="breadcrumb-item active">Dashboard</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>
        <section class="content">
            <div class="container-fluid">
                <div class="card bg-white dashboard-panel dashboard-summary-card mb-3">
                    <div class="card-body p-2">
                        <div class="row dashboard-summary-row">
                            <?php $cardColumnClass = count($dashboardCards) === 3 ? 'col-md-4 col-6' : 'col-md-3 col-6'; ?>
                            <?php foreach ($dashboardCards as $card): ?>
                                <div class="<?= $cardColumnClass ?>">
                                    <div class="small-box <?= htmlspecialchars($card['color'], ENT_QUOTES, 'UTF-8') ?>">
                                        <div class="inner">
                                            <h3><?= number_format($card['count']) ?></h3>
                                            <p><?= htmlspecialchars($card['label'], ENT_QUOTES, 'UTF-8') ?></p>
                                        </div>
                                        <div class="icon">
                                            <i class="<?= htmlspecialchars($card['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>
                                        </div>
                                        <?php
                                            $cardUrl = $transactionsUrl;
                                            if (($isApprover && in_array($card['label'], ['Received', 'Approved', 'Disapproved'], true))
                                                || ($role === 'reviewer' && in_array($card['label'], ['Received', 'Forwarded to Approver'], true))) {
                                                $cardUrl = 'workflow-dashboard.php?status=' . urlencode($card['label']);
                                            }
                                        ?>
                                        <a href="<?= htmlspecialchars($cardUrl, ENT_QUOTES, 'UTF-8') ?>" class="small-box-footer">
                                            <?= $card['label'] === 'Pending' ? 'Transactions' : 'View' ?> <i class="fas fa-arrow-circle-right"></i>
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
                <?php if ($isApprover || $role === 'reviewer'): ?>
                    <div class="row">
                        <div class="col-12">
                            <div class="card dashboard-panel workflow-records-panel">
                                <div class="card-header bg-light page-section-header">
                                    <h6 class="mb-0 font-weight-bold" style="color:#212529;">
                                        <?= htmlspecialchars($selectedStatus, ENT_QUOTES, 'UTF-8') ?>
                                    </h6>
                                </div>
                                <div class="card-body">
                                    <div class="table-responsive">
                                        <table class="table table-bordered table-striped table-hover table-sm mb-0 text-nowrap">
                                            <thead class="align-middle text-start">
                                                <tr>
                                                    <th style="background-color:#F7F4ED;;">Bank</th>
                                                    <th style="background-color:#F7F4ED;;">Account Number</th>
                                                    <th style="background-color:#F7F4ED;;">Check No</th>
                                                    <th style="background-color:#F7F4ED;;">Payee</th>
                                                    <th style="background-color:#F7F4ED;;">Amount</th>
                                                    <th style="background-color:#F7F4ED;;">Check Date</th>
                                                    <th style="background-color:#F7F4ED;;">Date Advice</th>
                                                    <th style="background-color:#F7F4ED;;">Status</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php if (empty($dashboardRecords)): ?>
                                                    <tr>
                                                        <td colspan="8" class="text-center text-muted py-3">No records found.</td>
                                                    </tr>
                                                <?php else: ?>
                                                    <?php foreach ($dashboardRecords as $record): ?>
                                                        <tr>
                                                            <td><?= htmlspecialchars($record['bank_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                                            <td><?= htmlspecialchars($record['account_number'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                                            <td><?= htmlspecialchars($record['check_number'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                                            <td><?= htmlspecialchars($record['payee'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                                            <td><?= number_format((float) $record['amount'], 2) ?></td>
                                                            <td><?= !empty($record['check_date']) ? date('m/d/Y', strtotime($record['check_date'])) : '' ?></td>
                                                            <td><?= !empty($record['advice_date']) ? date('m/d/Y', strtotime($record['advice_date'])) : '' ?></td>
                                                            <td>
                                                                <?php
                                                                    $status = $record['status'] ?? '';
                                                                    $statusClasses = [
                                                                        'Pending-Encoder' => 'badge-secondary',
                                                                        'Returned to Encoder' => 'badge-secondary',
                                                                        'Forwarded for Review' => 'badge-info',
                                                                        'Pending-Reviewer' => 'badge-warning',
                                                                        'Forwarded for Approval' => 'badge-primary',
                                                                        'Pending-Approval' => 'badge-warning',
                                                                        'Approved' => 'badge-success',
                                                                        'Disapproved' => 'badge-danger',
                                                                    ];
                                                                    $statusClass = $statusClasses[$status] ?? 'badge-secondary';
                                                                ?>
                                                                <span class="badge dashboard-status-badge <?= $statusClass ?>"><?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8') ?></span>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
    <?php footer(); ?>
</div>
<?php js(); ?>
</body>
</html>
