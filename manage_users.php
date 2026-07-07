<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();
Auth::requireRole('admin');

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

$message = '';
$error = '';

// Handle user actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $name = $_POST['name'];
                $email = $_POST['email'];
                $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
                $role = $_POST['role'];
                $phone = $_POST['phone'] ?? '';
                
                // Check if email exists
                $check = "SELECT id FROM users WHERE email = :email";
                $stmt = $db->prepare($check);
                $stmt->bindParam(':email', $email);
                $stmt->execute();
                
                if ($stmt->rowCount() > 0) {
                    $error = "Email already registered!";
                } else {
                    $query = "INSERT INTO users (name, email, password, phone, role, status) 
                              VALUES (:name, :email, :password, :phone, :role, 'active')";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':name', $name);
                    $stmt->bindParam(':email', $email);
                    $stmt->bindParam(':password', $password);
                    $stmt->bindParam(':phone', $phone);
                    $stmt->bindParam(':role', $role);
                    
                    if ($stmt->execute()) {
                        $user_id = $db->lastInsertId();
                        
                        // Create patient record if role is student
                        if ($role == 'student') {
                            $patient_num = 'STU' . date('Y') . str_pad($user_id, 4, '0', STR_PAD_LEFT);
                            $patient_query = "INSERT INTO patients (user_id, patient_id) VALUES (:user_id, :patient_id)";
                            $patient_stmt = $db->prepare($patient_query);
                            $patient_stmt->bindParam(':user_id', $user_id);
                            $patient_stmt->bindParam(':patient_id', $patient_num);
                            $patient_stmt->execute();
                        }
                        
                        $message = "User added successfully!";
                        
                        // Log admin action
                        $log_query = "INSERT INTO admin_records (admin_id, record_type, description, record_date) 
                                      VALUES (:admin_id, 'user_management', :description, CURDATE())";
                        $log_stmt = $db->prepare($log_query);
                        $desc = "Added new user: $name ($role)";
                        $log_stmt->bindParam(':admin_id', $userInfo['id']);
                        $log_stmt->bindParam(':description', $desc);
                        $log_stmt->execute();
                    } else {
                        $error = "Error adding user.";
                    }
                }
                break;
                
            case 'update_status':
                $query = "UPDATE users SET status = :status WHERE id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':status', $_POST['status']);
                $stmt->bindParam(':id', $_POST['id']);
                $stmt->execute();
                $message = "User status updated!";
                break;
                
            case 'delete':
                // Prevent deleting own account and last admin
                if ($_POST['id'] == $userInfo['id']) {
                    $error = "You cannot delete your own account!";
                } else {
                    $query = "DELETE FROM users WHERE id = :id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':id', $_POST['id']);
                    $stmt->execute();
                    $message = "User deleted!";
                }
                break;
                
            case 'reset_password':
                $new_password = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
                $query = "UPDATE users SET password = :password WHERE id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':password', $new_password);
                $stmt->bindParam(':id', $_POST['id']);
                $stmt->execute();
                $message = "Password reset successfully!";
                break;
        }
    }
}

// Get all users
$users = [];
$query = "SELECT * FROM users ORDER BY created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get user statistics
$stats = [];
$query = "SELECT 
            SUM(CASE WHEN role = 'student' THEN 1 ELSE 0 END) as students,
            SUM(CASE WHEN role = 'doctor' THEN 1 ELSE 0 END) as doctors,
            SUM(CASE WHEN role = 'nurse' THEN 1 ELSE 0 END) as nurses,
            SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admins,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
            SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive
          FROM users";
