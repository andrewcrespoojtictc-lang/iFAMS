<?php
# Author        : Rex S. Sacayan
# Date created  : April 15, 2021
# Date modified : April 29, 2021
# Description   : Appusers Class

class Appusers
{
    var $conn            = NULL; 
	var $record_count    = 0;
	var $fields          = [];  
	var $required_fields = [];
		
	function __construct($conn=NULL)
	{
		$debug = 0;
		if($conn) $this->conn = $conn; else $this->conn = new pgsql_db();
		if($debug) var_dump($this->conn);
		$this->init_fields();
		$this->set_required_fields(["empid","deptcode","username","passwd"]);
	} 
	
	function init_fields()
	{
		$debug  = 0;
		$sql    = "SELECT column_name, data_type
		           FROM   information_schema.columns 
				   WHERE  table_name='appusers'"; 
		$table_info = $this->conn->get_results($sql); 
		
		foreach($table_info as $schema){
		    $this->fields[$schema->column_name] = $schema->data_type;
		}

		if($debug) var_dump($this->fields);
	}

	function set_required_fields($fields)
	{
		if(!empty($fields) && is_array($fields)){
			foreach ($fields as $index => $key) {
				if(array_key_exists($key, $this->fields))
					$this->required_fields[] = $key;
			}
		}
	}

	function add($info)
	# Note: Not used 
	{
		$debug   = 0;
		$sql     = "";
		$sql_val = "";
		$success = 0; 
		$id      = 0;
		$sql     =  "INSERT INTO common.appusers( ";
	    		 
		foreach($info as $key => $value) {
			if($this->is_field($key)) { 
				if($debug) echo "Key : ".$key." =>  Value : $value\n";

				if($this->is_required_field($key) && $value == ""){
					if($debug) echo "The key is required: ".$key.":".$value."\n";
					return "ERROR: ".$key." is required.";
				}else{
					if($debug) echo "The key is not required: ".$key.":".$value."\n";
				}
				
				$value = stripslashes(trim($value));
				$value = str_replace("'","''",(trim($value)));  
				$value = str_replace('"','\"',(trim($value))); 
				
				if($sql_val != "") { 
					$sql .= ", ".$key;
					$sql_val .= ", '".$value."' ";
				}
				else { 
					$sql .= $key;
					$sql_val .= "'".$value."' ";
				}
			} 
		}
		
		$sql     .= ") VALUES ( ";
		$sql_val .= ") RETURNING 1 ";
		$sql     .= $sql_val;
		
		if($debug) {
			echo $sql."<br>";
			die("Debugging...");
		}else{
			$id = $this->conn->get_var($sql);
		}
		if(!$id || $id == "") { 
			$id = $this->conn->last_error;
		}

		return $id;
	} 

	function add_module_access($info)
	# Date created  : April 15, 2021
	# Date modified : April 04, 2023
	{
		$sql = "INSERT INTO common.appusermodules(moduleid,username,deptcode,divcode) 
		        VALUES(".$info['moduleid'].",'".$info['username']."','".$info['deptcode']."','".$info['divcode']."')";
		$result = $this->conn->query($sql);
		if(0) die($sql);
		if($result) return 1;  
		else return 0;
	}

	function update($info)
	# Note: Not used
	{
	    $debug    = 0;
	    $data     = [];
		$sql      = "";
		$sql_val  = "";
		
		$sql =  "UPDATE common.appusers SET ";
	    		 
		foreach($info as $key => $value) {

			if($this->is_field($key) && $key != "id") {  
				if($debug) echo "Key : ".$key." =>  Value : $value<br>";
				
				if($this->is_required_field($key) && $value == ""){
					$data['message'] = "ERROR: ".$key." is required.";      
					$data['status']  = 0;      
					return $data;
				}

				# bug fix. Get rid of ' and "
				$value = stripslashes(trim($value)); 
				$value = str_replace("'","''",(trim($value)));  
				$value = str_replace('"','\"',(trim($value)));

				if($sql_val != "") { 
					$sql_val .= ", ".$key." = '".$value."' ";
				}
				else { 
					$sql_val .= $key." = '".$value."' ";
				}
			} 
		}
		
		$sql .= $sql_val . " "; 
		$sql .= "WHERE username = '".clean_input($info['username'])."'";
		
		if($debug) {
			echo $sql."<br>"; 
		}else{ 
			$success = $this->conn->query($sql); 
		}
		
		if($debug) die("debugging...");
		
		if($success) { 
			$data['message'] = "INFO: Update successful.";      
			$data['status'] = 1;      
			return $data;
		}
		else {
			$data['message'] = "ERROR: Update not successful.";      
			$data['status'] = 0;      
			return $data;
		}
	}

	function update_field($uid,$field,$value) 
	# Note: Not used
	{
	    if($id != "" && $field != "")
		{
			$sql = "UPDATE common.appusers SET $field = '".trim($value)."' WHERE username = '".clean_input($uid)."'"; 
		    if($this->conn->query($sql)) return 1; else return 0; 
		}
	    return false;
	}

