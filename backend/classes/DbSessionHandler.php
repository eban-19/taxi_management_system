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

    public function read(string $id): string|false
    {
        $db = Database::getConnection();
        $stmt = $db->prepare('SELECT data FROM php_sessions WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $data = $stmt->fetchColumn();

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