$stmt = $db->prepare($query);
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Users - AUW Health & Wellness Center</title>
<link rel="icon" href="images/icon.png" type="image/png">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
:root {
    --primary-dark: #0B3B3F;
    --primary: #1E6A6F;
    --primary-light: #2E8B8F;
    --white: #FFFFFF;
    --light-gray: #F8F9FA;
    --text-dark: #2C3E50;
    --text-light: #6c757d;
    --border-color: #E9ECEF;
    --success: #28a745;
    --danger: #dc3545;
    --warning: #ffc107;
    --info: #17a2b8;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', 'Segoe UI', sans-serif;
    background: linear-gradient(135deg, #f0f7fa 0%, #e2eff4 100%);
    min-height: 100vh;
}

.navbar {
    background: var(--white);
    box-shadow: 0 2px 15px rgba(0,0,0,0.05);
    padding: 0.8rem 2rem;
    position: fixed;
    top: 0;
    width: 100%;
    z-index: 1000;
}

.navbar .container {
    padding: 0;
    margin: 0;
    width: 100%;
    max-width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.navbar-brand img {
    height: 45px;
    width: auto;
}

.nav-right {
    display: flex;
    align-items: center;
    gap: 15px;
}

.search-bar {
    width: 240px;
}

.search-bar .input-group {
    background: var(--white);
    border-radius: 50px;
    border: 1px solid var(--border-color);
}

.search-bar .input-group-text {
    background: transparent;
    border: none;
    color: var(--primary);
}

.search-bar .form-control {
    border: none;
    background: transparent;
}

.home-btn, .dashboard-btn {
    background: transparent;
    color: var(--text-dark) !important;
    padding: 8px 20px !important;
    border-radius: 8px;
    font-weight: 600;
    text-decoration: none;
}

.home-btn:hover, .dashboard-btn:hover {
    color: var(--primary) !important;
    background: rgba(30, 106, 111, 0.05);
}

.user-menu {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 15px;
    background: var(--light-gray);
    border-radius: 50px;
    cursor: pointer;
}

main {
    margin-top: 85px;
    padding: 40px;
}

.welcome-banner {
    background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
    border-radius: 24px;
    padding: 30px 40px;
    margin-bottom: 30px;
    color: var(--white);
}

.welcome-banner h1 {
    font-size: 1.8rem;
    font-weight: 700;
    margin-bottom: 8px;
}

.card {
    background: var(--white);
    border-radius: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    overflow: hidden;
    margin-bottom: 30px;
    border: none;
}

.card-header {
    padding: 20px 25px;
    background: var(--light-gray);
    border-bottom: 1px solid var(--border-color);
    font-weight: 700;
    font-size: 1.2rem;
    color: var(--primary-dark);
}

.card-body {
    padding: 25px;
}

.btn-primary {
    background: var(--primary);
    border: none;
    padding: 10px 25px;
    border-radius: 25px;
    color: white;
    font-weight: 600;
    transition: all 0.3s ease;
}

.btn-primary:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
}

.btn-danger {
    background: var(--danger);
    border: none;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
}

.btn-warning {
    background: var(--warning);
    border: none;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
    color: #856404;
}

.form-control, .form-select {
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 10px 15px;
}

.form-group {
    margin-bottom: 15px;
}

.form-group label {
    font-size: 0.85rem;
    font-weight: 500;
    margin-bottom: 5px;
    display: block;
}

.message {
    padding: 12px 16px;
    border-radius: 12px;
    margin-bottom: 20px;
}

.message.success {
    background: #d4edda;
    color: #155724;
    border-left: 3px solid var(--success);
}

.message.error {
    background: #f8d7da;
    color: #721c24;
    border-left: 3px solid var(--danger);
}

.table-custom th {
    font-weight: 600;
    font-size: 0.85rem;
    color: var(--text-light);
    padding: 12px 8px;
}

.table-custom td {
    padding: 12px 8px;
    vertical-align: middle;
}

.badge-status {
    padding: 4px 10px;
    border-radius: 50px;
    font-size: 0.7rem;
    font-weight: 600;
}

.badge-active {
    background: #d4edda;
    color: #155724;
}

.badge-inactive {
    background: #f8d7da;
    color: #721c24;
}

.stat-card {
    background: var(--white);
    border-radius: 20px;
    padding: 20px;
    text-align: center;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    height: 100%;
    border-bottom: 3px solid var(--primary);
}

.stat-card h3 {
    font-size: 1.8rem;
    font-weight: 700;
}

.modal-content {
    border-radius: 20px;
}

.modal-header {
    background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
    color: var(--white);
    border-radius: 20px 20px 0 0;
}

.modal-header .btn-close {
    filter: brightness(0) invert(1);
}

.role-badge {
    display: inline-block;
    padding: 4px 10px;
    border-radius: 20px;
    font-size: 0.7rem;
    font-weight: 600;
}

.role-student { background: #d4edda; color: #155724; }
.role-doctor { background: #cce5ff; color: #004085; }
.role-nurse { background: #fff3cd; color: #856404; }
.role-admin { background: #f8d7da; color: #721c24; }

@media (max-width: 768px) {
    .navbar {
        padding: 0.8rem 1rem;
    }
    
    .navbar .container {
        flex-wrap: wrap;
    }
    
    .navbar-brand {
        order: 1;
    }
    
    .navbar-toggler {
        order: 2;
    }
    
    .navbar-collapse {
        order: 3;
        width: 100%;
        margin-top: 1rem;
    }
    
    .nav-right {
        flex-direction: column;
        width: 100%;
    }
    
    .search-bar {
        width: 100%;
    }
    
    main {
        padding: 20px;
        margin-top: 120px;
    }
    
    .welcome-banner {
        padding: 25px;
    }
    
    .welcome-banner h1 {
        font-size: 1.5rem;
    }
}
</style>
</head>
<body>

<!-- Navigation Bar -->
<nav class="navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="index.php">
            <img src="images/icon.png" alt="AUW Health & Wellness">
        </a>
        
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        
        <div class="collapse navbar-collapse" id="navbarNav">
            <div class="nav-right ms-auto">
                <div class="search-bar">
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                        <input id="site-search" class="form-control" type="search" placeholder="Search...">
                    </div>
                </div>
                <a href="index.php" class="home-btn">Home</a>
                <a href="admin_dashboard.php" class="dashboard-btn">Dashboard</a>
                <div class="user-menu" onclick="window.location.href='profile.php'">
                    <i class="fas fa-user-circle"></i>
                    <span><?php echo htmlspecialchars($userInfo['name']); ?></span>
                    <i class="fas fa-chevron-down"></i>
                </div>
            </div>
        </div>
    </div>
</nav>

<main>
    <div class="container">
        <div class="welcome-banner">
            <h1>Manage Users</h1>
            <p>Add, edit, and manage system users (Students, Doctors, Nurses, Admins)</p>
        </div>

        <?php if ($message): ?>
        <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="message error"><?php echo $error; ?></div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-2 col-sm-4 mb-3">
                <div class="stat-card">
                    <h3 class="text-success"><?php echo $stats['students']; ?></h3>
                    <p>Students</p>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 mb-3">
                <div class="stat-card">
                    <h3 class="text-primary"><?php echo $stats['doctors']; ?></h3>
                    <p>Doctors</p>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 mb-3">
                <div class="stat-card">
                    <h3 class="text-warning"><?php echo $stats['nurses']; ?></h3>
                    <p>Nurses</p>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 mb-3">
                <div class="stat-card">
                    <h3 class="text-danger"><?php echo $stats['admins']; ?></h3>
                    <p>Admins</p>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 mb-3">
                <div class="stat-card">
                    <h3 class="text-success"><?php echo $stats['active']; ?></h3>
                    <p>Active</p>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 mb-3">
                <div class="stat-card">
                    <h3 class="text-danger"><?php echo $stats['inactive']; ?></h3>
                    <p>Inactive</p>
                </div>
            </div>
        </div>

        <!-- Add User Button -->
        <div class="mb-3">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                <i class="fas fa-user-plus"></i> Add New User
            </button>
        </div>

        <!-- Users Table -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-users"></i> System Users
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Joined</th>
                                <th>Actions</th>
                            </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                            <tr>
                                <td class="small"><?php echo $user['id']; ?>如果
                                <td><strong><?php echo htmlspecialchars($user['name']); ?></strong>如果
                                <td class="small"><?php echo htmlspecialchars($user['email']); ?>如果
                                <td class="small"><?php echo htmlspecialchars($user['phone'] ?? '-'); ?>如果
                                <td>
                                    <span class="role-badge role-<?php echo $user['role']; ?>">
                                        <?php echo ucfirst($user['role']); ?>
                                    </span>
                                如果
                                <td>
                                    <span class="badge-status badge-<?php echo $user['status']; ?>">
                                        <?php echo ucfirst($user['status']); ?>
                                    </span>
                                如果
                                <td class="small"><?php echo date('M d, Y', strtotime($user['created_at'])); ?>如果
                                <td class="small">
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="action" value="update_status">
                                        <input type="hidden" name="id" value="<?php echo $user['id']; ?>">
                                        <input type="hidden" name="status" value="<?php echo $user['status'] == 'active' ? 'inactive' : 'active'; ?>">
                                        <button type="submit" class="btn btn-sm btn-<?php echo $user['status'] == 'active' ? 'warning' : 'success'; ?>" title="<?php echo $user['status'] == 'active' ? 'Deactivate' : 'Activate'; ?>">
                                            <i class="fas fa-<?php echo $user['status'] == 'active' ? 'ban' : 'check'; ?>"></i>
                                        </button>
                                    </form>
                                    <button class="btn btn-sm btn-info" onclick="resetPassword(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['name']); ?>')" title="Reset Password">
                                        <i class="fas fa-key"></i>
                                    </button>
                                    <?php if ($user['id'] != $userInfo['id']): ?>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete user <?php echo htmlspecialchars($user['name']); ?>? This action cannot be undone.');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo $user['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                如果
                            比
                            <?php endforeach; ?>
                        </tbody>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add New User</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    <div class="form-group">
                        <label>Full Name *</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Email *</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Password *</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Phone</label>
                        <input type="text" name="phone" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>Role *</label>
                        <select name="role" class="form-select" required>
                            <option value="student">Student</option>
                            <option value="doctor">Doctor</option>
                            <option value="nurse">Nurse</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="alert alert-info mt-3 small">
                        <i class="fas fa-info-circle"></i> Doctors, Nurses, and Admins can only be created by administrators.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reset Password Modal -->
<div class="modal fade" id="resetPasswordModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Reset Password</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="id" id="reset_user_id">
                    <div class="form-group">
                        <label>User</label>
                        <input type="text" id="reset_user_name" class="form-control" readonly>
                    </div>
                    <div class="form-group">
                        <label>New Password *</label>
                        <input type="password" name="new_password" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Confirm Password *</label>
                        <input type="password" id="confirm_password" class="form-control" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" onclick="return validatePassword()">Reset Password</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function resetPassword(userId, userName) {
    document.getElementById('reset_user_id').value = userId;
    document.getElementById('reset_user_name').value = userName;
    var modal = new bootstrap.Modal(document.getElementById('resetPasswordModal'));
    modal.show();
}

function validatePassword() {
    var password = document.querySelector('input[name="new_password"]').value;
    var confirm = document.getElementById('confirm_password').value;
    if (password !== confirm) {
        alert('Passwords do not match!');
        return false;
    }
    if (password.length < 6) {
        alert('Password must be at least 6 characters long!');
        return false;
    }
    return true;
}

document.getElementById('site-search').addEventListener('keyup', function() {
    var query = this.value.trim().toLowerCase();
    if (query && query.length > 2) {
        var table = document.querySelector('.table-custom');
        var rows = table.querySelectorAll('tbody tr');
        rows.forEach(row => {
            var text = row.textContent.toLowerCase();
            row.style.display = text.includes(query) ? '' : 'none';
        });
    } else {
        var rows = document.querySelectorAll('.table-custom tbody tr');
        rows.forEach(row => row.style.display = '');
    }
});
</script>
</body>
</html>