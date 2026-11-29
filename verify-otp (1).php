<?php
// verify-otp.php — Confirms the OTP sent during registration or login
// Reached via redirect from register.php or login.php, which must first set:
//   $_SESSION['pending_verify_user_id']
//   $_SESSION['pending_verify_email']
//   $_SESSION['pending_verify_name']
//   $_SESSION['pending_verify_role']      (only needed for login purpose)
//   $_SESSION['pending_verify_photo']     (only needed for login purpose)

require 'config.php';
require 'otp_helper.php';
require 'mailer_config.php';

$purpose = ($_GET['purpose'] ?? '') === 'register' ? 'register' : 'login';

// Must have a pending verification in progress
if (empty($_SESSION['pending_verify_user_id'])) {
    header('Location: login.php');
    exit();
}

$user_id = (int)$_SESSION['pending_verify_user_id'];
$email   = $_SESSION['pending_verify_email'] ?? '';
$name    = $_SESSION['pending_verify_name'] ?? 'there';

$error = '';
$resent = false;

// ── Resend code ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend'])) {
    if (canResendOtp($conn, 'user', $user_id, $purpose)) {
        $code = createOtp($conn, 'user', $user_id, $email, $purpose);
        sendOtpEmail($email, $name, $code, $purpose);
        $resent = true;
    } else {
        $error = 'Please wait a moment before requesting another code.';
    }
}

// ── Verify submitted code ────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['otp_code'])) {
    $check = verifyOtp($conn, 'user', $user_id, $purpose, $_POST['otp_code']);

    if ($check['success']) {
        if ($purpose === 'register') {
            // Mark the account as verified
            $upd = $conn->prepare("UPDATE users SET is_verified = 1 WHERE id = ?");
            $upd->bind_param('i', $user_id);
            $upd->execute();
            $upd->close();

            // Re-fetch the user to build a normal logged-in session
            $stmt = $conn->prepare("SELECT id, name, role, profile_photo FROM users WHERE id = ?");
            $stmt->bind_param('i', $user_id);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $_SESSION['user_id']    = $user['id'];
            $_SESSION['user_name']  = $user['name'];
            $_SESSION['user_role']  = $user['role'];
            $_SESSION['user_photo'] = $user['profile_photo'] ? 'uploads/profiles/' . $user['profile_photo'] : '';

            unset($_SESSION['pending_verify_user_id'], $_SESSION['pending_verify_email'],
                  $_SESSION['pending_verify_name'], $_SESSION['pending_verify_role'],
                  $_SESSION['pending_verify_photo']);

            header('Location: ' . ($user['role'] === 'worker' ? 'worker-setup.php' : 'index.php'));
            exit();
        } else {
            // Login purpose — the pending session vars were already populated by login.php
            $_SESSION['user_id']    = $user_id;
            $_SESSION['user_name']  = $_SESSION['pending_verify_name'] ?? '';
            $_SESSION['user_role']  = $_SESSION['pending_verify_role'] ?? 'customer';
            $_SESSION['user_photo'] = $_SESSION['pending_verify_photo'] ?? '';

            $login_role     = $_SESSION['user_role'];
            $login_redirect = $_SESSION['pending_verify_redirect'] ?? '';
        }

        // Clean up pending state
        unset($_SESSION['pending_verify_user_id'], $_SESSION['pending_verify_email'],
              $_SESSION['pending_verify_name'], $_SESSION['pending_verify_role'],
              $_SESSION['pending_verify_photo'], $_SESSION['pending_verify_redirect']);

        // Register purpose always goes to index.php (or worker-setup) —
        // login purpose respects the original redirect param + worker-setup check
        if ($purpose === 'login') {
            if (!empty($login_redirect)) {
                header('Location: ' . $login_redirect);
                exit();
            }
            if ($login_role === 'worker') {
                $check = $conn->prepare("SELECT id FROM workers WHERE user_id = ? LIMIT 1");
                $check->bind_param('i', $user_id);
                $check->execute();
                $check->store_result();
                $has_worker_profile = $check->num_rows > 0;
                $check->close();

                header('Location: ' . ($has_worker_profile ? 'index.php' : 'worker-setup.php'));
                exit();
            }
        }

        header('Location: index.php');
        exit();
    } else {
        $error = $check['message'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Code — Sewa Garau</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg: #f0f2f0;
            --surface: #ffffff;
            --wa-teal: #075e54;
            --wa-teal-dark: #054c44;
            --wa-green: #25d366;
            --text: #1a1a1a;
            --text-muted: #667781;
            --border: #d9dbd8;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            display: flex; align-items: center; justify-content: center;
            padding: 20px;
        }

        .otp-card {
            background: var(--surface);
            border-radius: 18px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.12);
            max-width: 420px; width: 100%;
            padding: 40px;
            text-align: center;
        }

        .otp-icon {
            width: 60px; height: 60px;
            background: #e8f8ef;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 20px;
            font-size: 1.6rem;
        }

        h1 {
            font-family: 'Fraunces', serif;
            font-size: 1.4rem;
            margin-bottom: 8px;
        }

        .subtitle {
            font-size: 0.9rem;
            color: var(--text-muted);
            margin-bottom: 28px;
            line-height: 1.6;
        }

        .subtitle strong { color: var(--text); }

        .otp-input {
            width: 100%;
            padding: 16px;
            font-size: 1.6rem;
            font-family: 'DM Sans', monospace;
            text-align: center;
            letter-spacing: 10px;
            border: 1.5px solid var(--border);
            border-radius: 12px;
            outline: none;
            margin-bottom: 16px;
        }

        .otp-input:focus { border-color: var(--wa-green); }

        .btn-verify {
            width: 100%;
            padding: 14px;
            background: var(--wa-teal);
            color: #fff;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.2s ease;
        }
        .btn-verify:hover { background: var(--wa-teal-dark); }

        .resend-row {
            margin-top: 18px;
            font-size: 0.85rem;
            color: var(--text-muted);
        }

        .resend-row button {
            background: none;
            border: none;
            color: var(--wa-teal);
            font-weight: 600;
            cursor: pointer;
            font-family: inherit;
            font-size: 0.85rem;
            padding: 0;
        }
        .resend-row button:hover { text-decoration: underline; }

        .alert {
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 0.85rem;
            margin-bottom: 18px;
            text-align: left;
        }
        .alert-error { background: #fff5f5; color: #b91c1c; border: 1px solid #fecaca; }
        .alert-success { background: #e8f8ef; color: #075e54; border: 1px solid #b2dfdb; }
    </style>
</head>
<body>

<div class="otp-card">
    <div class="otp-icon">🔐</div>
    <h1><?= $purpose === 'register' ? 'Verify your account' : 'Enter your login code' ?></h1>
    <p class="subtitle">
        We sent a 6-digit code to <strong><?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?></strong>.
        Enter it below to <?= $purpose === 'register' ? 'activate your account' : 'finish logging in' ?>.
    </p>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php endif; ?>

    <?php if ($resent): ?>
        <div class="alert alert-success">A new code has been sent to your email.</div>
    <?php endif; ?>

    <form method="POST">
        <input type="text" name="otp_code" class="otp-input" maxlength="6" inputmode="numeric" pattern="[0-9]*" placeholder="000000" autofocus required>
        <button type="submit" class="btn-verify">Verify</button>
    </form>

    <div class="resend-row">
        Didn't get the code?
        <form method="POST" style="display:inline;">
            <input type="hidden" name="resend" value="1">
            <button type="submit">Resend code</button>
        </form>
    </div>
</div>

</body>
</html>