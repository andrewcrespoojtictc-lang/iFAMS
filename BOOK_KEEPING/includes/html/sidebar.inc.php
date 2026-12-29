<!-- Main Sidebar Container -->
  <aside class="main-sidebar sidebar-dark-warning">
    <!-- Brand Logo -->
    <a href="<?php echo ROOT; ?>index.php" class="brand-link navbar-blue-iligan2">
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
          <span class="rounded-circle shadow"><img src="<?php echo ROOT.'/assets/img/avatar5.png' ?>" class="elevation-2 profile-photo" alt="Profile Photo"></span>
        </div>
        <div class="info">
          <a href="<?php echo ROOT; ?>profile-photo.php" class="d-block <?php is_current_page("profile-photo",$current_page,'yellow-accent'); ?>" title="View/Change Profile Photo"><?php echo get_emp_fullname($empid); ?></a>
        </div>
      </div>

      <!-- Sidebar Menu -->
      <nav class="mt-2">
        <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">
          <!-- Add icons to the links using the .nav-icon class
               with font-awesome or any other icon font library -->
          <li class="nav-item">
            <a href="<?php echo ROOT; ?>index.php" class="nav-link <?php is_current_page("home",$current_page); ?>">
              <i class="nav-icon fa fa-home"></i>
              <p>
                Home
              </p>
            </a>
          </li>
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