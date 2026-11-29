<?php
// logout.php — Sewa Garau

// 1. Start the session so we can destroy it
session_start();

// 2. Clear all session data
$_SESSION = [];

// 3. Destroy the session cookie (completes the cleanup)
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// 4. Destroy the session file on the server
session_destroy();

// 5. Redirect to login
header('Location: login.php');
exit();
?>