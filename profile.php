<?php
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_type = $_SESSION['user_type'];
$table = $user_type === 'worker' ? 'workers' : 'customers';

$stmt = $pdo->prepare("SELECT * FROM $table WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header('Location: login.php');
    exit;
}

$profile_photo = $user['profile_photo'] ?? 'assets/images/default-avatar.png';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Sewa Garau</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f0fdf4;
            min-height: 100vh;
        }
        .container { max-width: 800px; margin: 0 auto; padding: 20px; }
        
        .profile-header {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            border-radius: 20px;
            padding: 40px 30px;
            text-align: center;
            color: white;
            margin-bottom: 30px;
            position: relative;
            overflow: hidden;
        }
        .profile-header::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -20%;
            width: 300px;
            height: 300px;
            background: rgba(255,255,255,0.1);
            border-radius: 50%;
        }
        
        .avatar-container {
            position: relative;
            display: inline-block;
            margin-bottom: 15px;
        }
        .avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid white;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }
        .avatar-upload {
            position: absolute;
            bottom: 5px;
            right: 5px;
            background: white;
            color: #22c55e;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
            transition: transform 0.2s;
        }
        .avatar-upload:hover { transform: scale(1.1); }
        #photoInput { display: none; }
        
        .user-name {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 5px;
        }
        .user-type {
            background: rgba(255,255,255,0.2);
            padding: 4px 16px;
            border-radius: 20px;
            font-size: 14px;
            display: inline-block;
        }
        
        .profile-card {
            background: white;
            border-radius: 16px;
            padding: 30px;
            box-shadow: 0 2px 20px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }
        .card-title {
            font-size: 18px;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .card-title i { color: #22c55e; }
        
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #374151;
            font-weight: 500;
            font-size: 14px;
        }
        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 15px;
            transition: all 0.3s;
            font-family: inherit;
        }
        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #22c55e;
            box-shadow: 0 0 0 3px rgba(34,197,94,0.1);
        }
        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }
        
        .btn-save {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            color: white;
            border: none;
            padding: 14px 32px;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            width: 100%;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn-save:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(34,197,94,0.3);
        }
        .btn-save:active { transform: translateY(0); }
        
        .alert {
            padding: 14px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: none;
            align-items: center;
            gap: 10px;
        }
        .alert-success {
            background: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }
        .alert-error {
            background: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid #f3f4f6;
        }
        .info-row:last-child { border-bottom: none; }
        .info-label { color: #6b7280; font-size: 14px; }
        .info-value { color: #1f2937; font-weight: 500; }
        
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #22c55e;
            text-decoration: none;
            margin-bottom: 20px;
            font-weight: 500;
        }
        .back-link:hover { text-decoration: underline; }
        
        @media (max-width: 640px) {
            .container { padding: 15px; }
            .profile-header { padding: 30px 20px; }
            .profile-card { padding: 20px; }
        }
    </style>
</head>
<body>
    <div class="container">
        <a href="index.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
        
        <div id="alertBox" class="alert"></div>
        
        <div class="profile-header">
            <div class="avatar-container">
                <img src="<?= htmlspecialchars($profile_photo) ?>" alt="Profile" class="avatar" id="avatarPreview">
                <label for="photoInput" class="avatar-upload" title="Change Photo">
                    <i class="fas fa-camera"></i>
                </label>
            </div>
            <div class="user-name"><?= htmlspecialchars($user['full_name']) ?></div>
            <span class="user-type">
                <i class="fas fa-<?= $user_type === 'worker' ? 'briefcase' : 'user' ?>"></i>
                <?= ucfirst($user_type) ?>
            </span>
        </div>
        
        <div class="profile-card">
            <div class="card-title">
                <i class="fas fa-user-edit"></i>
                Edit Profile
            </div>
            
            <form id="profileForm" enctype="multipart/form-data">
                <input type="file" id="photoInput" name="profile_photo" accept="image/*">
                
                <div class="form-group">
                    <label><i class="fas fa-user"></i> Full Name</label>
                    <input type="text" name="full_name" value="<?= htmlspecialchars($user['full_name']) ?>" required>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-envelope"></i> Email</label>
                    <input type="email" name="email" value="<?= htmlspecialchars($user['email'] ?? '') ?>">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-phone"></i> Phone</label>
                    <input type="tel" name="phone" value="<?= htmlspecialchars($user['phone'] ?? '') ?>">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-map-marker-alt"></i> Address</label>
                    <input type="text" name="address" value="<?= htmlspecialchars($user['address'] ?? '') ?>">
                </div>
                
                <?php if ($user_type === 'worker'): ?>
                <div class="form-group">
                    <label><i class="fas fa-tools"></i> Skills</label>
                    <input type="text" name="skills" value="<?= htmlspecialchars($user['skills'] ?? '') ?>" placeholder="e.g., Plumbing, Electrical, Carpentry">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-money-bill-wave"></i> Hourly Rate (NPR)</label>
                    <input type="number" name="hourly_rate" value="<?= htmlspecialchars($user['hourly_rate'] ?? '') ?>" placeholder="500">
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-info-circle"></i> Bio</label>
                    <textarea name="bio" placeholder="Tell customers about yourself..."><?= htmlspecialchars($user['bio'] ?? '') ?></textarea>
                </div>
                <?php endif; ?>
                
                <button type="submit" class="btn-save">
                    <i class="fas fa-save"></i> Save Changes
                </button>
            </form>
        </div>
        
        <div class="profile-card">
            <div class="card-title">
                <i class="fas fa-shield-alt"></i>
                Account Info
            </div>
            <div class="info-row">
                <span class="info-label">Member Since</span>
                <span class="info-value"><?= date('F d, Y', strtotime($user['created_at'] ?? 'now')) ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">Account Type</span>
                <span class="info-value"><?= ucfirst($user_type) ?></span>
            </div>
            <div class="info-row">
                <span class="info-label">User ID</span>
                <span class="info-value">#<?= $user_id ?></span>
            </div>
        </div>
    </div>
    
    <script>
        // Preview photo before upload
        document.getElementById('photoInput').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    document.getElementById('avatarPreview').src = e.target.result;
                };
                reader.readAsDataURL(file);
            }
        });
        
        // Handle form submission
        document.getElementById('profileForm').addEventListener('submit', async function(e) {
            e.preventDefault();
            
            const formData = new FormData(this);
            const alertBox = document.getElementById('alertBox');
            const btn = document.querySelector('.btn-save');
            const originalText = btn.innerHTML;
            
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
            btn.disabled = true;
            
            try {
                const response = await fetch('update_profile.php', {
                    method: 'POST',
                    body: formData
                });
                
                const data = await response.json();
                
                alertBox.style.display = 'flex';
                if (data.success) {
                    alertBox.className = 'alert alert-success';
                    alertBox.innerHTML = '<i class="fas fa-check-circle"></i> ' + data.message;
                    
                    if (data.photo_url) {
                        document.getElementById('avatarPreview').src = data.photo_url;
                    }
                } else {
                    alertBox.className = 'alert alert-error';
                    alertBox.innerHTML = '<i class="fas fa-exclamation-circle"></i> ' + data.message;
                }
                
                setTimeout(() => {
                    alertBox.style.display = 'none';
                }, 4000);
                
            } catch (error) {
                alertBox.className = 'alert alert-error';
                alertBox.innerHTML = '<i class="fas fa-exclamation-circle"></i> Something went wrong!';
                alertBox.style.display = 'flex';
            } finally {
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        });
    </script>
</body>
</html>