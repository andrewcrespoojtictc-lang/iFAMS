<?php
include "../../system.php";
require_once "db.php";
require_once "flash_message.php";

$current_page    = "journal-list";
$current_section = "journal-list";

// =====================================================
// Fetch all journal entries for display
// (Simple, single-line entry format: JEV No, Date, Fund,
//  Particulars, Amount, Prepared By)
// =====================================================
$entries = [];
try {
    $stmt = $pdo->query("
        SELECT
            entry_id,
            reference_no,
            entry_date,
            description
        FROM bk_journal_entries
        ORDER BY entry_date DESC, entry_id DESC
    ");
    $entries = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    if (empty($_SESSION['flash_error'])) {
        $_SESSION['flash_error'] = "Unable to load journal entries.";
    }
    // error_log($e->getMessage());
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>Journal Entry</title>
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

                <?php render_flash_messages(); ?>

                <!-- All Journal Entries Card -->
                <div class="row justify-content-LEFT mt-0">
                    <div class="col-lg-12 col-md-12">
                        <div class="card shadow border-0">
                            <div class="card-header bg-light">
                                <h6 class="mb-0 fw-normal">
                                    <i class="fas fa-table mr-2"></i>
                                    All Journal Entries
                                </h6>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table id="journalTable" class="table table-bordered table-hover table-sm mb-0 align-middle text-nowrap">
                                        <thead class="align-middle text-start" style="background-color:#f3f0df; color:#334155;">
                                            <tr>
                                                <th class="fw-bold">Entry ID</th>
                                                <th class="fw-bold">Reference No</th>
                                                <th class="fw-bold">Entry Date</th>
                                                <th class="fw-bold">Description</th>

                                            </tr>
                                        </thead>
                                        <tbody>
                                        <?php if (empty($entries)): ?>
                                            <tr>
                                                <td colspan="7" class="text-center text-muted">No journal entries found.</td>
                                            </tr>
                                        <?php else: ?>
                                            <?php foreach ($entries as $e): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($e['entry_id']) ?></td>                                                   
                                                    <td><?= htmlspecialchars($e['reference_no']) ?></td>
                                                    <td><?= htmlspecialchars($e['entry_date']) ?></td>
                                                    <td><?= htmlspecialchars($e['description']) ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- /All Journal Entries Card -->
            </div>
        </section>
        <!-- /.content -->
    </div><!-- /.content-wrapper -->
    <?php footer(); ?>
</div>
<!-- ./wrapper -->
<?php js(); ?>

<!-- Enable search/sort/pagination on the already-rendered table -->
<!-- Requires jQuery + DataTables JS/CSS to be included via js()/head(); -->
<script>
$(function () {
    if ($.fn.DataTable) {
        $('#journalTable').DataTable({
            paging: true,
            searching: true,
            ordering: true,
            info: true
        });
    }
});
</script>
</body>
</html>
