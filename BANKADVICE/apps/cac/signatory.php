<?php
include "../../system.php";
require_once "db.php";
include "flash_message.php";

$current_page       = "signatory";
$current_section    = "signatory";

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

        // Make all active signatories inactive
        $conn->prepare("UPDATE ada_signatory SET status = 'Inactive' WHERE status = 'Active'")
             ->execute();

        // Insert new active signatory
        $stmt = $conn->prepare("INSERT INTO ada_signatory (name, designation, status, user_id) VALUES (?, ?, 'Active', ?)
        ");
        $stmt->execute([
            trim($_POST['name']),
            trim($_POST['designation']),
            $user_id
        ]);

        $_SESSION['flash_success'] = "Saved Successfully";
        header("Location: signatory.php");
        exit;
    }

    /*------------------------------
        UPDATE SIGNATORY DETAILS
    ------------------------------*/
    if (isset($_POST['btnupdate'])) {
        $postedId = trim((string)($_POST['signatory_id'] ?? ''));
        $id = ctype_digit($postedId) ? (int)$postedId : 0;
        $name = trim($_POST['name'] ?? '');
        $designation = trim($_POST['designation'] ?? '');

        if (!$id) {
            $_SESSION['flash_error'] = "The selected signatory could not be identified. Please reopen the Update form and try again.";
        } elseif ($name === '' || $designation === '') {
            $_SESSION['flash_error'] = "Name and designation are required.";
        } else {
            $stmt = $conn->prepare("UPDATE ada_signatory SET name = ?, designation = ? WHERE signatory_id = ?");
            $stmt->execute([$name, $designation, $id]);
            $_SESSION['flash_success'] = "Signatory updated successfully.";
        }

        header("Location: signatory.php");
        exit;
    }

    /*------------------------------
        ACTIVATE / DEACTIVATE
    ------------------------------*/
    if (isset($_POST['action'])) {

        $id = $_POST['signatory_id'];

        if ($_POST['action'] == "activate") {

            // Set all inactive first
            $conn->prepare("UPDATE ada_signatory SET status = 'Inactive'")->execute();

            // Activate selected
            $stmt = $conn->prepare("UPDATE ada_signatory SET status = 'Active' WHERE signatory_id = ?");
            $stmt->execute([$id]);

        } else {

            $stmt = $conn->prepare("UPDATE ada_signatory SET status = 'Inactive' WHERE signatory_id = ?");
            $stmt->execute([$id]);
        }

        header("Location: signatory.php");
        exit;
    }
}

