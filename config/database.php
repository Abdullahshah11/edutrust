<?php
// PostgreSQL PDO Connection for EduTrust (5th Semester Web Design & Development)
$databaseUrl = getenv('DATABASE_URL');
$sslmode = '';

if ($databaseUrl) {
    $parts = parse_url($databaseUrl);
    $host = $parts['host'] ?? 'localhost';
    $port = (string)($parts['port'] ?? '5432');
    $dbname = ltrim($parts['path'] ?? '', '/');
    $username = $parts['user'] ?? 'postgres';
    $password = $parts['pass'] ?? '';
    $sslmode = ';sslmode=require';
} else {
    $host = getenv('PGHOST') ?: 'localhost';
    $port = getenv('PGPORT') ?: '5432';
    $dbname = getenv('PGDATABASE') ?: 'edutrust_db';
    $username = getenv('PGUSER') ?: 'postgres';
    $password = getenv('PGPASSWORD') ?: 'abdul5566';

    if ($host !== 'localhost' && $host !== '127.0.0.1') {
        $sslmode = ';sslmode=require';
    }
}

$dsn = "pgsql:host={$host};port={$port};dbname={$dbname}{$sslmode}";

try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    die(
        '<div style="font-family:sans-serif;max-width:680px;margin:40px auto;padding:20px;border:1px solid #fecaca;background:#fef2f2;color:#991b1b;border-radius:10px;">'
        . '<h3>PostgreSQL Database Connection Failed</h3>'
        . '<p>Please ensure PostgreSQL is running, database <strong>' . htmlspecialchars($dbname, ENT_QUOTES, 'UTF-8') . '</strong> exists, and your SQL schema has been imported.</p>'
        . '<pre style="background:#fff;padding:10px;border-radius:6px;overflow:auto;">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>'
        . '</div>'
    );
}