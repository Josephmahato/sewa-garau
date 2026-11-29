<?php
// release_payment.php — Worker marks booking complete, payment released

require 'config.php';
require 'auth_check.php';

header('Content-Type: application/json');

// Guard: workers only
if ($_SESSION['user_role'] !== 'worker') {
    echo json_encode(['success' => false, 'message' => 'Not authorized.']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// ── Only accept POST ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit();
}

$booking_id = isset($_POST['booking_id']) ? (int)$_POST['booking_id'] : 0;

if ($booking_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Invalid booking ID.']);
    exit();
}

// ── Verify worker owns this booking ──────────────────────
$stmt = $conn->prepare("
    SELECT b.id, b.status, b.worker_id, p.id as payment_id, p.status as payment_status
    FROM bookings b
    JOIN workers w ON b.worker_id = w.id
    LEFT JOIN payments p ON b.id = p.booking_id
    WHERE b.id = ? AND w.user_id = ? AND b.status = 'in_progress'
    LIMIT 1
");
$stmt->bind_param('ii', $booking_id, $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    echo json_encode(['success' => false, 'message' => 'Booking not found or not in progress.']);
    exit();
}

$booking = $result->fetch_assoc();
$stmt->close();

// ── Mark as completed ────────────────────────────────────
$conn->begin_transaction();
try {
    // Update booking
    $upd_book = $conn->prepare("UPDATE bookings SET status = 'completed' WHERE id = ?");
    $upd_book->bind_param('i', $booking_id);
    $upd_book->execute();
    $upd_book->close();

    // Update payment (mark as released if it was successful)
    if ($booking['payment_id'] && $booking['payment_status'] === 'success') {
        $upd_pay = $conn->prepare("UPDATE payments SET status = 'released' WHERE id = ?");
        $upd_pay->bind_param('i', $booking['payment_id']);
        $upd_pay->execute();
        $upd_pay->close();
    }

    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Booking marked as completed! Payment has been released.',
        'booking_id' => $booking_id
    ]);

} catch (Exception $e) {
    $conn->rollback();
    error_log('Release payment failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Failed to complete booking.']);
}