<?php
date_default_timezone_set('Asia/Manila');
include "../../system.php";
require_once "db.php";

$advice_id = trim($_GET['advice_id'] ?? $_POST['advice_id'] ?? '');
$payee     = trim($_POST['payee'] ?? $_GET['payee'] ?? '');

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

$totalDurationText = null;

if (!empty($resultTransmittal)) {
    $startRecord = null;
    $endRecord   = null;

    foreach ($resultTransmittal as $row) {
        $txt = strtolower($row['transaction'] . ' ' . $row['status']);
        if ($startRecord === null && str_contains($txt, 'pending') && str_contains($txt, 'encoder')) {
            $startRecord = $row;
        }
        if (str_contains($txt, 'approved')) {
            $endRecord = $row;
        }
    }
    if ($startRecord === null) { $startRecord = $resultTransmittal[0]; }
    if ($endRecord === null) { $endRecord = end($resultTransmittal); }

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

$latestTransmittal = !empty($resultTransmittal) ? end($resultTransmittal) : null;
$latestStatus       = $latestTransmittal['status']  ?? null;
$latestRemarks      = $latestTransmittal['remarks'] ?? null;
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Print - Bank Advice History (Advice ID: <?= htmlspecialchars($advice_id) ?>)</title>
<style>
    :root {
        --ink: #1f2937;
        --muted: #64748b;
        --line: #666;
        --head-bg: #eaeaea;
    }

    * { box-sizing: border-box; }

    html, body {
        margin: 0;
        padding: 0;
        background: #fff;
        color: var(--ink);
        font-family: Arial, Helvetica, sans-serif;
    }

    /* Page setup: landscape, single sheet, auto-fits any paper size */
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
        background: #2563eb;
        color: #fff;
        border-color: #2563eb;
    }

    .letterhead {
        display: flex;
        align-items: center;
        justify-content: center;
        text-align: center;
        border-bottom: 2px solid #000;
        padding-bottom: 6px;
        margin-bottom: 8px;
    }

    .letterhead h2 {
        margin: 0;
        font-size: clamp(13px, 2vw, 17px);
        font-weight: 700;
        text-transform: uppercase;
    }

    .letterhead p {
        margin: 1px 0 0;
        font-size: clamp(9.5px, 1.3vw, 11.5px);
    }

    .meta-row {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        gap: 6px;
        font-size: clamp(9.5px, 1.2vw, 11px);
        margin-bottom: 8px;
    }

    .meta-row .pill {
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 3px 10px;
    }

    .meta-row .pill strong { color: #0f172a; }

    h3.section-title {
        font-size: clamp(10.5px, 1.4vw, 13px);
        text-transform: uppercase;
        letter-spacing: .03em;
        color: #334155;
        margin: 10px 0 5px;
        padding-bottom: 3px;
        border-bottom: 1px solid #cbd5e1;
    }

    /* Advice history table - responsive/fluid, no fixed px */
    table {
        width: 100%;
        max-width: 100%;
        border-collapse: collapse;
        table-layout: auto;
        word-wrap: break-word;
        overflow-wrap: break-word;
        font-size: clamp(7px, 1.05vw, 9.5px);
    }

    table th, table td {
        border: 1px solid var(--line);
        padding: 3px 4px;
        white-space: normal;
        text-align: left;
        vertical-align: top;
    }

    table thead th {
        background-color: var(--head-bg);
        font-weight: 700;
    }

    .amount-cell, .num-cell { text-align: right; }

    .tax-badge {
        display: inline-block;
        font-size: 0.85em;
        font-weight: 700 !important;
        color: #fff;
        background: #343a40;
        border-radius: 8px;
        padding: 0 4px;
        margin-right: 3px;
    }

    .total-row td {
        font-weight: 700;
        background: #f8fafc;
    }

    /* Transmittal trail - compact horizontal strip so everything fits one page */
    .trail-wrap {
        margin-top: 8px;
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }

    .trail-step {
        flex: 1 1 150px;
        min-width: 130px;
        max-width: 220px;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        padding: 5px 7px;
        font-size: clamp(7px, 1vw, 9px);
        background: #fdfdfe;
    }

    .trail-step .t-title {
        font-weight: 700;
        color: #0f172a;
        font-size: 1.05em;
        margin-bottom: 1px;
    }

    .trail-step .t-time { color: var(--muted); font-size: 0.9em; margin-bottom: 2px; }
    .trail-step .t-status { margin-bottom: 2px; }
    .trail-step .t-remarks {
        background: #f8fafc;
        border-left: 2px solid #cbd5e1;
        padding: 2px 4px;
        margin-bottom: 2px;
        border-radius: 3px;
    }
    .trail-step .t-footer {
        display: flex;
        justify-content: space-between;
        border-top: 1px solid #f1f5f9;
        padding-top: 2px;
        font-size: 0.9em;
        color: #334155;
    }

    .duration-note {
        text-align: right;
        font-size: clamp(8px, 1.1vw, 10px);
        color: #0369a1;
        font-weight: 600;
        margin-top: 4px;
    }

    .signature-row {
        display: flex;
        justify-content: space-between;
        margin-top: 16px;
        font-size: clamp(8px, 1.2vw, 11px);
    }

    .signature-row .sig-box { width: 30%; text-align: center; }
    .signature-row .sig-line { border-top: 1px solid #000; margin-top: 24px; padding-top: 4px; }

    .footer-note {
        margin-top: 6px;
        font-size: clamp(6.5px, 1vw, 9px);
        text-align: right;
        color: #444;
    }

    /* Force everything to stay on one sheet when printing */
    @media print {
        .toolbar { display: none !important; }
        .sheet { padding: 0; }
        html, body { width: 100%; height: auto; }
        * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        .sheet, .section, table, .trail-wrap, .trail-step {
            page-break-inside: avoid !important;
            break-inside: avoid !important;
        }
        tr { page-break-inside: avoid !important; break-inside: avoid !important; }
    }

    /* Small-screen preview (not print) still stays readable */
    @media screen and (max-width: 700px) {
        table { font-size: 8px; }
        .trail-step { flex: 1 1 100%; max-width: 100%; }
    }
</style>
</head>
<body>

<div class="toolbar">
    <button type="button" class="primary" onclick="window.print()">🖨 Print</button>
    <button type="button" onclick="window.close()">Close</button>
</div>

<div class="sheet">

    <div class="letterhead">
        <div>
            <h2>City Government of Iligan</h2>
            <p>City Accountant's Office</p>
            <p>Bank Advice History Report</p>
        </div>
    </div>

    <div class="meta-row">
        <span class="pill">Advice ID: <strong><?= htmlspecialchars($advice_id) ?></strong></span>
        <span class="pill">Payee: <strong><?= !empty($result3) ? htmlspecialchars($result3[0]['payee']) : 'N/A' ?></strong></span>
        <span class="pill">Bank: <strong><?= !empty($result3) ? htmlspecialchars($result3[0]['bank_name']) : 'N/A' ?></strong></span>
        <span>Status: <strong><?= !empty($latestStatus) ? htmlspecialchars($latestStatus) : 'N/A' ?></strong></span>
        <span class="pill">Processing Time: <strong><?= $totalDurationText ?? 'N/A' ?></strong></span>
    </div>

    <div class="section">
        <h3 class="section-title">Update History</h3>
        <table>
            <thead>
                <tr>
                    <th>Updated by | Date</th>
                    <th>Bank | Fund</th>
                    <th>Payee | Particulars</th>
                    <th>Bank Acct No</th>
                    <th>OBR Acct Code</th>
                    <th>Check No</th>
                    <th class="amount-cell">Amount</th>
                    <th>Tax Rate</th>
                    <th>Voucher No</th>
                    <th>Check Date</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($result3)): ?>
                    <?php foreach ($result3 as $row): ?>
                        <tr>
                            <td><?= htmlspecialchars($row['first_name']) ?><br><?= date('M d, Y g:i a', strtotime($row['advice_date'])) ?></td>
                            <td><?= htmlspecialchars($row['bank_name']) ?><br><small><?= htmlspecialchars($row['fund_name']) ?></small></td>
                            <td><?= htmlspecialchars($row['payee']) ?><br><small><?= htmlspecialchars($row['particulars']) ?></small></td>
                            <td><?= htmlspecialchars($row['account_number']) ?></td>
                            <td><?= htmlspecialchars($row['obr_account_code']) ?></td>
                            <td><?= htmlspecialchars($row['check_number']) ?></td>
                            <td class="amount-cell"><?= number_format((float)$row['amount'], 2) ?></td>
                            <td>
                                <span class="tax-badge">1%</span><?= '' . number_format((float)$row['tax1'], 2) ?><br>
                                <span class="tax-badge">2%</span><?= '' . number_format((float)$row['tax2'], 2) ?><br>
                                <span class="tax-badge">3%</span><?= '' . number_format((float)$row['tax3'], 2) ?><br>
                                <span class="tax-badge">5%</span><?= '' . number_format((float)$row['tax5'], 2) ?><br>
                                <span class="tax-badge">10%</span><?= '' . number_format((float)$row['tax10'], 2) ?>
                            </td>
                            <td><?= htmlspecialchars($row['voucher_no']) ?></td>
                            <td><?= !empty($row['check_date']) ? date('m/d/Y', strtotime($row['check_date'])) : '' ?></td>
                        </tr>
                    <?php endforeach; ?>

                <?php else: ?>
                    <tr><td colspan="10" style="text-align:center;">No records found.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="section">
        <h3 class="section-title">Transmittal Trail</h3>

        <?php if (!empty($resultTransmittal)): ?>
            <div class="trail-wrap">
                <?php foreach ($resultTransmittal as $row): ?>
                    <div class="trail-step">
                        <div class="t-title"><?= htmlspecialchars($row['transaction']) ?></div>
                        <div class="t-time"><?= !empty($row['transaction_date']) ? date('M d, Y g:i a', strtotime($row['transaction_date'])) : '' ?></div>
                        <?php if (!empty($row['status'])): ?>
                            <div class="t-status">Status: <strong><?= htmlspecialchars($row['status']) ?></strong></div>
                        <?php endif; ?>
                        <?php if (!empty($row['remarks'])): ?>
                            <div class="t-remarks"><?= nl2br(htmlspecialchars($row['remarks'])) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($row['first_name'])): ?>
                            <div class="t-footer">
                                <span><?= htmlspecialchars($row['first_name']) ?></span>
                                <span><?= htmlspecialchars(transmittalRoleLabel((string)$row['transaction'], (string)$row['status'])) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if ($totalDurationText !== null): ?>
                <div class="duration-note">Total Processing Duration (business hours): <?= $totalDurationText ?></div>
            <?php endif; ?>
        <?php else: ?>
            <p style="text-align:center; color:#94a3b8;">No transmittal records found.</p>
        <?php endif; ?>
    </div>

    <?php if (!empty($latestRemarks)): ?>
        <div class="section">
            <h3 class="section-title">Latest Remarks</h3>
            <div class="t-remarks" style="max-width:100%;"><?= nl2br(htmlspecialchars($latestRemarks)) ?></div>
        </div>
    <?php endif; ?>

    <div class="signature-row">
        <div class="sig-box"><div class="sig-line">Prepared by</div></div>
        <div class="sig-box"><div class="sig-line">Reviewed by</div></div>
        <div class="sig-box"><div class="sig-line">Approved by</div></div>
    </div>

    <div class="footer-note">
        Generated on <?= date('M d, Y g:i a') ?> — Advice ID: <?= htmlspecialchars($advice_id) ?>
    </div>

</div>

<script>
    // Auto-open print dialog when navigated to directly for printing convenience.
    // Comment out if you prefer manual click only.
    // window.onload = () => window.print();
</script>

</body>
</html>
