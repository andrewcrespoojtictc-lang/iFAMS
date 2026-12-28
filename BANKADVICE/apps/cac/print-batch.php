<?php
header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

date_default_timezone_set('Asia/Manila');
include "../../system.php";
require_once "db.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
/*
|--------------------------------------------------------------------------
| GET LATEST BATCH ID
|--------------------------------------------------------------------------
*/

if (!empty($_GET['batch_id'])) {
    // Specific batch requested (galing sa search results)
    $batchId = trim($_GET['batch_id']);
} else {
    // Walang binigay na batch_id -> latest batch (dating behavior, para gumana pa rin ang "Print Latest Batch")
    $stmt = $conn->query("
        SELECT batch_id
        FROM ada_bankadvice
        WHERE batch_id IS NOT NULL
          AND batch_id <> ''
        ORDER BY CAST(batch_id AS INTEGER) DESC
        LIMIT 1
    ");

    $latestBatch = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$latestBatch) {
        die("No batch found.");
    }

    $batchId = $latestBatch['batch_id'];
}
/*
|--------------------------------------------------------------------------
| GET ALL TRANSACTIONS IN LATEST BATCH
|--------------------------------------------------------------------------
*/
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
        s.voucher_no,
        s.check_date,
        s.advice_date,
        us.first_name,
        s.status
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

    WHERE s.batch_id = ?

    ORDER BY s.advice_id ASC
");

$stmt->execute([$batchId]);

$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

if (!$transactions) {
    die("No transactions found for Batch No: " . htmlspecialchars($batchId));
}

// Extract Header Details from First Row
$firstRow    = $transactions[0];
$bankName    = $firstRow['bank_name'] ?? 'LAND BANK OF THE PHILIPPINES';
$adviceDate  = !empty($firstRow['advice_date']) ? date('m/d/Y', strtotime($firstRow['advice_date'])) : date('m/d/Y');

/*
|--------------------------------------------------------------------------
| GET ACTIVE SIGNATORY FROM POSTGRESQL (ada_signatory_status)
|--------------------------------------------------------------------------
*/
$signatoryName  = 'ACTING CITY ACCOUNTANT'; // Fallback
$signatoryTitle = 'CITY ACCOUNTANT';        // Fallback

