<?php
// Add this to your existing login.php AFTER successful password verification
// and AFTER fetching the user row from database

// Example placement (adapt to your actual login code):

/*
// After: $user = $result->fetch_assoc(); // or however you fetch the user

$_SESSION['user_id']    = $user['id'];
$_SESSION['user_name']  = $user['name'];
$_SESSION['user_role']  = $user['role'];      // 'customer' or 'worker'
$_SESSION['user_photo'] = $user['profile_photo'] ? 'uploads/profiles/' . $user['profile_photo'] : '';

// Redirect based on role or to index
header('Location: index.php');
exit();
*/

// ── FULL EXAMPLE LOGIN.PHP (if you need a complete replacement) ──

session_start();
require 'config.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Please fill in all fields';
    } else {
        $stmt = $conn->prepare("SELECT id, name, email, password, role, profile_photo FROM users WHERE email = ?");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id']    = $user['id'];
            $_SESSION['user_name']  = $user['name'];
            $_SESSION['user_role']  = $user['role'];
            $_SESSION['user_photo'] = $user['profile_photo'] ? 'uploads/profiles/' . $user['profile_photo'] : '';

            header('Location: index.php');
            exit();
        } else {
            $error = 'Invalid email or password';
        }
    }
}
?>
<!-- If you already have a login.php, just make sure the session lines above are added -->