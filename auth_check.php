<?php
// auth_check.php — Include at the very top of any protected page
// Example: require 'auth_check.php';

// FIX: Generate CSRF token if not exists (needed for AJAX endpoints)
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}
?>