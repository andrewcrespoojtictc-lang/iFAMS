<?php
date_default_timezone_set('Asia/Manila');

include "../../system.php";
require_once "db.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| GET TRANSACTION (BY advice_id)
|--------------------------------------------------------------------------
*/
if (empty($_GET['advice_id'])) {
    die("No transaction specified.");
}

$adviceId = (int) $_GET['advice_id'];

$stmt = $conn->prepare("
    SELECT
        s.advice_id,
        s.batch_id,
        s.bankadvicenumber,
        b.bank_name,
        f.fund_name,
        an.account_number,
        p.payee,
        s.check_number,
        s.obr_account_code,
        s.particulars,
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
    LEFT JOIN ada_bank b ON s.bank_id = b.bank_id
    LEFT JOIN ada_fund f ON s.fund_id = f.fund_id
    LEFT JOIN ada_bankaccountnumber an ON s.bank_account_id = an.bankaccountnumber_id
    LEFT JOIN ada_payeeindividualinfo p ON s.payee_id = p.payee_id
    LEFT JOIN \"user\" us ON s.user_id = us.user_id
    WHERE s.advice_id = ?
");
$stmt->execute([$adviceId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    die("Transaction not found.");
}

/*
|--------------------------------------------------------------------------
| TAX BREAKDOWN ROWS (each rate = one "Income Payments" line)
|--------------------------------------------------------------------------
*/
$taxRows = [
    ['label' => 'Income payments subject to 1% EWT',  'atc' => '', 'amount' => (float) $row['tax1']],
    ['label' => 'Income payments subject to 2% EWT',  'atc' => '', 'amount' => (float) $row['tax2']],
    ['label' => 'Income payments subject to 3% EWT',  'atc' => '', 'amount' => (float) $row['tax3']],
    ['label' => 'Income payments subject to 5% EWT',  'atc' => '', 'amount' => (float) $row['tax5']],
    ['label' => 'Income payments subject to 10% EWT', 'atc' => '', 'amount' => (float) $row['tax10']],
];

$totalTaxWithheld = 0;
foreach ($taxRows as $t) {
    $totalTaxWithheld += $t['amount'];
}

$checkDate = !empty($row['check_date']) ? strtotime($row['check_date']) : time();

// Quarter covered (From/To), based sa check date
$year = date('Y', $checkDate);
$mon  = (int) date('n', $checkDate);
$q    = (int) ceil($mon / 3);
$qStartMonth = (($q - 1) * 3) + 1;
$qEndMonth   = $qStartMonth + 2;

// I-tapat ang buong amount sa 3rd month ng quarter (single transaction lang ang batayan)
$monthAmounts = ['', '', '' . number_format((float) $row['amount'], 2)];

/*
|--------------------------------------------------------------------------
| HELPER: render a TIN as boxed digits (3-3-3-2 groups), blank kung wala
|--------------------------------------------------------------------------
*/
function renderTinBoxes($tin = '') {
    $digits = str_split(str_pad(preg_replace('/\D/', '', $tin), 11, ' '));
    $groups = [array_slice($digits, 0, 3), array_slice($digits, 3, 3), array_slice($digits, 6, 3), array_slice($digits, 9, 2)];
    $html = '<table class="tin-table"><tr>';
    foreach ($groups as $gi => $group) {
        foreach ($group as $d) {
            $html .= '<td class="tin-box">' . ($d !== ' ' ? htmlspecialchars($d) : '') . '</td>';
        }
        if ($gi < count($groups) - 1) {
            $html .= '<td class="tin-dash">-</td>';
        }
    }
    $html .= '</tr></table>';
    return $html;
}

function renderDateBoxes($ts) {
    $str = date('mdY', $ts); // 8 chars
    $html = '<table class="date-table"><tr>';
    foreach (str_split($str) as $c) {
        $html .= '<td>' . htmlspecialchars($c) . '</td>';
    }
    $html .= '</tr></table>';
    return $html;
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<title>BIR Form 2307 - Advice #<?= htmlspecialchars($row['bankadvicenumber']) ?></title>
<style>
@page {
    size: A4 portrait;
    margin: 10mm 12mm;
}

body {
    font-family: Arial, Helvetica, sans-serif;
    font-size: 9px;
    color: #000;
    margin: 0 auto;
    max-width: 190mm;
}

table { border-collapse: collapse; }
.outer-border { border: 1.5px solid #000; }

/* ===== HEADER ===== */
.top-header-table { width: 100%; margin-bottom: 0; }
.top-header-table td { border: 1px solid #000; vertical-align: top; padding: 3px 5px; }
.bir-use-only { width: 18%; font-size: 8px; }
.rep-header { width: 54%; text-align: center; font-size: 9px; line-height: 1.3; }
.rep-header b { font-size: 9.5px; }
.barcode-box { width: 28%; text-align: center; }
.barcode-box .bars { font-family: monospace; letter-spacing: -1px; font-size: 20px; line-height: 1; }

.form-band-table { width: 100%; }
.form-band-table td { border: 1px solid #000; border-top: none; vertical-align: top; padding: 4px 6px; }
.form-no-box { width: 18%; text-align: center; }
.form-no-box .fno { font-size: 20px; font-weight: bold; }
.form-no-box .fdate { font-size: 8px; }
.title-box { width: 54%; text-align: center; }
.title-box h2 { margin: 4px 0; font-size: 15px; }
.rev-box { width: 28%; text-align: right; font-size: 8px; vertical-align: middle; }

.instruction { border: 1px solid #000; border-top: none; padding: 3px 6px; font-size: 8px; font-style: italic; }

/* ===== SECTION BANDS ===== */
.section-band { background-color: #d9d9d9; text-align: center; font-weight: bold; font-size: 9.5px; border: 1px solid #000; border-top: none; padding: 2px; }

/* ===== FIELD TABLE (Part I / II) ===== */
table.field-table { width: 100%; }
table.field-table td { border: 1px solid #000; border-top: none; padding: 3px 6px; vertical-align: top; }
.field-label { font-size: 8px; font-style: italic; display: block; margin-bottom: 2px; }
.field-num { font-weight: bold; margin-right: 3px; }
.field-value { font-size: 10px; min-height: 12px; }

/* TIN boxes */
table.tin-table { border-collapse: collapse; margin-top: 2px; display: inline-table; }
table.tin-table td.tin-box { border: 1px solid #000; width: 16px; height: 16px; text-align: center; font-size: 10px; }
table.tin-table td.tin-dash { border: none; width: 8px; text-align: center; font-weight: bold; }

table.date-table { display: inline-table; border-collapse: collapse; margin: 0 4px; vertical-align: middle; }
table.date-table td { border: 1px solid #000; width: 14px; height: 14px; text-align: center; font-size: 9px; }

/* ===== PART III DATA TABLE ===== */
table.data-table { width: 100%; }
table.data-table th, table.data-table td { border: 1px solid #000; border-top: none; padding: 3px 4px; font-size: 8.5px; }
table.data-table th { text-align: center; font-weight: bold; background-color: #f2f2f2; }
.text-center { text-align: center; }
.text-right  { text-align: right; }
.bold        { font-weight: bold; }
.section-header-row td { background-color: #d9d9d9; font-weight: bold; border-top: 1px solid #000; }
tr.empty-row td { height: 14px; }

/* ===== DECLARATION ===== */
.declaration { border: 1px solid #000; border-top: none; padding: 6px 8px; font-size: 8.5px; text-align: justify; }

/* ===== SIGNATURE BLOCK ===== */
table.sig-table { width: 100%; }
table.sig-table td { border: 1px solid #000; border-top: none; padding: 4px 6px; font-size: 8.5px; vertical-align: top; }
.conforme-band { background-color: #d9d9d9; text-align: center; font-weight: bold; font-size: 9px; border: 1px solid #000; border-top: none; padding: 2px; }
.note-text { font-size: 7.5px; margin-top: 4px; }

.no-print { margin-bottom: 15px; }
@media print { .no-print { display: none; } }
</style>
</head>

<body>

<div class="no-print">
    <button onclick="window.print()">🖨 Print</button>
    <button onclick="window.close()">Close</button>
</div>

<!-- ============ TOP HEADER: For BIR Use Only | Republic Header | Barcode ============ -->
<table class="top-header-table outer-border">
    <tr>
        <td class="bir-use-only">
            <div><input type="checkbox"> For BIR<br><input type="checkbox"> BCS/<br>&nbsp;&nbsp;&nbsp;Item:</div>
        </td>
        <td class="rep-header">
            <b>Republic of the Philippines</b><br>
            Department of Finance<br>
            <b>Bureau of Internal Revenue</b>
        </td>
        <td class="barcode-box">
            <div class="bars">||&Vert;|&Vert;||&Vert;|||&Vert;||&Vert;|</div>
        </td>
    </tr>
</table>

<!-- ============ FORM NO / TITLE / REVISION ============ -->
<table class="form-band-table">
    <tr>
        <td class="form-no-box">
            <div class="fdate">BIR Form No.</div>
            <div class="fno">2307</div>
            <div class="fdate">January 2018 (ENCS)</div>
        </td>
        <td class="title-box">
            <h2>Certificate of Creditable Tax<br>Withheld at Source</h2>
        </td>
        <td class="rev-box">2307 01/18ENCS</td>
    </tr>
</table>

<div class="instruction">Fill in all applicable spaces. Mark all appropriate boxes with an "X".</div>

<!-- ============ PERIOD COVERED ============ -->
<table class="field-table">
    <tr>
        <td>
            <span class="field-num">1</span>For the Period
            From
            <?= renderDateBoxes(mktime(0, 0, 0, $qStartMonth, 1, $year)) ?>
            <span class="field-label" style="display:inline;">(MM/DD/YYYY)</span>
            &nbsp;&nbsp; To
            <?= renderDateBoxes(mktime(0, 0, 0, $qEndMonth + 1, 0, $year)) ?>
            <span class="field-label" style="display:inline;">(MM/DD/YYYY)</span>
        </td>
    </tr>
</table>

<!-- ============ PART I - PAYEE INFORMATION ============ -->
<div class="section-band">Part I &ndash; Payee Information</div>
<table class="field-table">
    <tr>
        <td>
            <span class="field-num">2</span>Taxpayer Identification Number (TIN)
            <?= renderTinBoxes('') ?>
        </td>
    </tr>
    <tr>
        <td>
            <span class="field-num">3</span>Payee's Name <em>(Last Name, First Name, Middle Name for Individual OR Registered Name for Non-Individual)</em>
            <div class="field-value bold"><?= htmlspecialchars($row['payee']) ?></div>
        </td>
    </tr>
    <tr>
        <td style="width:75%;">
            <span class="field-num">4</span>Registered Address
            <div class="field-value">&nbsp;</div>
        </td>
    </tr>
    <tr>
        <td>
            <span class="field-num">5</span>Foreign Address, <em>if applicable</em>
            <div class="field-value">&nbsp;</div>
        </td>
    </tr>
</table>

<!-- ============ PART II - PAYOR INFORMATION ============ -->
<div class="section-band">Part II &ndash; Payor Information</div>
<table class="field-table">
    <tr>
        <td>
            <span class="field-num">6</span>Taxpayer Identification Number (TIN)
            <?= renderTinBoxes('') ?>
        </td>
    </tr>
    <tr>
        <td>
            <span class="field-num">7</span>Payor's Name <em>(Last Name, First Name, Middle Name for Individual OR Registered Name for Non-Individual)</em>
            <div class="field-value bold">City Government of Iligan</div>
        </td>
    </tr>
    <tr>
        <td>
            <span class="field-num">8</span>Registered Address
            <div class="field-value"><?= htmlspecialchars($row['bank_name']) ?> / <?= htmlspecialchars($row['fund_name']) ?> / <?= htmlspecialchars($row['account_number']) ?></div>
        </td>
    </tr>
</table>

<!-- ============ PART III - DETAILS OF INCOME PAYMENTS / TAX WITHHELD ============ -->
<div class="section-band">Part III &ndash; Details of Monthly Income Payments and Taxes Withheld</div>
<table class="data-table">
    <thead>
        <tr>
            <th rowspan="2" style="width:26%;">Income Payments Subject to Expanded<br>Withholding Tax</th>
            <th rowspan="2" style="width:8%;">ATC</th>
            <th colspan="4">Amount of Income Payments</th>
            <th rowspan="2" style="width:16%;">Tax Withheld for the Quarter</th>
        </tr>
        <tr>
            <th style="width:14%;">1st Month of the Quarter</th>
            <th style="width:14%;">2nd Month of the Quarter</th>
            <th style="width:14%;">3rd Month of the Quarter</th>
            <th style="width:14%;">Total</th>
        </tr>
    </thead>
    <tbody>
        <?php $hasAny = false; ?>
        <?php foreach ($taxRows as $t): ?>
            <?php if ($t['amount'] > 0): $hasAny = true; ?>
            <tr>
                <td><?= htmlspecialchars($t['label']) ?><br><small><?= htmlspecialchars($row['particulars']) ?></small></td>
                <td class="text-center"><?= htmlspecialchars($t['atc']) ?></td>
                <td class="text-right"><?= $monthAmounts[0] ?></td>
                <td class="text-right"><?= $monthAmounts[1] ?></td>
                <td class="text-right"><?= number_format((float) $row['amount'], 2) ?></td>
                <td class="text-right"><?= number_format((float) $row['amount'], 2) ?></td>
                <td class="text-right"><?= number_format($t['amount'], 2) ?></td>
            </tr>
            <?php endif; ?>
        <?php endforeach; ?>
        <?php if (!$hasAny): ?>
            <tr class="empty-row"><td colspan="7">&nbsp;</td></tr>
        <?php endif; ?>
        <?php for ($i = 0; $i < 3; $i++): ?>
            <tr class="empty-row"><td colspan="7">&nbsp;</td></tr>
        <?php endfor; ?>
        <tr class="section-header-row">
            <td colspan="6" class="bold">Total</td>
            <td class="text-right bold"><?= number_format($totalTaxWithheld, 2) ?></td>
        </tr>
        <tr class="section-header-row">
            <td colspan="7" class="bold">Money Payments Subject to Withholding of Business Tax (Government &amp; Private)</td>
        </tr>
        <?php for ($i = 0; $i < 3; $i++): ?>
            <tr class="empty-row"><td colspan="7">&nbsp;</td></tr>
        <?php endfor; ?>
        <tr class="section-header-row">
            <td colspan="6" class="bold">Total</td>
            <td class="text-right bold">0.00</td>
        </tr>
    </tbody>
</table>

<!-- ============ DECLARATION ============ -->
<div class="declaration">
    We declare under the penalties of perjury that this certificate has been made in good faith, verified by us, and to the best of our knowledge and belief, is true and correct,
    pursuant to the provisions of the National Internal Revenue Code, as amended, and the regulations issued under authority thereof. Further, we give our consent to the
    processing of our information as contemplated under the "Data Privacy Act of 2012 (R.A. No. 10173) for legitimate and lawful purposes.
</div>

<!-- ============ SIGNATURE - PAYOR ============ -->
<table class="sig-table">
    <tr>
        <td class="text-center bold">Signature over Printed Name of Payor/Payor's Authorized Representative/Tax Agent<br><em style="font-weight:normal;">(Indicate Title/Designation and TIN)</em></td>
    </tr>
    <tr>
        <td style="height:35px;">&nbsp;</td>
    </tr>
    <tr>
        <td>
            <table style="width:100%;"><tr>
                <td style="width:34%; border:none; padding:0;">Tax Agent Accreditation No./<br>Attorney's Roll No. <em>(if applicable)</em><div class="field-value">&nbsp;</div></td>
                <td style="width:33%; border:none; padding:0;">Date of Issue<br><span class="field-label">(MM/DD/YYYY)</span><div class="field-value">&nbsp;</div></td>
                <td style="width:33%; border:none; padding:0;">Date of Expiry<br><span class="field-label">(MM/DD/YYYY)</span><div class="field-value">&nbsp;</div></td>
            </tr></table>
        </td>
    </tr>
</table>

<!-- ============ CONFORME ============ -->
<div class="conforme-band">CONFORME:</div>

<!-- ============ SIGNATURE - PAYEE ============ -->
<table class="sig-table">
    <tr>
        <td class="text-center bold">Signature over Printed Name of Payee/Payee's Authorized Representative/Tax Agent<br><em style="font-weight:normal;">(Indicate Title/Designation and TIN)</em></td>
    </tr>
    <tr>
        <td style="height:35px;">&nbsp;</td>
    </tr>
    <tr>
        <td>
            <table style="width:100%;"><tr>
                <td style="width:34%; border:none; padding:0;">Tax Agent Accreditation No./<br>Attorney's Roll No. <em>(if applicable)</em><div class="field-value">&nbsp;</div></td>
                <td style="width:33%; border:none; padding:0;">Date of Issue<br><span class="field-label">(MM/DD/YYYY)</span><div class="field-value">&nbsp;</div></td>
                <td style="width:33%; border:none; padding:0;">Date of Expiry<br><span class="field-label">(MM/DD/YYYY)</span><div class="field-value">&nbsp;</div></td>
            </tr></table>
        </td>
    </tr>
</table>

<div class="note-text">*NOTE: The BIR Data Privacy is in the BIR website (www.bir.gov.ph)</div>

<script>
window.onload = function () {
    window.print();
};
</script>

</body>
</html>
