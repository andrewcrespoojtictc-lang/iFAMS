<?php
# Author        : Rex S. Sacayan
# Date created  : August 23, 2012
# Date modified : June 11, 2021
# Description: This class enables to display the number of pages to divide the display of search results.
	
class pagination
{
	var $maxrows	= 1;			# get the maximun number of rows
	var $ppp		= 1;			# number of rows to be displayed in ever page
	var $pglist		= 10;			# number of pages can be displayed
		
	var $current	= 1;			# get the current page (usually from string query)
	var $url		= ".";			# url of the page should they will move to a given poge
	var $var		= "page";		# a variable for query string
		
	var $jump_p		= "&laquo;";	# Default string to display for jump previous pages
	var $jump_n		= "&raquo;";	# Default string to display for jump next pages
		
	var $goto_p		= "&#8249;";	# Default string to display for go to previous page
	var $goto_n		= "&#8250;";	# Default string to display for go to next page
		
	var $hide		= false;		# Hide inactive strings
	
	function __construct(){}
		
	function paginate($max,$ppp,$var,$cur,$pg=10)
	#  Parameters : $max - maximum number or rows
	#               $ppp - number of rows per page
	#               $var - variable for query string
	#               $cur - current page
	#               $pg  - number of pages can be displayed 
	{
		$this->maxrows	= $max;
		$this->ppp		= $ppp;
		$this->current	= $cur;
		$this->pglist	= $pg;
		
		$qstr = urldecode(trim($_SERVER['QUERY_STRING']));
		$url = basename($_SERVER['PHP_SELF']);
		$qstr = $this->remove_querystring_var($qstr, $var);
			
		if($qstr != ""){ $this->url = $url."?".$qstr."&"; }
		else { 
			$this->url = $url; 
			$this->var = "?".$var; 
		}
	}
		
	function set_properties($jp,$jn,$gp,$gn)
	# Description: Sets the strings on the left side and the right side of page lists
	# Parameters : $jp - string to display jump previous pages
	#              $jn - string to display jump next pages
	#              $gp - string to display go to previous page
	#              $gn - string to display go to next page
	{
		$this->jump_p = $jp;
		$this->jump_n = $jn;
		$this->goto_p = $gp;
		$this->goto_n = $gn;
	}
		
	function display_pagination()
	# Description: Displays the pages link/boxes
	{
		# divide the maximum number of rows by number of rows per page to get number of pages
		$pages = floor($this->maxrows/$this->ppp);	
		# if there is a remainder add one page
		if (($this->maxrows%$this->ppp)>0){ $pages++; }

		$start = 0;
		$end = 0;
		$p = 0;
			
		if ($this->current%$this->pglist==0){ $p = ((floor($this->current/$this->pglist)) - 1) * $this->pglist; }
		else { $p = (floor($this->current/$this->pglist)) * $this->pglist; }
				
		$start = $p + 1;
		$end   = $p + $this->pglist;
			
		if ($end > $pages) { $end = $pages; }
        echo "<ul class=\"pagination justify-content-center\">";
		# The left-most side: Jump to previous $this->ppp pages
		if ($start>1)
			echo "<li class='page-item'><a class='page-link' title=\"Jump Previous " . $this->pglist . " Pages\" href=\"".$this->url.$this->var."=".($start-1)."\"><span>".$this->jump_p."</span></a></li> ";
		else if (($this->maxrows>0)&&($this->hide!=true))
			echo "<li class=\"page-item disabled\"><a class='page-link' href=\"#\">".$this->jump_p."</a></li>";
			
		# The left side: go to previous page
		if ($this->current>1)
			echo "<li class='page-item'><a class='page-link' title=\"Previous Page\" href=\"".$this->url.$this->var."=".($this->current-1)."\"><span>".$this->goto_p."</span></a></li> ";
		else if ($this->hide!=true)
			echo "<li class=\"page-item disabled\"><a class=\"page-link\" href=\"#\">".$this->goto_p."</a></li>";

		# Displaying the Numbers
		if ($pages>1)
		{
			for ($i=$start;$i<=$end;$i++)
			{
				if ($i==$this->current)
					echo "<li class=\"page-item active\"><a class=\"page-link\" href=\"#\">".$i."</a></li> ";
				else
					echo "<li class='page-item'><a class='page-link' title=\"Page ".$i."\" href=\"".$this->url.$this->var."=".$i."\"><span>".$i."</span></a></li>";
			}
		}
		else
		{
			if (!$this->hide)
			{
				echo "<li class=\"disabled\"><a class=\"page-link\" href=\"#\">". 1 ."</a></li>";
			}
		}

		# The right side: go to next page
		if ($this->current<$pages)
			echo "<li class='page-item'><a class='page-link' title=\"Next Page\" href=\"".$this->url.$this->var."=".($this->current+1)."\"><span>".$this->goto_n."</span></a></li>";
		else if ($this->hide!=true)
			echo "<li class=\"page-item disabled\"><a class=\"page-link\" href=\"#\">".$this->goto_n."</a></li>";
		# And the right side: Jump to next $this->ppp pages
		if ($end+1<$pages)
			echo "<li class='page-item'><a class=\"page-link\" title=\"Jump Next " . $this->pglist . " Pages\" href=\"".$this->url.$this->var."=".($end+1)."\"><span>".$this->jump_n."</span></a></li>";
		else if (($this->maxrows>0)&&($this->hide!=true))
			echo "<li class=\"page-item disabled\"><a class=\"page-link\" href=\"#\">".$this->jump_n."</a></li>";
		echo "</ul>";	
	}
		
