<?php
include "../../system.php";
require_once "db.php";

$current_page    = "home";
$current_section = "home";

// -----------------------------
// Pagination settings
// -----------------------------
$perPage = 8; // number of rows per page
$page    = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) {
    $page = 1;
}
$offset = ($page - 1) * $perPage;

$baseSql = "
    FROM ada_bankadvice s
    LEFT JOIN ada_bank b
        ON s.bank_id = b.bank_id
    LEFT JOIN ada_fund f
        ON s.fund_id = f.fund_id
    LEFT JOIN ada_bankaccountnumber an
        ON s.bank_account_id = an.bankaccountnumber_id
    LEFT JOIN ada_payeeindividualinfo p
        ON s.payee_id = p.payee_id
    LEFT JOIN \"user\" us
        ON s.user_id = us.user_id
";

$params = [];
$statusOptions = [
    'all' => [],
    'processing' => ['Pending-Reviewer', 'Pending-Approval'],
    'approved' => ['Approved'],
    'disapproved' => ['Disapproved'],
];
$statusHeadings = [
    'all' => ['icon' => 'fas fa-university', 'label' => 'Total Bank Advice'],
    'processing' => ['icon' => 'fas fa-chart-line', 'label' => 'Processing'],
    'approved' => ['icon' => 'fas fa-check-circle', 'label' => 'Approved'],
    'disapproved' => ['icon' => 'fas fa-times-circle', 'label' => 'Disapproved'],
];
$statusFilter = isset($_GET['status']) && is_string($_GET['status']) && array_key_exists($_GET['status'], $statusOptions)
    ? $_GET['status']
    : 'all';
$currentStatusHeading = $statusHeadings[$statusFilter];
$filterStatuses = $statusOptions[$statusFilter];
$statusWhere = '';

if ($filterStatuses) {
    $statusPlaceholders = [];
    foreach ($filterStatuses as $index => $status) {
        $placeholder = ':status' . $index;
        $statusPlaceholders[] = $placeholder;
        $params[$placeholder] = $status;
    }
    $statusWhere = ' WHERE s.status IN (' . implode(', ', $statusPlaceholders) . ')';
}
$filteredBaseSql = $baseSql . $statusWhere;

$sql = "
    SELECT
        s.advice_id,
        s.bank_id,
        s.fund_id,
        s.bank_account_id,
        s.payee_id,
        b.bank_name,
        f.fund_name,
        an.account_number,
        p.payee,
        s.obr_account_code,
        s.particulars,
        s.check_number,
        s.amount,
        s.tax1,
        s.tax2,
        s.tax3,
        s.tax5,
        s.tax10,
        s.voucher_no,
        s.check_date,
        s.advice_date,
        s.status,
        us.first_name
    " . $filteredBaseSql . "
    ORDER BY s.advice_id DESC
    LIMIT :limit OFFSET :offset
";

$countSql = "SELECT COUNT(*) " . $filteredBaseSql;

try {
    $statusCountStmt = $conn->query("SELECT status, COUNT(*) AS record_count FROM ada_bankadvice GROUP BY status");
    $statusCounts = [];
    foreach ($statusCountStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $statusCounts[$row['status']] = (int) $row['record_count'];
    }
    $totalAdviceCount = array_sum($statusCounts);
    $processingCount = ($statusCounts['Pending-Reviewer'] ?? 0) + ($statusCounts['Pending-Approval'] ?? 0);
    $approvedCount = $statusCounts['Approved'] ?? 0;
    $disapprovedCount = $statusCounts['Disapproved'] ?? 0;

    // Fetch total count for the FILTERED query (for pagination)
    $countFilteredStmt = $conn->prepare($countSql);
    $countFilteredStmt->execute($params);
    $filteredCount = (int) $countFilteredStmt->fetchColumn();
    $totalPages = max(1, (int) ceil($filteredCount / $perPage));

    // Clamp page within valid range now that we know totalPages
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }

    // Execute main transaction query (with LIMIT/OFFSET)
    $stmt3 = $conn->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt3->bindValue($key, $val);
    }
    $stmt3->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt3->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt3->execute();
    $result3 = $stmt3->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

