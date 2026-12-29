<?php
include "../../system.php";
require_once __DIR__ . '/db.php';
#include "flash_message.php";

$current_page       = "home";
$current_section    = "home";

// =====================================================
// Handle Add Account submission
// =====================================================
// NOTE: adjust "$pdo" below to whatever your system.php actually exposes
// (e.g. $conn, $db, $pdo). This assumes a PDO connection object.

$error_message   = "";
$success_message = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btnsave'])) {

    // basic CSRF/token check - adjust to match your system.php implementation
    if (!isset($_POST['token']) || $_POST['token'] !== ($_SESSION['token'] ?? '')) {
        $error_message = "Invalid session token. Please reload the page and try again.";
    } else {
        $account_code = trim($_POST['payee'] ?? '');
        $account_name = trim($_POST['account_name'] ?? '');
        $account_type = trim($_POST['account_type'] ?? '');

        $valid_types = ['ASSET', 'LIABILITY', 'EQUITY', 'EXPENSE', 'INCOME'];

        if ($account_code === '' || $account_name === '' || $account_type === '') {
            $error_message = "All fields are required.";
        } elseif (!in_array($account_type, $valid_types, true)) {
            $error_message = "Invalid account type selected.";
        } else {
            // Normal balance is derived from account type
            $debit_types    = ['ASSET', 'EXPENSE'];
            $normal_balance = in_array($account_type, $debit_types, true) ? 'DEBIT' : 'CREDIT';

            try {
                // Check for duplicate account code
                $check = $pdo->prepare("SELECT 1 FROM bk_accounts WHERE account_code = :code");
                $check->execute([':code' => $account_code]);

                if ($check->fetch()) {
                    $error_message = "Account code \"$account_code\" already exists.";
                } else {
                    $insert = $pdo->prepare("
                        INSERT INTO bk_accounts (account_code, account_name, account_type, normal_balance, status)
                        VALUES (:code, :name, :type, :balance, 'ACTIVE')
                    ");
                    $insert->execute([
                        ':code'    => $account_code,
                        ':name'    => $account_name,
                        ':type'    => $account_type,
                        ':balance' => $normal_balance,
                    ]);

                    $success_message = "Account \"$account_code - $account_name\" was added successfully.";
                }
            } catch (PDOException $e) {
                $error_message = "Database error: unable to save account.";
                // error_log($e->getMessage()); // uncomment to log real error
            }
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Transaction Log</title>
    <?php head(); ?>
</head>
<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<!-- Site wrapper -->
<div class="wrapper">
    <?php navbar(); ?>
    <?php sidebar_app("book-keeping"); ?>
    <div class="content-wrapper">
        <section class="content pt-4">
            <div class="container-fluid">

                <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?= htmlspecialchars($error_message) ?>
                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                </div>
                <?php endif; ?>

                <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <?= htmlspecialchars($success_message) ?>
                    <button type="button" class="close" data-dismiss="alert">&times;</button>
                </div>
                <?php endif; ?>

                <!-- Add New Account Card -->
                <div class="row justify-content-LEFT">
                    <div class="col-lg-6 col-md-8">
                        <div class="card shadow-lg border-0">
                            <div class="card-header bg-light text-dark">
                                <h6 class="mb-0 fw-normal">
                                    <i class="fas fa-plus-circle mr-2"></i> Add New Account
                                </h6>
                            </div>

                            <form method="POST" action="">
                                <div class="card-body">
                                    <input type="hidden" name="token" value="<?= $_SESSION['token']; ?>">
                                    <!-- Account Code -->
                                    <div class="form-group mb-1">
                                        <div class="input-group input-group-sm">
                                            <div class="input-group-prepend text-dark" style="min-width: 135px;">
                                                <span class="input-group-text" style="background-color:#f8f6d8; font-weight:600; border-right: 1px solid #ccc; width:100%;">Account Code</span>
                                            </div>
                                            <input type="text" class="form-control" id="input1" placeholder="e.g. 1-07-03-040" name="payee" autofocus required>
                                        </div>
                                    </div>
                                    <!-- Account Name -->
                                    <div class="form-group mb-1">
                                        <div class="input-group input-group-sm">
                                            <div class="input-group-prepend text-dark" style="min-width: 135px;">
                                                <span class="input-group-text" style="background-color:#f8f6d8; font-weight:600; border-right: 1px solid #ccc; width:100%;">Account Name</span>
                                            </div>
                                            <input type="text" class="form-control" name="account_name" placeholder="e.g. Fuel, Oil and Lubricants" required>
                                        </div>
                                    </div>
                                    <!-- Account Type -->
                                    <div class="form-group mb-1">
                                        <div class="input-group input-group-sm">
                                            <div class="input-group-prepend text-dark" style="min-width: 135px;">
                                                <span class="input-group-text" style="background-color:#f8f6d8; font-weight:600; border-right: 1px solid #ccc; width:100%;">
                                                Account Type
                                                </span>
                                            </div>
                                            <select class="form-control" name="account_type" required>
                                                <option value="" selected disabled>---Select Account Type---</option>
                                                <option value="ASSET">Asset</option>
                                                <option value="LIABILITY">Liability</option>
                                                <option value="EQUITY">Equity</option>
                                                <option value="EXPENSE">Expense</option>
                                                <option value="INCOME">Income</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <!-- /card-body -->
                                <!-- BUTTONS -->
                                <div class="card-footer bg-light text-right">
                                    <button type="submit" class="btn btn-primary btn-sm px-4" name="btnsave">
                                        <i class="fas fa-save mr-1"></i>
                                        Save
                                    </button>
                                    <button type="reset" class="btn btn-secondary btn-sm px-4">
                                        <i class="fas fa-redo mr-1"></i>
                                        Reset
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <!-- /Add New Account Card -->
                <!-- All Accounts Card -->
                <div class="row justify-content-LEFT mt-0">
                    <div class="col-lg-10 col-md-12">
                        <div class="card shadow border-0">
                            <div class="card-header bg-light">
                                <h6 class="mb-0 fw-normal">
                                    <i class="fas fa-table mr-2"></i>
                                    All Accounts
                                </h6>
                            </div>
                            <div class="card-body">          
                                <div class="table-responsive">
                                    <table id="transactionTable" class="table table-bordered table-hover table-sm mb-0 align-middle text-nowrap">
                                        <thead class="align-middle text-start" style="background-color:#f3f0df; color:#334155;">
                                            <tr>
                                                <th class="fw-bold">Code</th>
                                                <th class="fw-bold">Account Name</th>
                                                <th class="fw-bold">Type</th>
                                                <th class="fw-bold">Normal Balance</th>
                                                <th class="fw-bold">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>

                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- /All Accounts Card -->
            </div>
        </section>
        <!-- /.content -->
    </div><!-- /.content-wrapper -->
    <?php footer(); ?>
</div>
<!-- ./wrapper -->
<?php js(); ?>

<!-- DataTable AJAX wiring for All Accounts -->
<script>
$(function () {
    $('#transactionTable').DataTable({
        ajax: {
            url: 'get_accounts.php',
            dataSrc: 'data'
        },
        columns: [
            { title: 'Code' },
            { title: 'Account Name' },
            { title: 'Type' },
            { title: 'Normal Balance' },
            { title: 'Status' }
        ]
    });
});
</script>
</body>
</html>
