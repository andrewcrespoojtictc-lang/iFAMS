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
  ?>
  <aside class="main-sidebar sidebar-dark-warning">
    <!-- Brand Logo -->
    <a href="<?php echo ROOT; ?>home.php" class="brand-link navbar-blue-iligan2">
      <img src="<?php echo ASSET_ROOT; ?>img/logo-iligan.png"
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
        <div class="info"><a href="<?php echo ROOT; ?>profile-photo.php" class="d-block sidebar-user-name <?php is_current_page("profile-photo",$current_page,'yellow-accent'); ?>" title="View/Change Profile Photo"><?php echo htmlspecialchars(get_emp_fullname($empid), ENT_QUOTES, 'UTF-8'); ?></a></div>
      </div>

      <!-- Sidebar Menu -->
      <nav class="mt-2">
        <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">
          <li class="nav-header text-center bg-app-title mb-3"><strong>Book Keeping</strong></li>
          <li class="nav-item">
            <a href="<?php echo ROOT; ?>BOOK_KEEPING/apps/book_keeping/dashboard.php" class="nav-link <?php is_current_page("home",$current_page); ?>">
              <i class="nav-icon fas fa-tachometer-alt"></i>
              <p>Dashboard</p>
            </a>
          </li>
          <li class="nav-item">
            <a href="<?php echo ROOT; ?>BOOK_KEEPING/apps/book_keeping/accounts.php" class="nav-link <?php is_current_page("accounts",$current_page); ?>">
              <i class="nav-icon fas fa-book-open"></i>
              <p>Chart of Accounts</p>
            </a>
          </li>
          <li class="nav-item">
            <a href="<?php echo ROOT; ?>BOOK_KEEPING/apps/book_keeping/journal_entry.php" class="nav-link <?php is_current_page("journal-entry",$current_page); ?>" title="New Journal Entry">
              <i class="nav-icon fas fa-plus-circle"></i>
              <p>New Journal Entry</p>
            </a>
          </li>
          <li class="nav-item">
            <a href="<?php echo ROOT; ?>BOOK_KEEPING/apps/book_keeping/journal_list.php" class="nav-link <?php is_current_page("journal-list",$current_page); ?>" title="Journal Entries">
              <i class="nav-icon fas fa-balance-scale"></i>
              <p>Journal Entries</p>
            </a>
          </li>
          <li class="nav-item">
            <a href="<?php echo ROOT; ?>BOOK_KEEPING/apps/book_keeping/reports.php" class="nav-link <?php is_current_page("reports",$current_page); ?>" title="Reports">
              <i class="nav-icon fas fa-chart-bar"></i>
              <p>Reports</p>
            </a>
          </li>
          <li class="nav-item">
            <a href="<?php echo ROOT; ?>logout.php" class="nav-link <?php is_current_page("logout",$current_page); ?>" title="Logout">
              <i class="nav-icon fas fa-sign-out-alt"></i>
              <p>Logout</p>
            </a>
          </li>
        </ul>
      </nav>
      <!-- /.sidebar-menu -->
    </div>
    <!-- /.sidebar -->
  </aside>
