<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../classes/Auth.php';
require_once __DIR__ . '/../../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'PATCH') {
    header('Allow: PATCH');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$admin = Auth::requireRole(['ADMIN']);

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$requestId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$requestId || $requestId < 1) {
    ApiResponse::send(['success' => false, 'message' => 'A valid override request ID is required.'], 400);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    ApiResponse::send(['success' => false, 'message' => 'Invalid JSON request body.'], 400);
}

$decision = strtoupper(trim((string) ($input['decision'] ?? $input['status'] ?? '')));
$reviewNote = isset($input['review_note']) && is_string($input['review_note']) ? trim($input['review_note']) : null;

if (!in_array($decision, ['APPROVED', 'REJECTED'], true)) {
    ApiResponse::send(['success' => false, 'message' => 'Decision must be APPROVED or REJECTED.'], 422);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $reqStmt = $db->prepare(
        'SELECT id, booking_id, requested_by, target_status, reason, status
         FROM booking_override_requests
         WHERE id = :id
         FOR UPDATE'
    );
    $reqStmt->execute(['id' => $requestId]);
    $override = $reqStmt->fetch();

    if (!$override) {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'Override request not found.'], 404);
    }

    if ($override['status'] !== 'PENDING') {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'This override request has already been reviewed.'], 409);
    }

    // Prevent self-approval of override requests.
    if ((int) $override['requested_by'] === (int) $admin['id']) {
        $db->rollBack();
        ApiResponse::send([
            'success' => false,
            'message' => 'You cannot approve or reject your own override request.'
        ], 403);
    }

    $bookingStmt = $db->prepare(
        'SELECT id, vehicle_id, driver_id, booking_status
         FROM bookings
         WHERE id = :id
         FOR UPDATE'
    );
    $bookingStmt->execute(['id' => (int) $override['booking_id']]);
    $booking = $bookingStmt->fetch();

    if (!$booking) {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'Associated booking not found.'], 404);
    }

    $db->prepare(
        'UPDATE booking_override_requests
         SET status = :status,
             reviewed_by = :reviewed_by,
             reviewed_at = NOW(),
             review_note = :review_note
         WHERE id = :id'
    )->execute([
        'status' => $decision,
        'reviewed_by' => (int) $admin['id'],
        'review_note' => ($reviewNote !== null && $reviewNote !== '') ? $reviewNote : null,
        'id' => $requestId,
    ]);

    if ($decision === 'APPROVED') {
        if (in_array($booking['booking_status'], ['COMPLETED', 'CANCELLED', 'REJECTED'], true)) {
            $db->rollBack();
            ApiResponse::send([
                'success' => false,
                'message' => "Cannot apply override because booking is already {$booking['booking_status']}."
            ], 409);
        }

        $targetStatus = $override['target_status'];
        $previousStatus = $booking['booking_status'];

        $completedSql = $targetStatus === 'COMPLETED'
            ? 'UPDATE bookings SET booking_status = :status, completed_at = COALESCE(completed_at, NOW()) WHERE id = :id'
            : 'UPDATE bookings SET booking_status = :status, cancelled_at = COALESCE(cancelled_at, NOW()) WHERE id = :id';

        $db->prepare($completedSql)->execute([
            'status' => $targetStatus,
            'id' => (int) $booking['id'],
        ]);

        $db->prepare(
            'UPDATE booking_verifications
             SET invalidated_at = NOW(), otp_encrypted = NULL
             WHERE booking_id = :booking_id
               AND verified_at IS NULL
               AND invalidated_at IS NULL'
        )->execute(['booking_id' => (int) $booking['id']]);

        if ($booking['vehicle_id'] !== null) {
            $otherVeh = $db->prepare(
                "SELECT COUNT(*) FROM bookings
                 WHERE vehicle_id = :vehicle_id AND id != :id AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
            );
            $otherVeh->execute(['vehicle_id' => $booking['vehicle_id'], 'id' => (int) $booking['id']]);
            if ((int) $otherVeh->fetchColumn() === 0) {
                $db->prepare(
                    "UPDATE vehicles SET availability_status = 'AVAILABLE'
                     WHERE id = :id AND availability_status = 'ASSIGNED'"
                )->execute(['id' => $booking['vehicle_id']]);
            }
        }

        if ($booking['driver_id'] !== null) {
            $otherDrv = $db->prepare(
                "SELECT COUNT(*) FROM bookings
                 WHERE driver_id = :driver_id AND id != :id AND booking_status IN ('CONFIRMED', 'IN_PROGRESS')"
            );
            $otherDrv->execute(['driver_id' => $booking['driver_id'], 'id' => (int) $booking['id']]);
            if ((int) $otherDrv->fetchColumn() === 0) {
                $db->prepare(
                    "UPDATE drivers SET availability_status = 'AVAILABLE'
                     WHERE id = :id AND availability_status = 'BUSY'"
                )->execute(['id' => $booking['driver_id']]);
            }
        }

        $auditReason = 'Admin-approved override: ' . $override['reason'];
        $db->prepare(
            "INSERT INTO booking_status_history
                (booking_id, previous_status, new_status, changed_by, changed_role, action_type, reason)
             VALUES
                (:booking_id, :previous_status, :new_status, :changed_by, 'ADMIN', 'OVERRIDE', :reason)"
        )->execute([
            'booking_id' => (int) $booking['id'],
            'previous_status' => $previousStatus,
            'new_status' => $targetStatus,
            'changed_by' => (int) $admin['id'],
            'reason' => $auditReason,
        ]);
    }

    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => "Override request $decision successfully.",
        'data' => [
            'override_request_id' => $requestId,
            'decision' => $decision,
            'booking_id' => (int) $booking['id'],
        ]
    ]);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to review override request.'
    ], 500);
}
