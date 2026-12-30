<?php

declare(strict_types=1);

require_once __DIR__ . '/Session.php';

class Csrf
{
    public static function token(): string
    {
        Session::start();

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    public static function validate(): bool
    {
        Session::start();

        $submittedToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $storedToken = $_SESSION['csrf_token'] ?? '';

        return is_string($submittedToken)
            && is_string($storedToken)
            && $submittedToken !== ''
            && hash_equals($storedToken, $submittedToken);
    }
}
