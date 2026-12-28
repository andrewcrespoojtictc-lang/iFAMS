<?php
include "../../system.php";
require_once "db.php";
include "flash_message.php";

$current_page       = "add-payee";
$current_section    = "add-payee";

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

    /*------------------------------
        SAVE SIGNATORY
    ------------------------------*/
    if (isset($_POST['btnsave'])) {

        $stmt = $conn->prepare("
            INSERT INTO ada_payeeindividualinfo (payee, user_id, tin_no)
            VALUES (?, ?, ?)
        ");

        $stmt->execute([
            trim($_POST['payee']),
            $user_id,
            trim($_POST['tinno']),
        ]);

        $_SESSION['flash_success'] = "Saved Successfully";

        header("Location: register-payeeindividual.php");
        exit;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Add Payee - Bank Advice</title>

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
                <!-- Transaction Form -->
                <div class="row justify-content-LEFT">
                    <div class="col-lg-6 col-md-8">
                        <div class="card shadow-lg border-0">
                            <div class="card-header bg-light text-dark">
                                <h6 class="mb-0 fw-normal">
                                    <i class="fas fa-user-plus mr-2"></i>
                                    Add Payee
                                </h6>
                            </div>

                            <form method="POST" action="">
                                <div class="card-body">
                                    <?php render_flash_messages(); ?>
                                    <input type="hidden" name="token" value="<?php echo $_SESSION['token']; ?>">

                                    <!-- Payee -->
                                    <div class="form-group mb-2">
                                        <div class="input-group input-group-sm">
                                            <div class="input-group-prepend text-dark" style="min-width: 160px;">
                                                <span class="input-group-text" style="background-color:#f8f6d8; font-weight:600; border-right: 1px solid #ccc; width:100%;">Payee</span>
                                            </div>
                                            <input type="text" class="form-control" id="input1" name="payee" autofocus required>
                                        </div>
                                    </div>

                                    <!-- Tin No -->
                                    <div class="form-group mb-0">
                                        <div class="input-group input-group-sm">
                                            <div class="input-group-prepend text-dark" style="min-width: 160px;">
                                                <span class="input-group-text" style="background-color:#f8f6d8; font-weight:600; border-right: 1px solid #ccc; width:100%;">Tin No</span>
                                            </div>
                                            <input type="text" class="form-control" id="tinno" name="tinno" oninput="addDash(this)" maxlength="17" required>
                                        </div>
                                    </div>
                                </div>
                                <!-- /card-body -->

                                <!-- BUTTONS -->
                                <div class="card-footer bg-light text-right">
                                    <button class="btn btn-primary btn-sm px-4" name="btnsave">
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
            </div>
        </section>
        <!-- /.content -->
    </div><!-- /.content-wrapper -->

    <?php footer(); ?>
</div>
<!-- ./wrapper -->

<script src="../../assets/js/registerpayeebusinessEnter.js"></script>
<script src="../../assets/js/addDash.js"></script>
<?php js(); ?>

</body>
</html>