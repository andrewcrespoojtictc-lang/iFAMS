<?php
date_default_timezone_set('Asia/Manila');
include "../../system.php";
require_once "db.php";
include "flash_message.php";

$current_page    = "bank-account-management";
$current_section = "bank-account-management";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$user_id = $_SESSION['user_id'];
$_SESSION['token'] ??= bin2hex(random_bytes(32));

/*==================================================
    PROCESS FORM (POST)
==================================================*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!isset($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        die("Invalid CSRF Token");
    }

    if (isset($_POST['btnsave'])) {
        $bankName = trim($_POST['bank_name'] ?? '');
        if ($bankName === '') {
            $_SESSION['flash_error'] = "Bank Name is required.";
        } else {
            $duplicateStmt = $conn->prepare("
                SELECT 1
                FROM ada_bank
                WHERE LOWER(TRIM(bank_name)) = LOWER(?)
                LIMIT 1
            ");
            $duplicateStmt->execute([$bankName]);
            if ($duplicateStmt->fetchColumn() !== false) {
                $_SESSION['flash_error'] = "A bank with this name already exists.";
            } else {
                $stmt = $conn->prepare("INSERT INTO ada_bank (bank_name, user_id) VALUES (?, ?)");
                $stmt->execute([$bankName, $user_id]);
                $_SESSION['flash_success'] = "Saved Successfully";
            }
        }
    }

    if (isset($_POST['btnsaveacctnumber'])) {
        $accountNumber = trim($_POST['account_number'] ?? '');
        $bankId = filter_var($_POST['bank_id'] ?? '', FILTER_VALIDATE_INT);
        if ($accountNumber === '' || $bankId === false || $bankId === null || $bankId < 1) {
            $_SESSION['flash_error'] = "Bank and Account Number are required.";
        } else {
            $bankStmt = $conn->prepare("SELECT 1 FROM ada_bank WHERE bank_id = ?");
            $bankStmt->execute([$bankId]);
            if ($bankStmt->fetchColumn() === false) {
                $_SESSION['flash_error'] = "Select a valid bank.";
            } else {
                $duplicateStmt = $conn->prepare("
                    SELECT 1
                    FROM ada_bankaccountnumber
                    WHERE bank_id = ? AND account_number = ?
                    LIMIT 1
                ");
                $duplicateStmt->execute([$bankId, $accountNumber]);
                if ($duplicateStmt->fetchColumn() !== false) {
                    $_SESSION['flash_error'] = "This account number already exists for the selected bank.";
                } else {
                    $stmt = $conn->prepare("INSERT INTO ada_bankaccountnumber (account_number, bank_id, user_id) VALUES (?, ?, ?)");
                    $stmt->execute([$accountNumber, $bankId, $user_id]);
                    $_SESSION['flash_success'] = "Saved Successfully";
                }
            }
        }
    }

    if (isset($_POST['btnsavefund'])) {
        $fundName = trim($_POST['fund_name'] ?? '');
        if ($fundName === '') {
            $_SESSION['flash_error'] = "Fund is required.";
        } else {
            $duplicateStmt = $conn->prepare("
                SELECT 1
                FROM ada_fund
                WHERE LOWER(TRIM(fund_name)) = LOWER(?)
                LIMIT 1
            ");
            $duplicateStmt->execute([$fundName]);
            if ($duplicateStmt->fetchColumn() !== false) {
                $_SESSION['flash_error'] = "A fund with this name already exists.";
            } else {
                $stmt = $conn->prepare("INSERT INTO ada_fund (fund_name, user_id) VALUES (?, ?)");
                $stmt->execute([$fundName, $user_id]);
                $_SESSION['flash_success'] = "Saved Successfully";
            }
        }
    }

    if (isset($_POST['btnsavepayee'])) {
        $tinNo = trim($_POST['tin_no'] ?? '');
        if (!preg_match('/^\d{3}-\d{3}-\d{3}-\d+$/', $tinNo)) {
            $_SESSION['flash_error'] = "TIN No must use the format 123-456-789-XXXX.";
        } else {
            $stmt = $conn->prepare("INSERT INTO ada_payeeindividualinfo (payee, tin_no, user_id) VALUES (?, ?, ?)");
            $stmt->execute([
                trim($_POST['payee']),
                $tinNo,
                $user_id
            ]);
            $_SESSION['flash_success'] = "Saved Successfully";
        }
    }

    header("Location: bankaccount-add.php");
    exit;
}

/*==================================================
    FETCH DATA
==================================================*/
$stmt = $conn->query("
    SELECT s.bank_id, s.bank_name, u.first_name
    FROM ada_bank s
    INNER JOIN \"user\" u ON s.user_id = u.user_id
    ORDER BY s.bank_id ASC
");
$banks = $stmt->fetchAll(PDO::FETCH_ASSOC); // used for both the table and the dropdown

$stmt1 = $conn->query("
    SELECT s.bankaccountnumber_id, s.account_number, b.bank_name, u.first_name
    FROM ada_bankaccountnumber s
    INNER JOIN \"user\" u ON s.user_id = u.user_id
    INNER JOIN ada_bank b ON s.bank_id = b.bank_id
    ORDER BY s.bankaccountnumber_id ASC
");
$accounts = $stmt1->fetchAll(PDO::FETCH_ASSOC);

$stmt2 = $conn->query("
    SELECT s.fund_id, s.fund_name, u.first_name
    FROM ada_fund s
    INNER JOIN \"user\" u ON s.user_id = u.user_id
    ORDER BY s.fund_id ASC
");
$funds = $stmt2->fetchAll(PDO::FETCH_ASSOC);

$stmt3 = $conn->query("
    SELECT s.payee_id, s.payee, s.tin_no, u.first_name
    FROM ada_payeeindividualinfo s
    INNER JOIN \"user\" u ON s.user_id = u.user_id
    ORDER BY s.payee_id ASC
");
$payees = $stmt3->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Bank Account Management - Bank Advice</title>
    <?php head(); ?>
    <style>
        .section-panel-card {
            border: 1px solid #c8c8c8;
            border-radius: 4px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, .2);
        }

        .account-setup-title { font-weight: 400; letter-spacing: .2px; }
        .field-group { margin-bottom: 8px; }
        .field-group .input-group-prepend .input-group-text {
            background-color: #f8f6d8;
            font-weight: 600;
            border-right: 1px solid #ccc;
            width: 100%;
        }
        .field-label { min-width: 160px; }

        .module-icon-wrap {
            width: 42px;
            height: 42px;
        }
        .account-setup-form {
            padding: 15px;
        }
        .account-setup-form[hidden],
        .account-setup-view[hidden],
        #accountSetupList[hidden] {
            display: none !important;
        }
        .account-setup-view {
            padding: 15px;
        }
        #bankTable tbody tr:nth-of-type(odd) > td,
        #accountTable tbody tr:nth-of-type(odd) > td,
        #fundTable tbody tr:nth-of-type(odd) > td,
        #payeeTable tbody tr:nth-of-type(odd) > td {
            background-color: #fff !important;
        }
        #bankTable tbody tr:nth-of-type(even) > td,
        #accountTable tbody tr:nth-of-type(even) > td,
        #fundTable tbody tr:nth-of-type(even) > td,
        #payeeTable tbody tr:nth-of-type(even) > td {
            background-color: #f2f3f5 !important;
        }
        #bankTable.table-hover tbody tr:hover > td,
        #accountTable.table-hover tbody tr:hover > td,
        #fundTable.table-hover tbody tr:hover > td,
        #payeeTable.table-hover tbody tr:hover > td {
            background-color: #dfe3e8 !important;
        }
        .account-setup-view .table {
            max-width: 700px;
        }
        .account-setup-list-back {
            flex-shrink: 0;
            margin-left: 8px;
            white-space: nowrap;
        }
        .account-setup-form-table {
            margin-bottom: 0;
            max-width: 100%;
            table-layout: fixed;
            width: 550px;
        }
        .account-setup-form-table th,
        .account-setup-form-table td {
            padding: 4px;
            vertical-align: middle;
        }
        .account-setup-form-table thead th {
            background-color: #f7f4ed;
            color: #212529;
        }
        .account-setup-form-table .account-setup-field-label,
        .account-setup-form-table .account-setup-action-label {
            background-color: #f8f6d8;
        }
        .account-setup-form-table .account-setup-field-label {
            font-weight: 400;
            width: 160px;
        }
        .account-setup-form-table .account-setup-field-label label {
            font-weight: 400;
            margin-bottom: 0;
        }
        .list-group-item-action-row {
            padding: 1rem 1.25rem;
        }
        .account-setup-actions .btn {
            box-sizing: border-box;
            white-space: nowrap;
            transition: none;
            background-color: #f8f9fa !important;
            border-color: #dddddd !important;
            color: #545B62 !important;
        }
        .account-setup-actions .account-setup-add-btn {
            background-color: #545B62 !important;
            border-color: #545B62 !important;
            color: #ffffff !important;
        }
        .account-setup-actions .account-setup-list-btn:hover,
        .account-setup-actions .account-setup-list-btn:focus,
        .account-setup-actions .account-setup-list-btn:active {
            background-color: #f8f9fa !important;
            border-color: #dddddd !important;
            color: #545B62 !important;
            filter: brightness(.92);
        }
        .account-setup-actions .account-setup-add-btn:hover,
        .account-setup-actions .account-setup-add-btn:focus,
        .account-setup-actions .account-setup-add-btn:active {
            background-color: #545B62 !important;
            border-color: #545B62 !important;
            color: #ffffff !important;
            filter: brightness(.92);
        }
        .account-setup-actions .btn:hover {
            z-index: 0;
        }
        .account-setup-actions .btn:focus {
            outline: 0;
            position: relative;
            z-index: 1;
        }
        .account-setup-actions .account-setup-list-btn:focus {
            box-shadow: inset 0 0 0 2px rgba(84, 91, 98, .25) !important;
        }
        .account-setup-actions .account-setup-add-btn:focus {
            box-shadow: inset 0 0 0 2px rgba(255, 255, 255, .35) !important;
        }
        .modal-title {
            top: calc(1.5rem + .5rem + .4375rem);
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<div class="wrapper">
    <?php
    render_flash_messages();
    navbar();
    ?>
    <?php sidebar_app("eedmo"); ?>

    <div class="content-wrapper">
        <section class="content pt-4">
            <div class="container-fluid">
            <h2 class="mb-3 ml-2" style="font-size:28px;">Account Setup</h2>
                <div class="card section-panel-card">
                    <!--
                    <div class="card-header bg-light d-flex align-items-center page-section-header">
                        <h6 class="mb-0 account-setup-title">
                            <i class="fas fa-book mr-1"></i>
                            Account List
                        </h6>
                    </div>
                    -->
                    <ul class="list-group list-group-flush" id="accountSetupList">

                        <!-- BANK ROW -->
                        <li class="list-group-item">
                            <div class="d-flex align-items-center flex-wrap">
                                <div class="module-icon-wrap rounded text-white d-flex align-items-center justify-content-center mr-3" style="background-color: #084298;">
                                    <i class="fas fa-university"></i>
                                </div>
                                <div class="mr-auto">
                                    <div class="font-weight-bold">Bank</div>
                                    <small class="text-muted">List of banks available for bank advice transactions.</small>
                                </div>
                                <span class="badge badge-light border mr-3"><?= count($banks) ?> record<?= count($banks) === 1 ? '' : 's' ?></span>
                                <div class="btn-group account-setup-actions">
                                    <button type="button" class="btn btn-outline-secondary btn-sm account-setup-list-btn" onclick="showAccountSetupView('bank')">
                                        <i class="fas fa-list mr-1"></i> List
                                    </button>
                                    <button type="button" class="btn btn-primary btn-sm account-setup-add-btn" onclick="showAccountSetupForm('bank')">
                                        <i class="fas fa-plus mr-1"></i> Add
                                    </button>
                                </div>
                            </div>
                        </li>

                        <!-- ACCOUNT NUMBER ROW -->
                        <li class="list-group-item">
                            <div class="d-flex align-items-center flex-wrap">
                                <div class="module-icon-wrap rounded text-white d-flex align-items-center justify-content-center mr-3" style="background-color: #1E7E34;">
                                    <i class="fas fa-credit-card"></i>
                                </div>
                                <div class="mr-auto">
                                    <div class="font-weight-bold">Account Number</div>
                                    <small class="text-muted">Bank account numbers linked to each bank.</small>
                                </div>
                                <span class="badge badge-light border mr-3" id="acctCountBadge">records</span>
                                <div class="btn-group account-setup-actions">
                                    <button type="button" class="btn btn-outline-secondary btn-sm account-setup-list-btn" onclick="showAccountSetupView('account')">
                                        <i class="fas fa-list mr-1"></i> List
                                    </button>
                                    <button type="button" class="btn btn-success btn-sm account-setup-add-btn" onclick="showAccountSetupForm('account')">
                                        <i class="fas fa-plus mr-1"></i> Add
                                    </button>
                                </div>
                            </div>
                        </li>

                        <!-- FUNDS ROW -->
                        <li class="list-group-item">
                            <div class="d-flex align-items-center flex-wrap">
                                <div class="module-icon-wrap rounded bg-warning text-white d-flex align-items-center justify-content-center mr-3">
                                    <i class="fas fa-wallet"></i>
                                </div>
                                <div class="mr-auto">
                                    <div class="font-weight-bold">Funds</div>
                                    <small class="text-muted">Fund sources used for disbursement.</small>
                                </div>
                                <span class="badge badge-light border mr-3" id="fundCountBadge">records</span>
                                <div class="btn-group account-setup-actions">
                                    <button type="button" class="btn btn-outline-secondary btn-sm account-setup-list-btn" onclick="showAccountSetupView('fund')">
                                        <i class="fas fa-list mr-1"></i> List
                                    </button>
                                    <button type="button" class="btn btn-warning btn-sm text-white account-setup-add-btn" onclick="showAccountSetupForm('fund')">
                                        <i class="fas fa-plus mr-1"></i> Add
                                    </button>
                                </div>
                            </div>
                        </li>

                        <!-- PAYEE ROW -->
                        <li class="list-group-item">
                            <div class="d-flex align-items-center flex-wrap">
                                <div class="module-icon-wrap rounded bg-danger text-white d-flex align-items-center justify-content-center mr-3">
                                    <i class="fas fa-user"></i>
                                </div>
                                <div class="mr-auto">
                                    <div class="font-weight-bold">Payee</div>
                                    <small class="text-muted">Individual payee and TIN information.</small>
                                </div>
                                <span class="badge badge-light border mr-3" id="payeeCountBadge">records</span>
                                <div class="btn-group account-setup-actions">
                                    <button type="button" class="btn btn-outline-secondary btn-sm account-setup-list-btn" onclick="showAccountSetupView('payee')">
                                        <i class="fas fa-list mr-1"></i> List
                                    </button>
                                    <button type="button" class="btn btn-danger btn-sm account-setup-add-btn" onclick="showAccountSetupForm('payee')">
                                        <i class="fas fa-plus mr-1"></i> Add
                                    </button>
                                </div>
                            </div>
                        </li>

                    </ul>

                    <div class="border-bottom account-setup-form" id="addBankForm" hidden>
                        <form method="POST" action="">
                            <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'], ENT_QUOTES, 'UTF-8') ?>">
                            <table class="table table-bordered table-sm account-setup-form-table">
                                <thead><tr><th colspan="2">Add Bank</th></tr></thead>
                                <tbody>
                                    <tr>
                                        <th scope="row" class="account-setup-field-label"><label for="addBankName">Bank Name <span class="text-danger">*</span></label></th>
                                        <td><input type="text" class="form-control form-control-sm" name="bank_name" id="addBankName" placeholder="Enter Bank Name" required></td>
                                    </tr>
                                    <tr>
                                        <td class="account-setup-action-label"></td>
                                        <td>
                                            <button type="button" class="btn btn-secondary btn-sm mr-1" onclick="showAccountSetupList()">Cancel</button>
                                            <button type="submit" name="btnsave" class="btn btn-info btn-sm"><i class="fas fa-save mr-1"></i> Save</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </form>
                    </div>

                    <div class="border-bottom account-setup-form" id="addAccountForm" hidden>
                        <form method="POST" action="">
                            <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'], ENT_QUOTES, 'UTF-8') ?>">
                            <table class="table table-bordered table-sm account-setup-form-table">
                                <thead><tr><th colspan="2">Add Account Number</th></tr></thead>
                                <tbody>
                                    <tr>
                                        <th scope="row" class="account-setup-field-label"><label for="addBankId">Bank <span class="text-danger">*</span></label></th>
                                        <td>
                                            <select class="form-control form-control-sm" name="bank_id" id="addBankId" required>
                                                <option value="" selected disabled>---Select Bank---</option>
                                                <?php foreach ($banks as $bank): ?>
                                                    <option value="<?= htmlspecialchars($bank['bank_id'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($bank['bank_name'], ENT_QUOTES, 'UTF-8') ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="account-setup-field-label"><label for="addAccountNumber">Account Number <span class="text-danger">*</span></label></th>
                                        <td><input type="text" class="form-control form-control-sm" name="account_number" id="addAccountNumber" placeholder="Enter Account Number" required></td>
                                    </tr>
                                    <tr>
                                        <td class="account-setup-action-label"></td>
                                        <td>
                                            <button type="button" class="btn btn-secondary btn-sm mr-1" onclick="showAccountSetupList()">Cancel</button>
                                            <button type="submit" name="btnsaveacctnumber" class="btn btn-info btn-sm"><i class="fas fa-save mr-1"></i> Save</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </form>
                    </div>

                    <div class="border-bottom account-setup-form" id="addFundForm" hidden>
                        <form method="POST" action="">
                            <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'], ENT_QUOTES, 'UTF-8') ?>">
                            <table class="table table-bordered table-sm account-setup-form-table">
                                <thead><tr><th colspan="2">Add Fund</th></tr></thead>
                                <tbody>
                                    <tr>
                                        <th scope="row" class="account-setup-field-label"><label for="addFundName">Fund <span class="text-danger">*</span></label></th>
                                        <td><input type="text" class="form-control form-control-sm" name="fund_name" id="addFundName" placeholder="Enter Fund" required></td>
                                    </tr>
                                    <tr>
                                        <td class="account-setup-action-label"></td>
                                        <td>
                                            <button type="button" class="btn btn-secondary btn-sm mr-1" onclick="showAccountSetupList()">Cancel</button>
                                            <button type="submit" name="btnsavefund" class="btn btn-info btn-sm"><i class="fas fa-save mr-1"></i> Save</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </form>
                    </div>

                    <div class="border-bottom account-setup-form" id="addPayeeForm" hidden>
                        <form method="POST" action="">
                            <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'], ENT_QUOTES, 'UTF-8') ?>">
                            <table class="table table-bordered table-sm account-setup-form-table">
                                <thead><tr><th colspan="2">Add Payee</th></tr></thead>
                                <tbody>
                                    <tr>
                                        <th scope="row" class="account-setup-field-label"><label for="addPayeeName">Payee <span class="text-danger">*</span></label></th>
                                        <td><input type="text" class="form-control form-control-sm" name="payee" id="addPayeeName" placeholder="Enter Payee" required></td>
                                    </tr>
                                    <tr>
                                        <th scope="row" class="account-setup-field-label"><label for="addTinNo">TIN No <span class="text-danger">*</span></label></th>
                                        <td><input type="text" class="form-control form-control-sm" name="tin_no" id="addTinNo" placeholder="Enter TIN No" inputmode="numeric" pattern="[0-9]{3}-[0-9]{3}-[0-9]{3}-[0-9]+" title="Enter TIN as 123-456-789-XXXX" required></td>
                                    </tr>
                                    <tr>
                                        <td class="account-setup-action-label"></td>
                                        <td>
                                            <button type="button" class="btn btn-secondary btn-sm mr-1" onclick="showAccountSetupList()">Cancel</button>
                                            <button type="submit" name="btnsavepayee" class="btn btn-info btn-sm"><i class="fas fa-save mr-1"></i> Save</button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </form>
                    </div>

                    <div class="border-bottom account-setup-view" id="listBankPanel" hidden>
                        <div class="table-responsive" style="max-height:400px; overflow-y:auto;">
                            <table id="bankTable" class="table table-bordered table-striped table-hover table-sm mb-0">
                                <thead class="sticky-top" style="background-color:#F7F4ED">
                                    <tr>
                                        <th>
                                            <div class="d-flex align-items-center justify-content-between">
                                                <span>Bank Name</span>
                                                <button type="button" class="btn btn-light border btn-sm account-setup-list-back" onclick="showAccountSetupList()">
                                                    <i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>Back
                                                </button>
                                            </div>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($banks as $row): ?>
                                        <tr><td><?= htmlspecialchars($row['bank_name'], ENT_QUOTES, 'UTF-8') ?></td></tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="border-bottom account-setup-view" id="listAccountPanel" hidden>
                        <div class="table-responsive" style="max-height:400px; overflow-y:auto;">
                            <table id="accountTable" class="table table-bordered table-hover table-sm mb-0">
                                <thead class="sticky-top" style="background-color:#F7F4ED">
                                    <tr>
                                        <th>Bank</th>
                                        <th>
                                            <div class="d-flex align-items-center justify-content-between">
                                                <span>Account Number</span>
                                                <button type="button" class="btn btn-light border btn-sm account-setup-list-back" onclick="showAccountSetupList()">
                                                    <i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>Back
                                                </button>
                                            </div>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($accounts as $row): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($row['bank_name'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($row['account_number'], ENT_QUOTES, 'UTF-8') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="border-bottom account-setup-view" id="listFundPanel" hidden>
                        <div class="table-responsive" style="max-height:400px; overflow-y:auto;">
                            <table id="fundTable" class="table table-bordered table-hover table-sm mb-0">
                                <thead class="sticky-top" style="background-color:#F7F4ED">
                                    <tr>
                                        <th>
                                            <div class="d-flex align-items-center justify-content-between">
                                                <span>Fund Name</span>
                                                <button type="button" class="btn btn-light border btn-sm account-setup-list-back" onclick="showAccountSetupList()">
                                                    <i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>Back
                                                </button>
                                            </div>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($funds as $row): ?>
                                        <tr><td><?= htmlspecialchars($row['fund_name'], ENT_QUOTES, 'UTF-8') ?></td></tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="border-bottom account-setup-view" id="listPayeePanel" hidden>
                        <div class="table-responsive" style="max-height:400px; overflow-y:auto;">
                            <table id="payeeTable" class="table table-bordered table-hover table-sm mb-0">
                                <thead class="sticky-top" style="background-color:#F7F4ED">
                                    <tr>
                                        <th>Payee</th>
                                        <th>
                                            <div class="d-flex align-items-center justify-content-between">
                                                <span>Tin No</span>
                                                <button type="button" class="btn btn-light border btn-sm account-setup-list-back" onclick="showAccountSetupList()">
                                                    <i class="fas fa-arrow-left mr-1" aria-hidden="true"></i>Back
                                                </button>
                                            </div>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($payees as $row): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($row['payee'], ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($row['tin_no'], ENT_QUOTES, 'UTF-8') ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
    <?php footer(); ?>
</div>

<script src="../../assets/js/newtransaction-reset.js"></script>
<script src="../../assets/js/newtransactionDate.js"></script>
<script src="../../assets/js/newtransactionEnter.js"></script>
<script src="../../assets/js/convertAmount.js"></script>
<?php js(); ?>

<script>
function showAccountSetupForm(type) {
    const formIds = {
        bank: 'addBankForm',
        account: 'addAccountForm',
        fund: 'addFundForm',
        payee: 'addPayeeForm'
    };
    const selectedForm = document.getElementById(formIds[type]);
    if (!selectedForm) return;

    document.getElementById('accountSetupList').hidden = true;
    document.querySelectorAll('.account-setup-form, .account-setup-view').forEach(function (panel) {
        panel.hidden = panel !== selectedForm;
    });

    const firstInput = selectedForm.querySelector('input:not([type="hidden"]), select');
    if (firstInput) firstInput.focus();
}

function showAccountSetupView(type) {
    const panelIds = {
        bank: 'listBankPanel',
        account: 'listAccountPanel',
        fund: 'listFundPanel',
        payee: 'listPayeePanel'
    };
    const selectedPanel = document.getElementById(panelIds[type]);
    if (!selectedPanel) return;

    document.getElementById('accountSetupList').hidden = true;
    document.querySelectorAll('.account-setup-form, .account-setup-view').forEach(function (panel) {
        panel.hidden = panel !== selectedPanel;
    });
}

function showAccountSetupList() {
    document.getElementById('accountSetupList').hidden = false;
    document.querySelectorAll('.account-setup-form, .account-setup-view').forEach(function (panel) {
        panel.hidden = true;
        const form = panel.querySelector('form');
        if (form) form.reset();
    });
}

$(function () {
    $('#addTinNo').on('input', function () {
        var digits = this.value.replace(/\D/g, '');
        var groups = [];

        if (digits.length > 0) groups.push(digits.slice(0, 3));
        if (digits.length > 3) groups.push(digits.slice(3, 6));
        if (digits.length > 6) groups.push(digits.slice(6, 9));
        if (digits.length > 9) groups.push(digits.slice(9));

        this.value = groups.join('-');
    });

    function setCount(tableId, badgeId) {
        var n = $('#' + tableId + ' tbody tr').length;
        $('#' + badgeId).text(n + (n === 1 ? ' record' : ' records'));
    }
    setCount('accountTable', 'acctCountBadge');
    setCount('fundTable', 'fundCountBadge');
    setCount('payeeTable', 'payeeCountBadge');
});
</script>
</body>
</html>