/*==================================================
    FETCH DATA FOR DISPLAY
==================================================*/
$stmt = $conn->query("SELECT s.signatory_id, s.name, s.designation, s.status, u.first_name FROM ada_signatory s INNER JOIN \"user\" u ON s.user_id = u.user_id ORDER BY s.signatory_id DESC
");
$signatories = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Signatory - Bank Advice</title>
    <?php head(); ?>
    <style>
        .section-panel-card {
            border: 1px solid #c8c8c8;
            border-radius: 4px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, .2);
        }
        .card.section-panel-card > .card-header.page-section-header {
            padding-left: 15px !important;
        }

        .signatory-list-title { font-weight: 400; letter-spacing: .2px; }
        .signatory-view-btn {
            box-sizing: border-box;
            font-size: 16px;
            background-color: #f8f9fa !important;
            border: 1px solid #dddddd !important;
            color: #545B62 !important;
            transition: none;
        }
        .signatory-view-btn + .signatory-view-btn {
            margin-left: -1px;
        }
        #listSignatoriesButton,
        #addSignatoryButton {
            border-top-right-radius: 0 !important;
            border-bottom-right-radius: 0 !important;
        }
        #addSignatoryButton,
        #updateSignatoryButton {
            border-top-left-radius: 0 !important;
            border-bottom-left-radius: 0 !important;
        }
        #addSignatoryButton {
            border-left: 1px solid #dddddd !important;
            border-right: 1px solid #dddddd !important;
        }
        .signatory-view-btn:not(.active),
        .signatory-view-btn:not(.active) i {
            color: #545B62 !important;
        }
        .signatory-view-btn:hover {
            filter: brightness(0.92);
        }
        .signatory-view-btn:focus {
            filter: none;
        }
        .signatory-view-btn:focus {
            outline: 0;
            box-shadow: inset 0 0 0 2px rgba(84, 91, 98, .25) !important;
            position: relative;
            z-index: 1;
        }
        .signatory-view-btn.active,
        .signatory-view-btn.active i,
        .signatory-view-btn.active:hover,
        .signatory-view-btn.active:hover i,
        .signatory-view-btn.active:focus {
            background-color: #545B62 !important;
            border-color: #545B62 !important;
            color: #ffffff !important;
        }
        .signatory-add-table {
            margin-bottom: 0;
            max-width: 100%;
            table-layout: fixed;
            width: 550px;
        }
        .signatory-add-form {
            padding: 15px;
        }
        .signatory-add-table th,
        .signatory-add-table td {
            padding: 4px;
            vertical-align: middle;
        }
        .signatory-add-table thead th {
            background-color: #f7f4ed;
            color: #212529;
        }
        .signatory-add-table .signatory-field-label {
            background-color: #f8f6d8;
            width: 160px;
        }
        .signatory-add-table .signatory-field-label,
        .signatory-add-table .signatory-field-label label {
            font-weight: 400 !important;
        }
        .signatory-add-table .signatory-action-label {
            background-color: #f8f6d8;
        }
        .signatory-record { min-height: 70px; }
        .signatory-record + .signatory-record { border-top: 1px solid #dee2e6; }
        .signatory-record-icon { width: 40px; height: 40px; flex: 0 0 40px; }
        @media (max-width: 575.98px) {
            .signatory-record { flex-wrap: wrap; }
            .signatory-record-actions { width: 100%; margin: .5rem 0 0 52px; }
        }
    </style>
</head>
<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<!-- Site wrapper -->
<div class="wrapper">
    <?php navbar(); ?>
    <?php sidebar_app("eedmo"); ?>

    <div class="content-wrapper">
        <section class="content pt-4" style="min-height:90vh;">
            <div class="container-fluid">

                <?php render_flash_messages(); ?>

                <!-- ===================== SIGNATORY LIST ===================== -->
                <div class="row">
                    <h2 class="mb-3 ml-2" style="font-size:28px;">Signatory Directory</h2>
                    <div class="col-12">
                        <div class="card section-panel-card">
                            <div class="card-header bg-white d-flex align-items-center page-section-header">
                                <a href="signatory.php" id="listSignatoriesButton" class="btn signatory-view-btn active btn-sm px-3 mb-2 mt-2" aria-current="page">
                                    <i class="fas fa-list mr-1" aria-hidden="true"></i> List
                                </a>
                                <button type="button" id="addSignatoryButton" class="btn signatory-view-btn btn-sm px-3 mb-2 mt-2" onclick="showAddSignatoryForm()" aria-expanded="false" aria-controls="addSignatoryForm">
                                    <i class="fas fa-plus mr-1"></i> Add
                                </button>
                                <button type="button" id="updateSignatoryButton" class="btn signatory-view-btn btn-sm px-3 mb-2 mt-2" onclick="showUpdateSignatoryForm()" aria-expanded="false" aria-controls="updateSignatoryForm">
                                    <i class="fas fa-edit mr-1" aria-hidden="true"></i> Update
                                </button>
                            </div>

                            <div class="border-bottom signatory-add-form" id="addSignatoryForm" hidden>
                                <form method="POST" action="">
                                    <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'], ENT_QUOTES, 'UTF-8') ?>">
                                    <table class="table table-bordered table-sm signatory-add-table">
                                        <thead>
                                            <tr><th colspan="2" style="color: #212529;">Add Signatory</th></tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <th scope="row" class="signatory-field-label">Name <span class="text-danger">*</span></th>
                                                <td><input type="text" class="form-control form-control-sm" name="name" id="input1" required></td>
                                            </tr>
                                            <tr>
                                                <th scope="row" class="signatory-field-label">Designation <span class="text-danger">*</span></th>
                                                <td><input type="text" class="form-control form-control-sm" name="designation" id="input2" required></td>
                                            </tr>
                                            <tr>
                                                <td class="signatory-action-label"></td>
                                                <td>
                                                    <button type="reset" class="btn btn-secondary btn-sm mr-1" onclick="clearInput()">
                                                        <i class="fas fa-redo mr-1"></i> Clear
                                                    </button>
                                                    <button class="btn btn-info btn-sm" name="btnsave">
                                                        <i class="fas fa-save mr-1"></i> Save
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </form>
                            </div>

                            <div class="border-bottom signatory-add-form" id="updateSignatoryForm" hidden>
                                <form method="POST" action="">
                                    <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'], ENT_QUOTES, 'UTF-8') ?>">
                                    <table class="table table-bordered table-sm signatory-add-table">
                                        <thead>
                                            <tr><th colspan="2" style="color: #212529;">Update Signatory</th></tr>
                                        </thead>
                                        <tbody>
                                            <tr>
                                                <th scope="row" class="signatory-field-label"><label for="updateSignatorySelector">Signatory <span class="text-danger">*</span></label></th>
                                                <td>
                                                    <select class="form-control form-control-sm" name="signatory_id" id="updateSignatorySelector" required onchange="loadSignatoryForUpdate()">
                                                        <option value="">Select a signatory</option>
                                                        <?php foreach ($signatories as $row): ?>
                                                            <option value="<?= htmlspecialchars($row['signatory_id'], ENT_QUOTES, 'UTF-8') ?>"
                                                                    data-name="<?= htmlspecialchars($row['name'], ENT_QUOTES, 'UTF-8') ?>"
                                                                    data-designation="<?= htmlspecialchars($row['designation'], ENT_QUOTES, 'UTF-8') ?>">
                                                                <?= htmlspecialchars($row['name'] . ' - ' . $row['designation'], ENT_QUOTES, 'UTF-8') ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th scope="row" class="signatory-field-label"><label for="updateSignatoryName">Name <span class="text-danger">*</span></label></th>
                                                <td><input type="text" class="form-control form-control-sm" name="name" id="updateSignatoryName" required></td>
                                            </tr>
                                            <tr>
                                                <th scope="row" class="signatory-field-label"><label for="updateSignatoryDesignation">Designation <span class="text-danger">*</span></label></th>
                                                <td><input type="text" class="form-control form-control-sm" name="designation" id="updateSignatoryDesignation" required></td>
                                            </tr>
                                            <tr>
                                                <td class="signatory-action-label"></td>
                                                <td>
                                                    <button type="button" class="btn btn-secondary btn-sm mr-1" onclick="clearUpdateForm()">
                                                        <i class="fas fa-redo mr-1"></i> Clear
                                                    </button>
                                                    <button class="btn btn-info btn-sm" name="btnupdate" value="1">
                                                        <i class="fas fa-save mr-1"></i> Update
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </form>
                            </div>

                            <div class="card-body p-0" id="signatoryList">
                                <?php foreach ($signatories as $row): ?>
                                    <div class="signatory-record d-flex align-items-center px-3 py-2">
                                        <div class="signatory-record-icon bg-primary rounded d-flex align-items-center justify-content-center text-white mr-3">
                                            <i class="fas fa-user"></i>
                                        </div>
                                        <div>
                                            <div class="font-weight-bold"><?= htmlspecialchars($row['name']) ?></div>
                                            <small class="text-muted"><?= htmlspecialchars($row['designation']) ?></small>
                                        </div>
                                        <div class="ml-auto d-flex align-items-center signatory-record-actions">
                                            <form method="POST" class="mb-0" onclick="event.stopPropagation()">
                                                <input type="hidden" name="token" value="<?= htmlspecialchars($_SESSION['token'], ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="signatory_id" value="<?= htmlspecialchars($row['signatory_id'], ENT_QUOTES, 'UTF-8') ?>">
                                                <?php if ($row['status'] === 'Active'): ?>
                                                    <input type="hidden" name="action" value="deactivate">
                                                    <button class="btn btn-danger btn-sm">Deactivate</button>
                                                <?php else: ?>
                                                    <input type="hidden" name="action" value="activate">
                                                    <button class="btn btn-success btn-sm">Activate</button>
                                                <?php endif; ?>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </section>
    </div>
    <?php footer(); ?>
</div>
<!-- ./wrapper -->

<script src="../../assets/js/signatory-reset.js"></script>
<script src="../../assets/js/signatory.js"></script>
<script>
    function showSignatoryView(view) {
        document.getElementById('signatoryList').hidden = view !== 'list';
        document.getElementById('addSignatoryForm').hidden = view !== 'add';
        document.getElementById('updateSignatoryForm').hidden = view !== 'update';

        document.getElementById('listSignatoriesButton').classList.toggle('active', view === 'list');
        document.getElementById('addSignatoryButton').classList.toggle('active', view === 'add');
        document.getElementById('updateSignatoryButton').classList.toggle('active', view === 'update');
        document.getElementById('addSignatoryButton').setAttribute('aria-expanded', view === 'add' ? 'true' : 'false');
        document.getElementById('updateSignatoryButton').setAttribute('aria-expanded', view === 'update' ? 'true' : 'false');
    }

    function showAddSignatoryForm() {
        showSignatoryView('add');
        document.getElementById('input1').focus();
    }

    function showUpdateSignatoryForm() {
        showSignatoryView('update');
        document.getElementById('updateSignatorySelector').focus();
    }

    function loadSignatoryForUpdate() {
        const selector = document.getElementById('updateSignatorySelector');
        const selectedOption = selector.options[selector.selectedIndex];
        document.getElementById('updateSignatoryName').value = selectedOption.dataset.name || '';
        document.getElementById('updateSignatoryDesignation').value = selectedOption.dataset.designation || '';
    }

    function clearUpdateForm() {
        document.getElementById('updateSignatorySelector').value = '';
        document.getElementById('updateSignatoryName').value = '';
        document.getElementById('updateSignatoryDesignation').value = '';
    }
</script>

<?php js(); ?>
</body>
</html>
