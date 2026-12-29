<?php
# Author        : Rex S. Sacayan
# Date created  : December 05, 2023 
# Date modified : December 05, 2023

# DUMMY FUNCTIONS
function get_emp_fullname($empid,$option=0)
{
	return $_SESSION['fullname'];
}

function is_admin()
{
	return 1;
}

function is_app_user($id,$cache=1)
# Description  : Check if employee has authority to use any app with id provided
{
	return 1;
}

function is_app_module_user($id,$modulename="")
# Date created  : January 30, 2023 
# Date modified : January 30, 2023
{
	return 1;					      
}

function is_app_admin($id)
{
	return 1;
}
# END DUMMY FUNCTIONS

# AUTH
# BEGIN: Login Module / Accounts
function is_logon()
{
	return (isset($_SESSION['authenticated']) && $_SESSION['authenticated'] && isset($_SESSION['username']) && $_SESSION['username'] != "" && isset($_SESSION['empid']) && $_SESSION['empid'] != ""
        && isset($_SESSION['deptcode']) && $_SESSION['deptcode'] != "");
}

function login($username, $password)
# Algorithm    : hash("sha256", sha1("pass").SALT)
{
	$_SESSION['username']      = "vanmichael.ranque";
    $_SESSION['empid']         = "2842";
    $_SESSION['deptcode']      = "EEDMO";
    $_SESSION['authenticated'] = true;

    return 1;
}

function has_app_module_access($id, $moduleid=0, $cache=0, $wildcard=0)
# Date created  : March 31, 2021 
# Date modified : January 24, 2023
{
	return 1;
}
# END AUTH

# BEGIN: DATE FUNCTIONS
function my_format_date($datum,$format="F j, Y",$multiple_dates=0, $separator=",")
{
	$dates = [];
	$datums = [];

	if($datum == "") return "N/A";
	if($multiple_dates){
		$dates = explode($separator, $datum);
		foreach ($dates as $key => $value) {
			$datums[] = date($format, strtotime($value));
		}
		return $datums;
	}
	else{
		$date = strtotime($datum); 
		return date($format, $date);
	}
}

function is_valid_date($date)
{
  //match the format of the date
  if (preg_match ("/^([0-9]{2})-([0-9]{2})-([0-9]{4})$/", $date, $parts))
  {
    //check weather the date is valid of not
	if(checkdate($parts[1],$parts[2],$parts[3]))
	  return true;
	else
	 return false;
  }
  else
    return false;
}

function days_between($dt1, $dt2) {
    return date_diff(
        date_create($dt2),  
        date_create($dt1)
    )->format('%a');
}

function months_between($dt1, $dt2) {
    return date_diff(
        date_create($dt2),  
        date_create($dt1)
    )->format('%m');
}

function get_date_text($month)
{
	return date("F", strtotime(date("Y")."-".$month."-01"));
}

function get_monthname($no)
# Date created : June 29, 2018
# Date modified: June 29, 2018
{
	return date("F", mktime(0, 0, 0, $no, 10));
}
/* END DATE RELATED FUNCTIONS */

# UTILITIES
function containsWord($str, $word)
{
    return !!preg_match('#\\b' . preg_quote($word, '#') . '\\b#i', $str);
}

function my_get_memory_usage() 
{ 
	$size = memory_get_usage();
    $unit = array('b','kb','mb','gb','tb','pb');
    return @round($size/pow(1024,($i=floor(log($size,1024)))),2).' '.$unit[$i];
} 

# INPUT SANITIZATION / UTILITIES
function sanitize_sqlvar($val)
# Date created: March 21, 2012
# Date modified: March 21, 2012
# Description : Sanitize query input
{
	$val = str_replace("'","''",trim($val));
	$val = str_replace('"','\"',$val);
	
	return $val;
}

# Source: http://css-tricks.com/snippets/php/sanitize-database-inputs/
function clean_input($input,$escape_single_qoute=1)
{
  $search = array(
    '@<script[^>]*?>.*?</script>@si',   // Strip out javascript
    '@<[\/\!]*?[^<>]*?>@si',            // Strip out HTML tags
    '@<style[^>]*?>.*?</style>@siU',    // Strip style tags properly
    '@<![\s\S]*?--[ \t\n\r]*>@'         // Strip multi-line comments
  );
 
  $output = preg_replace($search, '', trim($input));
  if($escape_single_qoute) $output = str_replace("'","''",trim($output)); # addedby RSS
  return $output;
}

function prune_str($str,$limit=20, $hsc=1)
# Date created  : March 10, 2014
# Date modified : May 23, 2016
{
	if(strlen($str) < $limit ){ return $str; }
	else {
		$str = trim($str);
		$str = substr($str,0,$limit);
		if($hsc) $str = htmlspecialchars($str);
		return $str."...";
	}
}

function contains($needle, $haystack)
{
    return stripos($haystack, $needle) !== false;
}

function is_checkbox_value($str1,$str2){
	if(stristr($str1,$str2)){
		echo "checked";
	}
}

function set_approot_dir($folder="")
{
	preg_match('#' . $_SERVER['DOCUMENT_ROOT'] . '(.*)#', $folder, $matches);
	if ($matches) {
	  define('ROOT', $matches[1] . '/');
	} else {
	  define('ROOT', '/');
	}
}

/**
 * Creates a token usable in a form
 * @return string
 */
function getToken(){
  $token = sha1(mt_rand());
  if(!isset($_SESSION['tokens'])){
    $_SESSION['tokens'] = array($token => 1);
  }
  else{
    $_SESSION['tokens'][$token] = 1;
  }
  return $token;
}

/**
 * Check if a token is valid. Removes it from the valid tokens list
 * @param string $token The token
 * @return bool
 */
function isTokenValid($token){
  if(!empty($_SESSION['tokens'][$token])){
    unset($_SESSION['tokens'][$token]);
    return true;
  }
  return false;
}
# END: INPUT SANITIZATION / UTILITIES
?>