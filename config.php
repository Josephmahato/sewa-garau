<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ob_start();
header('X-Frame-Options: DENY'); header('X-Content-Type-Options: nosniff'); header('X-XSS-Protection: 1; mode=block'); header('Referrer-Policy: strict-origin-when-cross-origin');
// ─────────────────────────────────────────
// Database Configuration Constants
// ─────────────────────────────────────────
define('DB_HOST', 'localhost');
define('DB_USER', 'root');       // XAMPP default username
define('DB_PASS', '');           // XAMPP default password (empty)
define('DB_NAME', 'sewagarau');

// ─────────────────────────────────────────
// Open MySQLi Connection
// ─────────────────────────────────────────
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

// ─────────────────────────────────────────
// Check Connection
// ─────────────────────────────────────────
if ($conn->connect_error) {
    echo '<!DOCTYPE html>
    <html lang="en">
    <head><meta charset="UTF-8"><title>Connection Error</title></head>
    <body style="font-family: sans-serif; text-align: center; margin-top: 80px;">
        <h2 style="color: #c0392b;">⚠️ Could not connect to the database.</h2>
        <p>Please make sure MySQL is running in XAMPP and try again.</p>
    </body>
    </html>';
    exit();
}

// Set charset to utf8mb4 (supports Nepali text + emojis)
$conn->set_charset('utf8mb4');

// ─────────────────────────────────────────
// PDO Connection (used by admin panel)
// ─────────────────────────────────────────
try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
} catch (PDOException $e) {
    die('Database connection failed. Please try again later.');
}

// ─────────────────────────────────────────
// Base URL (used by admin panel & assets)
// ─────────────────────────────────────────
define('BASE_URL', 'http://localhost/sewagarau1');

// ─────────────────────────────────────────
// eSewa Payment Configuration
// ─────────────────────────────────────────
// TEST MODE (use these for development)
define('ESEWA_MERCHANT_ID', 'EPAYTEST');
define('ESEWA_SECRET_KEY',  '8gBm/:&EnhH.1/q');
define('ESEWA_GATEWAY_URL', 'https://rc-epay.esewa.com.np/api/epay/main/v2/form');

// LIVE MODE (switch to these when going live)
// define('ESEWA_MERCHANT_ID', 'YOUR_LIVE_MERCHANT_CODE');
// define('ESEWA_SECRET_KEY',  'YOUR_LIVE_SECRET_KEY');
// define('ESEWA_GATEWAY_URL', 'https://epay.esewa.com.np/api/epay/main/v2/form');

// Success & Failure redirect URLs (eSewa sends user back here after payment)
define('ESEWA_SUCCESS_URL', 'http://localhost/sewagarau1/esewa_success.php');
define('ESEWA_FAILURE_URL', 'http://localhost/sewagarau1/esewa_failure.php');

// ─────────────────────────────────────────
// Helper: Generate unique transaction UUID
// ─────────────────────────────────────────
function generateTransactionUUID() {
    return uniqid('sewa_', true) . '_' . time();
}

// ─────────────────────────────────────────
// Helper: Generate eSewa HMAC-SHA256 signature
// ─────────────────────────────────────────
// ─────────────────────────────────────────
// Helper: Generate eSewa HMAC-SHA256 signature (v2 API)
// ─────────────────────────────────────────
function generateEsewaSignature($total_amount, $transaction_uuid) {
    // eSewa v2 requires: total_amount,transaction_uuid,product_code
    // in EXACTLY this order, no extra fields in signature string
    $data = "total_amount={$total_amount},transaction_uuid={$transaction_uuid},product_code=" . ESEWA_MERCHANT_ID;
    $signature = hash_hmac('sha256', $data, ESEWA_SECRET_KEY, true);
    return base64_encode($signature);
}
// ─────────────────────────────────────────
// Helper: Get pending booking count for user
// ─────────────────────────────────────────
function getPendingBookingCount($conn, $user_id, $user_role) {
    if ($user_role === 'customer') {
        $stmt = $conn->prepare("SELECT COUNT(*) as c FROM bookings WHERE customer_id = ? AND status IN ('pending', 'confirmed')");
    } else {
        $stmt = $conn->prepare("
            SELECT COUNT(*) as c FROM bookings b
            JOIN workers w ON b.worker_id = w.id
            WHERE w.user_id = ? AND b.status IN ('confirmed', 'in_progress')
        ");
    }
    $stmt->bind_param('i', $user_id);
    $stmt->execute();
    $result = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return (int)$result['c'];
}