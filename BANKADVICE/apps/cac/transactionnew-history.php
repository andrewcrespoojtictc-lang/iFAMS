<?php
date_default_timezone_set('Asia/Manila');
include "../../system.php";
require_once "db.php";

$current_page       = "records";
$current_section    = "records";

$advice_id = trim($_GET['advice_id'] ?? $_POST['advice_id'] ?? '');
$payee     = trim($_POST['payee'] ?? '');

if (empty($advice_id) || !ctype_digit((string)$advice_id)) {
    die("Invalid or missing advice_id.");
}

$sql = "
    SELECT
        s.history_id, s.advice_id, s.bank_id, s.fund_id, s.bank_account_id,
        s.obr_account_code, s.particulars, s.payee_id, s.check_number,
        s.amount, s.tax1, s.tax2, s.tax3, s.tax5, s.tax10,
        s.voucher_no, s.check_date, s.advice_date,
        b.bank_name, f.fund_name, an.account_number, p.payee, us.first_name
    FROM ada_bankadvicehistory s
    INNER JOIN ada_bank b ON s.bank_id = b.bank_id
    INNER JOIN ada_fund f ON s.fund_id = f.fund_id
    INNER JOIN ada_bankaccountnumber an ON s.bank_account_id = an.bankaccountnumber_id
    INNER JOIN ada_payeeindividualinfo p ON s.payee_id = p.payee_id
    INNER JOIN \"user\" us ON s.user_id = us.user_id
    WHERE s.advice_id = :advice_id
";

$params = [':advice_id' => (int)$advice_id];

if (!empty($payee)) {
    $sql .= " AND p.payee ILIKE :payee";
    $params[':payee'] = "%{$payee}%";
}

$sql .= " ORDER BY s.history_id DESC";

