<?php

declare(strict_types=1);

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ApiResponse.php';

class ExternalAuth
{
    /**
     * Authenticates an external consuming group's backend using X-API-Key and X-API-Secret headers.
     * Never uses PHP sessions or CSRF tokens.
     */
    public static function requireConsumer(): array
    {
        $apiKey = trim((string) ($_SERVER['HTTP_X_API_KEY'] ?? ''));
        $apiSecret = (string) ($_SERVER['HTTP_X_API_SECRET'] ?? '');

        if ($apiKey === '' || $apiSecret === '') {
            ApiResponse::send([
                'success' => false,
                'message' => 'Missing API credentials. Provide X-API-Key and X-API-Secret headers.'
            ], 401);
        }

        try {
            $db = Database::getConnection();
            $stmt = $db->prepare(
                'SELECT id, consumer_code, consumer_name, api_key, api_secret_hash, status
                 FROM api_consumers
                 WHERE api_key = :api_key
                 LIMIT 1'
            );
            $stmt->execute(['api_key' => $apiKey]);
            $consumer = $stmt->fetch();

            if (!$consumer || !password_verify($apiSecret, (string) $consumer['api_secret_hash'])) {
                ApiResponse::send([
                    'success' => false,
                    'message' => 'Invalid API credentials.'
                ], 401);
            }

            if ($consumer['status'] !== 'ACTIVE') {
                ApiResponse::send([
                    'success' => false,
                    'message' => 'API consumer account is inactive.'
                ], 403);
            }

            $db->prepare('UPDATE api_consumers SET last_used_at = NOW() WHERE id = :id')
               ->execute(['id' => (int) $consumer['id']]);

            return [
                'id' => (int) $consumer['id'],
                'consumer_code' => $consumer['consumer_code'],
                'consumer_name' => $consumer['consumer_name'],
                'api_key' => $consumer['api_key'],
                'status' => $consumer['status'],
            ];
        } catch (Throwable $e) {
            error_log('ExternalAuth error: ' . $e->getMessage());
            ApiResponse::send([
                'success' => false,
                'message' => 'Authentication service temporarily unavailable.'
            ], 503);
        }
    }

    /**
     * Resolves and validates external_customer_id from header, JSON body, or query string.
     */
    public static function requireExternalCustomerId(?array $input = null): string
    {
        $raw = $_SERVER['HTTP_X_EXTERNAL_CUSTOMER_ID']
            ?? ($input['external_customer_id'] ?? ($_GET['external_customer_id'] ?? ''));

        if (!is_string($raw) && !is_int($raw)) {
            ApiResponse::send([
                'success' => false,
                'message' => 'external_customer_id must be a valid string or integer.'
            ], 422);
        }

        $customerId = trim((string) $raw);
        if ($customerId === '' || strlen($customerId) > 120) {
            ApiResponse::send([
                'success' => false,
                'message' => 'A valid external_customer_id (1-120 characters) is required.'
            ], 422);
        }

        return $customerId;
    }
}
