<?php
include "../../system.php";

$filters = [
    'checknumber' => trim($_GET['search'] ?? ''),
    'date_from' => trim($_GET['date_from'] ?? ''),
    'date_to' => trim($_GET['date_to'] ?? ''),
];

header('Location: transaction-new.php?' . http_build_query($filters));
exit;