$sigStmt = $conn->query("
    SELECT name, designation, status
    FROM ada_signatory
    WHERE LOWER(status) = 'active'
    LIMIT 1
");

if ($sigStmt) {
    $activeSig = $sigStmt->fetch(PDO::FETCH_ASSOC);
    if ($activeSig) {
        $signatoryName  = !empty($activeSig['name']) ? $activeSig['name'] : $signatoryName;
        $signatoryTitle = !empty($activeSig['designation']) ? $activeSig['designation'] : $signatoryTitle;
    }
}

/*
|--------------------------------------------------------------------------
| COMPUTE TOTALS
|--------------------------------------------------------------------------
*/
$totalAmount = 0;
foreach ($transactions as $row) {
    $totalAmount += (float)$row['amount'];
}

/*
|--------------------------------------------------------------------------
| FIXED HELPER FUNCTION: CONVERT NUMBER TO WORDS WITH ACCURATE CENTS
|--------------------------------------------------------------------------
*/
function numberToWords($number) {
    $hyphen      = ' ';
    $conjunction = ' ';
    $separator   = ' ';
    $negative    = 'negative ';
    $decimal     = ' and ';
    $dictionary  = array(
        0                   => 'Zero',
        1                   => 'One',
        2                   => 'Two',
        3                   => 'Three',
        4                   => 'Four',
        5                   => 'Five',
        6                   => 'Six',
        7                   => 'Seven',
        8                   => 'Eight',
        9                   => 'Nine',
        10                  => 'Ten',
        11                  => 'Eleven',
        12                  => 'Twelve',
        13                  => 'Thirteen',
        14                  => 'Fourteen',
        15                  => 'Fifteen',
        16                  => 'Sixteen',
        17                  => 'Seventeen',
        18                  => 'Eighteen',
        19                  => 'Nineteen',
        20                  => 'Twenty',
        30                  => 'Thirty',
        40                  => 'Forty',
        50                  => 'Fifty',
        60                  => 'Sixty',
        70                  => 'Seventy',
        80                  => 'Eighty',
        90                  => 'Ninety',
        100                 => 'Hundred',
        1000                => 'Thousand',
        1000000             => 'Million',
        1000000000          => 'Billion'
    );

    if (!is_numeric($number)) {
        return false;
    }

    if ($number < 0) {
        return $negative . numberToWords(abs($number));
    }

    // Format number to strictly 2 decimal places float
    $formattedNum = number_format((float)$number, 2, '.', '');
    list($pesosVal, $centsVal) = explode('.', $formattedNum);

    $pesosVal = (int)$pesosVal;
    $centsVal = (int)$centsVal;

    // Convert Pesos Part
    if ($pesosVal == 0) {
        $string = 'Zero Pesos';
    } else {
        $string = convertIntegerToWords($pesosVal, $dictionary, $hyphen, $conjunction, $separator) . ' Pesos';
    }

    // Convert Centavos Part
    if ($centsVal > 0) {
        $string .= $decimal . convertIntegerToWords($centsVal, $dictionary, $hyphen, $conjunction, $separator) . ' Centavos';
    }

    return $string;
}

function convertIntegerToWords($number, $dictionary, $hyphen, $conjunction, $separator) {
    if ($number < 21) {
        return $dictionary[$number];
    }
    if ($number < 100) {
        $tens   = ((int) ($number / 10)) * 10;
        $units  = $number % 10;
        $string = $dictionary[$tens];
        if ($units) {
            $string .= $hyphen . $dictionary[$units];
        }
        return $string;
    }
    if ($number < 1000) {
        $hundreds  = (int)($number / 100);
        $remainder = $number % 100;
        $string = $dictionary[$hundreds] . ' ' . $dictionary[100];
        if ($remainder) {
            $string .= $conjunction . convertIntegerToWords($remainder, $dictionary, $hyphen, $conjunction, $separator);
        }
        return $string;
    }

    $baseUnit = pow(1000, floor(log($number, 1000)));
    $numBaseUnits = (int) ($number / $baseUnit);
    $remainder = $number % $baseUnit;
    $string = convertIntegerToWords($numBaseUnits, $dictionary, $hyphen, $conjunction, $separator) . ' ' . $dictionary[$baseUnit];
    if ($remainder) {
        $string .= $remainder < 100 ? $conjunction : $separator;
        $string .= convertIntegerToWords($remainder, $dictionary, $hyphen, $conjunction, $separator);
    }

    return $string;
}

$amountInWords = numberToWords($totalAmount);
?>
<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">
<title>Accountant's Advice - Batch No. <?= htmlspecialchars($batchId) ?></title>

<style>
@page {
    size: A4 portrait;
    margin: 12mm 15mm;
}

body {
    font-family: Arial, Helvetica, sans-serif;
    font-size: 12px;
    color: #000;
    margin: 0 auto;
    max-width: 185mm;
}

/* Document Header */
.header-table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 25px;
    margin-bottom: 5px;
}

.header-table td {
    vertical-align: middle;
    border: none;
    padding: 0;
}

.logo-left {
    width: 75px;
    text-align: left;
}

.logo-right {
    width: 75px;
    text-align: right;
}

.logo-img {
    width: 65px;
    height: auto;
}

.header-text {
    text-align: center;
}

.header-text h3 {
    margin: 0;
    font-size: 13px;
    font-weight: bold;
    text-transform: uppercase;
}

.sub-header-text {
    font-size: 9.5px;
    margin-top: 4px;
    line-height: 1.2;
}