	function remove_querystring_var($url,$key="page")
	# Author: Rex S. Sacayan
	# Date created  : August 23, 2012
	# Date modified : December 8, 2015
	{
		$qstr = "";
		$arr  = explode("&",$url);
		$data = array();

		foreach($arr as $k => $value)
		{
			$tmp = explode("=",$value);   
			if(isset($tmp[0]) && isset($tmp[1])){
				$data[$tmp[0]] = $tmp[1];
			} 
		}
		unset($tmp);
		unset($data[$key]);
		
		return http_build_query($data, NULL, '&amp;');	
	}
	
	function display_basic()
	# Date created  : October 01, 2012
	# Date modified : October 31, 2012
    # Description   : Basic pagination using "1-25 of 100 [<] and [>]" like gmail pagination
	{
		$current_page = $this->current;
		$total_pages = $this->maxrows;
		$limit = $this->ppp;
        $prev = $current_page - 1; 
        $next = $current_page + 1;
        $lastpage = ceil($total_pages/$limit);
		$rec_str = "";
  		$nav = "<ul class=\"pager\">";
		
		# Records text info "1-25 of 100"
		$start = ($current_page-1) * $limit;
		$end = $current_page * $limit;
		if($start < $total_pages){
			if($total_pages >= $end) $rec_str = "<span><strong>".number_format($start+1)."-".number_format($end)."</strong> of <strong>".number_format($total_pages)."</strong> </span>";		
			else $rec_str = "<span><strong>".number_format($start+1)."-".number_format($total_pages)."</strong> of <strong>".number_format($total_pages)."</strong> </span>";		
		}else{ $rec_str = "<span><strong>No results found </strong> </span>";}
		
		$nav .= $rec_str;
		
		# Previous
		if($prev > 0){
			$nav .= "<li><a title=\"Newer\" class=\"tip\" href=\"".$this->url.$this->var."=".$prev."\">&lt;</a></li>";
		}
		else{
			$nav .= "<li class=\"disabled\"><a title=\"Newer\" class=\"tip\" href=\"#\">&lt;</a></li>";
		}
		# Next
		if($current_page < $lastpage){
			$nav .= "<li><a title=\"Older\" class=\"tip\" href=\"".$this->url.$this->var."=".$next."\">&gt;</a></li>";
		}
		else{
			$nav .= "<li class=\"disabled\"><a title=\"Older\" class=\"tip\" href=\"#\">&gt;</a></li>";
		}
		$nav .= "</ul>";
		
		echo $nav;
	}

	function display_basic_bs($pointer_icon="angle",$btn_size="btn-sm",$text_line_height="l-h30")
	# Date created  : March 23, 2017 
	# Date modified : March 23, 2017
    # Description   : Basic pagination using "1-25 of 100 [<] and [>]" using bootstrap group buttons
	{
		$current_page = $this->current;
		$total_pages = $this->maxrows;
		$limit = $this->ppp;
        $prev = $current_page - 1; 
        $next = $current_page + 1;
        $lastpage = ceil($total_pages/$limit);
		$rec_str = "";
  		$nav = '<div class="btn-group hidden-print pull-right" role="group" aria-label="...">';
		
		# Records text info "1-25 of 100"
		$start = ($current_page-1) * $limit;
		$end = $current_page * $limit;
		if($start < $total_pages){
			if($total_pages >= $end) $rec_str = "<span class=\"".$text_line_height."\"><strong>".number_format($start+1)."-".number_format($end)."</strong> of <strong>".number_format($total_pages)."</strong> </span>";		
			else $rec_str = "<span class=\"".$text_line_height."\"><strong>".number_format($start+1)."-".number_format($total_pages)."</strong> of <strong>".number_format($total_pages)."</strong> </span>";		
		}else{ $rec_str = "<span class=\"".$text_line_height."\"><strong>No results found </strong> </span>";}
		
		# Previous
		if($prev > 0){
			$nav .= "<a title=\"Newer\" class=\"tip btn ".$btn_size." btn-default\" href=\"".$this->url.$this->var."=".$prev."\"><i class=\"fa fa-".$pointer_icon."-left\"></i></a>";
		}
		else{
			$nav .= "<a title=\"Newer\" class=\"disabled tip btn ".$btn_size." btn-default\" href=\"#\"><i class=\"fa fa-".$pointer_icon."-left\"></i></a>";
		}
		# Next
		if($current_page < $lastpage){
			$nav .= "<a title=\"Older\" class=\"tip btn ".$btn_size." btn-default\" href=\"".$this->url.$this->var."=".$next."\"><i class=\"fa fa-".$pointer_icon."-right\"></i></a>";
		}
		else{
			$nav .= "<a title=\"Older\" class=\"disabled tip btn ".$btn_size." btn-default\" href=\"#\"><i class=\"fa fa-".$pointer_icon."-right\"></i></a>";
		}
		$nav .= "</div>";
		
		echo $rec_str." &nbsp;".$nav;
	}		
}
?>