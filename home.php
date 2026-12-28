<?php
require_once __DIR__ . '/system.php';

$moduleAccessMessage = '';
$requestedModule = strtolower(trim((string) ($_GET['module'] ?? '')));
if (in_array($requestedModule, ['bank-advice', 'book-keeping'], true)) {
  if (has_module_access($requestedModule)) {
    $moduleDestination = $requestedModule === 'book-keeping'
      ? 'BOOK_KEEPING/apps/book_keeping/accounts.php'
      : 'apps/cac/index.php?ref=home';
    header('Location: ' . ROOT . $moduleDestination);
    exit;
  }
  $moduleAccessMessage = module_access_denied_message();
} elseif (in_array(strtolower(trim((string) ($_GET['access_denied'] ?? ''))), ['bank-advice', 'book-keeping'], true)) {
  $moduleAccessMessage = module_access_denied_message();
}

# Define variables
$current_page       = "home";
$current_section    = "home";
$time_period        = "";
$user_firstname     = "";

?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title>My.ILIGAN | Home</title>
  <?php head(); ?>
</head>
<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">
<!-- Site wrapper -->
<div class="wrapper">
  <?php navbar(); ?>
  <?php sidebar(); ?>
  
  <!-- Content Wrapper. Contains page content -->
  <div id="background" class="content-wrapper" style="background-color: #E8E8E8;">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>
              <?php
                if($user_firstname != "") echo "Good $time_period, ".$user_firstname."!";
                ?>
            </h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>
    <!-- Main content -->
   <section class="content">
      <div class="container-fluid">
        <?php if ($moduleAccessMessage !== ''): ?>
          <div id="module-access-denied-message"
               class="alert alert-danger alert-dismissible fade show"
               role="alert"
               style="position:fixed;top:65px;left:50%;transform:translateX(-50%);width:calc(100% - 40px);max-width:900px;z-index:1040;margin:0;font-family:'Poppins',sans-serif;background-color:#f8d7da;border-color:#f5c2c7;color:#842029;">
            <?= htmlspecialchars($moduleAccessMessage, ENT_QUOTES, 'UTF-8') ?>
            <button type="button" class="close" aria-label="Close" style="color:#842029;opacity:.75;" onclick="document.getElementById('module-access-denied-message').remove();">
              <span aria-hidden="true">&times;</span>
            </button>
          </div>
        <?php endif; ?>
        <div class="row">
          <div class="col-12">
            <div class="box">
            <div class="box-header with-border">
              <i class="fa fa-th-large"></i> <h3 class="box-title">App Modules</h3>
            </div>
          <div class="box-body">
            <a href="home.php?module=bank-advice" class="btn btn-app system-app-tile" title="Bank Advice"><i class="fa fa-university"></i> Bank Advice</a>
            <a href="home.php?module=book-keeping" class="btn btn-app system-app-tile" title="Book Keeping"><i class="fa fa-book"></i> Book Keeping</a>
          </div>
          </div>
          </div>
        </div>
      </div>
    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
</div>
<!-- ./wrapper -->

<?php js(); ?>
</body>
</html>
