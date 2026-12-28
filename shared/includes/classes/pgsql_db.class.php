<?php
#  Author        : Rex S. Sacayan
#  Date created  : January 29, 2016	
#  Date modified : September 27, 2018
#  Description   : Class to make it very easy to deal with PostgreSQL database connections.

if (!function_exists('pg_connect')) {
   die('<div class="alert alert-danger"><b>Fatal Error:</b> pgsql_db class  requires PostgreSQL Lib to be compiled and or linked in to the PHP engine.</div>');
}

class pgsql_db 
{
	var $db_name = ""; # configure with BANKADVICE_DB_NAME
	var $db_user = ""; # configure with BANKADVICE_DB_USER
	var $db_pwd  = ""; # configure with BANKADVICE_DB_PASSWORD
	var $db_host = "localhost";  # configure with BANKADVICE_DB_HOST
	var $dbconn  = null;            # established database connection resource
	var $result  = null;            # Resource from SQL statement
	var $affected_rows   = 0;         # total numbers of affected rows for SQL statements, UPDATE, DELETE, DROP, etc,
	var $num_rows        = 0;         # total numbers of rows return for SELECT, SHOW, DESCRIBE or EXPLAIN statements
	var $last_query      = null;      # last query executed
	var $captured_errors = [];
	var $last_error      = null; 
	var $func_call       = null;
	var $col_info        = null;
	
