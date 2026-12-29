<!-- Main Sidebar Container -->
  <aside class="main-sidebar sidebar-dark-warning">
    <!-- Brand Logo -->
    <a href="<?php echo ROOT; ?>home.php" class="brand-link navbar-blue-iligan2">
      <img src="<?php echo ROOT; ?>assets/img/logo-iligan.png"
           alt="LGU Iligan logo"
           class="brand-image img-circle elevation-0">
      <span class="brand-text font-weight-bold ml-3">My.ILIGAN</span>
    </a>
    <!-- Sidebar -->
    <div class="sidebar">
      <div class="user-panel mt-3 pb-3 mb-3 d-flex">
        <div class="image">
          <span class="rounded-circle shadow"><img src="<?php echo ROOT.'/assets/img/avatar5.png' ?>" class="elevation-2 profile-photo" alt="Profile Photo"></span>
        </div>
        <div class="info"><a href="<?php echo ROOT; ?>profile-photo.php" class="d-block <?php is_current_page("profile-photo",$current_page,'yellow-accent'); ?>" title="View/Change Profile Photo"><?php echo get_emp_fullname($empid); ?></a></div>
      </div>

      <!-- Sidebar Menu -->
      <nav class="mt-2">
        <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">
          <!-- Add icons to the links using the .nav-icon class
               with font-awesome or any other icon font library -->
          <li class="nav-header text-center bg-app-title mb-3"><strong>Book Keeping</strong> <br><small>Financial Accounting Management System</small></li>
    
          <li class="nav-item">
  <a href="<?php echo ROOT; ?>BOOK_KEEPING/apps/book_keeping/dashboard.php" class="nav-link <?php is_current_page("home",$current_page); ?>">
    <i class="nav-icon fa fa-tachometer-alt"></i>
    <p>Dashboard</p>
  </a>
</li>
<li class="nav-item">
  <a href="<?php echo ROOT; ?>BOOK_KEEPING/apps/book_keeping/accounts.php" class="nav-link <?php is_current_page("accounts",$current_page); ?>">
    <i class="nav-icon fas fa-book"></i>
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












        </ul>
      </nav>
      <!-- /.sidebar-menu -->
    </div>
    <!-- /.sidebar -->
  </aside>
