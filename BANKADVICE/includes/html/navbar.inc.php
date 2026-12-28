<!-- Navbar -->
  <nav class="main-header navbar navbar-expand navbar-dark navbar-blue-iligan">
    <!-- Left navbar links -->
    <ul class="navbar-nav">
      <li class="nav-item">
        <a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars"></i></a>
      </li>
      <li class="nav-item d-xl-none d-lg-none d-xs-inline-block">
        <a href="<?php echo ROOT; ?>home.php" class="nav-link nav-link-brand2 <?php is_current_page("home",$current_page); ?>"><img width="33" src="<?php echo ROOT; ?>assets/img/logo-iligan.png" alt="LGU Iligan logo" class="brand-image2 img-circle elevation-0"> <strong class="font-weight-bold">My.ILIGAN</strong></a>
      </li>
      <li class="nav-item d-none d-md-inline-block">
        <a href="<?php echo ROOT; ?>home.php" class="nav-link <?php is_current_page("home",$current_page); ?>">Home</a>
      </li>
    </ul>
    <!-- Right navbar links -->
    <ul class="navbar-nav ml-auto">
      <!--
      <li class="nav-item dropdown">
        <a class="nav-link" data-toggle="dropdown" href="#">
          <i class="far fa-bell"></i>
          <span class="badge badge-warning navbar-badge">15</span>
        </a>
        <div class="dropdown-menu dropdown-menu-lg dropdown-menu-right">
          <span class="dropdown-item dropdown-header">15 Notifications</span>
          <div class="dropdown-divider"></div>
          <a href="#" class="dropdown-item">
            <i class="fas fa-envelope mr-2"></i> 4 new messages
            <span class="float-right text-muted text-sm">3 mins</span>
          </a>
          <div class="dropdown-divider"></div>
          <a href="#" class="dropdown-item">
            <i class="fas fa-users mr-2"></i> 8 friend requests
            <span class="float-right text-muted text-sm">12 hours</span>
          </a>
          <div class="dropdown-divider"></div>
          <a href="#" class="dropdown-item">
            <i class="fas fa-file mr-2"></i> 3 new reports
            <span class="float-right text-muted text-sm">2 days</span>
          </a>
          <div class="dropdown-divider"></div>
          <a href="#" class="dropdown-item dropdown-footer">See All Notifications</a>
        </div>
      </li>
      -->
      <li class="nav-item d-none d-lg-inline-block">
        <a href="<?php echo ROOT; ?>logout.php" class="nav-link"><i class="fa fa-sign-out-alt"></i> Logout</a>
      </li>
    </ul>
  </nav>
  <!-- /.navbar -->