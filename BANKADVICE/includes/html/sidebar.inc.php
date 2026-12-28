<!-- Main Sidebar Container -->
  <?php
    global $conn;
    $sidebarPhoto = ASSET_ROOT . 'img/avatar5.png';
    if (!empty($_SESSION['user_id'])) {
      try {
        require_once $_SERVER['DOCUMENT_ROOT'] . ROOT . 'BANKADVICE/apps/cac/db.php';
        $sidebarPhotoStmt = $conn->prepare('SELECT photo_path FROM public.user_profile_photos WHERE user_id = ?');
        $sidebarPhotoStmt->execute([$_SESSION['user_id']]);
        $savedPhotoPath = $sidebarPhotoStmt->fetchColumn();
        if ($savedPhotoPath) {
          $sidebarPhoto = ROOT . ltrim($savedPhotoPath, '/') . '?v=' . rawurlencode((string) @filemtime($_SERVER['DOCUMENT_ROOT'] . ROOT . ltrim($savedPhotoPath, '/')));
        }
      } catch (Throwable $e) {
        // Keep the default avatar visible when photo storage is not available.
      }
    }
  ?>
  <aside class="main-sidebar sidebar-dark-warning">
    <style>
      .nav-item > .nav-link .sidebar-user-angle {
        transform: rotate(0deg) !important;
        transition: transform .16s ease-out !important;
      }
      .nav-item.menu-open > .nav-link .sidebar-user-angle {
        transform: rotate(90deg) !important;
      }
      .sidebar-dark-warning .nav-sidebar .nav-item.menu-open > .nav-treeview,
      .sidebar-dark-warning .nav-sidebar .nav-item > .nav-treeview {
        transition-duration: .16s !important;
        transition-timing-function: ease-out !important;
      }
    </style>
    <!-- Brand Logo -->
    <a href="<?php echo ROOT; ?>home.php" class="brand-link navbar-blue-iligan2">
      <img src="<?php echo ROOT; ?>assets/img/logo-iligan.png"
           alt="LGU Iligan logo"
           class="brand-image img-circle elevation-0">
      <span class="brand-text font-weight-bold ml-3">My.ILIGAN</span>
    </a>
    <!-- Sidebar -->
    <div class="sidebar">
      <!-- Sidebar user (optional) -->
      <div class="user-panel mt-3 pb-3 mb-3 d-flex">
        <div class="image">
          <span class="rounded-circle shadow"><img src="<?php echo htmlspecialchars($sidebarPhoto, ENT_QUOTES, 'UTF-8'); ?>" class="elevation-2 profile-photo" alt="Profile Photo"></span>
        </div>
        <div class="info">
          <a href="<?php echo ROOT; ?>profile-photo.php" class="d-block sidebar-user-name <?php is_current_page("profile-photo",$current_page,'yellow-accent'); ?>" title="View/Change Profile Photo"><?php echo get_emp_fullname($empid); ?></a>
        </div>
      </div>
      <!-- Sidebar Menu -->
      <nav class="mt-2">
        <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">
          <!-- Add icons to the links using the .nav-icon class
               with font-awesome or any other icon font library -->
          <li class="nav-item">
            <a href="<?php echo ROOT; ?>home.php" class="nav-link <?php is_current_page("home",$current_page); ?>">
              <i class="nav-icon fa fa-home"></i>
              <p>
                Home
              </p>
            </a>
          </li>
          <?php if (in_array(strtolower($_SESSION['user_role'] ?? ''), ['admin', 'administrator'], true)): ?>
            <li class="nav-item">
              <a href="<?php echo ROOT; ?>users.php" class="nav-link <?php is_current_page('users', $current_page); ?>" title="User">
                <i class="nav-icon fas fa-user"></i>
                <p>User</p>
              </a>
            </li>
          <?php endif; ?>
          <?php if (!in_array(strtolower($_SESSION['user_role'] ?? ''), ['admin', 'administrator'], true)): ?>
            <li class="nav-item">
              <a href="<?php echo ROOT; ?>account-password.php" class="nav-link <?php is_current_page('account-password', $current_page); ?>" title="Change Password">
                <i class="nav-icon fas fa-cog"></i>
                <p>Settings</p>
              </a>
            </li>
          <?php endif; ?>
          <li class="nav-item">
            <a href="<?php echo ROOT; ?>logout.php" class="nav-link">
              <i class="nav-icon fa fa-sign-out-alt"></i>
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