.orange-bar {
    border-top: 2px solid #E66A12;
    border-bottom: 1px solid #E66A12;
    height: 2px;
    margin: 5px 0 15px 0;
}

/* Document Title */
.doc-title {
    text-align: center;
    font-size: 12px;
    font-weight: bold;
    margin-bottom: 20px;
}

/* Metadata / To Info Box */
.meta-table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 15px;
    font-size: 12.5px;
    line-height: 1.4;
}

.meta-table td {
    border: none;
    padding: 2px 0;
    vertical-align: top;
}

.instruction-text {
    margin-bottom: 10px;
    font-size: 12.5px;
}

/* Data Table */
table.data-table {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
}

table.data-table th,
table.data-table td {
    border: 1px solid #000;
    padding: 6px 5px;
    font-size: 11.5px;
    word-wrap: break-word;
}

table.data-table th {
    text-align: center;
    font-weight: bold;
    font-size: 12px;
    background-color: #ffffff;
}

col.col-bank { width: 18%; }
col.col-chk  { width: 14%; }
col.col-dte  { width: 14%; }
col.col-pay  { width: 38%; }
col.col-amt  { width: 16%; }

.text-center { text-align: center; }
.text-right  { text-align: right; }
.bold        { font-weight: bold; }

.amount-words-row td {
    font-style: italic;
    font-size: 12px;
    padding: 7px 5px;
}

/* Signatures Section */
.sig-section {
    margin-top: 30px;
    width: 100%;
    font-size: 12px;
}

.sig-table {
    width: 100%;
    border-collapse: collapse;
}

.sig-table td {
    border: none;
    vertical-align: top;
    padding: 0;
}

.sig-box {
    width: 42%;
}

.sig-line-container {
    margin-top: 25px;
    text-align: center;
}

.sig-name {
    font-weight: bold;
    text-transform: uppercase;
    text-align: center;
    font-size: 11.5px;
}

.sig-line {
    border-bottom: 1px solid #000;
    width: 100%;
    margin-bottom: 4px;
}

.sig-title {
    font-size: 11px;
    text-align: center;
}

.no-print {
    margin-bottom: 15px;
}

@media print {
    .no-print {
        display: none;
    }
}
</style>
</head>

<body>

<div class="no-print">
    <button onclick="window.print()">🖨 Print</button>
    <button onclick="window.close()">Close</button>
</div>

<!-- HEADER WITH LOGOS -->
<table class="header-table">
    <tr>
        <td class="logo-left">
            <img src="../../assets/img/logo-iligan.png" alt="Logo" class="logo-img" onerror="this.style.visibility='hidden'">
        </td>
        <td class="header-text">
            <h3>REPUBLIC OF THE PHILIPPINES</h3>
            <h3>CITY OF ILIGAN</h3>
            <h3>CITY ACCOUNTANT'S OFFICE</h3>
            <div class="sub-header-text">
                2nd Floor City Assessor's Office Building, Buhanginan Hill, Pala-o, Iligan City<br>
                E-mail Address / Facebook Account: caciligan@gmail.com; Tel. No.(063)221-4333
            </div>
        </td>
        <td class="logo-right">
            <img src="../../assets/img/accountinglogo.png" alt="Logo" class="logo-img" onerror="this.style.visibility='hidden'">
        </td>
    </tr>
</table>

<div class="orange-bar"></div>

<!-- DOCUMENT TITLE -->
<div class="doc-title">
    Accountant's Advice on Local Check Disbursement
</div>

<!-- RECIPIENT & METADATA -->
<table class="meta-table">
    <tr>
        <td style="width: 60%;">
            To: The Bank Manager<br>
            <strong><?= htmlspecialchars($bankName) ?></strong><br>
            Iligan City
        </td>
