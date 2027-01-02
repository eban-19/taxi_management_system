<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';

class DbSessionHandler implements SessionHandlerInterface
{
    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    private static function ensureTable(PDO $db): void
    {
        $db->exec(
            "CREATE TABLE IF NOT EXISTS `php_sessions` (
              `id` varchar(128) COLLATE utf8mb4_unicode_ci NOT NULL,
              `data` mediumblob NOT NULL,
              `last_activity` int unsigned NOT NULL,
              PRIMARY KEY (`id`),
              KEY `idx_php_sessions_activity` (`last_activity`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    public function read(string $id): string|false
    {
        $db = Database::getConnection();
        try {
            $stmt = $db->prepare('SELECT data FROM php_sessions WHERE id = :id LIMIT 1');
            $stmt->execute(['id' => $id]);
            $data = $stmt->fetchColumn();
        } catch (PDOException $e) {
            if ($e->getCode() === '42S02') {
                self::ensureTable($db);
                $stmt = $db->prepare('SELECT data FROM php_sessions WHERE id = :id LIMIT 1');
                $stmt->execute(['id' => $id]);
                $data = $stmt->fetchColumn();
            } else {
                throw $e;
            }
        }

        return $data === false ? '' : (string) $data;
    }

    public function write(string $id, string $data): bool
    {
        $db = Database::getConnection();
        $stmt = $db->prepare(
            'REPLACE INTO php_sessions (id, data, last_activity) VALUES (:id, :data, :last_activity)'
        );

        return $stmt->execute([
            'id' => $id,
            'data' => $data,
            'last_activity' => time(),
        ]);
    }

    public function destroy(string $id): bool
    {
        $db = Database::getConnection();
        $stmt = $db->prepare('DELETE FROM php_sessions WHERE id = :id');
        return $stmt->execute(['id' => $id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $db = Database::getConnection();
        $stmt = $db->prepare('DELETE FROM php_sessions WHERE last_activity < :cutoff');
        $stmt->execute(['cutoff' => time() - $max_lifetime]);
        return $stmt->rowCount();
    }
}
