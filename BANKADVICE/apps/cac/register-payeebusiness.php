<?php
include "../../system.php";
require_once "db.php";
include "flash_message.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$user_id = $_SESSION['user_id'];
$_SESSION['token'] ??= bin2hex(random_bytes(32));

/*==================================================
    PROCESS FORM (POST)
==================================================*/
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // CSRF check
    if (!isset($_POST['token']) || !hash_equals($_SESSION['token'], $_POST['token'])) {
        die("Invalid CSRF Token");
    }

if (isset($_POST['btnsave'])) {

    if (!empty($_POST['payee_id'])) {

        // UPDATE
        $stmt = $conn->prepare("
            UPDATE ada_payeesbusinessinfo
            SET
                payee_name = ?,
                business_address = ?,
                zip_code = ?,
                foreign_address = ?,
                type_of_registration = ?,
                proprietorship = ?,
                tin_no = ?,
                user_id = ?
            WHERE payee_id = ?
        ");

        $stmt->execute([
            trim($_POST['payee']),
            trim($_POST['businessaddress']),
            trim($_POST['zipcode']),
            trim($_POST['foreignaddress']),
            trim($_POST['typeofregistration']),
            trim($_POST['proprietorship']),
            trim($_POST['tinno']),
            $user_id,
            $_POST['payee_id']
        ]);

        $_SESSION['flash_success'] = "Updated Successfully";

    } else {

        // INSERT
        $stmt = $conn->prepare("
            INSERT INTO ada_payeesbusinessinfo
            (payee_name, business_address, zip_code, foreign_address, type_of_registration, proprietorship, tin_no, user_id)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            trim($_POST['payee']),
            trim($_POST['businessaddress']),
            trim($_POST['zipcode']),
            trim($_POST['foreignaddress']),
            trim($_POST['typeofregistration']),
            trim($_POST['proprietorship']),
            trim($_POST['tinno']),
            $user_id
        ]);

        $_SESSION['flash_success'] = "Saved Successfully";
    }

    header("Location: register-payeebusiness.php");
    exit;
}
}
$stmt = $conn->query("
    SELECT s.payee_id, s.payee_name, s.business_address, s.zip_code, s.foreign_address,
           s.type_of_registration, s.proprietorship, s.tin_no, u.first_name
    FROM ada_payeesbusinessinfo s
    INNER JOIN \"user\" u ON s.user_id = u.user_id
    ORDER BY s.payee_id DESC
");
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>My.ILIGAN | Apps &raquo; CAC</title>
    <?php head(); ?>
</head>

<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">

<!-- Site wrapper -->
<div class="wrapper">
    <?php navbar(); ?>
    <?php sidebar_app("eedmo"); ?>

    <div class="content-wrapper">
        <section class="content pt-4">
            <div class="container-fluid">

                <!-- FORM CARD -->
                <div class="row justify-content-center">
                    <div class="col-lg-10">
                        <div class="card shadow-lg border-0">
                            <div class="card-header bg-light text-dark">
                                <h6 class="mb-0 fw-normal">
                                    <i class="fas fa-user-plus mr-2"></i>
                                    Register Payee - Business
                                </h6>
                            </div>

                            <form method="POST" action="">
                                <input type="hidden" name="token" value="<?= $_SESSION['token'] ?>">
                                <div class="card-body">
                                    <div class="row">
                                        <!-- LEFT COLUMN -->
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                    <input type="hidden" class="form-control" id="payee_id" name="payee_id">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark" style="min-width: 160px;">
                                                        <span class="input-group-text" style="background-color:#eef3f9; font-weight:600; border-right: 1px solid #ccc; width:100%;">Payee</span>
                                                    </div>
                                      
                                                    <input type="text" class="form-control" id="input1" name="payee" autofocus required>
                                                </div>
                                            </div>
                                            <div class="form-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark" style="min-width: 160px;">
                                                        <span class="input-group-text" style="background-color:#eef3f9; font-weight:600; border-right: 1px solid #ccc; width:100%;">Business Address</span>
                                                    </div>
                                                    <input type="text" class="form-control" id="input2" name="businessaddress" required>
                                                </div>
                                            </div>

                                            <div class="form-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark" style="min-width: 160px;">
                                                        <span class="input-group-text" style="background-color:#eef3f9; font-weight:600; border-right: 1px solid #ccc; width:100%;">Foreign Address</span>
                                                    </div>
                                                    <input type="text" class="form-control" id="input3" name="foreignaddress" required>
                                                </div>
                                            </div>

                                            <div class="form-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark" style="min-width: 160px;">
                                                        <span class="input-group-text" style="background-color:#eef3f9; font-weight:600; border-right: 1px solid #ccc; width:100%;">Zip Code</span>
                                                    </div>
                                                    <input type="text" class="form-control" id="input4" name="zipcode" required>
                                                </div>
                                            </div>
                                        </div>
                                        <!-- /LEFT COLUMN -->

                                        <!-- RIGHT COLUMN -->
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark" style="min-width: 160px;">
                                                        <span class="input-group-text" style="background-color:#eef3f9; font-weight:600; border-right: 1px solid #ccc; width:100%;">Type of Registration</span>
                                                    </div>
                                                    <select class="form-control" id="input5" name="typeofregistration" required>
                                                        <option>VAT</option>
                                                        <option>NON-VAT</option>
                                                    </select>
                                                </div>
                                            </div>

                                            <div class="form-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark" style="min-width: 160px;">
                                                        <span class="input-group-text" style="background-color:#eef3f9; font-weight:600; border-right: 1px solid #ccc; width:100%;">Proprietorship</span>
                                                    </div>
                                                    <select class="form-control" id="input6" name="proprietorship" required>
                                                        <option>Individual</option>
                                                        <option>Corporation</option>
                                                    </select>
                                                </div>
                                            </div>

                                            <div class="form-group">
                                                <div class="input-group input-group-sm">
                                                    <div class="input-group-prepend text-dark" style="min-width:160px;">
                                                        <span class="input-group-text" style="background-color:#eef3f9;font-weight:600;border-right:1px solid #ccc;width:100%;">Tin No</span>
                                                    </div>
                                                    <input type="text" class="form-control" id="tinno" name="tinno" oninput="addDash(this)" maxlength="17" required>
                                                </div>
                                            </div>
                                        </div>
                                        <!-- /RIGHT COLUMN -->

                                    </div>
                                </div>
                                <!-- /card-body -->

                                <!-- BUTTONS -->
                                <div class="card-footer bg-light text-right">
                                    <button class="btn btn-primary btn-sm px-4" name="btnsave" id="btnsave">
                                        <i class="fas fa-save mr-1"></i>
                                        Save / Update
                                    </button>

                                    <button type="reset" class="btn btn-secondary btn-sm px-4" onclick="clearInput()">
                                        <i class="fas fa-redo mr-1"></i>
                                        Reset
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <!-- /FORM CARD -->

                <!-- DATATABLE CARD -->
                <div class="row justify-content-center mt-4">
                    <div class="col-lg-10">
                        <div class="card shadow border-0">
                            <div class="card-header bg-light">
                                <h6 class="mb-0 fw-normal">
                                    <i class="fas fa-table mr-2"></i>
                                    Payee List
                                </h6>
                            </div>
                            <div class="card-body">

                                <div class="mb-2 text-end">
                                    <input type="text" id="searchPayee" class="form-control form-control-sm w-auto d-inline-block" placeholder="Search...">
                                </div>

                                <div class="table-responsive">
                                    <table id="transactionTable" class="table table-bordered table-striped table-hover table-sm mb-0">
                                        <thead class="bg-light">
                                            <tr>
                                                <th>Payee ID</th>
                                                <th>Payee</th>
                                                <th>Business Address</th>
                                                <th>Zip Code</th>
                                                <th>Foreign Address</th>
                                                <th>Type of Registration</th>
                                                <th>Proprietorship</th>
                                                <th>Tin No</th>
                                                <th>Created By</th>
                                                <th width="120">Action</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if ($stmt->rowCount() === 0): ?>
                                                <tr>
                                                    <td colspan="10" class="text-center text-muted">No payees found.</td>
                                                </tr>
                                            <?php else: ?>
                                                <?php while ($row = $stmt->fetch(PDO::FETCH_ASSOC)): ?>
                                                    <tr>
                                                        <td><?= htmlspecialchars($row['payee_id']) ?></td>
                                                        <td><?= htmlspecialchars($row['payee_name']) ?></td>
                                                        <td><?= htmlspecialchars($row['business_address']) ?></td>
                                                        <td><?= htmlspecialchars($row['zip_code']) ?></td>
                                                        <td><?= htmlspecialchars($row['foreign_address']) ?></td>
                                                        <td><?= htmlspecialchars($row['type_of_registration']) ?></td>
                                                        <td><?= htmlspecialchars($row['proprietorship']) ?></td>
                                                        <td><?= htmlspecialchars($row['tin_no']) ?></td>
                                                        <td><?= htmlspecialchars($row['first_name']) ?></td>
                                                        <td>
                                                            <button
                                                                 type="button"
                                                                 class="btn btn-sm btn-danger"
                                                                 data-payee-id="<?= htmlspecialchars($row['payee_id'], ENT_QUOTES) ?>"
                                                                 data-payee-name="<?= htmlspecialchars($row['payee_name'], ENT_QUOTES) ?>"
                                                                 data-business-address="<?= htmlspecialchars($row['business_address'], ENT_QUOTES) ?>"
                                                                 data-foreign-address="<?= htmlspecialchars($row['foreign_address'], ENT_QUOTES) ?>"
                                                                 data-zip-code="<?= htmlspecialchars($row['zip_code'], ENT_QUOTES) ?>"
                                                                 data-type-of-registration="<?= htmlspecialchars($row['type_of_registration'], ENT_QUOTES) ?>"
                                                                 data-proprietorship="<?= htmlspecialchars($row['proprietorship'], ENT_QUOTES) ?>"
                                                                 data-tin-no="<?= htmlspecialchars($row['tin_no'], ENT_QUOTES) ?>"
                                                                onclick="editData(this)">
                                                                <i class="fa fa-pencil"></i> Edit
                                                            </button>
                                                        </td>
                                                    </tr>
                                                <?php endwhile; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- /DATATABLE CARD -->

            </div>
        </section>
        <!-- /.content -->
    </div>
    <!-- /.content-wrapper -->
    <?php footer(); ?>
</div>
<!-- ./wrapper -->
<script src="../../assets/js/registerpayeebusiness-reset.js"></script>
<script src="../../assets/js/editData.js"></script>
<script src="../../assets/js/registerpayeebusinessEnter.js"></script>
<script src="../../assets/js/addDash.js"></script>
<script src="../../assets/js/registerpayeebusiness-search.js"></script>
<?php js(); ?>

</body>
</html>
