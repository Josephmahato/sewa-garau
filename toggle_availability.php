<?php
// toggle_availability.php — AJAX endpoint to toggle worker is_available flag
// Called via fetch() from edit-worker.php or worker-profile.php (own profile)

require 'config.php';
require 'auth_check.php'; // sets $_SESSION['user_id']

header('Content-Type: application/json');

// FIX: CSRF token check
$token = $_POST['csrf_token'] ?? '';
if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    echo json_encode(['success' => false, 'message' => 'Invalid token']);
    exit();
}

// Guard: workers only
if ($_SESSION['user_role'] !== 'worker') {
    echo json_encode(['success' => false, 'message' => 'Not a worker account.']);
    exit();
}

// Guard: POST only
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit();
}

$user_id = (int)$_SESSION['user_id'];

// Fetch current status
$stmt = $conn->prepare("SELECT id, is_available FROM workers WHERE user_id = ? LIMIT 1");
$stmt->bind_param('i', $user_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    echo json_encode(['success' => false, 'message' => 'Worker profile not found.']);
    exit();
}

$worker = $result->fetch_assoc();
$stmt->close();

// Toggle the value
$new_status = $worker['is_available'] ? 0 : 1;

$upd = $conn->prepare("UPDATE workers SET is_available = ? WHERE id = ?");
$upd->bind_param('ii', $new_status, $worker['id']);

if ($upd->execute()) {
    $upd->close();
    echo json_encode([
        'success'      => true,
        'is_available' => $new_status,
        'label'        => $new_status ? 'Available' : 'Unavailable',
    ]);
} else {
    $upd->close();
    echo json_encode(['success' => false, 'message' => 'Database error.']);
}