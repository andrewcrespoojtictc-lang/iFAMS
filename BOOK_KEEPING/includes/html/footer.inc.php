<footer class="main-footer d-print-none">
    Copyright &copy; <?php echo date('Y'); ?> LGU-Iligan City General Services Office (CGSO). <small><?php if(class_exists("PHP_Timer")){ $time = PHP_Timer::stop(); print "PHP exec. time: ".PHP_Timer::secondsToTimeString($time); } ?></small> 
</footer>