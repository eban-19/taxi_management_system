<?php

require_once __DIR__ . '/classes/Database.php';

try {
    $db = Database::getConnection();

    $stmt = $db->query('SELECT VERSION() AS mysql_version, DATABASE() AS database_name');

    $result = $stmt->fetch();

    echo "Database connection successful!" . PHP_EOL;
    echo "MySQL Version: " . $result['mysql_version'] . PHP_EOL;
    echo "Database: " . $result['database_name'] . PHP_EOL;

} catch (PDOException $e) {
    http_response_code(500);
    echo "Database connection failed." . PHP_EOL;
    error_log($e->getMessage());
}
