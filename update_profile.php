<?php
session_start();
require_once 'db.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id']) || !isset($_SESSION['user_type'])) {
    echo json_encode(['success' => false, 'message' => 'Please login first']);
    exit;
}

$user_id = $_SESSION['user_id'];
$user_type = $_SESSION['user_type']; // 'customer' or 'worker'
$table = $user_type === 'worker' ? 'workers' : 'customers';

$response = ['success' => false, 'message' => ''];

try {
    // Handle profile photo upload
    $profile_photo = null;
    if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $file_type = $_FILES['profile_photo']['type'];
        
        if (!in_array($file_type, $allowed_types)) {
            throw new Exception('Only JPG, PNG, GIF, and WEBP images are allowed');
        }
        
        $max_size = 2 * 1024 * 1024; // 2MB
        if ($_FILES['profile_photo']['size'] > $max_size) {
            throw new Exception('Image must be less than 2MB');
        }
        
        $upload_dir = 'uploads/profiles/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        $file_ext = pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION);
        $new_filename = $user_type . '_' . $user_id . '_' . time() . '.' . $file_ext;
        $upload_path = $upload_dir . $new_filename;
        
        if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], $upload_path)) {
            $profile_photo = $upload_path;
            
            // Delete old photo if exists (optional cleanup)
            $stmt = $pdo->prepare("SELECT profile_photo FROM $table WHERE id = ?");
            $stmt->execute([$user_id]);
            $old = $stmt->fetchColumn();
            if ($old && file_exists($old) && strpos($old, 'default') === false) {
                unlink($old);
            }
        }
    }
    
    // Build update query dynamically
    $fields = [];
    $params = [];
    
    // Common fields for both
    if (!empty($_POST['full_name'])) {
        $fields[] = "full_name = ?";
        $params[] = htmlspecialchars(trim($_POST['full_name']));
    }
    if (!empty($_POST['phone'])) {
        $fields[] = "phone = ?";
        $params[] = htmlspecialchars(trim($_POST['phone']));
    }
    if (!empty($_POST['email'])) {
        $fields[] = "email = ?";
        $params[] = filter_var(trim($_POST['email']), FILTER_SANITIZE_EMAIL);
    }
    if (!empty($_POST['address'])) {
        $fields[] = "address = ?";
        $params[] = htmlspecialchars(trim($_POST['address']));
    }
    if ($profile_photo) {
        $fields[] = "profile_photo = ?";
        $params[] = $profile_photo;
    }
    
    // Worker-specific fields
    if ($user_type === 'worker') {
        if (!empty($_POST['skills'])) {
            $fields[] = "skills = ?";
            $params[] = htmlspecialchars(trim($_POST['skills']));
        }
        if (!empty($_POST['bio'])) {
            $fields[] = "bio = ?";
            $params[] = htmlspecialchars(trim($_POST['bio']));
        }
        if (isset($_POST['hourly_rate']) && is_numeric($_POST['hourly_rate'])) {
            $fields[] = "hourly_rate = ?";
            $params[] = floatval($_POST['hourly_rate']);
        }
    }
    
    if (empty($fields)) {
        throw new Exception('No fields to update');
    }
    
    $params[] = $user_id;
    $sql = "UPDATE $table SET " . implode(', ', $fields) . " WHERE id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    
    // Update session data
    $_SESSION['full_name'] = $params[0];
    if ($profile_photo) {
        $_SESSION['profile_photo'] = $profile_photo;
    }
    
    $response['success'] = true;
    $response['message'] = 'Profile updated successfully!';
    if ($profile_photo) {
        $response['photo_url'] = $profile_photo;
    }
    
} catch (Exception $e) {
    $response['message'] = $e->getMessage();
}

echo json_encode($response);
?>