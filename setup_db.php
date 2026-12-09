<?php
require_once __DIR__ . '/config/database.php';

try {
    $sqlFile = __DIR__ . '/database/edutrust_pg.sql';
    if (!file_exists($sqlFile)) {
        throw new Exception("database/edutrust_pg.sql not found");
    }

    $sql = file_get_contents($sqlFile);
    $pdo->exec($sql);

    echo "<h2>Success! EduTrust tables imported into PostgreSQL.</h2>";
    echo "<p>Ab is setup_db.php file ko delete kar ke GitHub par push zaroor kar dein.</p>";
} catch (Throwable $e) {
    http_response_code(500);
    echo "<h3>Error:</h3><pre>" . htmlspecialchars($e->getMessage()) . "</pre>";
}