try {
    $stmt3 = $conn->prepare($sql);
    $stmt3->execute($params);
    $result3 = $stmt3->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

$grandTotal = 0;
foreach ($result3 as $r) {
    $grandTotal += (float)$r['amount'];
}

// Compare each snapshot with the next older snapshot in the newest-first result.
$historyFields = [
    'bank_name' => 'Bank', 'fund_name' => 'Fund', 'payee' => 'Payee', 'particulars' => 'Particulars',
    'account_number' => 'Bank Acct No', 'obr_account_code' => 'OBR Acct Code',
    'check_number' => 'Check No', 'amount' => 'Amount', 'voucher_no' => 'Voucher No',
    'check_date' => 'Check Date', 'tax1' => 'Tax 1%', 'tax2' => 'Tax 2%',
    'tax3' => 'Tax 3%', 'tax5' => 'Tax 5%', 'tax10' => 'Tax 10%',
];
$numericHistoryFields = ['amount', 'tax1', 'tax2', 'tax3', 'tax5', 'tax10'];
$taxHistoryFields = ['tax1' => '1%', 'tax2' => '2%', 'tax3' => '3%', 'tax5' => '5%', 'tax10' => '10%'];
$historyChanges = [];
$normalizeHistoryValue = static function ($value, bool $numeric): string {
    if ($value === null || trim((string)$value) === '') return '';
    if ($numeric) return number_format((float)str_replace(',', '', (string)$value), 2, '.', '');
    return trim((string)$value);
};
$renderHistoryValue = static function ($row, $older, string $key, bool $changed, bool $numeric = false): string {
    $format = static function ($value) use ($key, $numeric): string {
        if ($key === 'check_date' && $value !== null && trim((string)$value) !== '') {
            $timestamp = strtotime((string)$value);
            if ($timestamp !== false) return htmlspecialchars(date('m/d/Y', $timestamp));
        }
        return htmlspecialchars($numeric && $value !== null && $value !== '' ? number_format((float)$value, 2) : (string)($value ?? ''));
    };
    if ($changed && $older) return '<span class="history-old">' . $format($older[$key] ?? null) . '</span><span class="history-new">' . $format($row[$key] ?? null) . '</span>';
    return $format($row[$key] ?? null);
};
foreach ($result3 as $index => $row) {
    $changes = [];
    if (isset($result3[$index + 1])) {
        $older = $result3[$index + 1];
        foreach ($historyFields as $key => $label) {
            if (isset($taxHistoryFields[$key])) continue;
            $numeric = in_array($key, $numericHistoryFields, true);
            if ($normalizeHistoryValue($row[$key] ?? null, $numeric) !== $normalizeHistoryValue($older[$key] ?? null, $numeric)) {
                $changes[$key] = true;
            }
        }
        foreach ($taxHistoryFields as $key => $rate) {
            if ($normalizeHistoryValue($row[$key] ?? null, true) !== $normalizeHistoryValue($older[$key] ?? null, true)) {
                $changes[$key] = true;
            }
        }
        // Bank and fund names are displayed together but compared as separate fields.
    }
    $historyChanges[$index] = $changes;
}

// ---------------------------------------------------------------
// Transmittal history
// ---------------------------------------------------------------
$sqlTransmittal = "
    SELECT
        t.transmittal_id, t.advice_id, t.transaction, t.destination,
        t.status, t.remarks, t.user_id, t.transaction_date,
        u.first_name
    FROM ada_transmittalhistory t
    INNER JOIN \"user\" u ON t.user_id = u.user_id
    WHERE t.advice_id = :advice_id
    ORDER BY t.transmittal_id ASC
";

try {
    $stmtT = $conn->prepare($sqlTransmittal);
    $stmtT->execute([':advice_id' => (int)$advice_id]);
    $resultTransmittal = $stmtT->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

function businessSecondsBetween(int $startTs, int $endTs): int
{
    if ($endTs <= $startTs) {
        return 0;
    }

    $totalSeconds = 0;
    $cursor = $startTs;

    while ($cursor < $endTs) {
        $dayOfWeek    = (int) date('N', $cursor);
        $midnightNext = strtotime('tomorrow', $cursor);
        $segmentEnd   = min($midnightNext, $endTs);

        if ($dayOfWeek >= 1 && $dayOfWeek <= 5) {
            $totalSeconds += $segmentEnd - $cursor;
        }

        $cursor = $segmentEnd;
    }

    return $totalSeconds;
}

/*------------------------------------------------------------
    DURATION: Pending-Encoder -> Approved
    Start point = first row whose transaction/status text
    contains "pending" and "encoder".
    End point   = LAST row whose transaction/status text
    contains "approved" (so re-approvals after a return use
    the final approval, not an earlier one).
    Falls back to first/last row respectively if a marker
    is not found, so the panel never breaks on incomplete
    trails.
------------------------------------------------------------*/
$totalDurationText = null;
$startDate = null;
$endDate = null;

if (!empty($resultTransmittal)) {
    $startRecord = null;
    $endRecord   = null;

    foreach ($resultTransmittal as $row) {
        $txt = strtolower($row['transaction'] . ' ' . $row['status']);

        // Start point: "Pending-Encoder"
        if ($startRecord === null && str_contains($txt, 'pending') && str_contains($txt, 'encoder')) {
            $startRecord = $row;
        }

        // End point: "Approved" (keep the LAST match)
        if (str_contains($txt, 'approved')) {
            $endRecord = $row;
        }
    }

    // Fallbacks if either marker isn't found
    if ($startRecord === null) {
        $startRecord = $resultTransmittal[0];
    }
    if ($endRecord === null) {
        $endRecord = end($resultTransmittal);
    }

    $startDate = strtotime($startRecord['transaction_date']);
    $endDate   = strtotime($endRecord['transaction_date']);

    if ($startDate && $endDate && $endDate >= $startDate) {
        $diffSeconds = businessSecondsBetween($startDate, $endDate);

        $days    = floor($diffSeconds / (60 * 60 * 24));
        $hours   = floor(($diffSeconds % (60 * 60 * 24)) / (60 * 60));
        $minutes = floor(($diffSeconds % (60 * 60)) / 60);
        $seconds = $diffSeconds % 60;

        $parts = [
            $days    . ' ' . ($days === 1 ? 'day' : 'days'),
            $hours   . ' ' . ($hours === 1 ? 'hour' : 'hours'),
            $minutes . ' ' . ($minutes === 1 ? 'minute' : 'minutes'),
            $seconds . ' ' . ($seconds === 1 ? 'second' : 'seconds'),
        ];

        $totalDurationText = implode(', ', $parts);
    }
}

/*
    Correct process flow (ayon sa hiling):
    Draft -> Sent for Review -> Received by Reviewer -> Send for Approval -> Received from Reviewer -> Approved
*/
function transmittalIcon(string $transaction, string $status): string
{
    $text = strtolower($transaction . ' ' . $status);

    return match (true) {
        str_contains($text, 'draft')                                              => 'fa-file-pen',
        str_contains($text, 'sent for review') || (str_contains($text, 'send') && str_contains($text, 'review')) => 'fa-paper-plane',
        str_contains($text, 'received by reviewer')                               => 'fa-magnifying-glass',
        str_contains($text, 'send for approval') || (str_contains($text, 'send') && str_contains($text, 'approv')) => 'fa-share-square',
        str_contains($text, 'received from reviewer')                             => 'fa-inbox',
        str_contains($text, 'approved')                                           => 'fa-circle-check',
        str_contains($text, 'reject') || str_contains($text, 'disapprov')         => 'fa-circle-xmark',
        default                                                                   => 'fa-file-lines',
    };
}

function transmittalRoleLabel(string $transaction, string $status): string
{
    $text = strtolower($transaction . ' ' . $status);

    return match (true) {
        str_contains($text, 'draft')                                              => 'Draft created by',
        str_contains($text, 'sent for review') || (str_contains($text, 'send') && str_contains($text, 'review')) => 'Sent for Review by',
        str_contains($text, 'received by reviewer')                               => 'Received by Reviewer',
        str_contains($text, 'send for approval') || (str_contains($text, 'send') && str_contains($text, 'approv')) => 'Sent for Approval by',
        str_contains($text, 'received from reviewer')                             => 'Received from Reviewer',
        str_contains($text, 'approved')                                           => 'Approved by',
        str_contains($text, 'reject') || str_contains($text, 'disapprov')         => 'Rejected by',
        default                                                                   => 'Updated by',
    };
}

/*------------------------------
    LATEST STATUS & REMARKS
    Pulled from the most recent
    transmittal history row, for
    display in the summary panel.
------------------------------*/
$latestTransmittal = !empty($resultTransmittal) ? end($resultTransmittal) : null;
$latestStatus      = $latestTransmittal['status']  ?? null;
$latestRemarks      = $latestTransmittal['remarks'] ?? null;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>History - Bank Advice</title>
    <?php head(); ?>
    <style>
        .field-group { margin-bottom: 8px; }

        .field-group .input-group-prepend .input-group-text {
            background-color: #f8f6d8;
            font-weight: 600;
            border-right: 1px solid #ccc;
            width: 100%;
        }

        .field-label { min-width: 160px; }
        .print-letterhead { display: none; }
        .print-signature { display: none; }

        .print-footer-note { display: none; }
        .transmittal-section { margin-top: 10px; }
        .history-timestamp {
            display: block;
            margin-top: 2px;
            color: #6b7280;
            font-size: 13px;
            line-height: 1.3;
        }
        #transactionTable .history-muted,
        #transactionTable .history-muted .text-secondary,
        #transactionTable .text-secondary { color: #111 !important; }
        #transactionTable tbody td,
        #transactionTable tbody td *:not(.history-tax-badge) {
            color: #212529 !important;
            font-family: inherit !important;
            font-weight: 400 !important;
        }
        /* Start the zebra pattern with a light row, then shade every other row. */
        #transactionTable.table-striped tbody tr:nth-of-type(odd) > td {
            background-color: #fff !important;
        }
        #transactionTable.table-striped tbody tr:nth-of-type(even) > td {
            background-color: #f3f4f6 !important;
        }
        #transactionTable.table-hover tbody tr:hover,
        #transactionTable.table-hover tbody tr:hover > td {
            background-color: #e2e4e7 !important;
        }
        #transactionTable tbody td span.history-old {
            color: #DC3545 !important;
        }
        .history-old { color: #9ca3af; font-weight: 700; text-decoration: line-through; display: table; }
        .history-new { color: #1F2937; font-weight: 700; display: table; }
        .history-tax-list { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; min-width: 320px; }
        .history-tax { display: inline-flex; align-items: center; gap: 6px; margin: 0; white-space: nowrap; }
        .history-tax-list .history-tax-badge {
            border-radius: 999px;
            color: #fff;
            font-size: 12px;
            font-weight: 700 !important;
            line-height: 1.2;
            padding: 2px 8px;
            background-color: #343a40;
        }

        .history-tax-list .tax-rate-1,
        .history-tax-list .tax-rate-2,
        .history-tax-list .tax-rate-3,
        .history-tax-list .tax-rate-5,
        .history-tax-list .tax-rate-10,
        .history-tax-list .history-tax-badge.is-active { background-color: #343a40; }
        .history-tax .tax-amount { color: #1f2937; font-size: 16px; font-weight: 600; }
        .history-tax .tax-amount.is-zero { color: #9ca3af; }
        .history-tax .history-old.tax-amount { color: #9ca3af; font-weight: 700; }
        .history-tax .history-new.tax-amount { color: #1F2937; font-weight: 700; }
        .history-tax .history-old, .history-tax .history-new { display: inline; }
        .history-tax .history-old::after { content: ' →'; text-decoration: none; display: inline-block; margin-left: 3px; }
        @media (prefers-color-scheme: dark) {
            #transactionTable .history-muted,
            #transactionTable .history-muted .text-secondary,
            #transactionTable .text-secondary { color: #111 !important; }
        }

        /* ===================================================== */
        /* TRANSMITTAL TRAIL LAYOUT STYLES                      */
        /* ===================================================== */
        .transmittal-history-row {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
        }

        .transmittal-summary {
            grid-row: 2;
        }

        .transmittal-trail {
            grid-row: 1;
        }

        .sidebar-timeline-card {
            background: #fdfdfe;
            border-radius: 12px;
            padding: 20px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.02);
        }

        .sidebar-timeline-title {
            font-size: 12px;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .side-timeline {
            display: flex;
            gap: 12px;
            overflow-x: auto;
            padding: 12px 2px 8px;
        }

        .side-step::after {
            content: '';
            position: absolute;
            z-index: 1;
            top: 14px;
            left: 15px;
            width: calc(100% + 12px);
            height: 2px;
            background: #e2e8f0;
        }

        .side-step:last-child::after {
            display: none;
        }

        .side-step {
            position: relative;
            display: flex;
            flex: 0 0 220px;
            flex-direction: column;
            align-items: stretch;
            padding-top: 36px;
        }

        .side-icon-box {
            position: absolute;
            z-index: 2;
            top: 0;
            left: 0;
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #f1f5f9;
            color: #64748b;
            border: 2px solid #cbd5e1;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
        }

        .side-step.active-step .side-icon-box {
            background: #16a34a;
            color: #ffffff;
            border-color: #16a34a;
            box-shadow: 0 0 0 4px rgba(22, 163, 74, 0.15);
        }

        .side-step.active-step.disapproved-step .side-icon-box {
            background: #dc2626;
            border-color: #dc2626;
            box-shadow: 0 0 0 4px rgba(220, 38, 38, 0.15);
        }

        .side-card {
            flex-grow: 1;
            min-height: 112px;
            background: #ffffff;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            padding: 12px 14px;
            transition: all 0.2s ease;
        }

        .side-card:hover {
            border-color: #94a3b8;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.03);
        }

        .side-step.active-step .side-card {
            border: 1px solid #16a34a;
            background: #f0fdf4;
            box-shadow: 0 2px 8px rgba(22, 163, 74, 0.04);
        }

        .side-step.active-step.disapproved-step .side-card {
            border-color: #dc2626;
            background: #fef2f2;
            box-shadow: 0 2px 8px rgba(220, 38, 38, 0.04);
        }

        .side-step.active-step .side-title {
            color: #15803d !important;
        }

        .side-step.active-step.disapproved-step .side-title {
            color: #b91c1c !important;
        }

        .side-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 4px;
        }

        .side-title {
            font-size: 13.5px;
            font-weight: 700;
            color: #0f172a;
            margin: 0;
        }

        .side-time {
            font-size: 11.5px;
            color: #64748b;
            font-weight: 500;
        }

        .side-meta {
            font-size: 12px;
            color: #475569;
            margin-bottom: 8px;
        }

        .side-remarks {
            font-size: 12px;
            color: #475569;
            margin-bottom: 8px;
            background: #f8fafc;
            border-left: 3px solid #cbd5e1;
            padding: 6px 8px;
            border-radius: 4px;
        }

        .side-remarks strong {
            color: #334155;
        }

        .side-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: auto;
            border-top: 1px solid #f1f5f9;
            padding-top: 6px;
            font-size: 11px;
        }

        .side-user {
            display: flex;
            align-items: center;
            gap: 4px;
            font-weight: 600;
            color: #334155;
        }

        .side-badge-role {
            font-size: 9.5px;
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 0.03em;
            padding: 2px 6px;
            border-radius: 4px;
            background: #f1f5f9;
            color: #475569;
        }

        .side-step.active-step .side-badge-role {
            background: #dcfce7;
            color: #15803d;
        }

        .side-step.active-step.disapproved-step .side-badge-role {
            background: #fee2e2;
            color: #b91c1c;
        }

        .duration-badge-side {
            background: #e0f2fe;
            color: #0369a1;
            font-size: 11px;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 12px;
            margin-bottom: 15px;
            display: block;
            text-align: center;
        }

        .tracker-empty {
            text-align: center;
            color: #94a3b8;
            padding: 30px 0;
            font-size: 13px;
        }

        .history-tab-button,
        .history-tab-button:hover,
        .history-tab-button:focus,
        .history-tab-button.btn-light:not(:disabled):not(.disabled).active {
            color: #212529;
        }

        .history-control-button,
        .history-control-button i {
            color: #444444 !important;
            font-size: 16px;
        }

        .changed-fields-control {
            color: #444444;
            font-size: 16px;
            font-weight: 400 !important;
        }

        .history-table-wrap {
            padding-left: 6px;
            padding-right: 6px;
        }
        .history-controls {
            padding-left: 6px;
            padding-right: 6px;
        }
        .card.history-page-card > .card-header {
            padding-left: 15px !important;
        }

        /* Tabs styling */
        .card-header-tabs {
            border-bottom: 1px solid #dee2e6;
            margin-top: 4px;
            margin-left: 0;
            margin-right: 0;
            margin-bottom: 0;
            padding-bottom: 6px;
        }

        .card-header-tabs .nav-link {
            border: none;
            border-bottom: 3px solid transparent;
            border-radius: 0;
            color: #8a8aa3;
            font-weight: 600;
            font-size: 13.5px;
            padding: 10px 4px;
            margin-right: 22px;
            background: transparent !important;
            transition: color .15s ease, border-color .15s ease;
        }

        .card-header-tabs .nav-item .nav-link {
            margin-bottom: 0;
        }

        .card-header-tabs .nav-link:hover { color: #3089ee; }
        .card-header-tabs .nav-link.active {
            color: #3089ee;
            border-bottom-color: #3089ee;
            background: transparent !important;
        }

        /* Plain, bold status text for the summary panel */
        .status-badge-lg {
            font-weight: 700;
            color: #212529;
        }

        .summary-remarks-box {
            background: #fffbeb;
            border: 1px solid #fde68a;
            border-radius: 8px;
            padding: 10px 12px;
            font-size: 13px;
            color: #78350f;
        }
    </style>
</head>

<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<div class="wrapper">
    <?php navbar(); ?>
    <?php sidebar_app("eedmo"); ?>
    <div class="content-wrapper">
        <section class="content pt-4">

            <div class="col-lg-12">
                <div class="card shadow border-0 history-page-card">

                    <div class="card-header bg-light">
                        <h6 class="modal-title mb-0 fw-normal" style="font-weight: 700; color: #444444">
                            History
                            <?= !empty($advice_id) ? '(Advice ID: ' . htmlspecialchars($advice_id) . ')' : '' ?>
                        </h6>
                    </div>

                    <div class="card-body">

                      <div class="d-flex align-items-center flex-wrap mb-2 no-print history-controls">
                        <ul class="nav mb-0" id="historyTabs" role="tablist">
                            <li class="nav-item mr-1">
                                <a class="nav-link btn btn-light btn-sm border shadow-sm history-tab-button history-control-button py-1 px-2 active" id="adviceTab-link" data-toggle="tab" data-bs-toggle="tab" href="#adviceTab" role="tab" aria-controls="adviceTab" aria-selected="true">
                                    <i class="fas fa-edit mr-1" aria-hidden="true"></i>Update History
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link btn btn-light btn-sm border shadow-sm history-tab-button history-control-button py-1 px-2" id="transmittalTab-link" data-toggle="tab" data-bs-toggle="tab" href="#transmittalTab" role="tab" aria-controls="transmittalTab" aria-selected="false">
                                    <i class="fas fa-paper-plane mr-1" aria-hidden="true"></i>Transmittal History
                                </a>
                            </li>
                        </ul>
                        <button type="button" class="btn btn-light btn-sm border shadow-sm ml-2 no-print history-control-button"
                            onclick="window.open('print-history.php?advice_id=<?= urlencode($advice_id) ?>', '_blank', 'width=1200,height=800')">
                            <i class="fas fa-print mr-1"></i> Print
                        </button>
                        <label class="small mb-0 ml-2 d-inline-flex align-items-center changed-fields-control" id="changedFieldsControl"><input type="checkbox" class="mr-1" id="changedFieldsOnly"> Show changed fields only</label>
                      </div>

                      <div class="tab-content" id="historyTabsContent">

                        <!-- TAB 1: ADVICE HISTORY -->
                        <div class="tab-pane fade show active" id="adviceTab" role="tabpanel" aria-labelledby="adviceTab-link">

                            <div class="print-letterhead">
                                <div>
                                    <h2>City Government of Iligan</h2>
                                    <p>City Accountant's Office</p>
                                    <p>Bank Advice History Report</p>
                                </div>
                            </div>

                            <div class="table-responsive history-table-wrap">
                                <table id="transactionTable" class="table table-bordered table-striped table-hover table-sm mb-0 align-left text-nowrap">
                                    <thead class="align-middle text-start" style="background-color:#F7F4ED; color:#1f2937;">
                                        <tr>
                                            <th>Updated by</th>
                                            <th data-field="bank_name">Bank</th>
                                            <th data-field="fund_name">Fund</th>
                                            <th data-field="payee">Payee</th>
                                            <th data-field="particulars">Particulars</th>
                                            <th data-field="account_number">Bank Acct No</th>
                                            <th data-field="obr_account_code">OBR Acct Code</th>
                                            <th data-field="check_number">Check No</th>
                                            <th data-field="amount">Amount</th>
                                            <th data-field="taxes">Tax Rate</th>
                                            <th data-field="voucher_no">Voucher No</th>
                                            <th data-field="check_date">Check Date</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($result3)): ?>
                                            <?php foreach ($result3 as $rowIndex => $row): $changes = $historyChanges[$rowIndex]; $older = $result3[$rowIndex + 1] ?? null; ?>
                                                <tr>
                                                    <td>
                                                        <?= htmlspecialchars($row['first_name']) ?> on <br>
                                                        <small class="history-timestamp"><?= date('M d, Y g:i a', strtotime($row['advice_date'])) ?></small>
                                                    </td>
                                                    <td data-field="bank_name" class="<?= isset($changes['bank_name']) ? 'history-changed' : ($older ? 'history-muted' : '') ?>">
                                                        <?php if (isset($changes['bank_name'])): ?><span class="history-old"><?= htmlspecialchars($older['bank_name']) ?></span><span class="history-new"><?= htmlspecialchars($row['bank_name']) ?></span><?php else: ?><span class="fw-semibold"><?= htmlspecialchars($row['bank_name']) ?></span><?php endif ?>
                                                    </td>
                                                    <td data-field="fund_name" class="<?= isset($changes['fund_name']) ? 'history-changed' : ($older ? 'history-muted' : '') ?>">
                                                        <?php if (isset($changes['fund_name'])): ?><span class="history-old"><?= htmlspecialchars($older['fund_name']) ?></span><span class="history-new"><?= htmlspecialchars($row['fund_name']) ?></span><?php else: ?><span class="text-secondary"><?= htmlspecialchars($row['fund_name']) ?></span><?php endif ?>
                                                    </td>
                                                    <td data-field="payee" class="<?= isset($changes['payee']) ? 'history-changed' : ($older ? 'history-muted' : '') ?>">
                                                        <?php if (isset($changes['payee'])): ?><span class="history-old"><?= htmlspecialchars($older['payee']) ?></span><span class="history-new"><?= htmlspecialchars($row['payee']) ?></span><?php else: ?><span class="fw-semibold"><?= htmlspecialchars($row['payee']) ?></span><?php endif ?>
                                                    </td>
                                                    <td data-field="particulars" class="<?= isset($changes['particulars']) ? 'history-changed' : ($older ? 'history-muted' : '') ?>">
                                                        <?php if (isset($changes['particulars'])): ?><span class="history-old"><?= htmlspecialchars($older['particulars']) ?></span><span class="history-new"><?= htmlspecialchars($row['particulars']) ?></span><?php else: ?><span class="text-secondary"><?= htmlspecialchars($row['particulars']) ?></span><?php endif ?>
                                                    </td>
                                                    <td data-field="account_number" class="<?= isset($changes['account_number']) ? 'history-changed' : ($older ? 'history-muted' : '') ?>"><?= $renderHistoryValue($row, $older, 'account_number', isset($changes['account_number'])) ?></td>
                                                    <td data-field="obr_account_code" class="<?= isset($changes['obr_account_code']) ? 'history-changed' : ($older ? 'history-muted' : '') ?>"><?= $renderHistoryValue($row, $older, 'obr_account_code', isset($changes['obr_account_code'])) ?></td>
                                                    <td data-field="check_number" class="<?= isset($changes['check_number']) ? 'history-changed' : ($older ? 'history-muted' : '') ?>"><?= $renderHistoryValue($row, $older, 'check_number', isset($changes['check_number'])) ?></td>
                                                    <td data-field="amount" class="<?= isset($changes['amount']) ? 'history-changed' : ($older ? 'history-muted' : '') ?>"><?php if (isset($changes['amount'])): ?><span class="history-old"><?= htmlspecialchars(number_format((float)$older['amount'], 2)) ?></span><span class="history-new"><?= htmlspecialchars(number_format((float)$row['amount'], 2)) ?></span><?php else: ?><?= htmlspecialchars(number_format((float)$row['amount'], 2)) ?><?php endif ?></td>
                                                    <td data-field="taxes" class="<?= $changes ? '' : ($older ? 'history-muted' : '') ?>">
                                                        <div class="history-tax-list"><?php foreach ($taxHistoryFields as $key => $rate): $taxAmount = (float)($row[$key] ?? 0); $olderTaxAmount = (float)($older[$key] ?? 0); ?><span class="history-tax <?= isset($changes[$key]) ? 'history-changed' : ($older ? 'history-muted' : '') ?>"><span class="badge history-tax-badge tax-rate-<?= substr($key, 3) ?> <?= $taxAmount > 0 ? 'is-active' : '' ?>"><?= htmlspecialchars($rate) ?></span><?php if (isset($changes[$key])): ?><span class="history-old tax-amount <?= $olderTaxAmount == 0.0 ? 'is-zero' : '' ?>"><?= htmlspecialchars(number_format($olderTaxAmount, 2)) ?></span><span class="history-new tax-amount <?= $taxAmount == 0.0 ? 'is-zero' : '' ?>"><?= htmlspecialchars(number_format($taxAmount, 2)) ?></span><?php else: ?><span class="tax-amount <?= $taxAmount == 0.0 ? 'is-zero' : '' ?>"><?= htmlspecialchars(number_format($taxAmount, 2)) ?></span><?php endif ?></span><?php endforeach ?></div>
                                                    </td>
                                                    <td data-field="voucher_no" class="<?= isset($changes['voucher_no']) ? 'history-changed' : ($older ? 'history-muted' : '') ?>"><?= $renderHistoryValue($row, $older, 'voucher_no', isset($changes['voucher_no'])) ?></td>
                                                    <td data-field="check_date" class="<?= isset($changes['check_date']) ? 'history-changed' : ($older ? 'history-muted' : '') ?>"><?= $renderHistoryValue($row, $older, 'check_date', isset($changes['check_date'])) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="12" class="text-center">No records found.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                            <script>
                                document.getElementById('adviceTab-link').addEventListener('click', function () {
                                    document.getElementById('changedFieldsControl').hidden = false;
                                });
                                document.getElementById('transmittalTab-link').addEventListener('click', function () {
                                    document.getElementById('changedFieldsControl').hidden = true;
                                });
                                document.getElementById('changedFieldsOnly').addEventListener('change', function () {
                                    const table = document.getElementById('transactionTable');
                                    const hiddenFields = ['bank_name','fund_name','payee','particulars','account_number','obr_account_code','check_number','amount','taxes','voucher_no','check_date'];
                                    hiddenFields.forEach(field => {
                                        const cells = Array.from(table.querySelectorAll('[data-field="' + field + '"]'));
                                        const columnCells = Array.from(table.rows).map(row => row.cells[Array.from(row.cells).findIndex(cell => cell.dataset.field === field)]).filter(Boolean);
                                        const hide = this.checked && !columnCells.some(cell => cell.classList.contains('history-changed'));
                                        columnCells.forEach(cell => cell.hidden = hide);
                                    });
                                });
                            </script>

                            <div class="print-signature">
                                <div class="sig-box">
                                    <div class="sig-line">Prepared by</div>
                                </div>
                            </div>

                            <div class="print-footer-note">
                                Generated on <?= date('M d, Y g:i a') ?> — Advice ID: <?= htmlspecialchars($advice_id) ?>
                            </div>

                        </div><!-- /#adviceTab -->

                        <!-- TAB 2: TRANSMITTAL HISTORY -->
                        <div class="tab-pane fade" id="transmittalTab" role="tabpanel" aria-labelledby="transmittalTab-link">
                        <div class="transmittal-section">
                            <div class="row transmittal-history-row">

                                <!-- Trail Progress appears above the summary. -->
                                <div class="col-12 transmittal-summary">
                                    <div class="card border shadow-none bg-light p-4" style="border-radius: 12px; height: 100%;">
                                        <h5 class="font-weight-bold text-dark mb-3"><i class="fas fa-info-circle mr-2 text-primary"></i> Transmittal & Advice Summary</h5>
                                        <p class="text-muted" style="font-size: 13.5px;">
                                            This section provides an overview and detailed information regarding the document. The trail above displays the chronological transactions and who performed each step.
                                        </p>
                                        <hr>
                                        <div class="row">
                                            <div class="col-sm-6 mb-3">
                                                <span class="text-muted d-block" style="font-size: 12px;">ADVICE ID</span>
                                                <strong class="text-dark"><?= htmlspecialchars($advice_id) ?></strong>
                                            </div>

                                            <!-- PAYEE -->
                                            <div class="col-sm-6 mb-3">
                                                <span class="text-muted d-block" style="font-size: 12px;">PAYEE</span>
                                                <strong class="text-dark"><?= !empty($result3) ? htmlspecialchars($result3[0]['payee']) : 'N/A' ?></strong>
                                            </div>

                                            <!-- BANK -->
                                            <div class="col-sm-6 mb-3">
                                                <span class="text-muted d-block" style="font-size: 12px;">BANK</span>
                                                <strong class="text-dark"><?= !empty($result3) ? htmlspecialchars($result3[0]['bank_name']) : 'N/A' ?></strong>
                                            </div>

                                            <!-- AMOUNT -->
                                            <div class="col-sm-6 mb-3">
                                                <span class="text-muted d-block" style="font-size: 12px;">AMOUNT</span>
                                                <strong class="text-dark"><?= !empty($result3) ? number_format((float)$result3[0]['amount'], 2) : '0.00' ?></strong>
                                            </div>

                                            <div class="col-sm-6 mb-3">
                                                <span class="text-muted d-block" style="font-size: 12px;">TOTAL LOGS COUNT</span>
                                                <strong class="text-dark"><?= count($resultTransmittal) ?> updates recorded</strong>
                                            </div>
                                            <div class="col-sm-6 mb-3">
                                                <span class="text-muted d-block" style="font-size: 12px;">LATEST ACTIVITY</span>
                                                <strong class="text-dark"><?= !empty($resultTransmittal) ? htmlspecialchars(end($resultTransmittal)['transaction']) : 'None' ?></strong>
                                            </div>
                                            <div class="col-sm-6 mb-3">
                                                <span class="text-muted d-block" style="font-size: 12px;">PROCESSING DURATION</span>
                                                <strong class="text-dark"><?= $totalDurationText ?? 'N/A' ?></strong>
                                            </div>

                                            <!-- STATUS -->
                                            <div class="col-sm-6 mb-3">
                                                <span class="text-muted d-block" style="font-size: 12px;">STATUS</span>
                                                <?php if (!empty($latestStatus)): ?>
                                                    <strong class="status-badge-lg"><?= htmlspecialchars($latestStatus) ?></strong>
                                                <?php else: ?>
                                                    <strong class="text-dark">N/A</strong>
                                                <?php endif; ?>
                                            </div>

                                            <!-- REMARKS -->
                                            <div class="col-sm-6 mb-3">
                                                <span class="text-muted d-block" style="font-size: 12px;">REMARKS</span>
                                                <?php if (!empty($latestRemarks)): ?>
                                                    <div class="summary-remarks-box mt-1">
                                                        <?= nl2br(htmlspecialchars($latestRemarks)) ?>
                                                    </div>
                                                <?php else: ?>
                                                    <strong class="text-dark">No remarks</strong>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Trail Progress -->
                                <div class="col-12 mb-3 transmittal-trail">
                                    <div class="sidebar-timeline-card">
                                        <div class="sidebar-timeline-title">
                                            <span><i class="fas fa-route mr-1 text-primary"></i> Trail Progress</span>
                                            <span class="badge badge-info"><?= count($resultTransmittal) ?> Logs</span>
                                        </div>

                                        <?php if ($totalDurationText !== null): ?>
                                            <div class="duration-badge-side">
                                                <i class="fas fa-hourglass-half mr-1"></i> <?= $totalDurationText ?>
                                            </div>
                                        <?php endif; ?>

                                        <?php if (!empty($resultTransmittal)): ?>
                                            <?php $lastIndex = count($resultTransmittal) - 1; ?>
                                            <div class="side-timeline">
                                                <?php foreach ($resultTransmittal as $i => $row): ?>
                                                    <?php
                                                        $isActive = ($i === $lastIndex);
                                                        $isDisapproved = stripos((string)($row['status'] ?? ''), 'disapprov') !== false;
                                                        $stepClass = $isActive
                                                            ? 'side-step active-step' . ($isDisapproved ? ' disapproved-step' : '')
                                                            : 'side-step';
                                                        $icon = transmittalIcon((string)$row['transaction'], (string)$row['status']);
                                                        $role = transmittalRoleLabel((string)$row['transaction'], (string)$row['status']);
                                                        $transactionLabel = match (strtolower(trim((string)$row['transaction']))) {
                                                            'receive' => 'Received',
                                                            'approve' => 'Approved',
                                                            default => (string)$row['transaction'],
                                                        };
                                                    ?>
                                                    <div class="<?= $stepClass ?>">
                                                        <div class="side-icon-box">
                                                            <i class="fas <?= $icon ?>"></i>
                                                        </div>
                                                        <div class="side-card">
                                                            <div class="side-header">
                                                                <h4 class="side-title"><?= htmlspecialchars($transactionLabel) ?></h4>
                                                                <span class="side-time">
                                                                    <?= !empty($row['transaction_date']) ? date('M d • g:i a', strtotime($row['transaction_date'])) : '' ?>
                                                                </span>
                                                            </div>

                                                            <?php if (!empty($row['status'])): ?>
                                                                <div class="side-meta">
                                                                    Status: <span class="text-dark font-weight-bold"><?= htmlspecialchars($row['status']) ?></span>
                                                                </div>
                                                            <?php endif; ?>

                                                            <?php if (!empty($row['remarks'])): ?>
                                                                <div class="side-remarks">
                                                                    <strong>Remarks:</strong> <?= nl2br(htmlspecialchars($row['remarks'])) ?>
                                                                </div>
                                                            <?php endif; ?>

                                                            <?php if (!empty($row['first_name'])): ?>
                                                                <div class="side-footer">
                                                                    <div class="side-user">
                                                                        <i class="fas fa-user-circle text-secondary"></i>
                                                                        <span><?= htmlspecialchars($row['first_name']) ?></span>
                                                                    </div>
                                                                    <span class="side-badge-role"><?= htmlspecialchars($role) ?></span>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <div class="tracker-empty">
                                                <i class="fas fa-folder-open fa-2x mb-2 text-muted"></i>
                                                <p class="mb-0 font-weight-bold">No transmittal records found.</p>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                            </div>
                        </div>
                        </div><!-- /#transmittalTab -->

                      </div><!-- /.tab-content -->

                    </div>
                </div>
            </div>

        </section>
    </div>
    <?php footer(); ?>
</div>
<?php js(); ?>
</body>
</html>
