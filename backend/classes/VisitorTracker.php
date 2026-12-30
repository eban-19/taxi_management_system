<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Session.php';

class VisitorTracker
{
    private const DEDUP_WINDOW_SECONDS = 1800; // 30 minutes per session per page

    public static function logPageView(string $pagePath): void
    {
        $pagePath = trim($pagePath);
        if ($pagePath === '') {
            return;
        }

        if (strlen($pagePath) > 255) {
            $pagePath = substr($pagePath, 0, 255);
        }

        try {
            Session::start();

            $now = time();
            $lastVisited = $_SESSION['visited_pages'][$pagePath] ?? null;

            if (is_int($lastVisited) && ($now - $lastVisited) < self::DEDUP_WINDOW_SECONDS) {
                return;
            }

            $_SESSION['visited_pages'][$pagePath] = $now;

            $userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
            $sessionId = session_id() !== '' ? session_id() : null;

            $db = Database::getConnection();
            $stmt = $db->prepare(
                'INSERT INTO visitor_logs (user_id, session_id, page_path)
                 VALUES (:user_id, :session_id, :page_path)'
            );
            $stmt->execute([
                'user_id' => $userId,
                'session_id' => $sessionId,
                'page_path' => $pagePath,
            ]);
        } catch (Throwable $e) {
            error_log('VisitorTracker error: ' . $e->getMessage());
        }
    }
}
