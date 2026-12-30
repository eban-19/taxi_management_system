<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Session.php';
require_once __DIR__ . '/ApiResponse.php';

class Auth
{
    public static function user(): ?array
    {
        Session::start();

        if (!isset($_SESSION['user_id'])) {
            return null;
        }

        $db = Database::getConnection();

        $stmt = $db->prepare(
            'SELECT id, full_name, email, phone, role, status
             FROM users
             WHERE id = :id
             LIMIT 1'
        );

        $stmt->execute(['id' => $_SESSION['user_id']]);

        $user = $stmt->fetch();

        if (!$user || $user['status'] !== 'ACTIVE') {
            Session::destroy();
            return null;
        }

        // Always use the latest role stored in the database.
        $_SESSION['role'] = $user['role'];

        return $user;
    }

    public static function requireAuth(): array
    {
        $user = self::user();

        if ($user === null) {
            ApiResponse::send([
                'success' => false,
                'message' => 'Authentication required.'
            ], 401);
        }

        return $user;
    }

    public static function requireRole(array $allowedRoles): array
    {
        $user = self::requireAuth();

        if (!in_array($user['role'], $allowedRoles, true)) {
            ApiResponse::send([
                'success' => false,
                'message' => 'You do not have permission to perform this action.'
            ], 403);
        }

        return $user;
    }
}
