<!-- Main Sidebar Container -->
  <?php
    global $conn;
    $sidebarPhoto = ASSET_ROOT . 'img/avatar5.png';
    if (!empty($_SESSION['user_id'])) {
      try {
        if (!isset($conn)) {
          require_once $_SERVER['DOCUMENT_ROOT'] . ROOT . 'BANKADVICE/apps/cac/db.php';
        }
        $sidebarPhotoStmt = $conn->prepare('SELECT photo_path FROM public.user_profile_photos WHERE user_id = ?');
        $sidebarPhotoStmt->execute([$_SESSION['user_id']]);
        $savedPhotoPath = $sidebarPhotoStmt->fetchColumn();
        if ($savedPhotoPath) {
          $savedPhotoFile = $_SERVER['DOCUMENT_ROOT'] . ROOT . ltrim($savedPhotoPath, '/');
          $sidebarPhoto = ROOT . ltrim($savedPhotoPath, '/') . '?v=' . rawurlencode((string) @filemtime($savedPhotoFile));
        }
      } catch (Throwable $e) {
        // Keep the default avatar visible when photo storage is not available.
      }
    }
    $reviewerSearchQuery = !empty($_SESSION['reviewer_checknumber'])
      ? '?checknumber=' . urlencode($_SESSION['reviewer_checknumber'])
      : '';
    $approverSearchQuery = !empty($_SESSION['approver_checknumber'])
      ? '?checknumber=' . urlencode($_SESSION['approver_checknumber'])
      : '';
  ?>
  <aside class="main-sidebar sidebar-dark-warning">
    <!-- Brand Logo -->
    <a href="<?php
      $roleHome = [
        'drafter' => 'apps/cac/index.php?ref=home',
        'reviewer' => 'apps/cac/workflow-dashboard.php',
        'approver' => 'apps/cac/workflow-dashboard.php',
        'admin' => 'apps/cac/index.php?ref=home',
        'administrator' => 'apps/cac/index.php?ref=home',
      ];
      echo ROOT . ($roleHome[$_SESSION['user_role'] ?? ''] ?? 'index.php');
    ?>" class="brand-link navbar-blue-iligan2">
      <img src="<?php echo ROOT; ?>assets/img/logo-iligan.png"
           alt="LGU Iligan logo"
           class="brand-image img-circle elevation-0">
      <span class="brand-text font-weight-bold ml-3">My.ILIGAN</span>
    </a>
    <!-- Sidebar -->
    <div class="sidebar">
      <div class="user-panel mt-3 pb-3 mb-3 d-flex">
        <div class="image">
          <span class="rounded-circle shadow"><img src="<?php echo htmlspecialchars($sidebarPhoto, ENT_QUOTES, 'UTF-8'); ?>" class="elevation-2 profile-photo" alt="Profile Photo"></span>
        </div>
        <div class="info"><a href="<?php echo ROOT; ?>profile-photo.php" class="d-block sidebar-user-name <?php is_current_page('profile-photo', $current_page, 'yellow-accent'); ?>" title="View/Change Profile Photo"><?php echo htmlspecialchars(get_emp_fullname($empid), ENT_QUOTES, 'UTF-8'); ?></a></div>
      </div>
      <!-- Sidebar Menu -->
      <nav class="mt-2">
        <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">
          <li class="nav-header text-center bg-app-title mb-3"><strong>Bank Advice System</strong></li>
          <?php if (in_array($_SESSION['user_role'] ?? '', ['drafter', 'admin', 'administrator'], true)): ?>
            <li class="nav-item">
              <a href="<?php echo ROOT; ?>apps/cac/index.php?ref=home" class="nav-link <?php is_current_page("home",$current_page); ?>">
                <i class="nav-icon fas fa-tachometer-alt"></i>
                <p>Dashboard</p>
              </a>
            </li>
              <li class="nav-item">
                <a href="<?php echo ROOT; ?>apps/cac/transaction-new.php" class="nav-link <?php is_current_page("transaction-new",$current_page); ?>" title="New Transaction">
                  <i class="nav-icon fas fa-university"></i>
                  <p>
                    Bank Advice
                  </p>
                </a>
              </li>
            <li class="nav-item">
              <a href="<?php echo ROOT; ?>apps/cac/bankaccount-add.php" class="nav-link <?php is_current_page("bank-account-management",$current_page); ?>" title="Bank Account Management">
                <i class="nav-icon fas fa-book-open"></i>
                <p>
                  Account Setup
                </p>
              </a>
            </li>
            <li class="nav-item">
              <a href="<?php echo ROOT; ?>apps/cac/signatory.php" class="nav-link <?php is_current_page("signatory",$current_page); ?>" title="Signatory">
                <i class="nav-icon fas fa-signature"></i>
                <p>
                  Signatory
                </p>
              </a>
            </li>
          <?php elseif (($_SESSION['user_role'] ?? '') === 'reviewer'): ?>
            <li class="nav-item">
              <a href="<?php echo ROOT; ?>apps/cac/workflow-dashboard.php" class="nav-link <?php is_current_page("workflow-dashboard",$current_page); ?>" title="Dashboard">
                <i class="nav-icon fas fa-tachometer-alt"></i>
                <p>Dashboard</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="<?php echo ROOT; ?>apps/cac/reviewer-transactions.php<?= htmlspecialchars($reviewerSearchQuery, ENT_QUOTES, 'UTF-8') ?>" class="nav-link <?php is_current_page("transaction-processing-reviewer",$current_page); ?>" title="Transaction Processing">
                <i class="nav-icon fas fa-spinner"></i>
                <p>Transaction Processing</p>
              </a>
            </li>
          <?php elseif (($_SESSION['user_role'] ?? '') === 'approver'): ?>
            <li class="nav-item">
              <a href="<?php echo ROOT; ?>apps/cac/workflow-dashboard.php" class="nav-link <?php is_current_page("workflow-dashboard",$current_page); ?>" title="Dashboard">
                <i class="nav-icon fas fa-tachometer-alt"></i>
                <p>Dashboard</p>
              </a>
            </li>
            <li class="nav-item">
              <a href="<?php echo ROOT; ?>apps/cac/approver-transactions.php<?= htmlspecialchars($approverSearchQuery, ENT_QUOTES, 'UTF-8') ?>" class="nav-link <?php is_current_page("transaction-processing-approver",$current_page); ?>" title="Transaction Processing">
                <i class="nav-icon fas fa-spinner"></i>
                <p>Transaction Processing</p>
              </a>
            </li>
          <?php endif; ?>
            <li class="nav-item">
              <a href="<?php echo ROOT; ?>logout.php" class="nav-link <?php is_current_page("logout",$current_page); ?>" title="Logout">
                <i class="nav-icon fas fa-sign-out-alt"></i>
                <p>
                  Logout
                </p>
              </a>
            </li>                               
        </ul>
      </nav>
      <!-- /.sidebar-menu -->
    </div>
    <!-- /.sidebar -->
  </aside>
