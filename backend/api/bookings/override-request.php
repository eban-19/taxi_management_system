<?php

declare(strict_types=1);

require_once __DIR__ . '/../../classes/Auth.php';
require_once __DIR__ . '/../../classes/Csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    ApiResponse::send([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$user = Auth::requireRole(['ADMIN', 'MANAGER']);

if (!Csrf::validate()) {
    ApiResponse::send([
        'success' => false,
        'message' => 'Invalid or missing CSRF token.'
    ], 403);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    ApiResponse::send(['success' => false, 'message' => 'Invalid JSON request body.'], 400);
}

$bookingId = filter_var($input['booking_id'] ?? ($_GET['id'] ?? null), FILTER_VALIDATE_INT);
$targetStatus = strtoupper(trim((string) ($input['target_status'] ?? 'COMPLETED')));
$reason = $input['reason'] ?? '';
$explanation = $input['explanation'] ?? '';
$evidenceNote = $input['evidence_note'] ?? null;

if (!$bookingId || $bookingId < 1) {
    ApiResponse::send(['success' => false, 'message' => 'A valid booking_id is required.'], 422);
}

if (!in_array($targetStatus, ['COMPLETED', 'CANCELLED'], true)) {
    ApiResponse::send(['success' => false, 'message' => 'target_status must be COMPLETED or CANCELLED.'], 422);
}

if (!is_string($reason) || !is_string($explanation) || ($evidenceNote !== null && !is_string($evidenceNote))) {
    ApiResponse::send(['success' => false, 'message' => 'Reason, explanation, and evidence_note must be strings.'], 400);
}

$reason = trim($reason);
$explanation = trim($explanation);
$evidenceNote = $evidenceNote === null ? null : trim($evidenceNote);

if ($reason === '' || strlen($reason) > 255) {
    ApiResponse::send(['success' => false, 'message' => 'A mandatory reason (1-255 characters) is required.'], 422);
}

if ($explanation === '' || strlen($explanation) > 2000) {
    ApiResponse::send(['success' => false, 'message' => 'A detailed explanation (1-2000 characters) is required.'], 422);
}

try {
    $db = Database::getConnection();
    $db->beginTransaction();

    $bookingStmt = $db->prepare(
        'SELECT id, booking_reference, booking_status
         FROM bookings
         WHERE id = :id
         FOR UPDATE'
    );
    $bookingStmt->execute(['id' => $bookingId]);
    $booking = $bookingStmt->fetch();

    if (!$booking) {
        $db->rollBack();
        ApiResponse::send(['success' => false, 'message' => 'Booking not found.'], 404);
    }

    if (in_array($booking['booking_status'], ['COMPLETED', 'CANCELLED', 'REJECTED'], true)) {
        $db->rollBack();
        ApiResponse::send([
            'success' => false,
            'message' => "Booking is already in terminal status {$booking['booking_status']}."
        ], 409);
    }

    $dupStmt = $db->prepare(
        "SELECT id FROM booking_override_requests
         WHERE booking_id = :booking_id AND status = 'PENDING'
         LIMIT 1"
    );
    $dupStmt->execute(['booking_id' => $bookingId]);
    if ($dupStmt->fetch()) {
        $db->rollBack();
        ApiResponse::send([
            'success' => false,
            'message' => 'A pending override request already exists for this booking.'
        ], 409);
    }

    $insert = $db->prepare(
        "INSERT INTO booking_override_requests
            (booking_id, requested_by, requested_role, target_status, reason, explanation, evidence_note, status)
         VALUES
            (:booking_id, :requested_by, :requested_role, :target_status, :reason, :explanation, :evidence_note, 'PENDING')"
    );
    $insert->execute([
        'booking_id' => $bookingId,
        'requested_by' => (int) $user['id'],
        'requested_role' => $user['role'],
        'target_status' => $targetStatus,
        'reason' => $reason,
        'explanation' => $explanation,
        'evidence_note' => ($evidenceNote !== null && $evidenceNote !== '') ? $evidenceNote : null,
    ]);

    $requestId = (int) $db->lastInsertId();
    $db->commit();

    ApiResponse::send([
        'success' => true,
        'message' => 'Override request submitted for Admin review.',
        'data' => [
            'override_request_id' => $requestId,
            'booking_id' => $bookingId,
            'booking_reference' => $booking['booking_reference'],
            'target_status' => $targetStatus,
            'status' => 'PENDING',
        ]
    ], 201);
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }

    error_log($e->getMessage());

    ApiResponse::send([
        'success' => false,
        'message' => 'Unable to submit override request.'
    ], 500);
}
