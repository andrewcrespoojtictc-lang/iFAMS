<!-- Navbar -->
  <nav class="main-header navbar navbar-expand navbar-dark navbar-blue-iligan">
    <!-- Left navbar links -->
    <ul class="navbar-nav">
      <li class="nav-item">
        <a class="nav-link" data-widget="pushmenu" href="#" role="button"><i class="fas fa-bars"></i></a>
      </li>
      <li class="nav-item d-xl-none d-lg-none d-xs-inline-block">
        <a href="<?php echo ROOT; ?>index.php" class="nav-link nav-link-brand2 <?php is_current_page("home",$current_page); ?>"><img width="33" src="<?php echo ROOT; ?>assets/img/logo-iligan.png" alt="LGU Iligan logo" class="brand-image2 img-circle elevation-0"> <strong class="font-weight-bold">My.ILIGAN</strong></a>
      </li>
      <li class="nav-item d-none d-md-inline-block">
        <a href="<?php echo ROOT; ?>index.php" class="nav-link <?php is_current_page("home",$current_page); ?>">Home</a>
      </li>
    </ul>
    <!-- Right navbar links -->
    <ul class="navbar-nav ml-auto">
      <li class="nav-item d-none d-lg-inline-block">
        <a href="<?php echo ROOT; ?>logout.php" class="nav-link"><i class="fa fa-sign-out-alt"></i> Logout</a>
      </li>
    </ul>
  </nav>
  <!-- /.navbar -->