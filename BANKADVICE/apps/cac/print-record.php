<?php
date_default_timezone_set('Asia/Manila');
include "../../system.php";
require_once "db.php";

/* =========================================================
   SEARCH / FILTER (same params as the records list page)
========================================================= */
$search    = trim($_GET['search'] ?? '');
$date_from = trim($_GET['date_from'] ?? '');
$date_to   = trim($_GET['date_to'] ?? '');
$statusOptions = [
    'Pending-Encoder',
    'Returned to Encoder',
    'Forwarded for Review',
    'Pending-Reviewer',
    'Forwarded for Approval',
    'Pending-Approval',
    'Approved',
    'Disapproved',
];
$status = $_GET['status'] ?? '';
if (!is_string($status) || ($status !== '' && !in_array($status, $statusOptions, true))) {
    http_response_code(400);
    exit('Invalid status filter.');
}

/* =========================================================
   BASE SQL
========================================================= */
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
        us.first_name,
        s.status
    FROM ada_bankadvice s
    INNER JOIN ada_bank b ON s.bank_id = b.bank_id
    INNER JOIN ada_fund f ON s.fund_id = f.fund_id
    INNER JOIN ada_bankaccountnumber an ON s.bank_account_id = an.bankaccountnumber_id
    INNER JOIN ada_payeeindividualinfo p ON s.payee_id = p.payee_id
    INNER JOIN \"user\" us ON s.user_id = us.user_id
";

$where  = [];
$params = [];

if (!empty($search)) {
    $where[] = "(CAST(s.check_number AS TEXT) ILIKE :search_check OR p.payee ILIKE :search_payee OR b.bank_name ILIKE :search_bank)";
    $params[':search_check'] = "%{$search}%";
    $params[':search_payee'] = "%{$search}%";
    $params[':search_bank'] = "%{$search}%";
}

if (!empty($date_from)) {
    $where[] = "DATE(s.advice_date) >= :date_from";
    $params[':date_from'] = $date_from;
}

if (!empty($date_to)) {
    $where[] = "DATE(s.advice_date) <= :date_to";
    $params[':date_to'] = $date_to;
}

if ($status !== '') {
    $where[] = "s.status = :status";
    $params[':status'] = $status;
}

if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY s.advice_id DESC";

try {
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $printResults = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Database Error: " . $e->getMessage());
}

$printTotalAmount = 0.0;
$printTotalTax1   = 0.0;
$printTotalTax2   = 0.0;
$printTotalTax3   = 0.0;
$printTotalTax5   = 0.0;
$printTotalTax10  = 0.0;