	function __construct($dbuser="", $dbpwd="", $dbname="", $dbhost="")
	{
		$this->db_user = getenv('BANKADVICE_DB_USER') ?: $this->db_user;
		$this->db_pwd  = getenv('BANKADVICE_DB_PASSWORD') ?: $this->db_pwd;
		$this->db_name = getenv('BANKADVICE_DB_NAME') ?: $this->db_name;
		$this->db_host = getenv('BANKADVICE_DB_HOST') ?: $this->db_host;
		if($dbuser != "") $this->db_user = $dbuser;
		if($dbpwd  != "") $this->db_pwd  = $dbpwd;
		if($dbname != "") $this->db_name = $dbname;
		if($dbhost != "") $this->db_host = $dbhost;
		
		if (!$this->connect())
		{
			$this->print_error("<div class=\"alert alert-danger\"><ol><b>Error establishing a database connection!</b>
			<li>Are you sure you have the correct user/password?<li>Are you sure that you have typed the correct hostname?
			<li>Are you sure that the database server is running?</ol></div>");
		}
	}
	
	function connect($dbuser='', $dbpwd='', $dbname='', $dbhost='')
	{
		$debug = 0;
		$return_val = false;

		if (! $this->dbconn)
		{       
			if($dbuser != "") $this->db_user = $dbuser;
			if($dbpwd  != "") $this->db_pwd  = $dbpwd;
			if($dbname != "") $this->db_name = $dbname;
			if($dbhost != "") $this->db_host = $dbhost; 
			
            $this->dbconn = @pg_connect("host=".$this->db_host." user=".$this->db_user." password=".$this->db_pwd."  dbname=".$this->db_name); 
			
			if ($this->dbconn)
			{
				if($debug) echo "Database connection succesful.";
				$return_val = true;
			}
			else {
				if($debug) $this->print_error("Database error: Unable to connect to the pgsql database.");
			}
		}
		else{
			$return_val = true;
		}

		return $return_val; 
	} 
	
	function query($query)
	{
		$str        = "";
		$is_insert  = false;
		$return_val = 0;
		$num_rows   = 0;
		$this->flush();
		$query = trim($query);
		$this->func_call = "\$db->query(\"$query\")";
		$this->last_query = $query;

		if ( ! isset($this->dbconn) || ! $this->dbconn )
		{   
			$this->connect($this->db_user, $this->db_pwd, $this->db_name);
		}

		if($query != "") $this->result = @pg_query($this->dbconn, $query);
		else return false;

		# If there is an error then take note of it..
		if ( $str = @pg_last_error($this->dbconn) )
		{
			$this->register_error($str);
			#$this->print_error($str);
		
			return false; 
		}
		
		# Query was an insert, delete, update, replace
		if (preg_match("/^(insert|delete|update|replace)\s+/i",$query))
		{
			$this->affected_rows = @pg_affected_rows($this->result);
		}
		else
        {	
			# =======================================================
			# Take note of column info
        	$i=0;
        	while ($i < @pg_num_fields($this->result))
			{
				$this->col_info[$i] = new stdClass();
	    		$this->col_info[$i]->name = @pg_field_name($this->result,$i);
    			$this->col_info[$i]->type = @pg_field_type($this->result,$i);
    			$this->col_info[$i]->size = @pg_field_size($this->result,$i);
				$i++;
			}
        }
				
		return $this->result;
	}
	
    function get_var($query=null)
	{
		$data = [];
		$this->func_call = "\$db->get_var(\"$query\")";
		$this->query($query);
		
		if($this->result)
		{
			if (@pg_num_rows($this->result)>0){
		   		$data = @pg_fetch_array($this->result,0);
			}
			return @$data[0];
		}
		else{
			return @pg_last_error($this->dbconn);
		}
	}

	function get_row($query=null,$output="o")
	# Note: ouput: o (object) | a (array)
	{
		$data = [];
		$output = strtolower($output);
		$this->func_call = "\$db->get_row(\"$query\",$output)";
		$this->query($query);
		
		if($this->result) 
		{
			if (@pg_num_rows($this->result)>0){
		   	if($output == "o"){ $data = @pg_fetch_object($this->result,0); }
		  		elseif($output == "a") { $data = @pg_fetch_array($this->result,0); }
		  		elseif($output == "a2") { $data = @pg_fetch_array($this->result,NULL,PGSQL_NUM); }
			}
		}	
		return $data;
	}

	function get_results($query=null,$output="o")
	{
		$i    = 0;
		$data = [];
		$output = strtolower($output);
		$this->func_call = "\$db->get_results(\"$query\", $output)";
		$this->query($query);
		if($this->result) 
		{
			if($output == "o")
			{
				while ($row = @pg_fetch_object($this->result)){
			 		$data[$i++] = $row;
				}
			}
			elseif($output == "a")
			{
				while ($row = @pg_fetch_array($this->result)){
					$data[$i++] = $row;
				}		
			}
			elseif($output == "a2")
			{
				while ($row = @pg_fetch_array($this->result,NULL,PGSQL_NUM)){
					$data[$i++] = $row;
				}		
			}
		}	
		return $data;
	}

	function print_error($str="")
	{
		if ( !$str ) $str = @pg_last_error($this->dbconn);  
		
		echo '<div class="alert alert-danger">';
		echo "<b>SQL/DB Error --</b>: ";
		echo "<code>$str</code>";
		echo "</div>";	
	}

	function register_error($err_str)
	{
		$this->last_error = $err_str;
		$this->captured_errors[] = array
		(
			'error_str' => $err_str,
			'query'     => $this->last_query
		);
	}

	function flush()
	{
		$this->last_query = null;
	}

	function escape($str)
	{
		return pg_escape_string(stripslashes($str));
	}

	function vardump()
	{
		echo "<div class=\"alert alert-info\">";
		echo "<p><b>Last Query:</b> ".($this->last_query?$this->last_query:"NULL")."</p>";
		echo "<p><b>Last Function Call:</b> " . ($this->func_call?$this->func_call:"None")."</p>";
		echo "</div>";
	}

	function get_cache($sql, $key="", $expiration_time=86400, $empty_cache = 0, $query_function = "get_results")
	# Author        : Rex S. Sacayan
	# Date created  : September 27, 2018
	# Date modified : September 27, 2018
	# Note: 86400 = one day
	{
	  $data = [];
	  $memcache_active = 0;

	  if($key == "") $key = trim($sql);

	  # Set Memcache
	  if (class_exists("Memcache")) {
	    $memcache = new Memcache();
	    $memcache->connect('localhost', 11211);
	    if($memcache){ 
	      $memcache_active = 1;
	    }
	  }

	  if($memcache_active)
	  {
	    if($empty_cache) 
	    { 
	      $memcache->delete($key); 
	    }   
	    
	    $data = $memcache->get($key);
	    
	    if($data == false)
	    {
	      $data = $this->get_results($sql);
	      $memcache->set($key, $data, false, $expiration_time);
	    }
	  }
	  else
	  {
	    $data = $this->get_results($sql);
	  }
	  
	  return $data;
	}
}
?>
