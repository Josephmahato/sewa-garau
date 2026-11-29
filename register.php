<?php
// ─────────────────────────────────────────────────────────────
// register.php — Sewa Garau Registration Page
// ─────────────────────────────────────────────────────────────
require 'config.php';

// Carry values back into the form on error so the user
// doesn't have to retype everything
$form = [
    'name'  => '',
    'email' => '',
    'role'  => 'customer',
];
$error = '';

// ── Only process on POST ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. Collect & sanitise raw input
    $name             = trim($_POST['name']             ?? '');
    $email            = trim($_POST['email']            ?? '');
    $password         = $_POST['password']              ?? '';
    $confirm_password = $_POST['confirm_password']      ?? '';
    $role             = $_POST['role']                  ?? '';

    // Repopulate form fields so they survive a validation failure
    $form['name']  = htmlspecialchars($name,  ENT_QUOTES, 'UTF-8');
    $form['email'] = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
    $form['role']  = ($role === 'worker') ? 'worker' : 'customer';

    // 2. Validation — stop at the first error found
    if ($name === '' || $email === '' || $password === '' || $confirm_password === '') {
        $error = 'All fields are required. Please fill in every field.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'That email address doesn\'t look right. Please check and try again.';

    } elseif (strlen($password) < 8) {
        $error = 'Your password must be at least 8 characters long.';

    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match. Please re-enter them carefully.';

    } elseif (!in_array($role, ['customer', 'worker'], true)) {
        $error = 'Please select a valid role — Customer or Worker.';

    } else {
        // 3. Check if email already exists
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $error = 'An account with that email already exists. Try logging in instead.';
        }
        $stmt->close();
    }

    // 4. If no errors so far, insert the new user
    if ($error === '') {
        // Hash password with BCRYPT
        $password_hash = password_hash($password, PASSWORD_BCRYPT);

        $stmt = $conn->prepare(
            "INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)"
        );
        $stmt->bind_param('ssss', $name, $email, $password_hash, $role);

        if ($stmt->execute()) {
            $new_user_id = $stmt->insert_id;
            $stmt->close();

            // 5. Start session and log the user in immediately
            session_start();
            $_SESSION['user_id']   = $new_user_id;
            $_SESSION['user_name'] = $name;
            $_SESSION['user_role'] = $role;

            // 6. Redirect based on role
            if ($role === 'worker') {
                header('Location: worker-setup.php');
            } else {
                header('Location: index.php');
            }
            exit();

        } else {
            // Database insert failed (rare — log it server-side)
            error_log('Sewa Garau register INSERT failed: ' . $stmt->error);
            $error = 'Something went wrong on our end. Please try again in a moment.';
            $stmt->close();
        }
    }
}
// ─────────────────────────────────────────────────────────────
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account — Sewa Garau</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">

    <style>
        /* ─── Reset & Base ─────────────────────────────── */
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        /* ─── CSS Variables ─────────────────────────────── */
        :root {
            --bg:           #f0ede8;
            --card:         #ffffff;
            --primary:      #075e54;
            --primary-dark: #054c44;
            --primary-soft: #fdf0ef;
            --accent:       #e8a838;
            --text:         #1a1a1a;
            --text-muted:   #6b6b6b;
            --border:       #e0dbd4;
            --border-focus: #c0392b;
            --shadow-sm:    0 2px 8px rgba(0,0,0,0.07);
            --shadow-md:    0 8px 32px rgba(0,0,0,0.10);
            --shadow-lg:    0 20px 60px rgba(0,0,0,0.13);
            --radius:       14px;
            --radius-sm:    8px;
            --transition:   0.2s ease;
        }

        /* ─── Page Background ───────────────────────────── */
        body {
            min-height: 100vh;
            background-color: var(--bg);
            background-image:
                radial-gradient(circle at 15% 20%, rgba(192, 57, 43, 0.07) 0%, transparent 45%),
                radial-gradient(circle at 85% 75%, rgba(232, 168, 56, 0.08) 0%, transparent 45%);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 40px 16px;
            font-family: 'DM Sans', sans-serif;
            color: var(--text);
        }

        /* ─── Brand Header ──────────────────────────────── */
        .brand {
            text-align: center;
            margin-bottom: 28px;
            animation: fadeDown 0.5s ease both;
        }

        .brand-logo {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }

        .brand-icon {
            width: 44px;
            height: 44px;
            background: var(--primary);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 12px rgba(192, 57, 43, 0.35);
        }

        .brand-icon svg {
            width: 24px;
            height: 24px;
            fill: none;
            stroke: #fff;
            stroke-width: 2;
            stroke-linecap: round;
            stroke-linejoin: round;
        }

        .brand-name {
            font-family: 'Fraunces', serif;
            font-size: 1.6rem;
            font-weight: 700;
            color: var(--text);
            letter-spacing: -0.02em;
        }

        .brand-name span {
            color: var(--primary);
        }

        /* ─── Card ──────────────────────────────────────── */
        .card {
            width: 100%;
            max-width: 480px;
            background: var(--card);
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
            padding: 40px 40px 36px;
            animation: fadeUp 0.5s ease 0.1s both;
        }

        .card-header {
            margin-bottom: 28px;
        }

        .card-title {
            font-family: 'Fraunces', serif;
            font-size: 1.55rem;
            font-weight: 600;
            color: var(--text);
            letter-spacing: -0.02em;
            line-height: 1.2;
        }

        .card-subtitle {
            margin-top: 6px;
            font-size: 0.9rem;
            color: var(--text-muted);
        }

        /* ─── Form Fields ───────────────────────────────── */
        .form-group {
            margin-bottom: 18px;
        }

        .form-group label {
            display: block;
            font-size: 0.83rem;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 7px;
            letter-spacing: 0.02em;
            text-transform: uppercase;
        }

        .input-wrap {
            position: relative;
        }

        .input-wrap .icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            width: 18px;
            height: 18px;
            color: var(--text-muted);
            pointer-events: none;
            transition: color var(--transition);
        }

        .input-wrap input {
            width: 100%;
            padding: 12px 14px 12px 42px;
            border: 1.5px solid var(--border);
            border-radius: var(--radius-sm);
            font-family: 'DM Sans', sans-serif;
            font-size: 0.95rem;
            color: var(--text);
            background: #faf9f7;
            transition: border-color var(--transition), box-shadow var(--transition), background var(--transition);
            outline: none;
        }

        .input-wrap input::placeholder {
            color: #b0aba3;
        }

        .input-wrap input:focus {
            border-color: var(--border-focus);
            background: #fff;
            box-shadow: 0 0 0 3px rgba(192, 57, 43, 0.1);
        }

        .input-wrap input:focus + .icon,
        .input-wrap:focus-within .icon {
            color: var(--primary);
        }

        /* ─── Password Toggle ───────────────────────────── */
        .toggle-pw {
            position: absolute;
            right: 13px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: var(--text-muted);
            padding: 4px;
            display: flex;
            align-items: center;
            transition: color var(--transition);
        }

        .toggle-pw:hover { color: var(--primary); }

        /* ─── Role Selector ─────────────────────────────── */
        .role-label {
            display: block;
            font-size: 0.83rem;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 10px;
            letter-spacing: 0.02em;
            text-transform: uppercase;
        }

        .role-cards {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 12px;
            margin-bottom: 22px;
        }

        .role-card input[type="radio"] {
            display: none;
        }

        .role-card label {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            padding: 18px 12px;
            border: 1.5px solid var(--border);
            border-radius: var(--radius-sm);
            cursor: pointer;
            background: #faf9f7;
            transition: border-color var(--transition), background var(--transition), box-shadow var(--transition), transform var(--transition);
            text-align: center;
            -webkit-user-select: none;
            user-select: none;
        }

        .role-card label:hover {
            border-color: var(--primary);
            background: var(--primary-soft);
            transform: translateY(-1px);
            box-shadow: var(--shadow-sm);
        }

        .role-card input[type="radio"]:checked + label {
            border-color: var(--primary);
            background: var(--primary-soft);
            box-shadow: 0 0 0 3px rgba(192, 57, 43, 0.12);
        }

        .role-card-icon {
            width: 46px;
            height: 46px;
            border-radius: 50%;
            background: var(--border);
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background var(--transition);
        }

        .role-card input[type="radio"]:checked + label .role-card-icon {
            background: rgba(192, 57, 43, 0.15);
        }

        .role-card-icon svg {
            width: 22px;
            height: 22px;
            stroke: var(--text-muted);
            fill: none;
            stroke-width: 1.8;
            stroke-linecap: round;
            stroke-linejoin: round;
            transition: stroke var(--transition);
        }

        .role-card input[type="radio"]:checked + label .role-card-icon svg {
            stroke: var(--primary);
        }

        .role-card-title {
            font-weight: 600;
            font-size: 0.9rem;
            color: var(--text);
            line-height: 1.2;
        }

        .role-card-desc {
            font-size: 0.76rem;
            color: var(--text-muted);
            line-height: 1.4;
        }

        /* Checked state: check badge */
        .role-check {
            display: none;
            width: 18px;
            height: 18px;
            background: var(--primary);
            border-radius: 50%;
            align-items: center;
            justify-content: center;
            position: absolute;
            top: 10px;
            right: 10px;
        }

        .role-card label { position: relative; }

        .role-card input[type="radio"]:checked + label .role-check {
            display: flex;
        }

        .role-check svg {
            width: 11px;
            height: 11px;
            stroke: #fff;
            stroke-width: 2.5;
        }

        /* ─── Submit Button ──────────────────────────────── */
        .btn-submit {
            width: 100%;
            padding: 14px;
            background: var(--primary);
            color: #fff;
            border: none;
            border-radius: var(--radius-sm);
            font-family: 'DM Sans', sans-serif;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            letter-spacing: 0.01em;
            transition: background var(--transition), transform var(--transition), box-shadow var(--transition);
            box-shadow: 0 4px 14px rgba(192, 57, 43, 0.35);
            position: relative;
            overflow: hidden;
        }

        .btn-submit::after {
            content: '';
            position: absolute;
            inset: 0;
            background: rgba(255,255,255,0);
            transition: background 0.15s ease;
        }

        .btn-submit:hover {
            background: var(--primary-dark);
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(192, 57, 43, 0.4);
        }

        .btn-submit:hover::after {
            background: rgba(255,255,255,0.05);
        }

        .btn-submit:active {
            transform: translateY(0);
            box-shadow: 0 2px 8px rgba(192, 57, 43, 0.3);
        }

        /* ─── Divider ────────────────────────────────────── */
        .divider {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 22px 0 0;
            color: var(--text-muted);
            font-size: 0.8rem;
        }

        .divider::before,
        .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: var(--border);
        }

        /* ─── Login Link ─────────────────────────────────── */
        .login-link {
            text-align: center;
            margin-top: 18px;
            font-size: 0.88rem;
            color: var(--text-muted);
        }

        .login-link a {
            color: var(--primary);
            font-weight: 600;
            text-decoration: none;
            transition: color var(--transition);
        }

        .login-link a:hover {
            color: var(--primary-dark);
            text-decoration: underline;
        }

        /* ─── Animations ─────────────────────────────────── */
        @keyframes fadeDown {
            from { opacity: 0; transform: translateY(-16px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(20px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        /* ─── Error Banner ──────────────────────────────── */
        .alert-error {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            background: #fff5f5;
            border: 1.5px solid #f5c6c6;
            border-left: 4px solid var(--primary);
            border-radius: var(--radius-sm);
            padding: 13px 16px;
            margin-bottom: 22px;
            animation: shakeIn 0.4s ease both;
        }
        .alert-error-icon {
            flex-shrink: 0;
            width: 20px;
            height: 20px;
            color: var(--primary);
            margin-top: 1px;
        }
        .alert-error-text {
            font-size: 0.88rem;
            color: #7b1f1f;
            line-height: 1.5;
        }
        @keyframes shakeIn {
            0%   { opacity: 0; transform: translateX(-6px); }
            60%  { transform: translateX(3px); }
            100% { opacity: 1; transform: translateX(0); }
        }

        /* ─── Responsive ─────────────────────────────────── */
        @media (max-width: 520px) {
            .card {
                padding: 30px 22px 26px;
            }

            .role-card label {
                padding: 14px 8px;
            }

            .role-card-desc {
                display: none;
            }
        }
    </style>
</head>
<body>

    <!-- Brand -->
    <div class="brand">
        <a href="index.php" class="brand-logo">
            <div class="brand-icon">
                <!-- Handshake / tools icon -->
                <svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
            </div>
            <span class="brand-name">Sewa <span>Garau</span></span>
        </a>
    </div>

    <!-- Card -->
    <div class="card">

        <div class="card-header">
            <h1 class="card-title">Create your account</h1>
            <p class="card-subtitle">Join thousands finding and offering services across Nepal.</p>
        </div>

        <?php if ($error !== ''): ?>
        <div class="alert-error" role="alert">
            <svg class="alert-error-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/>
                <line x1="12" y1="8" x2="12" y2="12"/>
                <line x1="12" y1="16" x2="12.01" y2="16"/>
            </svg>
            <span class="alert-error-text"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <?php endif; ?>

        <form action="register.php" method="POST" id="registerForm">

            <!-- Full Name -->
            <div class="form-group">
                <label for="name">Full Name</label>
                <div class="input-wrap">
                    <input
                        type="text"
                        id="name"
                        name="name"
                        placeholder="e.g. Ram Bahadur Thapa"
                        value="<?= $form['name'] ?>"
                        required
                        autocomplete="name"
                    >
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                        <circle cx="12" cy="7" r="4"/>
                    </svg>
                </div>
            </div>

            <!-- Email -->
            <div class="form-group">
                <label for="email">Email Address</label>
                <div class="input-wrap">
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="you@example.com"
                        value="<?= $form['email'] ?>"
                        required
                        autocomplete="email"
                    >
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="2" y="4" width="20" height="16" rx="2"/>
                        <path d="M2 8l10 6 10-6"/>
                    </svg>
                </div>
            </div>

            <!-- Password (never sticky — always re-enter for security) -->
            <div class="form-group">
                <label for="password">Password</label>
                <div class="input-wrap">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="At least 8 characters"
                        required
                        autocomplete="new-password"
                    >
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="11" width="18" height="11" rx="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    <button type="button" class="toggle-pw" onclick="togglePassword('password', this)" aria-label="Show password">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Confirm Password -->
            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <div class="input-wrap">
                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        placeholder="Repeat your password"
                        required
                        autocomplete="new-password"
                    >
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    </svg>
                    <button type="button" class="toggle-pw" onclick="togglePassword('confirm_password', this)" aria-label="Show password">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Role Selector — sticky: remembers last selection on error -->
            <div>
                <span class="role-label">I am joining as</span>
                <div class="role-cards">

                    <!-- Customer -->
                    <div class="role-card">
                        <input type="radio" id="role_customer" name="role" value="customer"
                            <?= ($form['role'] === 'customer') ? 'checked' : '' ?>>
                        <label for="role_customer">
                            <div class="role-check">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                            </div>
                            <div class="role-card-icon">
                                <svg viewBox="0 0 24 24">
                                    <circle cx="12" cy="8" r="4"/>
                                    <path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/>
                                </svg>
                            </div>
                            <div>
                                <div class="role-card-title">Customer</div>
                                <div class="role-card-desc">I need to hire services</div>
                            </div>
                        </label>
                    </div>

                    <!-- Worker -->
                    <div class="role-card">
                        <input type="radio" id="role_worker" name="role" value="worker"
                            <?= ($form['role'] === 'worker') ? 'checked' : '' ?>>
                        <label for="role_worker">
                            <div class="role-check">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                            </div>
                            <div class="role-card-icon">
                                <svg viewBox="0 0 24 24">
                                    <path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>
                                </svg>
                            </div>
                            <div>
                                <div class="role-card-title">Worker</div>
                                <div class="role-card-desc">I offer professional services</div>
                            </div>
                        </label>
                    </div>

                </div>
            </div>

            <!-- Submit -->
            <button type="submit" class="btn-submit">Create Account</button>

        </form>

        <!-- Divider -->
        <div class="divider">or</div>

        <!-- Login Link -->
        <p class="login-link">
            Already have an account? <a href="login.php">Login</a>
        </p>

    </div><!-- /.card -->

    <script>
        // ─── Password show/hide toggle ──────────────────
        function togglePassword(fieldId, btn) {
            const input = document.getElementById(fieldId);
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';

            // Swap eye icon
            btn.innerHTML = isHidden
                ? `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                     <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/>
                     <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/>
                     <line x1="1" y1="1" x2="23" y2="23"/>
                   </svg>`
                : `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                     <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                     <circle cx="12" cy="12" r="3"/>
                   </svg>`;
        }
    </script>

</body>
</html>
