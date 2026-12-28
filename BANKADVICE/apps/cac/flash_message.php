<?php
function render_flash_messages() {
    if (!empty($_SESSION['flash_success'])) {
        ?>
        <div style="position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);
            background-color:#ffffff;border:1px solid #d1d5db;padding:20px 30px;border-radius:10px;
            box-shadow:0 8px 20px rgba(0,0,0,.15);font-family:'Poppins',sans-serif;text-align:center;
            z-index:99999;">
            <div style="font-size:16px;font-weight:600;color:#000;">
                ✓ <?= htmlspecialchars($_SESSION['flash_success']) ?>
            </div>
        </div>
        <script>
            setTimeout(function () {
                var el = document.querySelector('div[style*="z-index:99999"]');
                if (el) el.remove();
            }, 2000);
        </script>
        <?php
        unset($_SESSION['flash_success']);
    }

    if (!empty($_SESSION['flash_error'])) {
        ?>
        <div style="position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);
            background-color:#ffffff;border:1px solid #f5c2c7;padding:20px 30px;border-radius:10px;
            box-shadow:0 8px 20px rgba(0,0,0,.15);font-family:'Poppins',sans-serif;text-align:center;
            z-index:99999;">
            <div style="font-size:16px;font-weight:600;color:#dc3545;">
                ✕ <?= htmlspecialchars($_SESSION['flash_error']) ?>
            </div>
        </div>
        <script>
            setTimeout(function () {
                var el = document.querySelector('div[style*="z-index:99999"]');
                if (el) el.remove();
            }, 2000);
        </script>
        <?php
        unset($_SESSION['flash_error']);
    }
}