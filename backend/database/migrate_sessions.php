<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This script can only run from the command line.\n");
}

require_once __DIR__ . '/../classes/Database.php';

try {
    $db = Database::getConnection();

    $db->exec(
        "CREATE TABLE IF NOT EXISTS `php_sessions` (
          `id` varchar(128) COLLATE utf8mb4_unicode_ci NOT NULL,
          `data` mediumblob NOT NULL,
          `last_activity` int unsigned NOT NULL,
          PRIMARY KEY (`id`),
          KEY `idx_php_sessions_activity` (`last_activity`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    echo "Ensured table php_sessions.\n";
    echo "Migration 005 completed successfully.\n";
} catch (Throwable $e) {
    error_log($e->getMessage());
    fwrite(STDERR, "Migration 005 failed: " . $e->getMessage() . "\n");
    exit(1);
}