	function delete($uid)  
	# Note: Not used
	{
		$debug = 0; 
		if($uid == "" || $uid == NULL) return false;
		$sql = "DELETE FROM common.appusers 
		        WHERE username = '".clean_input($uid)."'"; 
		if($this->conn->query($sql)) return 1; else return 0; 
	}

	function delete_usermodule($id)
	# Date created  : April 29, 2021
	# Date modified : April 29, 2021
	{
		$debug = 0;
		$sql = "DELETE FROM common.appusermodules WHERE id=".intval($id);
		$result = $this->conn->query($sql);
		if($debug) return $sql;
		if($result) return 1;
		else return 0;
	}

	function search($info, $fields="*", $order_by = "username ", $limit=25) 
	# Date created  : April 15, 2021
	# Date modified : April 29, 2021
	# Note: Not used
	{
		$debug   = 0;
		$page    = 1;
		if(isset($info['page'])) $page = intval($info['page']);
		$offset  = ($page-1) * $limit;
		$results = [];
		
		$sql     = "SELECT $fields FROM common.appusers ";
		$sql_cnt = "SELECT COUNT(*) FROM common.appusers ";
		$sql_w   = "WHERE NOT deleted AND active "; 
		$sql_o   = "ORDER BY ".$order_by." ";
		$sql_l   = "OFFSET ".$offset." LIMIT ".$limit; 
		
		if(!isset($info['q']) && isset($info)) { 
			foreach($info as $key => $value) { 
				if($this->is_field($key) && $value != "") { 
					if($debug) echo "Key : ".$key." =>  Value : $value<br />"; 
					$value = trim(str_replace("'","''",$value)); 
					if($key == "moduleid") $sql_w .= "AND ".$key." = ".trim($value)." ";
					else $sql_w .= "AND ".$key." iLIKE '%".$value."%' ";	
				}
			}
		}
		 
		# concat all sql script to form a complete query
		$sql     .= $sql_w;
		$sql_cnt .= $sql_w;
		
		$sql .= $sql_o;
		$sql .= $sql_l;
		
		if($debug) {
			echo ($sql."<br>".$sql_cnt."<br>"); 
		}
		else { 
			$this->record_count = $this->conn->get_var($sql_cnt); 
			$results = $this->conn->get_results($sql);	
		}
		return $results;
	}

	function get_users($q="")
	# Date created  : April 29, 2021
	# Date modified : April 29, 2021
	# Note: Not used
	{
		$sql = "SELECT username, empid, deptcode 
		        FROM common.appusers 
		        WHERE username iLIKE '%".clean_input($q)."%'
		        ORDER BY username LIMIT 25";
		return $this->conn->get_results($sql);
	}
	
	function get_info($uid)
	# Note: Not used
	{
		$debug = 0;
		$sql = "SELECT *
		        FROM   common.appusers 
		        WHERE  username = '".clean_input($uid)."'";
		$data = $this->conn->get_row($sql,"a");
		if($debug) $this->conn->vardump();

		return $data;
	}

	function get_modules($id=0)
	# Date created  : April 29, 2021
	# Date modified : April 29, 2021
	{
		$data = [];
		$sql = "SELECT * FROM common.appmodules WHERE appid=".intval($id)." ORDER BY modulename";
		$data = $this->conn->get_results($sql);
		return $data;
	}

	function get_appusers($appid,$uid="")
	# Date created  : April 15, 2021
	# Date modified : January 12, 2023
	{
		$sql = "SELECT aum.*, au.empid, e.fullname, am.modulename
				FROM common.appusers au
				LEFT JOIN common.appusermodules aum USING(username)
				LEFT JOIN common.appmodules am ON (aum.moduleid = am.id)
				LEFT JOIN hris.employee e ON (e.empid = au.empid)
				WHERE appid=".$appid;
		if($uid != ""){
			$sql .= " AND au.username iLIKE '%".$uid."%' ";
		}		
		$sql .= " ORDER BY aum.deptcode, e.fullname";
		return $this->conn->get_results($sql);
	}

	function has_module_access($uid,$module_id)
	{
		$sql = "SELECT COUNT(*) FROM common.appusermodules 
		        WHERE username='$uid' AND moduleid = ".intval($module_id);
		return $this->conn->get_var($sql);
	}

	function exist($empid)
	# Note: Not used
	{
		$count = 0;
		$sql = "SELECT COUNT(*) FROM common.appusers WHERE empid=".intval($empid);
		$count = $this->conn->get_var($sql);

		if($count != "" && $count != 0) return $count;
		else return 0;
	} 

	function is_field($key)   
	{
		if(array_key_exists($key,$this->fields))
			return true;
		else
			return false;	
	}

	function is_required_field($key)
	{
		if(in_array($key, $this->required_fields))
			return true;
		else
			return false;	
	}
}
?>