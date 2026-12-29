<?php
include "../../system.php";
#require_once "db.php";
#include "flash_message.php";

$current_page       = "home";
$current_section    = "home";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>New Transaction - Bank Advice</title>
  <?php head(); ?>

</head>

<body class="hold-transition sidebar-mini layout-navbar-fixed layout-fixed">

<!-- Site wrapper -->
<div class="wrapper">
  <?php navbar(); ?>
  <?php sidebar_app("book-keeping"); ?>
  
 <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
   <div class="content-header py-3">
    <div class="container-fluid">
        <div class="row align-items-center">

            <!-- Page Title -->
            <div class="col-md-6">
                <h2 class="font-weight-bold mb-1">
                    <i class="fas fa-chart-line text-primary mr-2"></i>
                    Dashboard
                </h2>
        
            </div>

            <!-- Breadcrumb -->
            <div class="col-md-6">
                <ol class="breadcrumb float-md-right bg-transparent mb-0">
                    <li class="breadcrumb-item">
                        <a href="#">
                            <i class="fas fa-home"></i> Home
                        </a>
                    </li>
                    <li class="breadcrumb-item active">Dashboard</li>
                </ol>
            </div>

        </div>
    </div>
</div>
    <!-- /.content-header -->
    <!-- Main content -->
    <section class="content">
      <div class="container-fluid">
        <!-- Small boxes (Stat box) -->
        <div class="row">
          <div class="col-lg-3 col-6">
            <!-- small box -->
            <div class="small-box bg-info">
              <div class="inner">
                <h3>150</h3>
                <p>Total Assets</p>
              </div>
              <div class="icon">
                <i class="ion ion-bag"></i>
              </div>
              <a href="#" class="small-box-footer">More info <i class="fas fa-arrow-circle-right"></i></a>
            </div>
          </div>
          <!-- ./col -->
          <div class="col-lg-3 col-6">
            <!-- small box -->
            <div class="small-box bg-success">
              <div class="inner">
                <h3>53<sup style="font-size: 20px"></sup></h3>
                <p>Total Liabilities</p>
              </div>
              <div class="icon">
                <i class="ion ion-stats-bars"></i>
              </div>
              <a href="#" class="small-box-footer">More info <i class="fas fa-arrow-circle-right"></i></a>
            </div>
          </div>
          <!-- ./col -->
          <div class="col-lg-3 col-6">
            <!-- small box -->
            <div class="small-box bg-warning">
              <div class="inner">
                <h3>44</h3>
                <p>Government Equity</p>
              </div>
              <div class="icon">
                <i class="ion ion-person-add"></i>
              </div>
              <a href="#" class="small-box-footer">More info <i class="fas fa-arrow-circle-right"></i></a>
            </div>
          </div>
          <!-- ./col -->
          <div class="col-lg-3 col-6">
            <!-- small box -->
            <div class="small-box bg-danger">
              <div class="inner">
                <h3>65</h3>
                <p>Total Income</p>
              </div>
              <div class="icon">
                <i class="ion ion-pie-graph"></i>
              </div>
              <a href="#" class="small-box-footer">More info <i class="fas fa-arrow-circle-right"></i></a>
            </div>
          </div>
          <!-- ./col -->
        </div>
       
  
      </div>   <!-- /.row (main row) -->
   <div class="col-lg-12">
                        <div class="card shadow border-0">
                            <div class="card-header bg-light">
                                <h6 class="mb-0 fw-normal">
                                    <i class="fas fa-history mr-2"></i>
                                    Recent Advice
                                </h6>
                            </div>  
                            <div class="card-body">
                                <form method="POST" id="searchForm" class="mb-2">
                                    <div class="d-flex justify-content-start align-items-center" style="gap: 5px;">
                                        <input type="hidden" name="token">
                                        <input type="text" name="payee" class="form-control form-control-sm" style="width:290px;" placeholder="Search Payee...">
                                        <input type="date" class="form-control form-control-sm" name="date_from"  style="width:120px;">
                                        <input type="date" class="form-control form-control-sm" name="date_to"  style="width:120px;">
                                        <button type="submit" name="btnSearch" class="btn btn-light btn-sm border shadow-sm">
                                        <i class="fas fa-search me-1"></i> Search
                                        </button>
                                    </div>
                                </form>
                                <div class="table-responsive">
                                    <table id="transactionTable" class="table table-bordered table-hover table-sm mb-0 align-left text-nowrap">
                                        <thead class="table-light align-middle text-start">
                                            <tr>

                                                <th>Bank</th>
                                                <th>Account Number</th>
                                                <th>Check No</th>                                                         
                                                <th>Payee</th>                                                                                    
                                                <th>Amount</th>                   
                                            </tr>
                                        </thead>
                                  
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

      <!-- /.container-fluid -->
    </section>
    <!-- /.content -->
  </div><!-- /.container-fluid -->
  <?php footer(); ?>
</div>
<!-- ./wrapper -->
<?php js(); ?>
</body>
</html>