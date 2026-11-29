<?php
// check_new_messages.php — AJAX endpoint for polling new messages

require 'config.php';
require 'auth_check.php';

header('Content-Type: application/json');

$current_user_id = (int)$_SESSION['user_id'];
$other_user_id = isset($_GET['with']) ? (int)$_GET['with'] : 0;

if ($other_user_id <= 0) {
    echo json_encode(['new' => false]);
    exit();
}

// Check if there are unread messages from the other user
$stmt = $conn->prepare("
    SELECT COUNT(*) as count 
    FROM messages 
    WHERE sender_id = ? AND receiver_id = ? AND is_read = 0
");
$stmt->bind_param('ii', $other_user_id, $current_user_id);
$stmt->execute();
$result = $stmt->get_result()->fetch_assoc();
$stmt->close();

echo json_encode(['new' => ($result['count'] > 0)]);