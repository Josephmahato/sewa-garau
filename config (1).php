<?php
// admin/config.php - Admin Panel Configuration
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Prevent direct access
if (!defined('ADMIN_PATH')) {
    define('ADMIN_PATH', dirname(__FILE__));
}

// Include main project config (adjust path as needed)
require_once dirname(__DIR__) . '/config.php';

// Admin-specific constants
define('ADMIN_URL', BASE_URL . '/admin');
define('ADMIN_ASSETS', ADMIN_URL . '/assets');

// Admin session timeout (30 minutes)
define('ADMIN_SESSION_TIMEOUT', 1800);

// Check if admin is logged in
function isAdminLoggedIn() {
    if (!isset($_SESSION['admin_id']) || !isset($_SESSION['admin_login_time'])) {
        return false;
    }
    
    // Check session timeout
    if (time() - $_SESSION['admin_login_time'] > ADMIN_SESSION_TIMEOUT) {
        adminLogout();
        return false;
    }
    
    // Refresh session time
    $_SESSION['admin_login_time'] = time();
    return true;
}

// Require admin login
function requireAdminLogin() {
    if (!isAdminLoggedIn()) {
        $_SESSION['admin_redirect'] = $_SERVER['REQUEST_URI'];
        header('Location: ' . ADMIN_URL . '/login.php');
        exit;
    }
}

// Check admin role
function hasAdminRole($requiredRole) {
    if (!isAdminLoggedIn()) return false;
    
    $roles = ['moderator' => 1, 'admin' => 2, 'super_admin' => 3];
    $userRole = $_SESSION['admin_role'] ?? 'moderator';
    
    return ($roles[$userRole] ?? 0) >= ($roles[$requiredRole] ?? 0);
}

// Admin logout
function adminLogout() {
    unset($_SESSION['admin_id']);
    unset($_SESSION['admin_username']);
    unset($_SESSION['admin_role']);
    unset($_SESSION['admin_login_time']);
    unset($_SESSION['admin_redirect']);
    session_destroy();
}

// Log admin activity
function logAdminActivity($action, $entityType, $entityId = null, $details = '') {
    global $pdo;
    
    if (!isset($_SESSION['admin_id'])) return;
    
    try {
        $stmt = $pdo->prepare("
            INSERT INTO admin_logs (admin_id, action, entity_type, entity_id, details, ip_address, user_agent)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $_SESSION['admin_id'],
            $action,
            $entityType,
            $entityId,
            $details,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    } catch (PDOException $e) {
        error_log("Admin log error: " . $e->getMessage());
    }
}

// Flash messages
function setFlashMessage($type, $message) {
    $_SESSION['admin_flash'] = ['type' => $type, 'message' => $message];
}

function getFlashMessage() {
    if (isset($_SESSION['admin_flash'])) {
        $flash = $_SESSION['admin_flash'];
        unset($_SESSION['admin_flash']);
        return $flash;
    }
    return null;
}

// CSRF Protection for admin
function generateAdminCSRFToken() {
    if (empty($_SESSION['admin_csrf_token'])) {
        $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['admin_csrf_token'];
}

function validateAdminCSRFToken($token) {
    return isset($_SESSION['admin_csrf_token']) && hash_equals($_SESSION['admin_csrf_token'], $token);
}

// Pagination helper
function getPagination($page, $perPage, $total) {
    $page = max(1, intval($page));
    $perPage = max(1, min(100, intval($perPage)));
    $totalPages = ceil($total / $perPage);
    $offset = ($page - 1) * $perPage;
    
    return [
        'page' => $page,
        'perPage' => $perPage,
        'total' => $total,
        'totalPages' => $totalPages,
        'offset' => $offset,
        'hasPrev' => $page > 1,
        'hasNext' => $page < $totalPages
    ];
}

// Format number
function formatNumber($num) {
    if ($num >= 1000000) {
        return round($num / 1000000, 1) . 'M';
    } elseif ($num >= 1000) {
        return round($num / 1000, 1) . 'K';
    }
    return $num;
}

// Format date
function formatDate($date, $format = 'M d, Y h:i A') {
    return $date ? date($format, strtotime($date)) : 'N/A';
}

// Get setting
function getSetting($key, $default = '') {
    global $pdo;
    try {
        $stmt = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        return $result ? $result['setting_value'] : $default;
    } catch (PDOException $e) {
        return $default;
    }
}

// Update setting
function updateSetting($key, $value) {
    global $pdo;
    try {
        $stmt = $pdo->prepare("
            INSERT INTO site_settings (setting_key, setting_value) 
            VALUES (?, ?) 
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ");
        return $stmt->execute([$key, $value]);
    } catch (PDOException $e) {
        error_log("Setting update error: " . $e->getMessage());
        return false;
    }
}
?>