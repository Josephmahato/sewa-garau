<?php
// otp_helper.php — Shared OTP generation, storage, and verification
// Include this AFTER config.php (needs $conn) and AFTER mailer_config.php (needs sendOtpEmail())
//
// Usage:
//   $code = createOtp($conn, 'user', $user_id, $email, 'login');
//   sendOtpEmail($email, $name, $code, 'login');
//   ...
//   $check = verifyOtp($conn, 'user', $user_id, 'login', $_POST['code']);
//   if ($check['success']) { ... }

define('OTP_LENGTH', 6);
define('OTP_EXPIRY_MINUTES', 10);
define('OTP_MAX_ATTEMPTS', 5);
define('OTP_RESEND_COOLDOWN_SECONDS', 45);

function generateOtpCode() {
    return str_pad((string)random_int(0, 999999), OTP_LENGTH, '0', STR_PAD_LEFT);
}

// identifierType: 'user' or 'admin'
// purpose: 'register' or 'login'
function createOtp($conn, $identifierType, $identifierId, $email, $purpose) {
    // Invalidate any previous unused codes of the same purpose for this identifier
    $inv = $conn->prepare("
        UPDATE otp_verifications
        SET is_used = 1
        WHERE identifier_type = ? AND identifier_id = ? AND purpose = ? AND is_used = 0
    ");
    $inv->bind_param('sis', $identifierType, $identifierId, $purpose);
    $inv->execute();
    $inv->close();

    $code = generateOtpCode();
    $expires = date('Y-m-d H:i:s', time() + (OTP_EXPIRY_MINUTES * 60));

    $ins = $conn->prepare("
        INSERT INTO otp_verifications (identifier_type, identifier_id, email, otp_code, purpose, expires_at)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $ins->bind_param('sissss', $identifierType, $identifierId, $email, $code, $purpose, $expires);
    $ins->execute();
    $ins->close();

    return $code;
}

// Returns ['success' => bool, 'message' => string]
function verifyOtp($conn, $identifierType, $identifierId, $purpose, $submittedCode) {
    $submittedCode = trim((string)$submittedCode);

    $stmt = $conn->prepare("
        SELECT id, otp_code, expires_at, attempts
        FROM otp_verifications
        WHERE identifier_type = ? AND identifier_id = ? AND purpose = ? AND is_used = 0
        ORDER BY id DESC LIMIT 1
    ");
    $stmt->bind_param('sis', $identifierType, $identifierId, $purpose);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        $stmt->close();
        return ['success' => false, 'message' => 'No active code found. Please request a new one.'];
    }

    $row = $result->fetch_assoc();
    $stmt->close();

    if ((int)$row['attempts'] >= OTP_MAX_ATTEMPTS) {
        return ['success' => false, 'message' => 'Too many incorrect attempts. Please request a new code.'];
    }

    if (strtotime($row['expires_at']) < time()) {
        return ['success' => false, 'message' => 'This code has expired. Please request a new one.'];
    }

    // Count this attempt regardless of outcome (rate limiting)
    $upd = $conn->prepare("UPDATE otp_verifications SET attempts = attempts + 1 WHERE id = ?");
    $upd->bind_param('i', $row['id']);
    $upd->execute();
    $upd->close();

    if (!hash_equals((string)$row['otp_code'], $submittedCode)) {
        return ['success' => false, 'message' => 'Incorrect code. Please try again.'];
    }

    // Mark as used so it can't be replayed
    $mark = $conn->prepare("UPDATE otp_verifications SET is_used = 1 WHERE id = ?");
    $mark->bind_param('i', $row['id']);
    $mark->execute();
    $mark->close();

    return ['success' => true, 'message' => 'Verified.'];
}

// Simple resend cooldown check — prevents spamming the mail server
function canResendOtp($conn, $identifierType, $identifierId, $purpose) {
    $stmt = $conn->prepare("
        SELECT created_at FROM otp_verifications
        WHERE identifier_type = ? AND identifier_id = ? AND purpose = ?
        ORDER BY id DESC LIMIT 1
    ");
    $stmt->bind_param('sis', $identifierType, $identifierId, $purpose);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) return true;

    $row = $result->fetch_assoc();
    $elapsed = time() - strtotime($row['created_at']);
    return $elapsed >= OTP_RESEND_COOLDOWN_SECONDS;
}