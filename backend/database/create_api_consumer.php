<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("This script can only run from the command line.\n");
}

require_once __DIR__ . '/../classes/Database.php';

/**
 * CLI-only API consumer provisioning tool.
 *
 * Usage:
 *   php backend/database/create_api_consumer.php GROUP_1 "Group 1 - Tour Management"
 *   php backend/database/create_api_consumer.php GROUP_1 "Group 1 - Tour Management" --rotate
 *
 * Generates a unique api_key and cryptographically random api_secret,
 * stores only password_hash(api_secret), and never logs secrets.
 */

$args = array_values(array_slice($argv, 1));
$rotate = false;
$positional = [];

foreach ($args as $arg) {
    if ($arg === '--rotate') {
        $rotate = true;
    } else {
        $positional[] = $arg;
    }
}

if (count($positional) < 2) {
    fwrite(STDERR, "Usage: php backend/database/create_api_consumer.php <CONSUMER_CODE> \"<CONSUMER_NAME>\" [--rotate]\n");
    fwrite(STDERR, "Example: php backend/database/create_api_consumer.php GROUP_1 \"Group 1 - Tour Management\"\n");
    exit(1);
}

$consumerCode = strtoupper(trim($positional[0]));
$consumerName = trim($positional[1]);

if (!preg_match('/^[A-Z0-9_]{2,50}$/', $consumerCode)) {
    fwrite(STDERR, "Invalid consumer_code. Use 2-50 uppercase letters, digits, or underscores (e.g. GROUP_1).\n");
    exit(1);
}

if ($consumerName === '' || strlen($consumerName) > 150) {
    fwrite(STDERR, "Invalid consumer_name. Must be 1-150 characters.\n");
    exit(1);
}

try {
    $db = Database::getConnection();

    $checkStmt = $db->prepare(
        'SELECT id, consumer_code, consumer_name, api_key, status FROM api_consumers WHERE consumer_code = :code LIMIT 1'
    );
    $checkStmt->execute(['code' => $consumerCode]);
    $existing = $checkStmt->fetch();

    if ($existing && !$rotate) {
        echo "Consumer {$consumerCode} already exists (api_key: {$existing['api_key']}, status: {$existing['status']}).\n";
        echo "Existing secret cannot be displayed. Pass --rotate only if you intend to invalidate the old secret and generate a new one.\n";
        exit(0);
    }

    $prefix = strtolower($consumerCode);
    $apiKey = 'tx_live_' . $prefix . '_' . bin2hex(random_bytes(12));
    $apiSecret = bin2hex(random_bytes(32));
    $apiSecretHash = password_hash($apiSecret, PASSWORD_DEFAULT);

    if ($existing && $rotate) {
        $updateStmt = $db->prepare(
            "UPDATE api_consumers
             SET consumer_name = :name,
                 api_key = :api_key,
                 api_secret_hash = :api_secret_hash,
                 status = 'ACTIVE'
             WHERE id = :id"
        );
        $updateStmt->execute([
            'name' => $consumerName,
            'api_key' => $apiKey,
            'api_secret_hash' => $apiSecretHash,
            'id' => (int) $existing['id'],
        ]);
        echo "Rotated API credentials for {$consumerCode} ({$consumerName}).\n";
    } else {
        $insertStmt = $db->prepare(
            "INSERT INTO api_consumers (consumer_code, consumer_name, api_key, api_secret_hash, status)
             VALUES (:code, :name, :api_key, :api_secret_hash, 'ACTIVE')"
        );
        $insertStmt->execute([
            'code' => $consumerCode,
            'name' => $consumerName,
            'api_key' => $apiKey,
            'api_secret_hash' => $apiSecretHash,
        ]);
        echo "Created API consumer {$consumerCode} ({$consumerName}).\n";
    }

    echo "------------------------------------------------------------\n";
    echo "X-API-Key:    {$apiKey}\n";
    echo "X-API-Secret: {$apiSecret}\n";
    echo "------------------------------------------------------------\n";
    echo "Store X-API-Secret securely now. It is hashed in the database and will not be shown again.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Failed to provision API consumer.\n");
    exit(1);
}
