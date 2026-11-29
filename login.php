<?php
require 'config.php';


$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']      ?? '';

    if ($email !== '' && $password !== '') {

        $stmt = $conn->prepare(
            "SELECT id, name, email, password_hash, role
             FROM users
             WHERE email = ?
             LIMIT 1"
        );
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            if (password_verify($password, $user['password_hash'])) {

                $_SESSION['user_id']   = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_role'] = $user['role'];

                // Check for redirect parameter
                $redirect = isset($_GET['redirect']) ? $_GET['redirect'] : '';
                
                // Validate redirect URL (only allow local paths, no external URLs)
                $allowed_redirect = '';
                if ($redirect !== '') {
                    // Parse the URL to check it's local
                    $parsed = parse_url($redirect);
                    // Must be a relative path or same host
                    if (!isset($parsed['host']) && !isset($parsed['scheme'])) {
                        // Relative path - allow it
                        $allowed_redirect = $redirect;
                    } elseif (isset($parsed['host']) && in_array($parsed['host'], ['localhost', '127.0.0.1', $_SERVER['HTTP_HOST'] ?? ''], true)) {
                        // Same local host - allow it
                        $allowed_redirect = $redirect;
                    }
                }

                if ($allowed_redirect !== '') {
                    header('Location: ' . $allowed_redirect);
                    exit();
                }

                if ($user['role'] === 'worker') {
                    $check = $conn->prepare(
                        "SELECT id FROM workers WHERE user_id = ? LIMIT 1"
                    );
                    $check->bind_param('i', $user['id']);
                    $check->execute();
                    $check->store_result();

                    if ($check->num_rows === 0) {
                        header('Location: worker-setup.php');
                    } else {
                        header('Location: index.php');
                    }
                    $check->close();

                } else {
                    header('Location: index.php');
                }
                exit();

            } else {
                $error = 'Invalid email or password';
            }
        } else {
            $error = 'Invalid email or password';
        }
        $stmt->close();

    } else {
        $error = 'Invalid email or password';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — Sewa Garau</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">

    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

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
            --border-focus: #25d366;
            --shadow-lg:    0 20px 60px rgba(0,0,0,0.13);
            --radius:       14px;
            --radius-sm:    8px;
            --transition:   0.2s ease;
        }

        body {
            min-height: 100vh;
            background-color: var(--bg);
            background-image:
                radial-gradient(circle at 80% 15%, rgba(192, 57, 43, 0.07) 0%, transparent 45%),
                radial-gradient(circle at 20% 80%, rgba(232, 168, 56, 0.08) 0%, transparent 45%);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 40px 16px;
            font-family: 'DM Sans', sans-serif;
            color: var(--text);
        }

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

        .card {
            width: 100%;
            max-width: 440px;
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

        .alert-error.hidden {
            display: none;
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

        .input-wrap:focus-within .icon {
            color: var(--primary);
        }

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
            margin-top: 6px;
        }

        .btn-submit:hover {
            background: var(--primary-dark);
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(192, 57, 43, 0.4);
        }

        .btn-submit:active {
            transform: translateY(0);
            box-shadow: 0 2px 8px rgba(192, 57, 43, 0.3);
        }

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

        .register-link {
            text-align: center;
            margin-top: 18px;
            font-size: 0.88rem;
            color: var(--text-muted);
        }

        .register-link a {
            color: var(--primary);
            font-weight: 600;
            text-decoration: none;
            transition: color var(--transition);
        }

        .register-link a:hover {
            color: var(--primary-dark);
            text-decoration: underline;
        }

        @keyframes fadeDown {
            from { opacity: 0; transform: translateY(-16px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(20px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @keyframes shakeIn {
            0%   { opacity: 0; transform: translateX(-6px); }
            60%  { transform: translateX(3px); }
            100% { opacity: 1; transform: translateX(0); }
        }

        @media (max-width: 520px) {
            .card {
                padding: 30px 22px 26px;
            }
        }
    </style>
</head>
<body>

    <div class="brand">
        <a href="index.php" class="brand-logo">
            <div class="brand-icon">
                <svg viewBox="0 0 24 24">
                    <path d="M12 2L2 7l10 5 10-5-10-5z"/>
                    <path d="M2 17l10 5 10-5"/>
                    <path d="M2 12l10 5 10-5"/>
                </svg>
            </div>
            <span class="brand-name">Sewa <span>Garau</span></span>
        </a>
    </div>

    <div class="card">

        <div class="card-header">
            <h1 class="card-title">Welcome back</h1>
            <p class="card-subtitle">Login to find workers or manage your services.</p>
        </div>

        <?php if ($error !== ''): ?>
        <div class="alert-error" role="alert">
            <svg class="alert-error-icon" viewBox="0 0 24 24" fill="none"
                 stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/>
                <line x1="12" y1="8"  x2="12"    y2="12"/>
                <line x1="12" y1="16" x2="12.01" y2="16"/>
            </svg>
            <span class="alert-error-text">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </span>
        </div>
        <?php endif; ?>

        <form action="login.php<?= isset($_GET['redirect']) ? '?redirect=' . urlencode($_GET['redirect']) : '' ?>" method="POST" id="loginForm">

            <div class="form-group">
                <label for="email">Email Address</label>
                <div class="input-wrap">
                    <input
                        type="email"
                        id="email"
                        name="email"
                        placeholder="you@example.com"
                        value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                        required
                        autocomplete="email"
                        autofocus
                    >
                    <svg class="icon" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round">
                        <rect x="2" y="4" width="20" height="16" rx="2"/>
                        <path d="M2 8l10 6 10-6"/>
                    </svg>
                </div>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <div class="input-wrap">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Enter your password"
                        required
                        autocomplete="current-password"
                    >
                    <svg class="icon" viewBox="0 0 24 24" fill="none"
                         stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="11" width="18" height="11" rx="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    <button type="button" class="toggle-pw"
                            onclick="togglePassword('password', this)"
                            aria-label="Show password">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                             stroke="currentColor" stroke-width="2"
                             stroke-linecap="round" stroke-linejoin="round">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn-submit">Login</button>

        </form>

        <div class="divider">or</div>

        <p class="register-link">
            Don't have an account? <a href="register.php">Register</a>
        </p>

    </div>

    <script>
        function togglePassword(fieldId, btn) {
            const input = document.getElementById(fieldId);
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';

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