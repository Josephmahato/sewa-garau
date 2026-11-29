<?php
// admin/admin-users.php - Admin Users Management
require_once 'config.php';
requireAdminLogin();

// Only super_admin and admin can access
if (!hasAdminRole('admin')) {
    setFlashMessage('error', 'You do not have permission to access this page.');
    header('Location: dashboard.php');
    exit;
}

$pageTitle = 'Admin Users';
$perPage = 20;
$page = max(1, intval($_GET['page'] ?? 1));
$search = trim($_GET['search'] ?? '');

// Build query
$where = [];
$params = [];

if ($search) {
    $where[] = "(full_name LIKE ? OR username LIKE ? OR email LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Get total count
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM admin_users $whereClause");
$stmt->execute($params);
$total = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

$pagination = getPagination($page, $perPage, $total);

// Get admin users — LIMIT/OFFSET as integers directly in SQL
$offset = $pagination['offset'];
$stmt = $pdo->prepare("
    SELECT * FROM admin_users
    $whereClause
    ORDER BY created_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$adminUsers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $adminId = intval($_POST['admin_id'] ?? 0);
    $csrfToken = $_POST['csrf_token'] ?? '';
    
    if (!validateAdminCSRFToken($csrfToken)) {
        setFlashMessage('error', 'Invalid request. Please try again.');
        header('Location: admin-users.php');
        exit;
    }
    
    try {
        switch ($_POST['action']) {
            case 'create':
                $username = trim($_POST['username'] ?? '');
                $email = trim($_POST['email'] ?? '');
                $password = $_POST['password'] ?? '';
                $fullName = trim($_POST['full_name'] ?? '');
                $role = $_POST['role'] ?? 'admin';
                
                if (empty($username) || empty($email) || empty($password) || empty($fullName)) {
                    setFlashMessage('error', 'All fields are required.');
                    break;
                }
                
                if (strlen($password) < 6) {
                    setFlashMessage('error', 'Password must be at least 6 characters.');
                    break;
                }
                
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                
                $stmt = $pdo->prepare("
                    INSERT INTO admin_users (username, email, password_hash, full_name, role)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([$username, $email, $passwordHash, $fullName, $role]);
                
                logAdminActivity('create_admin', 'admin', $pdo->lastInsertId(), "Created admin: $username");
                setFlashMessage('success', 'Admin user created successfully.');
                break;
                
            case 'toggle_status':
                // Prevent self-deactivation
                if ($adminId === $_SESSION['admin_id']) {
                    setFlashMessage('error', 'You cannot deactivate your own account.');
                    break;
                }
                
                $stmt = $pdo->prepare("SELECT is_active, role FROM admin_users WHERE id = ?");
                $stmt->execute([$adminId]);
                $admin = $stmt->fetch(PDO::FETCH_ASSOC);
                
                // Prevent modifying super_admin
                if ($admin['role'] === 'super_admin' && $_SESSION['admin_role'] !== 'super_admin') {
                    setFlashMessage('error', 'You cannot modify super admin accounts.');
                    break;
                }
                
                $newStatus = $admin['is_active'] ? 0 : 1;
                $stmt = $pdo->prepare("UPDATE admin_users SET is_active = ? WHERE id = ?");
                $stmt->execute([$newStatus, $adminId]);
                
                logAdminActivity('toggle_admin_status', 'admin', $adminId, "Status changed to " . ($newStatus ? 'active' : 'inactive'));
                setFlashMessage('success', 'Admin status updated successfully.');
                break;
                
            case 'delete':
                // Prevent self-deletion
                if ($adminId === $_SESSION['admin_id']) {
                    setFlashMessage('error', 'You cannot delete your own account.');
                    break;
                }
                
                $stmt = $pdo->prepare("SELECT role FROM admin_users WHERE id = ?");
                $stmt->execute([$adminId]);
                $admin = $stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($admin['role'] === 'super_admin') {
                    setFlashMessage('error', 'Cannot delete super admin account.');
                    break;
                }
                
                if (!hasAdminRole('super_admin')) {
                    setFlashMessage('error', 'Only super admin can delete admin accounts.');
                    break;
                }
                
                $stmt = $pdo->prepare("DELETE FROM admin_users WHERE id = ?");
                $stmt->execute([$adminId]);
                
                logAdminActivity('delete_admin', 'admin', $adminId, 'Admin deleted');
                setFlashMessage('success', 'Admin deleted successfully.');
                break;
        }
    } catch (PDOException $e) {
        if ($e->getCode() == 23000) {
            setFlashMessage('error', 'Username or email already exists.');
        } else {
            setFlashMessage('error', 'An error occurred. Please try again.');
            error_log("Admin user management error: " . $e->getMessage());
        }
    }
    
    header('Location: admin-users.php' . ($search ? '?search=' . urlencode($search) : ''));
    exit;
}

$flash = getFlashMessage();
$csrfToken = generateAdminCSRFToken();

include 'includes/header.php';
?>

<div class="dashboard-content">
    <div class="page-header">
        <h1><i class="fas fa-user-shield"></i> Admin Users</h1>
        <p class="breadcrumb">Home / Admin Users</p>
    </div>
    
    <?php if ($flash): ?>
    <div class="alert alert-<?php echo $flash['type']; ?> fade-in">
        <i class="fas fa-<?php echo $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle'; ?>"></i>
        <?php echo htmlspecialchars($flash['message']); ?>
    </div>
    <?php endif; ?>
    
    <!-- Add Admin Button -->
    <div class="mb-3">
        <button class="btn btn-primary" onclick="document.getElementById('addAdminModal').classList.add('show')">
            <i class="fas fa-plus"></i> Add New Admin
        </button>
    </div>
    
    <!-- Search -->
    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" class="filters-bar">
                <div class="search-filter">
                    <i class="fas fa-search"></i>
                    <input type="text" name="search" class="form-control" placeholder="Search admins..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fas fa-search"></i> Search
                </button>
                <?php if ($search): ?>
                <a href="admin-users.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-times"></i> Clear
                </a>
                <?php endif; ?>
            </form>
        </div>
    </div>
    
    <!-- Admin Users Table -->
    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-list"></i> All Admin Users (<?php echo $total; ?>)</h3>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Admin</th>
                            <th>Username</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Last Login</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($adminUsers as $admin): ?>
                        <tr>
                            <td>
                                <div class="user-item" style="padding: 0;">
                                    <div class="user-avatar">
                                        <div class="avatar-placeholder" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                                            <?php echo strtoupper(substr($admin['full_name'], 0, 1)); ?>
                                        </div>
                                    </div>
                                    <div class="user-info">
                                        <h4><?php echo htmlspecialchars($admin['full_name']); ?></h4>
                                        <p><?php echo htmlspecialchars($admin['email']); ?></p>
                                    </div>
                                </div>
                            </td>
                            <td><strong><?php echo htmlspecialchars($admin['username']); ?></strong></td>
                            <td>
                                <span class="badge" style="background: <?php 
                                    echo match($admin['role']) {
                                        'super_admin' => '#FEF3C7',
                                        'admin' => '#DBEAFE',
                                        'moderator' => '#F3F4F6',
                                        default => '#F3F4F6'
                                    };
                                ?>; color: <?php 
                                    echo match($admin['role']) {
                                        'super_admin' => '#D97706',
                                        'admin' => '#2563EB',
                                        'moderator' => '#6B7280',
                                        default => '#6B7280'
                                    };
                                ?>; padding: 4px 12px; border-radius: 20px; font-size: 12px; font-weight: 600; text-transform: capitalize;">
                                    <?php echo str_replace('_', ' ', $admin['role']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo $admin['is_active'] ? 'active' : 'inactive'; ?>">
                                    <?php echo $admin['is_active'] ? 'Active' : 'Inactive'; ?>
                                </span>
                            </td>
                            <td><?php echo $admin['last_login'] ? formatDate($admin['last_login'], 'M d, Y h:i A') : 'Never'; ?></td>
                            <td><?php echo formatDate($admin['created_at'], 'M d, Y'); ?></td>
                            <td>
                                <div class="d-flex gap-2">
                                    <?php if ($admin['id'] !== $_SESSION['admin_id'] && $admin['role'] !== 'super_admin'): ?>
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                        <input type="hidden" name="admin_id" value="<?php echo $admin['id']; ?>">
                                        <input type="hidden" name="action" value="toggle_status">
                                        <button type="submit" class="btn btn-sm btn-icon <?php echo $admin['is_active'] ? 'btn-danger' : 'btn-success'; ?>" title="<?php echo $admin['is_active'] ? 'Deactivate' : 'Activate'; ?>">
                                            <i class="fas fa-<?php echo $admin['is_active'] ? 'ban' : 'check'; ?>"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    
                                    <?php if (hasAdminRole('super_admin') && $admin['id'] !== $_SESSION['admin_id'] && $admin['role'] !== 'super_admin'): ?>
                                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this admin?');">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                        <input type="hidden" name="admin_id" value="<?php echo $admin['id']; ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <button type="submit" class="btn btn-sm btn-icon btn-danger" title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($adminUsers)): ?>
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <i class="fas fa-user-shield"></i>
                                    <h3>No admin users found</h3>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if ($pagination['totalPages'] > 1): ?>
            <div class="pagination">
                <?php if ($pagination['hasPrev']): ?>
                <a href="?<?php echo http_build_query(array_filter(['page' => $page - 1, 'search' => $search])); ?>">
                    <i class="fas fa-chevron-left"></i>
                </a>
                <?php else: ?>
                <span class="disabled"><i class="fas fa-chevron-left"></i></span>
                <?php endif; ?>
                
                <?php for ($i = 1; $i <= $pagination['totalPages']; $i++): ?>
                <?php if ($i == $page): ?>
                <span class="active"><?php echo $i; ?></span>
                <?php else: ?>
                <a href="?<?php echo http_build_query(array_filter(['page' => $i, 'search' => $search])); ?>"><?php echo $i; ?></a>
                <?php endif; ?>
                <?php endfor; ?>
                
                <?php if ($pagination['hasNext']): ?>
                <a href="?<?php echo http_build_query(array_filter(['page' => $page + 1, 'search' => $search])); ?>">
                    <i class="fas fa-chevron-right"></i>
                </a>
                <?php else: ?>
                <span class="disabled"><i class="fas fa-chevron-right"></i></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Add Admin Modal -->
<div class="modal-overlay" id="addAdminModal">
    <div class="modal">
        <div class="modal-header">
            <h3><i class="fas fa-user-plus"></i> Add New Admin</h3>
            <button class="modal-close" onclick="document.getElementById('addAdminModal').classList.remove('show')">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
            <input type="hidden" name="action" value="create">
            
            <div class="modal-body">
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="full_name" class="form-control" required placeholder="Enter full name">
                </div>
                <div class="form-group">
                    <label>Username</label>
                    <input type="text" name="username" class="form-control" required placeholder="Enter username">
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="email" name="email" class="form-control" required placeholder="Enter email">
                </div>
                <div class="form-group">
                    <label>Password</label>
                    <input type="password" name="password" class="form-control" required placeholder="Min 6 characters" minlength="6">
                </div>
                <div class="form-group">
                    <label>Role</label>
                    <select name="role" class="form-control">
                        <option value="admin">Admin</option>
                        <option value="moderator">Moderator</option>
                        <?php if ($_SESSION['admin_role'] === 'super_admin'): ?>
                        <option value="super_admin">Super Admin</option>
                        <?php endif; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="document.getElementById('addAdminModal').classList.remove('show')">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Create Admin
                </button>
            </div>
        </form>
    </div>
</div>

<?php include 'includes/footer.php'; ?>