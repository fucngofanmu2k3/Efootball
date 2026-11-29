<?php

$host = getenv('EFOOTBALL_DB_HOST') ?: '127.0.0.1';
$port = getenv('EFOOTBALL_DB_PORT') ?: '3306';
$dbname = getenv('EFOOTBALL_DB_NAME') ?: 'efootball_db';
$username = getenv('EFOOTBALL_DB_USER') ?: 'root';
$password = getenv('EFOOTBALL_DB_PASSWORD');

$pdo = new PDO(
    "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
    $username,
    $password === false ? '' : $password,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);
