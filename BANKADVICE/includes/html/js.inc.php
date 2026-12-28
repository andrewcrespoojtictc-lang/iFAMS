<!-- jQuery -->
<script src="<?php echo ROOT; ?>assets/plugins/jquery/jquery.min.js"></script>
<!-- Bootstrap 4 -->
<script src="<?php echo ROOT; ?>assets/plugins/bootstrap/js/bootstrap.bundle.min.js"></script>
<!-- overlayScrollbars -->
<script src="<?php echo ROOT; ?>assets/plugins/overlayScrollbars/js/jquery.overlayScrollbars.min.js"></script>
<!-- AdminLTE App -->
<script src="<?php echo ROOT; ?>assets/js/adminlte.min.js"></script>
<script type="text/javascript">
	$(function () {
	  $('[data-toggle="tooltip"]').tooltip();
	  
	  $("textarea.autogrow").each(function () {
	      this.setAttribute("style", "height:" + (this.scrollHeight) + "px;overflow-y:hidden;");
	    }).on("input", function () {
	      this.style.height = "auto";
	      this.style.height = (this.scrollHeight) + "px";
	    });
	});
	
	// Pop up
	var my_popup;

	function newWindow(url,prop)
	{
	  var attr = "resizable=yes,width=615,height=630,top=80";
	   
	  if(prop != ""){ attr = prop; }
	  
	  closeWindow();
	    
	  my_popup = window.open(url,"", attr);  
	  my_popup.focus();
	}

	function closeWindow()
	{
	    if(my_popup && !my_popup.closed) {
	      my_popup.close();
	    }
	}
</script>