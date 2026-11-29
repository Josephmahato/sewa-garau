<?php
// send_message.php — Handle message submission

require 'config.php';
require 'auth_check.php';

$current_user_id = (int)$_SESSION['user_id'];

// ── Only accept POST ─────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: messages.php');
    exit();
}

// ── Validate inputs ──────────────────────────────────────
$receiver_id = isset($_POST['receiver_id']) ? (int)$_POST['receiver_id'] : 0;
$message     = isset($_POST['message']) ? trim($_POST['message']) : '';

// Guard: can't message yourself
if ($receiver_id === $current_user_id || $receiver_id <= 0) {
    header('Location: messages.php');
    exit();
}

// Guard: message must not be empty
if ($message === '') {
    header("Location: conversation.php?with=$receiver_id");
    exit();
}

// Guard: receiver must exist
$check = $conn->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
$check->bind_param('i', $receiver_id);
$check->execute();
$check->store_result();

if ($check->num_rows === 0) {
    $check->close();
    header('Location: messages.php');
    exit();
}
$check->close();

// ── Insert message ───────────────────────────────────────
$stmt = $conn->prepare("
    INSERT INTO messages (sender_id, receiver_id, message, is_read, created_at)
    VALUES (?, ?, ?, 0, NOW())
");
$stmt->bind_param('iis', $current_user_id, $receiver_id, $message);

if ($stmt->execute()) {
    $stmt->close();
    // Redirect back to conversation
    header("Location: conversation.php?with=$receiver_id");
    exit();
} else {
    $stmt->close();
    // On error, redirect back with a simple flag (optional enhancement)
    header("Location: conversation.php?with=$receiver_id&error=1");
    exit();
}