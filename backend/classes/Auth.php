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

        // Approved DRIVER accounts must also have an APPROVED driver record.
        if ($user['role'] === 'DRIVER') {
            $driverStmt = $db->prepare(
                'SELECT id, verification_status
                 FROM drivers
                 WHERE user_id = :user_id
                 LIMIT 1'
            );
            $driverStmt->execute(['user_id' => $user['id']]);
            $driver = $driverStmt->fetch();

            if (!$driver || $driver['verification_status'] !== 'APPROVED') {
                Session::destroy();
                return null;
            }

            $user['driver_id'] = (int) $driver['id'];
            $user['verification_status'] = $driver['verification_status'];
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

    /**
     * Requires an authenticated, ACTIVE, and APPROVED DRIVER account.
     * Returns ['user' => ..., 'driver' => ...].
     */
    public static function requireDriver(): array
    {
        $user = self::requireRole(['DRIVER']);
        $db = Database::getConnection();

        $stmt = $db->prepare(
            'SELECT
                d.id,
                d.user_id,
                d.vehicle_id,
                d.full_name,
                d.phone,
                d.license_number,
                d.availability_status,
                d.verification_status,
                d.is_online,
                d.last_online_at,
                d.created_at,
                d.updated_at
             FROM drivers d
             WHERE d.user_id = :user_id
             LIMIT 1'
        );
        $stmt->execute(['user_id' => (int) $user['id']]);
        $driver = $stmt->fetch();

        if (!$driver || $driver['verification_status'] !== 'APPROVED') {
            ApiResponse::send([
                'success' => false,
                'message' => 'Your driver account is not approved.'
            ], 403);
        }

        return [
            'user' => $user,
            'driver' => $driver,
        ];
    }
}
