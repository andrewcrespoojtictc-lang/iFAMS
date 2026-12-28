<?php
# Author       : Rex S. Sacayan
# Date created : March 31, 2021
# Date modified: April 1, 2021
# Description  : UI related functions

function head($app_name="")
{
	$bgcolor = "";
	if($app_name == ""){ include $_SERVER['DOCUMENT_ROOT'].ROOT.'/shared/layout/head.inc.php'; }
	else{
		if(file_exists($_SERVER['DOCUMENT_ROOT'].ROOT.'shared/layout/head-'.$app_name.'.inc.php')){
			include $_SERVER['DOCUMENT_ROOT'].ROOT.'shared/layout/head-'.$app_name.'.inc.php';
		}	
	}
}

function sidebar()
{
	global $current_section;
	global $current_page;
	global $empid;
	include $_SERVER['DOCUMENT_ROOT'].ROOT.'shared/layout/sidebar.inc.php';
}

function sidebar_app($name="")
{
	global $current_section;
	global $current_page;
	global $empid;
	$sidebarPath = $_SERVER['DOCUMENT_ROOT'] . ROOT . 'shared/layout/sidebar-' . $name . '.inc.php';
	if (!file_exists($sidebarPath) && $name === 'book-keeping') {
		$sidebarPath = $_SERVER['DOCUMENT_ROOT'] . ROOT . 'shared/layout/sidebar-book-keeping.inc.php';
	}
	if (file_exists($sidebarPath)) {
		include $sidebarPath;
	}	
}

function navbar()
{
	global $current_page;
	include $_SERVER['DOCUMENT_ROOT'].ROOT.'shared/layout/navbar.inc.php';
}

function footer()
{
	include $_SERVER['DOCUMENT_ROOT'].ROOT.'shared/layout/footer.inc.php';
}

function js($app_name="")
{
	if($app_name == ""){ include $_SERVER['DOCUMENT_ROOT'].ROOT.'shared/layout/js.inc.php'; }
	else{
		if(file_exists($_SERVER['DOCUMENT_ROOT'].ROOT.'shared/layout/js-'.$app_name.'.inc.php')){
			include $_SERVER['DOCUMENT_ROOT'].ROOT.'shared/layout/js-'.$app_name.'.inc.php';
		}
	}
}

function is_current_page($page="home",$current_page="",$class='active')
{
	if($page == $current_page) {
		echo $class;
	}
}

function is_current_section($section="home",$current_section="",$class='menu-open')
{
	if($section == $current_section) {
		echo $class;
	}
}

function get_time_period()
{
	$time_period = "";
	$numeric_date = date("G");

	if ($numeric_date >= 0 && $numeric_date <= 11){
	  $time_period = "morning"; 
	}  
	elseif ($numeric_date >= 12 && $numeric_date <= 17){
	  $time_period = "afternoon"; 
	}
	elseif ($numeric_date >= 18 && $numeric_date <= 23){
	  $time_period = "evening"; 
	}
	return $time_period;
}

function get_random_color()
{
	$colors = ["#2E86C1","#17A589","#229954","#884EA0","#884EA0","#D68910","#D68910","#D68910","#38c172","#38a89d","#2779bd","#7886d7","#a779e9","#eb5286","#209CEE","#FF3860","#f06292","#e57373","#42a5f5","#3f51b5","#009688","#0277bd","#4caf50","#9e9d24","#827717","#689f38","#2e7d32","#ffa000","#ff6f00","#ef6c00","#f57f17","#ff9100","#ff8a65","#795548","#8d6e63","#a1887f","#9e9e9e","#616161","#6d4c41","#607d8b","#546e7a","#455a64","#37474f","#ff6e40","#d84315","#5d4037","#7b1fa2","#ad1457","#aa00ff","#3949ab","#303f9f","#1976d2","#1565c0","#5e35b1","#00838f","#bf360c","#4e342e","#e65100","#757575","#424242","#ffab00","#f57c00","#33691e","#1b5e20","#558b2f","#388e3c","0091ea","#00695c","#00796b","#00897b","#01579b","#0277bd","#6a1b9a","#d81b60","#e53935","#d32f2f","#c62828","#b71c1c","#880e4f","#4a148c","#8e24aa","#4527a0","#3949ab","#1e88e5","#0d47a1","#004d40","#558b2f"];
	return $colors[rand(0,count($colors)-1)];
}

function get_badge_class($status="")
{
	if($status == "PENDING" || $status == "ON PROCESS"){
	    return "bg-orange";
	}
	elseif($status == "CANCELLED") {
	     return "bg-red";
	}
	elseif($status == "APPROVED") {
	     return "bg-green";
	}else{
		return "";
	}
}
?>