// Helper to build pagination links
function buildPageUrl($targetPage, $status = null) {
    $query = ['page' => $targetPage];
    if ($status !== null) {
        $query['status'] = $status;
    }
    return '?' . http_build_query($query);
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
        .card.dashboard-panel > .card-header.page-section-header {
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
        .dashboard-table-wrap {
            padding-left: 6px;
            padding-right: 6px;
        }
        #transactionTable.table-striped tbody tr:nth-of-type(odd) {
            background-color: #ffffff;
        }
        #transactionTable.table-striped tbody tr:nth-of-type(even) {
            background-color: #f2f2f2;
        }
        #transactionTable.table-striped tbody tr:hover {
            background-color: #e5e5e5;
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<!-- Site wrapper -->
<div class="wrapper">
    <?php navbar(); ?>
    <?php sidebar_app("eedmo"); ?>
    <!-- Content Wrapper. Contains page content -->
    <div class="content-wrapper">
        <!-- Content Header (Page header) -->
        <div class="content-header py-3">
            <div class="container-fluid">
                <div class="row align-items-center">

                    <!-- Page Title -->
                    <div class="col-md-6">
                        <h2 class="font-weight-bold mb-1">
                        <i class="fas fa-chart-line text-primary mr-2"></i>
                            Dashboard
                        </h2>
                    </div>
                    <!-- Breadcrumb -->
                    <div class="col-md-6">
                        <ol class="breadcrumb float-md-right bg-transparent mb-0">
                            <li class="breadcrumb-item">
                                <a href="#"><i class="fas fa-home"></i> Home</a>
                            </li>
                            <li class="breadcrumb-item active">Dashboard</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>
        <!-- /.content-header -->
        <!-- Main content -->
        <section class="content">
            <div class="container-fluid">
                <!-- Small boxes (Stat box) -->
                <div class="card bg-white dashboard-panel dashboard-summary-card mb-3">
                    <div class="card-body p-2">
                        <div class="row dashboard-summary-row">
                            <!-- Total Bank Advice -->
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-info">
                                    <div class="inner">
                                        <h3><?= number_format($totalAdviceCount); ?></h3>
                                        <p>Total Bank Advice</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-university"></i>
                                    </div>
                                    <a href="index.php?status=all" class="small-box-footer">
                                        Total <i class="fas fa-arrow-circle-right"></i>
                                    </a>
                                </div>
                            </div>
                            <!-- Processing (Excluding Approved) -->
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-warning">
                                    <div class="inner">
                                        <h3><?= number_format($processingCount); ?><sup style="font-size: 20px"></sup></h3>
                                        <p>Processing</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-chart-line"></i>
                                    </div>
                                    <a href="index.php?status=processing" class="small-box-footer">
                                        View <i class="fas fa-arrow-circle-right"></i>
                                    </a>
                                </div>
                            </div>
                            <!-- Approved -->
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-success">
                                    <div class="inner">
                                        <h3><?= number_format($approvedCount); ?></h3>
                                        <p>Approved</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-check-circle"></i>
                                    </div>
                                    <a href="index.php?status=approved" class="small-box-footer">
                                        View <i class="fas fa-arrow-circle-right"></i>
                                    </a>
                                </div>
                            </div>
                            <!-- Returned -->
                            <!-- Disapproved -->
                            <div class="col-lg-3 col-6">
                                <div class="small-box bg-danger">
                                    <div class="inner">
                                        <h3><?= number_format($disapprovedCount); ?></h3>
                                        <p>Disapproved</p>
                                    </div>
                                    <div class="icon">
                                        <i class="fas fa-times-circle"></i>
                                    </div>
                                    <a href="index.php?status=disapproved" class="small-box-footer">
                                        View <i class="fas fa-arrow-circle-right"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- /.row (stat boxes) -->
                <!-- Recent Advice -->
                <div class="row">
                    <div class="col-lg-12">
                        <div class="card dashboard-panel">
                            <div class="card-header bg-light page-section-header">
                                <h6 class="mb-0 font-weight-bold" style="color:#212529;">
                                    <?= $currentStatusHeading['label'] ?>
                                </h6>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive dashboard-table-wrap">
                                    <table id="transactionTable" class="table table-bordered table-striped table-hover table-sm mb-0 align-left text-nowrap">
                                        <thead class="align-middle text-start">
                                            <tr>
                                                <th style="background-color:#f7f4ed; padding-left: 4.8px !important;">Bank</th>
                                                <th style="background-color:#f7f4ed;">Account Number</th>
                                                <th style="background-color:#f7f4ed;">Check No</th>
                                                <th style="background-color:#f7f4ed;">Payee</th>
                                                <th style="background-color:#f7f4ed;">Amount</th>
                                                <th style="background-color:#f7f4ed;">Check Date</th>
                                                <th style="background-color:#f7f4ed;">Date Advice</th>
                                                <th style="background-color:#f7f4ed;">Status</th>

                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (empty($result3)): ?>
                                                <tr>
                                                    <td colspan="8" class="text-center text-muted py-3">No records found.</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php foreach ($result3 as $row): ?>
                                                    <tr>
                                                        <td style="padding-left: 4.8px !important;"><?= htmlspecialchars($row['bank_name'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                                        <td><?= htmlspecialchars($row['account_number'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                                        <td><?= htmlspecialchars($row['check_number'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                                        <td><?= htmlspecialchars($row['payee'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                                        <td class="fw-bold"><?= number_format($row['amount'], 2) ?></td>
                                                        <td><?= !empty($row['check_date']) ? date('m/d/Y', strtotime($row['check_date'])) : '' ?></td>
                                                        <td><?= !empty($row['advice_date']) ? date('m/d/Y', strtotime($row['advice_date'])) : '' ?></td>
                                                        <td>
                                                            <?php
                                                                $status = $row['status'] ?? '';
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

                                <!-- Pagination -->
                                <?php if ($totalPages > 1): ?>
                                <nav aria-label="Recent advice pagination" class="mt-3">
                                    <ul class="pagination pagination-sm justify-content-end mb-0">

                                        <!-- Previous -->
                                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                            <a class="page-link" href="<?= $page <= 1 ? '#' : buildPageUrl($page - 1, $statusFilter) ?>">
                                                &laquo; Prev
                                            </a>
                                        </li>

                                        <?php
                                        // Show a window of page numbers around the current page
                                        $window = 2;
                                        $startPage = max(1, $page - $window);
                                        $endPage   = min($totalPages, $page + $window);

                                        if ($startPage > 1): ?>
                                            <li class="page-item">
                                                <a class="page-link" href="<?= buildPageUrl(1, $statusFilter) ?>">1</a>
                                            </li>
                                            <?php if ($startPage > 2): ?>
                                                <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                                            <?php endif; ?>
                                        <?php endif; ?>

                                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                                            <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                                <a class="page-link" href="<?= buildPageUrl($i, $statusFilter) ?>"><?= $i ?></a>
                                            </li>
                                        <?php endfor; ?>

                                        <?php if ($endPage < $totalPages): ?>
                                            <?php if ($endPage < $totalPages - 1): ?>
                                                <li class="page-item disabled"><span class="page-link">&hellip;</span></li>
                                            <?php endif; ?>
                                            <li class="page-item">
                                                <a class="page-link" href="<?= buildPageUrl($totalPages, $statusFilter) ?>"><?= $totalPages ?></a>
                                            </li>
                                        <?php endif; ?>

                                        <!-- Next -->
                                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                                            <a class="page-link" href="<?= $page >= $totalPages ? '#' : buildPageUrl($page + 1, $statusFilter) ?>">
                                                Next &raquo;
                                            </a>
                                        </li>

                                    </ul>
                                    <div class="text-muted small text-end mt-1">
                                        Page <?= $page ?> of <?= $totalPages ?> (<?= number_format($filteredCount) ?> records)
                                    </div>
                                </nav>
                                <?php endif; ?>

                            </div>
                        </div>
                    </div>
                </div>
                <!-- /.row (recent advice) -->
            </div>
            <!-- /.container-fluid -->
        </section>
        <!-- /.content -->
    </div>
    <!-- /.content-wrapper -->
    <?php footer(); ?>
</div>
<!-- ./wrapper -->
<?php js(); ?>
</body>
</html>
