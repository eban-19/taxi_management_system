<?php

declare(strict_types=1);

require_once __DIR__ . '/../classes/Auth.php';

function currentPageUser(): ?array
{
    return Auth::user();
}

function requirePageRole(array $allowedRoles): array
{
    $user = Auth::user();

    if ($user === null) {
        header('Location: /taxi_management_system/auth/login.php');
        exit;
    }

    if (!in_array($user['role'], $allowedRoles, true)) {
        if ($user['role'] === 'CUSTOMER') {
            header('Location: /taxi_management_system/tourist/index.php');
        } elseif ($user['role'] === 'DRIVER') {
            header('Location: /taxi_management_system/driver/dashboard.php');
        } else {
            header('Location: /taxi_management_system/admin/dashboard.php');
        }
        exit;
    }

    return $user;
}
