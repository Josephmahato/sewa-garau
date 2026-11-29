<?php
require 'config.php';
require 'auth_check.php';

// Guard: workers only
if ($_SESSION['user_role'] !== 'worker') {
    header('Location: index.php');
    exit();
}

// Check if already has profile
$check = $conn->prepare("SELECT id FROM workers WHERE user_id = ? LIMIT 1");
$check->bind_param('i', $_SESSION['user_id']);
$check->execute();
$check->store_result();

if ($check->num_rows > 0) {
    $check->bind_result($existing_worker_id);
    $check->fetch();
    $check->close();
    header("Location: worker-profile.php?id=$existing_worker_id");
    exit();
}
$check->close();

$error = '';
$location_val = '';
$bio_val = '';
$selected_tags = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $location_val = trim($_POST['location'] ?? '');
    $bio_val      = trim($_POST['bio']      ?? '');
    $tags         = $_POST['tags']           ?? [];
    $photo        = $_FILES['profile_photo'] ?? null;

    $selected_tags = is_array($tags) ? $tags : [];

    if ($location_val === '') {
        $error = 'Please enter your location.';
    } elseif (empty($tags) || !is_array($tags)) {
        $error = 'Please select at least one service tag.';
    }

    $photo_filename = null;
    if ($error === '' && $photo && $photo['error'] !== UPLOAD_ERR_NO_FILE) {
        if ($photo['error'] !== UPLOAD_ERR_OK) {
            $error = 'There was an error uploading your photo. Please try again.';
        } else {
            $allowed_types = ['image/jpeg', 'image/png', 'image/webp'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $real_type = finfo_file($finfo, $photo['tmp_name']);
            finfo_close($finfo);

            if (!in_array($real_type, $allowed_types, true)) {
                $error = 'Please upload a JPG, PNG, or WEBP image.';
            } elseif ($photo['size'] > 2 * 1024 * 1024) {
                $error = 'Photo must be less than 2 MB.';
            } else {
                $upload_dir = __DIR__ . '/uploads/profiles/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                $ext = pathinfo($photo['name'], PATHINFO_EXTENSION);
                $safe_name = uniqid('profile_', true) . '.' . $ext;
                $target_path = $upload_dir . $safe_name;

                if (move_uploaded_file($photo['tmp_name'], $target_path)) {
                    $photo_filename = $safe_name;
                } else {
                    $error = 'Failed to save profile photo. Please try again.';
                }
            }
        }
    }

    if ($error === '') {
        $check2 = $conn->prepare("SELECT id FROM workers WHERE user_id = ? LIMIT 1");
        $check2->bind_param('i', $_SESSION['user_id']);
        $check2->execute();
        $check2->store_result();
        if ($check2->num_rows > 0) {
            $check2->bind_result($existing_id);
            $check2->fetch();
            $check2->close();
            header("Location: worker-profile.php?id=$existing_id");
            exit();
        }
        $check2->close();

        $conn->begin_transaction();
        try {
            $stmt = $conn->prepare("INSERT INTO workers (user_id, location, bio) VALUES (?, ?, ?)");
            $stmt->bind_param('iss', $_SESSION['user_id'], $location_val, $bio_val);
            $stmt->execute();
            $worker_id = $stmt->insert_id;
            $stmt->close();

            $tag_stmt = $conn->prepare("INSERT INTO worker_tags (worker_id, tag_name) VALUES (?, ?)");
            foreach ($tags as $tag) {
                $tag = trim($tag);
                if ($tag !== '') {
                    $tag_stmt->bind_param('is', $worker_id, $tag);
                    $tag_stmt->execute();
                }
            }
            $tag_stmt->close();

            if ($photo_filename !== null) {
                $user_stmt = $conn->prepare("UPDATE users SET profile_photo = ? WHERE id = ?");
                $user_stmt->bind_param('si', $photo_filename, $_SESSION['user_id']);
                $user_stmt->execute();
                $user_stmt->close();
            }

            $conn->commit();
            header("Location: worker-profile.php?id=$worker_id");
            exit();

        } catch (Exception $e) {
            $conn->rollback();
            if ($photo_filename && file_exists(__DIR__ . '/uploads/profiles/' . $photo_filename)) {
                unlink(__DIR__ . '/uploads/profiles/' . $photo_filename);
            }
            error_log('Worker setup failed: ' . $e->getMessage());
            $error = 'Something went wrong on our end. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Complete Your Profile — Sewa Garau</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fraunces:wght@600;700&family=DM+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        :root {
            --bg:           #f0f2f0;
            --surface:      #ffffff;
            --wa-teal:      #075e54;
            --wa-teal-dark: #054c44;
            --wa-green:     #25d366;
            --wa-light:     #dcf8c6;
            --text:         #1a1a1a;
            --text-muted:   #667781;
            --border:       #d9dbd8;
            --border-light: #eaeceb;
            --shadow:       0 4px 20px rgba(0,0,0,0.08);
            --shadow-lg:    0 20px 60px rgba(0,0,0,0.12);
            --radius:       18px;
            --radius-sm:    12px;
            --radius-pill:  50px;
            --transition:   0.25s ease;
        }

        body {
            font-family: 'DM Sans', sans-serif;
            background: var(--bg);
            color: var(--text);
            line-height: 1.6;
            min-height: 100vh;
        }

        /* ═══ NAVBAR ═══════════════════════════════════════ */
        .navbar {
            background: var(--wa-teal);
            position: sticky; top: 0; z-index: 1000;
            padding: 0 40px; height: 64px;
            display: flex; align-items: center; justify-content: space-between;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
        }

        .nav-brand { display: flex; align-items: center; gap: 12px; text-decoration: none; }

        .nav-logo-icon {
            width: 36px; height: 36px;
            background: rgba(255,255,255,0.15);
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
        }

        .nav-logo-icon svg {
            width: 20px; height: 20px;
            fill: none; stroke: #fff; stroke-width: 2;
            stroke-linecap: round; stroke-linejoin: round;
        }

        .nav-logo-text {
            font-family: 'Fraunces', serif;
            font-size: 1.35rem; font-weight: 700;
            color: #fff; letter-spacing: -0.02em;
        }

        .nav-logo-text span { color: var(--wa-green); }

        .nav-right { display: flex; align-items: center; gap: 10px; }

        .btn-nav {
            padding: 8px 18px;
            border-radius: var(--radius-pill);
            font-family: inherit; font-size: 0.85rem; font-weight: 600;
            text-decoration: none; cursor: pointer;
            transition: all var(--transition); border: none;
        }

        .btn-nav-filled { color: var(--wa-teal); background: #fff; border: none; }
        .btn-nav-filled:hover { background: #e8f8ef; transform: translateY(-1px); }

        /* ═══ PROGRESS STEPS ═══════════════════════════════ */
        .progress-wrap {
            max-width: 600px;
            margin: 40px auto 0;
            padding: 0 20px;
        }

        .progress-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            position: relative;
        }

        .progress-bar::before {
            content: '';
            position: absolute;
            top: 50%; left: 0; right: 0;
            height: 3px;
            background: var(--border);
            z-index: 0;
        }

        .progress-fill {
            position: absolute;
            top: 50%; left: 0;
            height: 3px;
            background: var(--wa-green);
            z-index: 0;
            transition: width 0.5s ease;
        }

        .step {
            position: relative;
            z-index: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
        }

        .step-circle {
            width: 40px; height: 40px;
            border-radius: 50%;
            background: var(--border);
            color: var(--text-muted);
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 0.9rem;
            border: 3px solid var(--surface);
            transition: all var(--transition);
        }

        .step.active .step-circle {
            background: var(--wa-teal);
            color: #fff;
            box-shadow: 0 4px 12px rgba(7,94,84,0.3);
        }

        .step.completed .step-circle {
            background: var(--wa-green);
            color: #fff;
        }

        .step-label {
            font-size: 0.8rem; font-weight: 600;
            color: var(--text-muted);
        }

        .step.active .step-label { color: var(--wa-teal); }

        /* ═══ MAIN CARD ════════════════════════════════════ */
        .setup-wrap {
            max-width: 680px;
            margin: 32px auto 60px;
            padding: 0 20px;
        }

        .setup-card {
            background: var(--surface);
            border-radius: var(--radius);
            box-shadow: var(--shadow-lg);
            overflow: hidden;
            border: 1px solid var(--border-light);
        }

        .setup-header {
            background: linear-gradient(135deg, var(--wa-teal) 0%, var(--wa-teal-dark) 100%);
            padding: 40px 32px;
            color: #fff;
            text-align: center;
        }

        .setup-header h1 {
            font-family: 'Fraunces', serif;
            font-size: 1.6rem; font-weight: 700;
            margin-bottom: 8px;
        }

        .setup-header p {
            font-size: 0.95rem;
            opacity: 0.85;
        }

        .setup-body {
            padding: 32px;
        }

        /* Alerts */
        .alert-error {
            display: flex;
            align-items: flex-start;
            gap: 12px;
            background: #fff5f5;
            border: 1.5px solid #ffcdd2;
            border-left: 4px solid #e53935;
            border-radius: var(--radius-sm);
            padding: 14px 18px;
            margin-bottom: 24px;
        }

        .alert-icon { flex-shrink: 0; width: 20px; height: 20px; margin-top: 1px; }
        .alert-text { font-size: 0.9rem; color: #7b1f1f; font-weight: 500; line-height: 1.5; }

        /* Form */
        .form-group { margin-bottom: 24px; }

        .form-group label {
            display: block;
            font-size: 0.85rem; font-weight: 600;
            color: var(--text);
            margin-bottom: 10px;
            letter-spacing: 0.02em;
            text-transform: uppercase;
        }

        .form-group label .hint {
            text-transform: none;
            font-weight: 400;
            color: var(--text-muted);
            font-size: 0.82rem;
            margin-left: 4px;
        }

        input[type="text"], textarea {
            width: 100%;
            padding: 14px 18px;
            border: 1.5px solid var(--border);
            border-radius: var(--radius-sm);
            font-family: 'DM Sans', sans-serif;
            font-size: 0.96rem;
            color: var(--text);
            background: #fafafa;
            transition: border-color var(--transition), box-shadow var(--transition), background var(--transition);
            outline: none;
            resize: vertical;
        }

        input[type="text"]::placeholder,
        textarea::placeholder { color: #b0aba3; }

        input[type="text"]:focus, textarea:focus {
            border-color: var(--wa-green);
            background: #fff;
            box-shadow: 0 0 0 4px rgba(37,211,102,0.1);
        }

        textarea { min-height: 120px; line-height: 1.6; }

        .char-counter {
            text-align: right;
            font-size: 0.78rem; color: var(--text-muted);
            margin-top: 6px;
        }
        .char-counter.warning { color: #e53935; font-weight: 600; }

        /* Tag Grid */
        .tag-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 10px;
        }

        .tag-chip { position: relative; }

        .tag-chip input[type="checkbox"] {
            position: absolute; opacity: 0; width: 0; height: 0;
        }

        .tag-chip label {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 14px;
            border: 1.5px solid var(--border);
            border-radius: var(--radius-sm);
            background: #fafafa;
            font-size: 0.88rem; font-weight: 500;
            color: var(--text-muted);
            cursor: pointer;
            transition: all var(--transition);
            text-align: center;
            user-select: none;
            text-transform: none;
        }

        .tag-chip label:hover {
            border-color: var(--wa-green);
            color: var(--text);
            background: var(--wa-light);
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(37,211,102,0.12);
        }

        .tag-chip input:checked + label {
            background: var(--wa-light);
            border-color: var(--wa-green);
            color: var(--wa-teal);
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(37,211,102,0.15);
        }

        .tag-chip .check { display: none; width: 14px; height: 14px; }
        .tag-chip input:checked + label .check { display: inline-block; }

        .tag-chip .check svg {
            stroke: currentColor; stroke-width: 2.5;
            fill: none; stroke-linecap: round; stroke-linejoin: round;
        }

        /* Photo Upload */
        .file-drop {
            position: relative;
            border: 2px dashed var(--border);
            border-radius: var(--radius-sm);
            padding: 40px 24px;
            text-align: center;
            background: #fafafa;
            transition: all var(--transition);
            cursor: pointer;
        }

        .file-drop:hover {
            border-color: var(--wa-green);
            background: var(--wa-light);
        }

        .file-drop input[type="file"] {
            position: absolute; inset: 0;
            width: 100%; height: 100%;
            opacity: 0; cursor: pointer;
        }

        .file-drop-icon { width: 48px; height: 48px; margin: 0 auto 12px; color: var(--text-muted); }
        .file-drop-text { font-size: 1rem; color: var(--text); font-weight: 600; }
        .file-drop-hint { font-size: 0.85rem; color: var(--text-muted); margin-top: 6px; }

        .file-drop.has-file {
            border-color: var(--wa-green);
            background: var(--wa-light);
        }
        .file-drop.has-file .file-drop-text { color: var(--wa-teal); }

        /* Submit */
        .btn-submit {
            width: 100%;
            padding: 16px;
            background: var(--wa-teal);
            color: #fff;
            border: none;
            border-radius: var(--radius-sm);
            font-family: 'DM Sans', sans-serif;
            font-size: 1.05rem; font-weight: 600;
            cursor: pointer;
            letter-spacing: 0.01em;
            transition: all var(--transition);
            box-shadow: 0 4px 14px rgba(7,94,84,0.3);
            margin-top: 8px;
        }

        .btn-submit:hover {
            background: var(--wa-teal-dark);
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(7,94,84,0.35);
        }

        /* Responsive */
        @media (max-width: 640px) {
            .navbar { padding: 0 20px; }
            .setup-header { padding: 32px 24px; }
            .setup-header h1 { font-size: 1.3rem; }
            .setup-body { padding: 24px; }
            .tag-grid { grid-template-columns: repeat(2, 1fr); }
            .step-label { display: none; }
        }
    </style>
</head>
<body>

<!-- ═══════════════════════════════════════════
     NAVBAR
     ═══════════════════════════════════════════ -->
<nav class="navbar">
    <a href="index.php" class="nav-brand">
        <div class="nav-logo-icon">
            <svg viewBox="0 0 24 24"><path d="M12 2L2 7l10 5 10-5-10-5z"/><path d="M2 17l10 5 10-5"/><path d="M2 12l10 5 10-5"/></svg>
        </div>
        <span class="nav-logo-text">Sewa <span>Garau</span></span>
    </a>
    <div class="nav-right">
        <a href="logout.php" class="btn-nav btn-nav-filled">Log Out</a>
    </div>
</nav>

<!-- ═══════════════════════════════════════════
     PROGRESS STEPS
     ═══════════════════════════════════════════ -->
<div class="progress-wrap">
    <div class="progress-bar">
        <div class="progress-fill" style="width: 50%;"></div>
        <div class="step completed">
            <div class="step-circle">✓</div>
            <span class="step-label">Account</span>
        </div>
        <div class="step active">
            <div class="step-circle">2</div>
            <span class="step-label">Profile</span>
        </div>
        <div class="step">
            <div class="step-circle">3</div>
            <span class="step-label">Done</span>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════════
     SETUP FORM
     ═══════════════════════════════════════════ -->
<div class="setup-wrap">
    <div class="setup-card">

        <div class="setup-header">
            <h1>Complete Your Profile</h1>
            <p>Tell customers who you are, what you do, and where you work.</p>
        </div>

        <div class="setup-body">

            <?php if ($error !== ''): ?>
            <div class="alert-error" role="alert">
                <svg class="alert-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <span class="alert-text"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <?php endif; ?>

            <form action="worker-setup.php" method="POST" enctype="multipart/form-data" id="setupForm">

                <!-- Location -->
                <div class="form-group">
                    <label for="location">Your Location</label>
                    <input type="text" id="location" name="location"
                        placeholder="e.g. Kathmandu, Lalitpur, Bhaktapur"
                        value="<?= htmlspecialchars($location_val, ENT_QUOTES, 'UTF-8') ?>"
                        required autocomplete="address-level2">
                </div>

                <!-- Service Tags -->
                <div class="form-group">
                    <label>Select Your Services <span class="hint">— pick all that apply</span></label>
                    <div class="tag-grid">
                        <?php
                        $all_tags = [
                            'Plumbing','Electrical','Cleaning','Gardening','Painting',
                            'Carpentry','Cooking','Moving/Shifting','Computer Repair',
                            'Security Guard','Tutoring','Driving'
                        ];
                        foreach ($all_tags as $t):
                            $tid = 'tag_' . strtolower(str_replace(['/', ' '], '_', $t));
                            $checked = in_array($t, $selected_tags, true) ? 'checked' : '';
                        ?>
                        <div class="tag-chip">
                            <input type="checkbox" id="<?= $tid ?>" name="tags[]" value="<?= htmlspecialchars($t, ENT_QUOTES, 'UTF-8') ?>" <?= $checked ?>>
                            <label for="<?= $tid ?>">
                                <span class="check"><svg viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg></span>
                                <?= htmlspecialchars($t, ENT_QUOTES, 'UTF-8') ?>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Bio -->
                <div class="form-group">
                    <label for="bio">About You <span class="hint">— max 300 characters</span></label>
                    <textarea id="bio" name="bio"
                        placeholder="Describe your experience, skills, and what customers can expect..."
                        maxlength="300" required><?= htmlspecialchars($bio_val, ENT_QUOTES, 'UTF-8') ?></textarea>
                    <div class="char-counter" id="bioCounter">0 / 300</div>
                </div>

                <!-- Profile Photo -->
                <div class="form-group">
                    <label>Profile Photo <span class="hint">— JPG, PNG, WEBP only</span></label>
                    <div class="file-drop" id="fileDrop">
                        <input type="file" id="profile_photo" name="profile_photo" accept="image/jpeg,image/png,image/webp">
                        <div class="file-drop-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                <polyline points="17 8 12 3 7 8"/>
                                <line x1="12" y1="3" x2="12" y2="15"/>
                            </svg>
                        </div>
                        <div class="file-drop-text" id="fileText">Click or drag photo here</div>
                        <div class="file-drop-hint">JPG, PNG, WEBP up to 2 MB</div>
                    </div>
                </div>

                <button type="submit" class="btn-submit">Complete Setup & Go Live</button>

            </form>

        </div>
    </div>
</div>

<script>
const bio = document.getElementById('bio');
const counter = document.getElementById('bioCounter');
function updateCounter() {
    const len = bio.value.length;
    counter.textContent = len + ' / 300';
    counter.classList.toggle('warning', len >= 280);
}
bio.addEventListener('input', updateCounter);
updateCounter();

const fileInput = document.getElementById('profile_photo');
const fileDrop = document.getElementById('fileDrop');
const fileText = document.getElementById('fileText');
fileInput.addEventListener('change', () => {
    if (fileInput.files && fileInput.files.length > 0) {
        fileDrop.classList.add('has-file');
        fileText.textContent = fileInput.files[0].name;
    } else {
        fileDrop.classList.remove('has-file');
        fileText.textContent = 'Click or drag photo here';
    }
});
</script>

</body>
</html>