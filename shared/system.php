<?php
# Author       : Rex S. Sacayan
# Description  : My.ILIGAN Bootstrap code

# CONFIGURATION
require_once __DIR__ . '/includes/session.php';
// Authenticated pages must not be restored from the browser's back/forward cache.
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
ini_set("expose_php","Off");
date_default_timezone_set('Asia/Manila');

include_once __DIR__ . '/includes/classes/timer.class.php';

PHP_Timer::start();

#include_once "includes/dbconfig.inc.php";
include_once __DIR__ . '/includes/classes/pgsql_db.class.php';
include_once __DIR__ . '/includes/classes/pagination.class.php';
include_once __DIR__ . '/includes/classes/mobile_detect.class.php';
include_once __DIR__ . '/includes/functions/my.functions.ui.php';
include_once __DIR__ . "/includes/functions/my.functions.php";

# ESTABLISH site/app ROOT path
set_approot_dir(dirname(__DIR__));
if (!defined('ASSET_ROOT')) {
  $isBookKeepingRequest = strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''), '/BOOK_KEEPING/') !== false;
  define('ASSET_ROOT', ROOT . 'assets/' . ($isBookKeepingRequest ? 'book_keeping/' : ''));
}


$detect = new Mobile_Detect;

# DEFINE System vars
$isMobile 		   = 0;
$isTablet 		   = 0;
$isMobile 		   = $detect->isMobile();
$isTablet 		   = $detect->isTablet();
$empid           = "";
$uid             = "";
$deptcode        = "EEDMO";
$current_page    = "";
$current_section = "";

# DEFINE CONSTANTS
define('IS_MOBILE', $isMobile);
define('IS_TABLET', $isTablet);

# Restrict CAC pages by the role stored at login, including direct URL requests.
$cacPage = strpos(str_replace('\\', '/', $_SERVER['SCRIPT_NAME']), '/apps/cac/') !== false;
$requestPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
if ($requestPage !== 'index.php' && $requestPage !== 'logout.php' && empty($_SESSION['user_id'])) {
  header('Location: ' . ROOT . 'index.php');
  exit;
}

if ($cacPage) {
  // Apply the CAC inactivity timeout to every CAC route, including print pages.
  require_once dirname(__DIR__) . '/BANKADVICE/apps/cac/auth.php';

  $bankAdviceRole = get_user_module_role($_SESSION['user_id'] ?? 0, 'bank-advice');
  if ($bankAdviceRole === null) {
    header('Location: ' . ROOT . 'home.php?access_denied=bank-advice');
    exit;
  }
  $_SESSION['user_role'] = $bankAdviceRole;

  $role = strtolower($_SESSION['user_role'] ?? '');
  $roleDestinations = [
    'drafter' => 'apps/cac/index.php?ref=home',
    'reviewer' => 'apps/cac/workflow-dashboard.php',
    'approver' => 'apps/cac/workflow-dashboard.php',
    'admin' => 'apps/cac/index.php?ref=home',
    'administrator' => 'apps/cac/index.php?ref=home',
  ];

  if (!isset($_SESSION['user_id']) || !isset($roleDestinations[$role])) {
    header("Location: " . ROOT . "index.php");
    exit;
  }

  $page = basename($_SERVER['SCRIPT_NAME']);
  $sharedPrintPages = [
    'print-2307.php',
    'print-batch.php',
    'print-history.php',
    'print-record.php',
    'transactionnew-history.php',
  ];
  $rolePages = [
    'drafter' => [
      'index.php',
      'transaction-new.php',
      'transactionnew-record.php',
      'bankaccount-add.php',
      'signatory.php',
      'register-payeeindividual.php',
      'register-payeebusiness.php',
    ],
    'reviewer' => ['workflow-dashboard.php', 'reviewer-transactions.php'],
    'approver' => ['workflow-dashboard.php', 'approver-transactions.php'],
  ];
  $rolePages['administrator'] = array_merge(
    $rolePages['drafter'],
    $rolePages['reviewer'],
    $rolePages['approver'],
    ['users.php']
  );
  $rolePages['admin'] = $rolePages['administrator'];

  if (!in_array($page, $rolePages[$role], true) && !in_array($page, $sharedPrintPages, true)) {
    header("Location: " . ROOT . $roleDestinations[$role]);
    exit;
  }
}

# Extract user empid, username, deptcode
if(isset($_SESSION['user_id']) && $_SESSION['user_id'] != ""){ $empid = $_SESSION['user_id']; }
if(isset($_SESSION['username']) && $_SESSION['username'] != ""){ $uid = clean_input($_SESSION['username']); }
if(isset($_SESSION['deptcode']) && $_SESSION['deptcode'] != ""){ $deptcode = clean_input($_SESSION['deptcode']); }
if($uid != "") $_SESSION['my_uid'] = $uid;

# BG Image count
$morning_bg_count   = 1171;
$afternoon_bg_count = 1130;
$evening_bg_count   = 707;