<td style="width: 40%;">
    <table style="border-collapse: collapse; margin-left: auto; font-size: 12.5px;">
        <tr>
            <td style="border: none; padding: 2px 0; white-space: nowrap; text-align: left;">Advice No.</td>
            <td style="border: none; padding: 2px 4px; text-align: center;">:</td>
            <td style="border: none; padding: 2px 0; text-align: left;"><strong><?= htmlspecialchars($batchId) ?></strong></td>
        </tr>
        <tr>
            <td style="border: none; padding: 2px 0; white-space: nowrap; text-align: left;">Date</td>
            <td style="border: none; padding: 2px 4px; text-align: center;">:</td>
            <td style="border: none; padding: 2px 0; text-align: left;"><?= htmlspecialchars($adviceDate) ?></td>
        </tr>
    </table>
</td>
    </tr>
</table>

<div class="instruction-text">
    Please be informed that the following checks were issued by this office.
</div>

<!-- TRANSACTION TABLE -->
<table class="data-table">
    <colgroup>
        <col class="col-bank">
        <col class="col-chk">
        <col class="col-dte">
        <col class="col-pay">
        <col class="col-amt">
    </colgroup>
    <thead>
        <tr>
            <th>Bank Account<br>Number</th>
            <th>Check<br>Number</th>
            <th>Check<br>Date</th>
            <th>Payee</th>
            <th>Amount</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($transactions as $row): ?>
        <tr>
            <td class="text-center"><?= htmlspecialchars($row['account_number']) ?></td>
            <td class="text-center"><?= htmlspecialchars($row['check_number']) ?></td>
            <td class="text-center">
                <?= !empty($row['check_date']) ? date('m/d/Y', strtotime($row['check_date'])) : '' ?>
            </td>
            <td><?= htmlspecialchars($row['payee']) ?></td>
            <td class="text-right"><?= number_format((float)$row['amount'], 2) ?></td>
        </tr>
        <?php endforeach; ?>

        <!-- TOTAL ROW -->
        <tr>
            <td colspan="4" class="bold">Total Amount</td>
            <td class="text-right bold"><?= number_format($totalAmount, 2) ?></td>
        </tr>

        <!-- AMOUNT IN WORDS ROW -->
        <tr class="amount-words-row">
            <td colspan="5">
                <strong>Amount in Words :</strong> <?= htmlspecialchars($amountInWords) ?>
            </td>
        </tr>
    </tbody>
</table>

<!-- SIGNATURES SECTION -->
<div class="sig-section">
    <table class="sig-table">
        <tr>
            <td class="sig-box">
                <em>Certified Correct:</em>
                <div class="sig-line-container">
                    <div class="sig-name"><?= htmlspecialchars($signatoryName) ?></div>
                    <div class="sig-line"></div>
                    <div class="sig-title"><?= htmlspecialchars($signatoryTitle) ?></div>
                </div>
            </td>
            <td style="width: 16%;"></td>
            <td class="sig-box">
                <div style="height: 14px;"></div>
                <div class="sig-line-container" style="margin-top: 38px;">
                    <div class="sig-line"></div>
                    <div class="sig-title">Bank Representative<br>(Signature Over Printed Name)</div>
                </div>
            </td>
        </tr>
        <tr>
            <td class="sig-box" style="padding-top: 25px;">
                <em>Delivered by:</em>
                <div class="sig-line-container" style="margin-top: 30px;">
                    <div class="sig-line"></div>
                    <div class="sig-title">Authorized Representative<br>(Signature Over Printed Name)</div>
                </div>
            </td>
            <td style="width: 16%;"></td>
            <td class="sig-box" style="padding-top: 25px;">
                <div style="height: 14px;"></div>
                <div class="sig-line-container" style="margin-top: 30px;">
                    <div class="sig-line"></div>
                    <div class="sig-title">Date Received</div>
                </div>
            </td>
        </tr>
    </table>
</div>

<script>
window.onload = function () {
    window.print();
};
</script>

</body>
</html>