foreach ($printResults as $pr) {
    $printTotalAmount += (float)$pr['amount'];
    $printTotalTax1   += (float)$pr['tax1'];
    $printTotalTax2   += (float)$pr['tax2'];
    $printTotalTax3   += (float)$pr['tax3'];
    $printTotalTax5   += (float)$pr['tax5'];
    $printTotalTax10  += (float)$pr['tax10'];
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Print Record - Bank Advice</title>
<style>
    :root {
        --ink: #1f2937;
        --muted: #64748b;
        --line: #a9c4dc;
        --head-bg: #d9d9d9;
    }

    * { box-sizing: border-box; }

    html, body {
        margin: 0;
        padding: 0;
        background: #fff;
        color: var(--ink);
        font-family: Arial, Helvetica, sans-serif;
    }

    /* Landscape, single continuous form, auto-fits any paper size */
    @page {
        size: landscape;
        margin: 8mm;
    }

    .sheet {
        width: 100%;
        max-width: 100%;
        padding: 10px 14px;
    }

    .toolbar {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        padding: 10px 14px 0;
    }

    .toolbar button {
        font-size: 13px;
        padding: 6px 14px;
        border-radius: 6px;
        border: 1px solid #cbd5e1;
        background: #f8fafc;
        cursor: pointer;
    }

    .toolbar button.primary {
        background: #2c6693;
        color: #fff;
        border-color: #2c6693;
    }

    .print-header {
        text-align: center;
        margin-bottom: 10px;
        padding-bottom: 8px;
        border-bottom: 3px solid #2c6693;
    }

    .print-header h4 {
        margin: 0;
        font-weight: 700;
        font-size: clamp(14px, 2.2vw, 20px);
        letter-spacing: 1px;
        text-transform: uppercase;
        color: #000;
    }

    .print-meta {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 6px;
        font-size: clamp(9px, 1.15vw, 12px);
        margin-bottom: 10px;
        line-height: 1.5;
    }

    /* Fluid table — fits any paper size without fixed px */
    table {
        width: 100%;
        max-width: 100%;
        border-collapse: collapse;
        table-layout: auto;
        word-wrap: break-word;
        overflow-wrap: break-word;
        font-size: clamp(6.5px, 1vw, 11px);
        margin-bottom: 4px;
    }

    table th, table td {
        border: 1px solid var(--line);
        padding: 4px 6px;
        vertical-align: top;
        line-height: 1.35;
        text-align: left;
        white-space: normal;
    }

    table th {
        background-color: var(--head-bg) !important;
        color: #000 !important;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        font-weight: 700;
    }

    table tbody tr:nth-child(even) td {
        background-color: #f7f7f7;
    }

    table td em {
        color: #444;
        font-style: italic;
        font-size: 0.92em;
    }

    .amount-cell { text-align: right; }

    tfoot td {
        font-weight: 700;
        background-color: #eee !important;
    }

    .print-footer {
        margin-top: 26px;
        display: flex;
        justify-content: space-between;
        font-size: clamp(8px, 1.1vw, 11px);
    }

    .print-footer div {
        width: 38%;
        text-align: center;
        border-top: 1px solid #2c6693;
        padding-top: 4px;
    }

    .no-records {
        text-align: center;
        color: #94a3b8;
        padding: 24px 0;
    }

    @media print {
        .toolbar { display: none !important; }
        .sheet { padding: 0; }
        html, body { width: 100%; height: auto; }
        * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        table, tr { page-break-inside: avoid; break-inside: avoid; }
        thead { display: table-header-group; }
        tfoot { display: table-footer-group; }
    }

    @media screen and (max-width: 700px) {
        table { font-size: 8px; }
    }
</style>
</head>
<body>

<div class="toolbar">
    <button type="button" class="primary" onclick="window.print()">🖨 Print</button>
    <button type="button" onclick="window.close()">Close</button>
</div>

<div class="sheet">

    <div class="print-header">
        <h4>Bank Advice Report</h4>
    </div>

    <div class="print-meta">
        <div>
            <strong>Search (Check No./Payee/Bank):</strong> <?= $search !== '' ? htmlspecialchars($search) : 'All' ?><br>
            <strong>Date From:</strong> <?= $date_from !== '' ? htmlspecialchars($date_from) : '—' ?>
            &nbsp;&nbsp;
            <strong>Date To:</strong> <?= $date_to !== '' ? htmlspecialchars($date_to) : '—' ?><br>
            <strong>Status:</strong> <?= $status !== '' ? htmlspecialchars($status) : 'All' ?>
        </div>
        <div>
            <strong>Generated:</strong> <?= date('M d, Y g:i a') ?><br>
            <strong>Total Records:</strong> <?= count($printResults) ?>
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Advice ID</th>
                <th>Bank / Fund / Acct No.</th>
                <th>Check No.</th>
                <th>OBR Acct Code</th>
                <th>Payee / Particulars</th>
                <th class="amount-cell">Amount</th>
                <th>Tax 1%</th>
                <th>Tax 2%</th>
                <th>Tax 3%</th>
                <th>Tax 5%</th>
                <th>Tax 10%</th>
                <th>Voucher No.</th>
                <th>Check Date</th>
                <th>Prepared By / Advice Date</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($printResults)): ?>
                <?php foreach ($printResults as $row): ?>
                    <tr>
                        <td><?= htmlspecialchars($row['advice_id']) ?></td>
                        <td>
                            <?= htmlspecialchars($row['bank_name']) ?><br>
                            <em><?= htmlspecialchars($row['fund_name']) ?></em><br>
                            <em><?= htmlspecialchars($row['account_number']) ?></em>
                        </td>
                        <td><?= htmlspecialchars($row['check_number']) ?></td>
                        <td><?= htmlspecialchars($row['obr_account_code']) ?></td>
                        <td>
                            <?= htmlspecialchars($row['payee']) ?><br>
                            <em><?= htmlspecialchars($row['particulars']) ?></em>
                        </td>
                        <td class="amount-cell"><?= number_format((float)$row['amount'], 2) ?></td>
                        <td><?= '' . number_format((float)$row['tax1'], 2) ?></td>
                        <td><?= '' . number_format((float)$row['tax2'], 2) ?></td>
                        <td><?= '' . number_format((float)$row['tax3'], 2) ?></td>
                        <td><?= '' . number_format((float)$row['tax5'], 2) ?></td>
                        <td><?= '' . number_format((float)$row['tax10'], 2) ?></td>
                        <td><?= htmlspecialchars($row['voucher_no']) ?></td>
                        <td><?= !empty($row['check_date']) ? date('m/d/Y', strtotime($row['check_date'])) : '' ?></td>
                        <td>
                            <?= htmlspecialchars($row['first_name']) ?><br>
                            <?= date('M d, Y g:i a', strtotime($row['advice_date'])) ?>
                        </td>
                        <td><strong><?= htmlspecialchars($row['status']) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
        <?php if (!empty($printResults)): ?>
            <tfoot>
                <tr>
                    <td colspan="5" style="text-align:right;">TOTAL AMOUNT:</td>
                    <td class="amount-cell"><?= number_format($printTotalAmount, 2) ?></td>
                    <td><?= number_format($printTotalTax1, 2) ?></td>
                    <td><?= number_format($printTotalTax2, 2) ?></td>
                    <td><?= number_format($printTotalTax3, 2) ?></td>
                    <td><?= number_format($printTotalTax5, 2) ?></td>
                    <td><?= number_format($printTotalTax10, 2) ?></td>
                    <td colspan="4"></td>
                </tr>
            </tfoot>
        <?php endif; ?>
    </table>

    <?php if (empty($printResults)): ?>
        <p class="no-records">No records found.</p>
    <?php endif; ?>

    <div class="print-footer">
        <div>Prepared by</div>
        <div>Approved by</div>
    </div>

</div>

</body>
</html>
