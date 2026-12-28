<?php
# Author        : Rex S. Sacayan
# Date created  : July 13, 2021
# Date modified : November 5, 2021

class Employee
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
		$this->set_required_fields(["empid","deptcode","lastname","firstname"]);
	} 
	
	function init_fields()
	{
		$debug  = 0;
		$sql    = "SELECT column_name, data_type
		           FROM   information_schema.columns 
				   WHERE  table_name='employee'"; 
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

	function get_next_empid()
	# Date created  : January 27, 2023
	# Date modified : January 27, 2023
	{
		$sql = "SELECT MAX(empid)+1 FROM hris.employee";
		return $this->conn->get_var($sql);
	}

	function get_wagerate($id)
	{
		$sql = "SELECT positiontitle,dailyrate,monthlyrate FROM hris.wagerate 
		        WHERE id=".$id;
		return $this->conn->get_row($sql,"a");        
	}

	function add($info)
	# Date created  : July 13, 2021
	# Date modified : January 27, 2023
	{
		$debug   = 0;
		$sql     = "";
		$sql_val = "";
		$success = 0; 
		$id      = 0;
		$sql     =  "INSERT INTO hris.employee( ";
		$wagerate = [];

		$info['fullname'] = trim($info['lastname']).", ".trim($info['firstname'])." ".trim($info['extname'])." ".trim($info['middlename']);

		if(empty($info['empid']) || (isset($info['empid']) && $info['empid'] == ""))
		{
			$info['empid'] = $this->get_next_empid();
		}

		if(isset($info['wrid']) && $info['wrid'] != "")
		{
			$wagerate = $this->get_wagerate($info['wrid']);
			if(!empty($wagerate)){
				$info['positiontitle'] = $wagerate['positiontitle'];
				$info['dailyrate'] = $wagerate['dailyrate'];
				$info['monthlyrate'] = $wagerate['monthlyrate'];
			}
		}
	    		 
		foreach($info as $key => $value) {
			if($this->is_field($key)) { 
				if($debug) echo "Key : ".$key." =>  Value : $value\n";

				if($this->is_required_field($key) && $value == ""){
					if($debug) echo "The key is required: ".$key.":".$value."\n";
					return "ERROR: ".$key." is required.";
				}else{
					if($debug) echo "The key is not required: ".$key.":".$value."\n";
				}
				
				$value = clean_input($value);
				
				if($sql_val != "") { 
					$sql .= ", ".$key;
					if($this->is_numeric_field($key)){ 
						if($value == "") $value = 'NULL';
						$sql_val .= ", ".str_replace(",","",$value)." "; 
					}
					else{ $sql_val .= ", '".$value."' "; }
				}
				else { 
					$sql .= $key;
					if($this->is_numeric_field($key)){
						if($value == "") $value = 'NULL';
						$sql_val .= " ".str_replace(",","",$value)." "; 
					}
					else{ $sql_val .= "'".$value."' "; }
				}
			} 
		}
		
		$sql     .= ") VALUES ( ";
		$sql_val .= ") RETURNING empid ";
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

	function update($info)
	# Date created  : July 13, 2021
	# Date modified : February 14, 2023
	{
	    $debug    = 0;
	    $data     = [];
	    $wagerate = [];
		$sql      = "";
		$sql_val  = "";
		
		$sql =  "UPDATE hris.employee SET ";

		# Check info
		if(!is_admin()){
			$info['fullname'] = trim($info['lastname']).", ".trim($info['firstname']);
			if(trim($info['extname']) != ""){
				$info['fullname'] .= " ".trim($info['extname']);
			}
			$info['fullname'] .= " ".trim($info['middlename']);
		}	

		if(isset($info['wrid']) && $info['wrid'] != "")
		{
			$wagerate = $this->get_wagerate($info['wrid']);
			if(!empty($wagerate)){
				$info['positiontitle'] = $wagerate['positiontitle'];
				$info['dailyrate']     = $wagerate['dailyrate'];
				if($info['appointment'] != "Contract of Service"){
					$info['monthlyrate'] = $wagerate['monthlyrate'];
				}
				if($info['appointment'] == "Contract of Service"){
					$info['dailyrate'] = 'NULL';
					/*if($info['monthlyrate'] == ""){
						$info['monthlyrate'] = 0;
					}*/
				}
			}
		}
		# End Check
	    		 
		if(!empty($info)){
			foreach($info as $key => $value) {

				if($this->is_field($key) && $key != "id") {  
					if($debug) echo "Key : ".$key." =>  Value : $value<br>";
					
					if($this->is_required_field($key) && $value == ""){
						$data['message'] = "ERROR: ".$key." is required.";      
						$data['status']  = 0;      
						return $data;
					}

					$value = clean_input($value);

					if($sql_val != "") { 
						if($this->is_numeric_field($key)){ 
							if($value == "") $value = 'NULL';
							$sql_val .= ", ".$key." = ".str_replace(",","",$value)." "; 
						}
						else { 
							if($this->is_date_field($key)){
								if($value != "") $sql_val .= ", ".$key." = '".$value."' ";
								else $sql_val .= ", ".$key." = NULL ";
							}
							else $sql_val .= ", ".$key." = '".$value."' "; 
						}
					}
					else { 
						if($this->is_numeric_field($key)){ 
							if($value == "") $value = 'NULL';
							$sql_val .= $key." = ".str_replace(",","",$value)." "; 
						}
						else{ 
							if($this->is_date_field($key)){
								if($value != "") $sql_val .= $key." = '".$value."' "; 
								else $sql_val .= ", ".$key." = NULL ";
							}
							else $sql_val .= $key." = '".$value."' "; 
						}
					}
				} 
			}
		}	
		
		$sql .= $sql_val . ", dateupdated = now() "; 
		$sql .= "WHERE empid = ".intval($info['empid']);
		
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
			$data['message'] = "ERROR: Update not successful. ".$this->conn->last_error;      
			$data['status'] = 0;      
			return $data;
		}
	}

	function update_details($info)
	# Date created : February 13, 2023
	# Date modified: February 13, 2023
	{
		$debug    = 0;
	    $data     = [];
	    $wagerate = [];
		$sql      = "";
		$sql_val  = "";
		
		$sql =  "UPDATE hris.employee SET ";
		
		if(!empty($info)){
			foreach($info as $key => $value) {

				if($this->is_field($key) && $key != "id") {  
					if($debug) echo "Key : ".$key." =>  Value : $value<br>";
					
					if($this->is_required_field($key) && $value == ""){
						$data['message'] = "ERROR: ".$key." is required.";      
						$data['status']  = 0;      
						return $data;
					}

					$value = clean_input($value);

					if($sql_val != "") { 
						if($this->is_numeric_field($key)){ 
							if($value == "") $value = 'NULL';
							$sql_val .= ", ".$key." = ".str_replace(",","",$value)." "; 
						}
						else { 
							if($this->is_date_field($key)){
								if($value != "") $sql_val .= ", ".$key." = '".$value."' ";
								else $sql_val .= ", ".$key." = NULL ";
							}
							else $sql_val .= ", ".$key." = '".$value."' "; 
						}
					}
					else { 
						if($this->is_numeric_field($key)){ 
							if($value == "") $value = 'NULL';
							$sql_val .= $key." = ".str_replace(",","",$value)." "; 
						}
						else{ 
							if($this->is_date_field($key)){
								if($value != "") $sql_val .= $key." = '".$value."' "; 
								else $sql_val .= ", ".$key." = NULL ";
							}
							else $sql_val .= $key." = '".$value."' "; 
						}
					}
				} 
			}
		}	
		
		$sql .= $sql_val . ", dateupdated = now() "; 
		$sql .= "WHERE empid = ".intval($info['empid']);
		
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
			$data['message'] = "ERROR: Update not successful. ".$this->conn->last_error;      
			$data['status'] = 0;      
			return $data;
		}
	}

	function update_field($id,$field,$value) 
	{
	    if($id != "" && $field != "")
		{
			$sql = "UPDATE hris.employee SET $field = '".trim($value)."' WHERE empid = '".intval($id)."'"; 
		    if($this->conn->query($sql)) return 1; else return 0; 
		}
	    return false;
	}

	function delete($id)  
	{
		$debug = 0; 
		if($uid == "" || $uid == NULL) return false;
		$sql = "DELETE FROM hris.employee 
		        WHERE empid = '".intval($id)."'"; 
		if($this->conn->query($sql)) return 1; else return 0; 
	}

	function search($info, $fields="e.*, d.deptname", $order_by = "fullname ", $limit=100) 
	# Date created  : July 13, 2021
	# Date modified : April 4, 2023
	{
		global $deptcode;
		global $uid;

		$debug = 0;
		$page  = 1;
		
		if(isset($info['page'])) $page = intval($info['page']);
		if(isset($info['limit'])) $limit = intval($info['limit']);

		$offset  = ($page-1) * $limit;
		$results = [];

		if($debug) var_dump($info);
		
		$sql     = "SELECT $fields FROM hris.employee e 
		            LEFT JOIN hris.department d ON (e.deptcode = d.deptcode) ";
		$sql_cnt = "SELECT COUNT(*) FROM hris.employee e 
		            LEFT JOIN hris.department d ON (e.deptcode = d.deptcode) ";
		$sql_w   = "WHERE NOT deleted "; 
		$sql_o   = "ORDER BY ".$order_by." ";
		$sql_l   = "OFFSET ".$offset." LIMIT ".$limit; 

		if(isset($info)) { 
			foreach($info as $key => $value) { 
				if($this->is_field($key) && $value != "") { 
					if($debug) echo "Key : ".$key." =>  Value : $value<br />"; 
					$value = clean_input($value);
					if($key == "empid" || $key == "dailyrate") $sql_w .= "AND e.".$key." = ".$value." ";
					elseif($key == "separated" || $key == "active") $sql_w .= "AND e.".$key." = ".$value." ";
					elseif($key == "deptcode" || $key == "appointment") $sql_w .= "AND e.".$key." = '".$value."' ";
					else $sql_w .= "AND e.".$key." iLIKE '%".$value."%' ";
				}
				elseif(strtolower($key) == "q" && $value != "") { 
					$sql_w .= "AND (e.fullname iLIKE '%".$value."%') ";
				}
			}
		}

		if(isset($info['exclude_sp']) && $info['exclude_sp'] == 1){
			$sql_w .= " AND e.deptcode <> 'SP' ";
		}

		if(isset($info['exclude_regular']) && $info['exclude_regular'] == 1){
			$sql_w .= " AND e.appointment <> 'Regular' ";
		}

		if(isset($info['exclude_jocos']) && $info['exclude_jocos'] == 1){
			$sql_w .= " AND e.appointment IN ('Regular') ";
		}

		if(isset($info['exclude_added_workers']) && $info['exclude_added_workers'] == 1){
			$sql_w .= " AND e.empid NOT IN (
							SELECT empid FROM hris.contract_details 
							WHERE cid=".$info['cid']." AND NOT deleted
						) ";
			/*$sql_w .= " AND empid NOT IN (
							SELECT empid 
							FROM hris.contract c LEFT JOIN hris.contract_details cd 
							     ON c.id=cd.cid
							WHERE c.deptcode = '".$info['deptcode']."' AND 
						) ";	*/		
		}
		 
		# concat all sql script to form a complete query
		$sql     .= $sql_w;
		$sql_cnt .= $sql_w;
		
		$sql .= $sql_o;
		$sql .= $sql_l;
		
		if(is_app_admin(5) && isset($_GET['debug']) || $debug) {
			echo ($sql."<br>".$sql_cnt."<br>"); 
		}
		else { 
			$this->record_count = $this->conn->get_var($sql_cnt); 
			$results = $this->conn->get_results($sql);	
		}
		return $results;
	}

	function get_info($id,$fields="*",$deptcode="",$division="")
	{
		$debug = 0;
		$sql = "SELECT $fields
		        FROM   hris.employee 
		        WHERE  empid = ".intval($id);
		if($deptcode != ""){
			$sql .= " AND deptcode='".$deptcode."'";
		} 
		if($division != ""){
			$sql .= " AND division='".$division."'";
		}        
		$data = $this->conn->get_row($sql,"a");
		if($debug) die($sql);

		return $data;
	}

	function get_position($empid)
	# Date created  : January 7, 2021
	# Date modified : January 7, 2021
	{
		$sql = "SELECT positiontitle FROM hris.employee WHERE empid=".$empid;
		return $this->conn->get_var($sql);
	}

	function get_positions($category="temporary")
	# Date created  : January 27, 2023
	# Date modified : January 27, 2023
	{
		$sql = "SELECT id, positiontitle, positiontype FROM hris.wagerate ";
		if($category="temporary"){
			$sql .= "WHERE positiontype IN ('CONTRACT OF SERVICE','JOB ORDER')";
		}
		else{
			$sql .= "WHERE positiontype IN ('REGULAR')";
		}	

		$sql .= "ORDER BY positiontype DESC, positiontitle ASC";

		return $this->conn->get_results($sql);	
	}

	function get_contracts($empid)
	# Date created  : February 15, 2023
	# Date modified : April 17, 2023
	{
		$sql = "SELECT c.*, cd.totaldays, cd.remarks AS remarks2 
		        FROM   hris.contract c 
		        LEFT JOIN hris.contract_details cd 
		        ON c.id = cd. cid 
		        WHERE NOT c.deleted  AND  
		              NOT cd.deleted AND 
		              c.status <> 'cancelled' AND
		              cd.empid=$empid ";
		return $this->conn->get_results($sql);              
	}	

	function get_encoders($deptcode="")
	{
		$sql = "SELECT DISTINCT addedby 
		        FROM hris.employee 
		        WHERE NOT deleted AND
		              appointment IN('Job Order','Contract of Service') AND 
		              addedby IS NOT NULL AND addedby <> '' ";
		if($deptcode != ""){
			$sql .= " AND  deptcode = '$deptcode' ";
		}        
		$sql .=" ORDER BY addedby";
		return $this->conn->get_results($sql);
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

	function is_numeric_field($key,$arr="fields")   
	{
		$value = strtolower(trim($key));
		if($this->{$arr}[$key] == "integer" || $this->{$arr}[$key] == "bigint" || $this->{$arr}[$key] == "numeric" ||
		  $this->{$arr}[$key] == "money" || $this->{$arr}[$key] == "smallint" || $this->{$arr}[$key] == "bigint" ||
		  $this->{$arr}[$key] == "real")
			return true;
		else
			return false;	
	}

	function is_boolean_field($key,$arr="fields")   
	{
		$value = strtolower(trim($key));
		if($this->{$arr}[$key] == "boolean")
			return true;
		else
			return false;	
	}

	function is_date_field($key,$arr="fields")   
	{
		$value = strtolower(trim($key));
		if($this->{$arr}[$key] == "date")
			return true;
		else
			return false;	
	}
}
?>