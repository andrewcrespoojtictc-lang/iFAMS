<?php
include "../../system.php";
require_once "db.php";
require_once "flash_message.php";

$current_page       = "accounts";
$current_section    = "accounts";

// =====================================================
// Handle Add Account submission
// =====================================================
// NOTE: adjust "$pdo" below to whatever your system.php actually exposes
// (e.g. $conn, $db, $pdo). This assumes a PDO connection object.

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['btnsave'])) {

    // basic CSRF/token check - adjust to match your system.php implementation
    if (!isset($_POST['token']) || $_POST['token'] !== ($_SESSION['token'] ?? '')) {
        $_SESSION['flash_error'] = "Invalid session token. Please reload the page and try again.";
    } else {
        $account_code  = trim($_POST['payee'] ?? '');
        $account_name  = trim($_POST['account_name'] ?? '');
        $account_type  = trim($_POST['account_type'] ?? '');
        $parent_code   = trim($_POST['parent_code'] ?? ''); // "" = top-level (no parent)

        $valid_types = ['Asset', 'Liability', 'Equity', 'Expense', 'Income'];

        if ($account_code === '' || $account_name === '' || $account_type === '') {
            $_SESSION['flash_error'] = "All fields are required.";
        } elseif (!in_array($account_type, $valid_types, true)) {
            $_SESSION['flash_error'] = "Invalid account type selected.";
        } elseif ($parent_code !== '' && $parent_code === $account_code) {
            $_SESSION['flash_error'] = "An account cannot be its own parent.";
        } else {
            // Normal balance is derived from account type
            $debit_types    = ['Asset', 'Expense'];
            $normal_balance = in_array($account_type, $debit_types, true) ? 'Debit' : 'Credit';

            try {
                // Check for duplicate account code
                $check = $pdo->prepare("SELECT 1 FROM bk_accounts WHERE account_code = :code");
                $check->execute([':code' => $account_code]);

                if ($check->fetch()) {
                    $_SESSION['flash_error'] = "Account code \"$account_code\" already exists.";
                } else {
                    // If a parent was selected, make sure it actually exists
                    $parent_value = null;
                    if ($parent_code !== '') {
                        $parentCheck = $pdo->prepare("SELECT account_type FROM bk_accounts WHERE account_code = :code");
                        $parentCheck->execute([':code' => $parent_code]);
                        $parentRow = $parentCheck->fetch(PDO::FETCH_ASSOC);

                        if (!$parentRow) {
                            $_SESSION['flash_error'] = "Selected parent account does not exist.";
                        } else {
                            $parent_value = $parent_code;
                        }
                    }

                    if (empty($_SESSION['flash_error'])) {
                        $insert = $pdo->prepare("
                            INSERT INTO bk_accounts (account_code, account_name, account_type, normal_balance, status, parent_code)
                            VALUES (:code, :name, :type, :balance, 'Active', :parent)
                        ");
                        $insert->execute([
                            ':code'    => $account_code,
                            ':name'    => $account_name,
                            ':type'    => $account_type,
                            ':balance' => $normal_balance,
                            ':parent'  => $parent_value,
                        ]);

                        $_SESSION['flash_success'] = "Account \"$account_code - $account_name\" was added successfully.";
                    }
                }
            } catch (PDOException $e) {
                $_SESSION['flash_error'] = "Database error: unable to save account.";
                // error_log($e->getMessage()); // uncomment to log real error
            }
        }
    }

    // Redirect (POST/redirect/GET) so refreshing the page doesn't resubmit the form,
    // and the flash message is picked up on the next load.
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

// =====================================================
// Fetch all accounts for automatic display in the table
// =====================================================
$accounts   = [];
$byParent   = [];   // parent_code (or '' for top-level) => list of accounts
$allByCode  = [];   // account_code => account row (for the "select parent" dropdown)

try {
    $stmt = $pdo->query("
        SELECT account_code, account_name, account_type, normal_balance, status, parent_code
        FROM bk_accounts
        ORDER BY account_code ASC
    ");
    $accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($accounts as $acc) {
        $key = $acc['parent_code'] ?? '';
        $byParent[$key][] = $acc;
        $allByCode[$acc['account_code']] = $acc;
    }
} catch (PDOException $e) {
    if (empty($_SESSION['flash_error'])) {
        $_SESSION['flash_error'] = "Unable to load accounts.";
    }
    // error_log($e->getMessage());
}

// Ensure a CSRF token exists for the form
if (empty($_SESSION['token'])) {
    $_SESSION['token'] = bin2hex(random_bytes(32));
}

// -----------------------------------------------------
// Recursively render an account row + its sub-accounts
// -----------------------------------------------------
function render_account_rows(array $byParent, string $parentKey = '', int $depth = 0): void
{
    if (empty($byParent[$parentKey])) {
        return;
    }

    foreach ($byParent[$parentKey] as $acc) {
        $isSub     = $depth > 0;
        $indentPx  = $depth * 24;
        $hasKids   = !empty($byParent[$acc['account_code']]);
        // Sub-account rows start hidden; they belong to their direct parent's code,
        // and carry every ancestor code so collapsing a top-level parent hides
        // nested grandchildren too.
        $rowClasses = $isSub ? 'sub-account-row d-none' : '';
        ?>
        <tr class="<?= $rowClasses ?>"
            data-parent="<?= $isSub ? htmlspecialchars($parentKey) : '' ?>"
            data-code="<?= htmlspecialchars($acc['account_code']) ?>">
            <td>
                <span style="padding-left: <?= $indentPx ?>px; display:inline-block;">
                    <?php if ($isSub && $hasKids): ?>
                        <i class="fas fa-folder toggle-folder text-warning mr-1" style="font-size:0.85em; cursor:pointer;" data-target="<?= htmlspecialchars($acc['account_code']) ?>"></i>
                    <?php elseif ($isSub): ?>
                        <i class="fas fa-level-up-alt fa-rotate-90 text-muted mr-1" style="font-size:0.75em;"></i>
                    <?php elseif ($hasKids): ?>
                        <i class="fas fa-folder toggle-folder text-warning mr-1" style="font-size:0.85em; cursor:pointer;" data-target="<?= htmlspecialchars($acc['account_code']) ?>"></i>
                    <?php endif; ?>
                    <?= htmlspecialchars($acc['account_code']) ?>
                </span>
            </td>
            <td><?= htmlspecialchars($acc['account_name']) ?></td>
            <td><?= htmlspecialchars($acc['account_type']) ?></td>
            <td><?= htmlspecialchars($acc['normal_balance']) ?></td>
            <td>
                <?php if ($acc['status'] === 'Active'): ?>
                    <span class="badge bg-success">Active</span>
                <?php else: ?>
                    <span class="badge bg-secondary">Inactive</span>
                <?php endif; ?>
                <?php if ($isSub): ?>
                    <span class="badge bg-light text-dark border ml-1">Sub-account of <?= htmlspecialchars($parentKey) ?></span>
                <?php endif; ?>
            </td>
        </tr>
        <?php
        // Recurse into this account's sub-accounts (supports multiple levels)
        render_account_rows($byParent, $acc['account_code'], $depth + 1);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Transaction Log</title>
    <?php head(); ?>
    <style>
        .sub-account-row td { background-color: #fafaf5; }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<!-- Site wrapper -->
<div class="wrapper">
    <?php navbar(); ?>
    <?php sidebar_app("book-keeping"); ?>
    <div class="content-wrapper">
        <section class="content pt-4">
            <div class="container-fluid">

                <?php render_flash_messages(); ?>

                <!-- All Accounts Card -->
                    <h2 class="mb-1" style="font-size:28px;">
                        Chart of Accounts
                    </h2>
                <div class="row mt-0">
                    <div class="col-12">
                        <div class="card shadow border-0">
                            <div class="card-header bg-light d-flex justify-content-between align-items-center">
                                <h6 class="mb-0 fw-normal">
                                    <i class="fas fa-table mr-2"></i>
                                    All Accounts
                                </h6>
                                <button type="button" class="btn btn-primary btn-sm px-3 shadow-sm font-weight-bold ml-auto" data-toggle="modal" data-target="#addAccountModal">
                                    <i class="fas fa-plus-circle mr-1"></i> Add New Account
                                </button>                                

                            </div>
                            <div class="card-body">          
                                <div class="table-responsive">
                                    <table id="transactionTable" class="table table-bordered table-hover table-sm mb-0 align-middle text-nowrap">
                                        <thead class="align-middle text-start" style="background-color:#f3f0df; color:#334155;">
                                            <tr>
                                                <th class="fw-bold">Code</th>
                                                <th class="fw-bold">Account Name</th>
                                                <th class="fw-bold">Account Type</th>
                                                <th class="fw-bold">Normal Balance</th>
                                                <th class="fw-bold">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                        <?php if (empty($accounts)): ?>
                                            <tr>
                                                <td colspan="5" class="text-center text-muted">No accounts found.</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php render_account_rows($byParent, '', 0); ?>
                                        <?php endif; ?>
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

<!-- Add New Account Modal -->
<div class="modal fade" id="addAccountModal" tabindex="-1" role="dialog" aria-labelledby="addAccountModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form method="POST" action="">
                <div class="modal-header bg-light">
                    <h6 class="modal-title fw-normal" id="addAccountModalLabel">
                        <i class="fas fa-plus-circle mr-2"></i> Add New Account
                    </h6>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'] ?? '') ?>">
                    <!-- Account Code -->
                    <div class="form-group mb-1">
                        <div class="input-group input-group-sm">
                            <div class="input-group-prepend text-dark" style="min-width: 135px;">
                                <span class="input-group-text" style="background-color:#f8f6d8; font-weight:600; border-right: 1px solid #ccc; width:100%;">Account Code</span>
                            </div>
                            <input type="text" class="form-control" id="input1" placeholder="e.g. 1-07-03-040" name="payee" required>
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
                                <option value="Asset">Asset</option>
                                <option value="Liability">Liability</option>
                                <option value="Equity">Equity</option>
                                <option value="Expense">Expense</option>
                                <option value="Income">Income</option>
                            </select>
                        </div>
                    </div>
                    <!-- Parent Account (for sub-accounts) -->
                    <div class="form-group mb-1">
                        <div class="input-group input-group-sm">
                            <div class="input-group-prepend text-dark" style="min-width: 135px;">
                                <span class="input-group-text" style="background-color:#f8f6d8; font-weight:600; border-right: 1px solid #ccc; width:100%;">
                                Parent Account
                                </span>
                            </div>
                            <select class="form-control" name="parent_code">
                                <option value="">-- None (Top-level account) --</option>
                                <?php foreach ($accounts as $acc): ?>
                                    <option value="<?= htmlspecialchars($acc['account_code']) ?>">
                                        <?= htmlspecialchars($acc['account_code'] . ' - ' . $acc['account_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <small class="form-text text-muted ml-1">
                            Optional. Select a parent to make this a sub-account.
                        </small>
                    </div>
                </div>
                <!-- /modal-body -->
                <!-- BUTTONS -->
                <div class="modal-footer bg-light">
                    <button type="submit" class="btn btn-primary btn-sm px-4" name="btnsave">
                        <i class="fas fa-save mr-1"></i>
                        Save
                    </button>
                    <button type="reset" class="btn btn-secondary btn-sm px-4">
                        <i class="fas fa-redo mr-1"></i>
                        Reset
                    </button>
                    <button type="button" class="btn btn-light btn-sm px-4" data-dismiss="modal">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<!-- /Add New Account Modal -->

<?php js(); ?>

<!-- Enable search/sort/pagination on the already-rendered table -->
<!-- Requires jQuery + DataTables JS/CSS to be included via js()/head(); -->
<!-- If DataTables is not part of your project, you can safely remove this script block -->
<script>
$(function () {
    if ($.fn.DataTable) {
        $('#transactionTable').DataTable({
            paging: true,
            searching: true,
            ordering: true,
            info: true
        });
    }

    // Auto-open the modal again if validation failed on submit (has flash_error)
    <?php if (!empty($_SESSION['flash_error']) && $_SERVER['REQUEST_METHOD'] === 'GET'): ?>
    // (flash_error persists after redirect; open modal so user can fix the form)
    $('#addAccountModal').modal('show');
    <?php endif; ?>

    // ----------------------------------------------------
    // Collapsible sub-accounts: sub-account rows start hidden
    // (see .sub-account-row.d-none in the table markup) and only
    // appear when the parent's folder icon is clicked.
    // ----------------------------------------------------
    $('#transactionTable').on('click', '.toggle-folder', function () {
        var $icon        = $(this);
        var parentCode   = $icon.data('target');
        var $directChildren = $('#transactionTable tr[data-parent="' + parentCode + '"]');
        var isOpening    = $icon.hasClass('fa-folder');

        if (isOpening) {
            // Reveal only the direct children; grandchildren stay hidden
            // until their own folder icon is clicked.
            $directChildren.removeClass('d-none');
            $icon.removeClass('fa-folder').addClass('fa-folder-open');
        } else {
            // Closing: hide direct children AND collapse/hide any
            // descendants further down the tree.
            var toHide = $directChildren;
            var frontier = $directChildren;
            while (frontier.length) {
                var next = $();
                frontier.each(function () {
                    var code = $(this).data('code');
                    next = next.add('#transactionTable tr[data-parent="' + code + '"]');
                });
                toHide = toHide.add(next);
                frontier = next;
            }
            toHide.addClass('d-none');
            toHide.find('.toggle-folder.fa-folder-open')
                  .removeClass('fa-folder-open').addClass('fa-folder');
            $icon.removeClass('fa-folder-open').addClass('fa-folder');
        }
    });
});
</script>
</body>
</html>
<?php
// clear one-shot flash flags used above (if your flash_message.php doesn't already do this)
unset($_SESSION['flash_error'], $_SESSION['flash_success']);
