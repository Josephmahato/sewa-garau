<?php
// mailer_config.php — Sends OTP emails via SMTP (Gmail example)
//
// SETUP REQUIRED (one-time):
// 1. Install PHPMailer via Composer. In your project root:
//      composer require phpmailer/phpmailer
//    This creates a vendor/ folder with vendor/autoload.php
//
// 2. Create a Gmail "App Password" (NOT your real Gmail password):
//      - Go to https://myaccount.google.com/apppasswords
//      - You need 2-Step Verification enabled on the Gmail account first
//      - Generate an app password for "Mail" and copy the 16-character code
//
// 3. Fill in SMTP_USERNAME and SMTP_PASSWORD below with that Gmail address
//    and the 16-character app password (not your normal login password).

require_once __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_USERNAME', 'grgsaimon143@gmail.com');       // TODO: change this
define('SMTP_PASSWORD', 'nypx kksv arpa hsea');          // TODO: Gmail App Password (16 chars)
define('SMTP_PORT', 587);
define('SMTP_FROM_NAME', 'Sewa Garau');

/**
 * Sends a 6-digit OTP code to the given email address.
 * Returns true on success, false on failure (check error_log for details).
 */
function sendOtpEmail($toEmail, $toName, $otpCode, $purpose = 'login') {
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USERNAME;
        $mail->Password   = SMTP_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;

        $mail->setFrom(SMTP_USERNAME, SMTP_FROM_NAME);
        $mail->addAddress($toEmail, $toName);

        $subject = $purpose === 'register'
            ? 'Verify your Sewa Garau account'
            : 'Your Sewa Garau login code';

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = '
            <div style="font-family:sans-serif;max-width:420px;margin:0 auto;">
                <h2 style="color:#075e54;">Sewa Garau</h2>
                <p>Hi ' . htmlspecialchars($toName) . ',</p>
                <p>Your one-time verification code is:</p>
                <div style="font-size:32px;font-weight:700;letter-spacing:6px;background:#e8f8ef;color:#075e54;padding:16px;text-align:center;border-radius:10px;margin:16px 0;">' . $otpCode . '</div>
                <p style="color:#667781;font-size:0.9rem;">This code expires in ' . OTP_EXPIRY_MINUTES . ' minutes. If you did not request this, you can safely ignore this email.</p>
            </div>
        ';
        $mail->AltBody = "Your Sewa Garau verification code is: $otpCode (expires in " . OTP_EXPIRY_MINUTES . " minutes)";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('OTP email failed: ' . $mail->ErrorInfo);
        return false;
    }
}