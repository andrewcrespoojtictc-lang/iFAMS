<!-- Lookup container -->
<div id="lookup" class="lookup lookup-shadow25">
  <button type="button" class="btn-close btn btn-default float-right"><i class="fa fa-times"></i> Close</button>
  <form class="form-inline" id="livesearch-form" name="search-lookup" action="<?php echo ROOT; ?>actions.php" method="get">
   <p><input name="q" id="q" class="livesearch form-control" placeholder="Search for keywords..." type="text" size="30" maxlength="37" autocomplete="off" autofocus></p>
  </form>
  <div class="lookup-wrapper">  
    <div id="lookup_result"></div>  
    <p class="text-muted"><em>Note: Press 'Esc' key to close search box.</em></p>
  </div>
</div>  
<!-- ./Lookup container -->