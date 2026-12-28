<?php


function get_emp_fullname($empid,$option=0)
{
	return $_SESSION['fullname'];
}

function is_logon()
{
	return isset($_SESSION['user_id'])
		&& (string) $_SESSION['user_id'] !== ''
		&& isset($_SESSION['username'])
		&& (string) $_SESSION['username'] !== '';
}

function is_admin()
{
	$role = strtolower(trim((string) ($_SESSION['user_role'] ?? '')));
	return is_logon() && in_array($role, ['admin', 'administrator'], true);
}

function get_user_module_role($userId, $moduleCode)
{
	$userId = (int) $userId;
	$moduleCode = strtolower(trim((string) $moduleCode));
	if ($userId <= 0 || !in_array($moduleCode, ['bank-advice', 'book-keeping'], true)) {
		return null;
	}

	global $conn;
	$db = $conn ?? ($GLOBALS['conn'] ?? null);
	if (!$db instanceof PDO) {
		try {
			require_once dirname(__DIR__, 3) . '/BANKADVICE/apps/cac/db.php';
			$db = $conn ?? ($GLOBALS['conn'] ?? null);
		} catch (Throwable $e) {
			error_log('Module access database connection failed.');
			return null;
		}
	}
	if (!$db instanceof PDO) {
		return null;
	}

	try {
		$stmt = $db->prepare('SELECT module_role FROM public.user_module_access WHERE user_id = :user_id AND module_code = :module_code');
		$stmt->execute([':user_id' => $userId, ':module_code' => $moduleCode]);
		$role = $stmt->fetchColumn();
		return $role === false ? null : strtolower(trim((string) $role));
	} catch (PDOException $e) {
		// Keep existing Bank Advice accounts working during a staged deployment
		// before the access migration is installed. Book Keeping remains denied.
		if ($moduleCode === 'bank-advice' && (string) $e->getCode() === '42P01') {
			$legacyRole = strtolower(trim((string) ($_SESSION['user_role'] ?? '')));
			return in_array($legacyRole, ['drafter', 'reviewer', 'approver', 'admin', 'administrator'], true)
				? $legacyRole
				: null;
		}
		error_log('Module access lookup failed.');
		return null;
	}
}

function has_module_access($moduleCode, $userId = null)
{
	$userId = $userId ?? ($_SESSION['user_id'] ?? 0);
	return get_user_module_role($userId, $moduleCode) !== null;
}

function module_access_denied_message()
{
	return 'Access Denied. You do not have permission to access this module. Please contact your administrator.';
}

function is_app_user($id,$cache=1)
{
	// App/module permission mappings are not configured in this project.
	return false;
}

function is_app_module_user($id,$modulename="")
{
	// Fail closed until app module permissions are backed by a real permission source.
	return false;
}

function is_app_admin($id)
{
	return is_admin();
}

function login($username, $password)
{
	// Authentication is handled by index.php; this legacy stub must never create a session.
	return false;
}

function has_app_module_access($id, $moduleid=0, $cache=0, $wildcard=0)
{
	// Fail closed until app module permissions are backed by a real permission source.
	return false;
}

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
    $documentRoot = rtrim(str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
    $folder = str_replace('\\', '/', (string) $folder);
    if ($documentRoot !== '' && strpos($folder, $documentRoot) === 0) {
        define('ROOT', rtrim(substr($folder, strlen($documentRoot)), '/') . '/');
        return;
    }
    define('ROOT', '/');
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
