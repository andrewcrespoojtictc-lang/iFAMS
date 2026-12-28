<?php

// Load the project-local .env file without requiring an additional package.
    require_once dirname(__DIR__, 3) . '/shared/database/env.php';
require_once dirname(__DIR__, 3) . '/shared/database/env.php';
require_once dirname(__DIR__, 3) . '/shared/database/env.php';
require_once dirname(__DIR__, 3) . '/shared/database/env.php';
require_once dirname(__DIR__, 3) . '/shared/database/env.php';
require_once dirname(__DIR__, 3) . '/shared/database/env.php';
require_once dirname(__DIR__, 3) . '/shared/database/env.php';
require_once dirname(__DIR__, 3) . '/shared/database/env.php';
require_once dirname(__DIR__, 3) . '/shared/database/env.php';
require_once dirname(__DIR__, 3) . '/shared/database/env.php';
$dotenvPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . '.env';
$dotenvValues = fams_load_env_file($dotenvPath);

$host = getenv('BANKADVICE_DB_HOST') ?: ($dotenvValues['DB_HOST'] ?? 'localhost');
$port = getenv('BANKADVICE_DB_PORT') ?: ($dotenvValues['DB_PORT'] ?? '5432');
$dbname = getenv('BANKADVICE_DB_NAME') ?: ($dotenvValues['DB_NAME'] ?? 'Bank_advice');
$dbuser = getenv('BANKADVICE_DB_USER') ?: ($dotenvValues['DB_USER'] ?? '');
$dbpass = getenv('BANKADVICE_DB_PASSWORD') ?: ($dotenvValues['DB_PASS'] ?? '');

if ($dbuser === '' || $dbpass === '') {
    error_log('Database credentials are missing. Configure the project .env file.');
    http_response_code(500);
    die('Database connection error.');
}

try {
    $dsn = "pgsql:host=$host;port=$port;dbname=$dbname";
    $conn = new PDO($dsn, $dbuser, $dbpass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $conn->exec("SET NAMES 'UTF8'");
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    die('Database connection error.');
}
