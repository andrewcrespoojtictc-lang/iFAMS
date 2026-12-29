<?php

$host = getenv("DB_HOST") ?: "localhost";
$port = getenv("DB_PORT") ?: "5432";
$dbname = getenv("DB_NAME") ?: "Bank_advice";
$dbuser = getenv("DB_USER") ?: "postgres";
$dbpass = getenv("DB_PASSWORD");

if ($dbpass === false || $dbpass === "") {
    throw new RuntimeException("Set the DB_PASSWORD environment variable before connecting to the database.");
}

$pdo = new PDO(
    "pgsql:host=$host;port=$port;dbname=$dbname",
    $dbuser,
    $dbpass
);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
