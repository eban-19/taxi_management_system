<?php

declare(strict_types=1);

class OtpService
{
    // DEVELOPMENT-ONLY: Set DEV_FIXED_OTP_ENABLED to false in production
    // to generate cryptographically random 6-digit OTPs and integrate SMS/email delivery.
    public const DEV_FIXED_OTP_ENABLED = true;
    public const DEV_FIXED_OTP = '123456';

    public const OTP_EXPIRY_MINUTES = 10;
    public const MAX_ATTEMPTS = 5;
    public const RATE_LIMIT_SECONDS = 30;
    public const MAX_ISSUES_PER_HOUR = 5;

    private static function generateOtpCode(): string
    {
        if (self::DEV_FIXED_OTP_ENABLED) {
            return self::DEV_FIXED_OTP;
        }

        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    private static function encryptionKey(): string
    {
        $appSecret = getenv('APP_SECRET');
        if ($appSecret !== false && $appSecret !== '') {
            return hash('sha256', 'taxi_otp_dev_delivery_key|' . $appSecret, true);
        }

        $config = Database::getConfig();
        $seed = ($config['database'] ?? 'taxi') . '|' . ($config['username'] ?? 'root') . '|' . ($config['password'] ?? '');
        return hash('sha256', 'taxi_otp_dev_delivery_key|' . $seed, true);
    }

    public static function encryptForDevDelivery(string $otp): string
    {
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($otp, 'AES-256-CBC', self::encryptionKey(), OPENSSL_RAW_DATA, $iv);
        if ($cipher === false) {
            throw new RuntimeException('Unable to encrypt OTP.');
        }
        return base64_encode($iv . $cipher);
    }

    public static function decryptForDevDelivery(?string $payload): ?string
    {
        if ($payload === null || $payload === '') {
            return null;
        }
        $raw = base64_decode($payload, true);
        if ($raw === false || strlen($raw) <= 16) {
            return null;
        }
        $iv = substr($raw, 0, 16);
        $cipher = substr($raw, 16);
        $plain = openssl_decrypt($cipher, 'AES-256-CBC', self::encryptionKey(), OPENSSL_RAW_DATA, $iv);
        return $plain === false ? null : $plain;
    }

    /**
     * Generates a 6-digit cryptographically random OTP, invalidates prior unverified OTPs
     * of the same type for the booking, and stores only its hash + encrypted dev-delivery payload.
     */
    public static function issue(PDO $db, int $bookingId, string $type): array
    {
        if (!in_array($type, ['PICKUP', 'COMPLETION'], true)) {
            throw new InvalidArgumentException('Invalid OTP verification type.');
        }

        // Cooldown check (prevent rapid spam)
        $recentStmt = $db->prepare(
            'SELECT created_at FROM booking_verifications
             WHERE booking_id = :booking_id AND verification_type = :type
             ORDER BY id DESC LIMIT 1'
        );
        $recentStmt->execute(['booking_id' => $bookingId, 'type' => $type]);
        $lastCreated = $recentStmt->fetchColumn();

        if ($lastCreated !== false) {
            $elapsed = time() - strtotime((string) $lastCreated);
            if ($elapsed < self::RATE_LIMIT_SECONDS) {
                $wait = self::RATE_LIMIT_SECONDS - $elapsed;
                return [
                    'ok' => false,
                    'status' => 429,
                    'message' => "Please wait {$wait} seconds before requesting a new OTP.",
                ];
            }
        }

        // Hourly cap check
        $hourStmt = $db->prepare(
            'SELECT COUNT(*) FROM booking_verifications
             WHERE booking_id = :booking_id
               AND verification_type = :type
               AND created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)'
        );
        $hourStmt->execute(['booking_id' => $bookingId, 'type' => $type]);
        if ((int) $hourStmt->fetchColumn() >= self::MAX_ISSUES_PER_HOUR) {
            return [
                'ok' => false,
                'status' => 429,
                'message' => 'Maximum OTP generation limit reached for this hour. Contact support or an Admin.',
            ];
        }

        // Invalidate previous active OTPs for this booking + type
        $db->prepare(
            'UPDATE booking_verifications
             SET invalidated_at = NOW(), otp_encrypted = NULL
             WHERE booking_id = :booking_id
               AND verification_type = :type
               AND verified_at IS NULL
               AND invalidated_at IS NULL'
        )->execute(['booking_id' => $bookingId, 'type' => $type]);

        $otp = self::generateOtpCode();
        $otpHash = password_hash($otp, PASSWORD_DEFAULT);
        $otpEncrypted = self::encryptForDevDelivery($otp);
        $expiresAt = date('Y-m-d H:i:s', time() + (self::OTP_EXPIRY_MINUTES * 60));

        $insert = $db->prepare(
            'INSERT INTO booking_verifications
                (booking_id, verification_type, otp_hash, otp_encrypted, expires_at)
             VALUES
                (:booking_id, :type, :otp_hash, :otp_encrypted, :expires_at)'
        );
        $insert->execute([
            'booking_id' => $bookingId,
            'type' => $type,
            'otp_hash' => $otpHash,
            'otp_encrypted' => $otpEncrypted,
            'expires_at' => $expiresAt,
        ]);

        return [
            'ok' => true,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Verifies a submitted 6-digit OTP for a booking and verification type.
     */
    public static function verify(PDO $db, int $bookingId, string $type, string $submittedOtp): array
    {
        if (!preg_match('/^\d{6}$/', $submittedOtp)) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'OTP must be a 6-digit numeric code.',
            ];
        }

        $stmt = $db->prepare(
            'SELECT id, otp_hash, expires_at, attempt_count, verified_at, invalidated_at
             FROM booking_verifications
             WHERE booking_id = :booking_id AND verification_type = :type
             ORDER BY id DESC
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute(['booking_id' => $bookingId, 'type' => $type]);
        $record = $stmt->fetch();

        if (!$record) {
            return [
                'ok' => false,
                'status' => 409,
                'message' => 'No active OTP has been generated for this step. Click Arrived first.',
            ];
        }

        if ($record['verified_at'] !== null || $record['invalidated_at'] !== null) {
            return [
                'ok' => false,
                'status' => 409,
                'message' => 'This OTP has already been used or invalidated. Request a new OTP.',
            ];
        }

        if (strtotime((string) $record['expires_at']) < time()) {
            $db->prepare('UPDATE booking_verifications SET invalidated_at = NOW(), otp_encrypted = NULL WHERE id = :id')
               ->execute(['id' => $record['id']]);
            return [
                'ok' => false,
                'status' => 409,
                'message' => 'OTP has expired. Please generate a new OTP.',
            ];
        }

        if ((int) $record['attempt_count'] >= self::MAX_ATTEMPTS) {
            return [
                'ok' => false,
                'status' => 429,
                'message' => 'Too many invalid OTP attempts. Please generate a new OTP.',
            ];
        }

        if (!password_verify($submittedOtp, (string) $record['otp_hash'])) {
            $newAttempts = (int) $record['attempt_count'] + 1;
            $db->prepare('UPDATE booking_verifications SET attempt_count = :attempts WHERE id = :id')
               ->execute(['attempts' => $newAttempts, 'id' => $record['id']]);

            $remaining = max(0, self::MAX_ATTEMPTS - $newAttempts);
            return [
                'ok' => false,
                'status' => 422,
                'message' => "Invalid OTP code. {$remaining} attempt(s) remaining.",
            ];
        }

        $db->prepare(
            'UPDATE booking_verifications
             SET verified_at = NOW(), otp_encrypted = NULL
             WHERE id = :id'
        )->execute(['id' => $record['id']]);

        return ['ok' => true];
    }
}
