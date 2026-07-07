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

// Handle admin actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add_user':
                $name = $_POST['name'];
                $email = $_POST['email'];
                $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
                $role = $_POST['role'];
                $phone = $_POST['phone'] ?? '';
                
                $check = "SELECT id FROM users WHERE email = :email";
                $check_stmt = $db->prepare($check);
                $check_stmt->bindParam(':email', $email);
                $check_stmt->execute();
                
                if ($check_stmt->rowCount() > 0) {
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
                        
                        if ($role == 'student') {
                            $patient_num = 'STU' . date('Y') . str_pad($user_id, 4, '0', STR_PAD_LEFT);
                            $patient_query = "INSERT INTO patients (user_id, patient_id) VALUES (:user_id, :patient_id)";
                            $patient_stmt = $db->prepare($patient_query);
                            $patient_stmt->bindParam(':user_id', $user_id);
                            $patient_stmt->bindParam(':patient_id', $patient_num);
                            $patient_stmt->execute();
                            
                            $student_query = "INSERT INTO students (user_id, student_id) VALUES (:user_id, :student_id)";
                            $student_stmt = $db->prepare($student_query);
                            $student_stmt->bindParam(':user_id', $user_id);
                            $student_stmt->bindParam(':student_id', $patient_num);
                            $student_stmt->execute();
                        }
                        
                        $log_query = "INSERT INTO admin_records (admin_id, record_type, description, record_date) 
                                      VALUES (:admin_id, 'user_management', :description, CURDATE())";
                        $log_stmt = $db->prepare($log_query);
                        $desc = "Added new user: $name ($role)";
                        $log_stmt->bindParam(':admin_id', $userInfo['id']);
                        $log_stmt->bindParam(':description', $desc);
                        $log_stmt->execute();
                        
                        $message = "User added successfully!";
                    } else {
                        $error = "Error adding user.";
                    }
                }
                break;
                
            case 'update_user_status':
                $query = "UPDATE users SET status = :status WHERE id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':status', $_POST['status']);
                $stmt->bindParam(':id', $_POST['user_id']);
                $stmt->execute();
                $message = "User status updated!";
                break;
                
            case 'reset_password':
                $new_password = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
                $query = "UPDATE users SET password = :password WHERE id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':password', $new_password);
                $stmt->bindParam(':id', $_POST['user_id']);
                $stmt->execute();
                $message = "Password reset successfully!";
                break;
                
            case 'delete_user':
                if ($_POST['user_id'] != $userInfo['id']) {
                    $query = "DELETE FROM users WHERE id = :id";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':id', $_POST['user_id']);
                    $stmt->execute();
                    $message = "User deleted successfully!";
                } else {
                    $error = "You cannot delete your own account!";
                }
                break;
                
            case 'add_financial':
                $query = "INSERT INTO financial_records (record_type, amount, description, transaction_date, created_by) 
                          VALUES (:record_type, :amount, :description, :transaction_date, :created_by)";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':record_type', $_POST['record_type']);
                $stmt->bindParam(':amount', $_POST['amount']);
                $stmt->bindParam(':description', $_POST['description']);
                $stmt->bindParam(':transaction_date', $_POST['transaction_date']);
                $stmt->bindParam(':created_by', $userInfo['id']);
                
                if ($stmt->execute()) {
                    $log_query = "INSERT INTO admin_records (admin_id, record_type, description, record_date) 
                                  VALUES (:admin_id, 'financial', :description, CURDATE())";
                    $log_stmt = $db->prepare($log_query);
                    $desc = "Added financial record: {$_POST['record_type']} - \${$_POST['amount']}";
                    $log_stmt->bindParam(':admin_id', $userInfo['id']);
                    $log_stmt->bindParam(':description', $desc);
                    $log_stmt->execute();
                    $message = "Financial record added!";
                } else {
                    $error = "Error adding financial record.";
                }
                break;
                
            case 'add_inventory':
                $query = "INSERT INTO inventory_records (item_name, item_type, description, quantity, unit_price, reorder_level, expiry_date) 
                          VALUES (:name, :type, :description, :quantity, :price, :reorder, :expiry)";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':name', $_POST['item_name']);
                $stmt->bindParam(':type', $_POST['item_type']);
                $stmt->bindParam(':description', $_POST['description']);
                $stmt->bindParam(':quantity', $_POST['quantity']);
                $stmt->bindParam(':price', $_POST['unit_price']);
                $stmt->bindParam(':reorder', $_POST['reorder_level']);
                $stmt->bindParam(':expiry', $_POST['expiry_date']);
                
                if ($stmt->execute()) {
                    $log_query = "INSERT INTO admin_records (admin_id, record_type, description, record_date) 
                                  VALUES (:admin_id, 'inventory', :description, CURDATE())";
                    $log_stmt = $db->prepare($log_query);
                    $desc = "Added inventory item: {$_POST['item_name']}";
                    $log_stmt->bindParam(':admin_id', $userInfo['id']);
                    $log_stmt->bindParam(':description', $desc);
                    $log_stmt->execute();
                    $message = "Inventory item added!";
                } else {
                    $error = "Error adding inventory item.";
                }
                break;
                
            case 'update_inventory':
                $query = "UPDATE inventory_records SET quantity = :quantity WHERE id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':quantity', $_POST['quantity']);
                $stmt->bindParam(':id', $_POST['item_id']);
                $stmt->execute();
                $message = "Inventory updated!";
                break;
        }
    }
}

// Dashboard Statistics

// Total users
$query = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN role = 'student' THEN 1 ELSE 0 END) as students,
            SUM(CASE WHEN role = 'doctor' THEN 1 ELSE 0 END) as doctors,
            SUM(CASE WHEN role = 'nurse' THEN 1 ELSE 0 END) as nurses,
            SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admins,
            SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
            SUM(CASE WHEN status = 'inactive' THEN 1 ELSE 0 END) as inactive
          FROM users";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['users'] = $stmt->fetch(PDO::FETCH_ASSOC);

// Total patients
$query = "SELECT COUNT(*) as total FROM patients";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['patients'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Appointments statistics
$query = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
          FROM appointment_records";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['appointments'] = $stmt->fetch(PDO::FETCH_ASSOC);

// Lab tests statistics
$query = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
          FROM lab_records";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['lab_tests'] = $stmt->fetch(PDO::FETCH_ASSOC);

// Inventory statistics
$query = "SELECT 
            COUNT(*) as total_items,
            SUM(quantity) as total_quantity,
            SUM(CASE WHEN quantity <= reorder_level THEN 1 ELSE 0 END) as low_stock_items
          FROM inventory_records";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['inventory'] = $stmt->fetch(PDO::FETCH_ASSOC);

// Financial summary
$query = "SELECT 
            SUM(CASE WHEN record_type = 'income' THEN amount ELSE 0 END) as total_income,
            SUM(CASE WHEN record_type = 'expense' THEN amount ELSE 0 END) as total_expenses,
            SUM(CASE WHEN record_type = 'donation' THEN amount ELSE 0 END) as total_donations
          FROM financial_records 
          WHERE YEAR(transaction_date) = YEAR(CURDATE())";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['financial'] = $stmt->fetch(PDO::FETCH_ASSOC);

// Pad distribution summary
$query = "SELECT 
            COUNT(*) as total_distributions,
            SUM(quantity) as total_pads
          FROM pad_distribution_records 
          WHERE YEAR(distribution_date) = YEAR(CURDATE())";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['pads'] = $stmt->fetch(PDO::FETCH_ASSOC);

// Get all users
$users = [];
$query = "SELECT * FROM users ORDER BY created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get recent admin activities
$query = "SELECT * FROM admin_records ORDER BY created_at DESC LIMIT 10";
$stmt = $db->prepare($query);
$stmt->execute();
$recent_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get pending appointments
$query = "SELECT a.*, u1.name as patient_name, u2.name as doctor_name 
          FROM appointment_records a
          JOIN patients p ON a.patient_id = p.id
          JOIN users u1 ON p.user_id = u1.id
          LEFT JOIN users u2 ON a.doctor_id = u2.id
          WHERE a.status = 'pending'
          ORDER BY a.appointment_date ASC
          LIMIT 10";
$stmt = $db->prepare($query);
$stmt->execute();
$pending_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get low stock items
$query = "SELECT * FROM inventory_records 
          WHERE quantity <= reorder_level 
          ORDER BY quantity ASC 
          LIMIT 10";
$stmt = $db->prepare($query);
$stmt->execute();
$low_stock_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get recent financial records
$query = "SELECT * FROM financial_records 
          ORDER BY transaction_date DESC 
          LIMIT 10";
$stmt = $db->prepare($query);
$stmt->execute();
$recent_financial = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get contact messages
$query = "SELECT * FROM contact_messages 
          WHERE status = 'unread'
          ORDER BY created_at DESC 
          LIMIT 5";
$stmt = $db->prepare($query);
$stmt->execute();
$contact_messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard - AUW Health & Wellness Center</title>
<link rel="icon" href="images/icon.png" type="image/png">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">

<style>
:root {
    --primary-dark: #0B3B3F;
    --primary: #1E6A6F;
    --primary-light: #2E8B8F;
    --accent: #4ECDC4;
    --white: #FFFFFF;
    --light-gray: #F8F9FA;
    --text-dark: #2C3E50;
    --text-light: #6c757d;
    --border-color: #E9ECEF;
    --success: #28a745;
    --warning: #ffc107;
    --danger: #dc3545;
    --info: #17a2b8;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', 'Segoe UI', sans-serif;
    color: var(--text-dark);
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

.home-btn {
    background: transparent;
    color: var(--text-dark) !important;
    padding: 8px 20px !important;
    border-radius: 8px;
    font-weight: 600;
    text-decoration: none;
}

.home-btn:hover {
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
    padding: 20px 40px;
}

.welcome-banner {
    background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
    border-radius: 24px;
    padding: 30px 40px;
    margin-bottom: 30px;
    color: var(--white);
    position: relative;
    overflow: hidden;
}

.welcome-banner::before {
    content: '';
    position: absolute;
    top: -50%;
    right: -20%;
    width: 300px;
    height: 300px;
    background: rgba(255,255,255,0.05);
    border-radius: 50%;
}

.welcome-banner h1 {
    font-size: 1.8rem;
    font-weight: 700;
    margin-bottom: 8px;
    font-family: 'Poppins', sans-serif;
}

.welcome-banner p {
    opacity: 0.9;
    margin-bottom: 0;
}

.admin-badge {
    position: absolute;
    bottom: 20px;
    right: 40px;
    background: rgba(255,255,255,0.15);
    padding: 6px 15px;
    border-radius: 50px;
    font-size: 0.85rem;
}

.stat-card {
    background: var(--white);
    border-radius: 20px;
    padding: 20px;
    transition: all 0.3s ease;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    height: 100%;
    border-bottom: 3px solid var(--primary);
}

.stat-card:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(0,0,0,0.1);
}

.stat-icon {
    width: 50px;
    height: 50px;
    background: rgba(30, 106, 111, 0.1);
    border-radius: 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 15px;
}

.stat-icon i {
    font-size: 1.5rem;
    color: var(--primary);
}

.stat-card h3 {
    font-size: 2rem;
    font-weight: 700;
    margin-bottom: 5px;
    color: var(--primary-dark);
}

.stat-card p {
    color: var(--text-light);
    font-size: 0.85rem;
    margin-bottom: 10px;
}

.stat-detail {
    font-size: 0.75rem;
    color: var(--text-light);
    margin-top: 10px;
    padding-top: 10px;
    border-top: 1px solid var(--border-color);
}

.section-card {
    background: var(--white);
    border-radius: 20px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    overflow: hidden;
    margin-bottom: 30px;
}

.section-header {
    padding: 20px 25px;
    background: var(--light-gray);
    border-bottom: 1px solid var(--border-color);
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.section-header h3 {
    font-size: 1.2rem;
    font-weight: 700;
    margin: 0;
    color: var(--primary-dark);
}

.section-header i {
    color: var(--primary);
    margin-right: 8px;
}

.view-all {
    color: var(--primary);
    text-decoration: none;
    font-size: 0.85rem;
    font-weight: 500;
}

.view-all:hover {
    text-decoration: underline;
}

.section-body {
    padding: 20px 25px;
}

.table-custom {
    margin: 0;
}

.table-custom th {
    border-top: none;
    font-weight: 600;
    font-size: 0.85rem;
    color: var(--text-light);
    padding: 12px 8px;
}

.table-custom td {
    padding: 12px 8px;
    vertical-align: middle;
    font-size: 0.9rem;
}

.badge-status {
    padding: 4px 10px;
    border-radius: 50px;
    font-size: 0.7rem;
    font-weight: 600;
}

.badge-pending { background: #fff3cd; color: #856404; }
.badge-approved { background: #d4edda; color: #155724; }
.badge-completed { background: #d1ecf1; color: #0c5460; }
.badge-cancelled { background: #f8d7da; color: #721c24; }
.badge-active { background: #d4edda; color: #155724; }
.badge-inactive { background: #f8d7da; color: #721c24; }
.badge-low-stock { background: #f8d7da; color: #721c24; }

.quick-actions {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
    margin-top: 15px;
}

.action-btn {
    background: var(--light-gray);
    border: none;
    padding: 15px;
    border-radius: 15px;
    text-align: center;
    transition: all 0.3s ease;
    text-decoration: none;
    display: block;
    cursor: pointer;
}

.action-btn:hover {
    background: rgba(30, 106, 111, 0.1);
    transform: translateY(-3px);
}

.action-btn i {
    font-size: 1.5rem;
    color: var(--primary);
    margin-bottom: 8px;
    display: block;
}

.action-btn span {
    font-size: 0.85rem;
    font-weight: 500;
    color: var(--text-dark);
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

.btn-sm {
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 0.75rem;
}

.btn-success {
    background: var(--success);
    border: none;
}

.btn-success:hover {
    background: #218838;
    transform: translateY(-2px);
}

.btn-danger {
    background: var(--danger);
    border: none;
}

.btn-danger:hover {
    background: #c82333;
    transform: translateY(-2px);
}

.btn-primary {
    background: var(--primary);
    border: none;
}

.btn-primary:hover {
    background: var(--primary-dark);
    transform: translateY(-2px);
}

.btn-warning {
    background: var(--warning);
    border: none;
    color: #856404;
}

.btn-warning:hover {
    background: #e0a800;
    transform: translateY(-2px);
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

/* Search Results */
#search-results {
    position: fixed;
    top: 85px;
    right: 20px;
    width: 350px;
    z-index: 999;
    background: var(--white);
    border-radius: 20px;
    box-shadow: 0 10px 40px rgba(0,0,0,0.15);
    border: 1px solid var(--border-color);
    overflow: hidden;
}

.search-item {
    padding: 12px 18px;
    cursor: pointer;
    border-bottom: 1px solid var(--border-color);
    transition: all 0.3s ease;
    text-decoration: none;
    display: block;
    color: var(--text-dark) !important;
    font-family: 'Inter', sans-serif;
}

.search-item:last-child {
    border-bottom: none;
}

.search-item:hover {
    background: rgba(30, 106, 111, 0.05);
    transform: translateX(3px);
}

.search-item strong {
    color: var(--primary) !important;
    font-weight: 600;
    font-size: 0.85rem;
}

#search-results-content {
    max-height: 400px;
    overflow-y: auto;
}

#search-results-content::-webkit-scrollbar {
    width: 6px;
}

#search-results-content::-webkit-scrollbar-track {
    background: var(--light-gray);
    border-radius: 3px;
}

#search-results-content::-webkit-scrollbar-thumb {
    background: var(--primary-light);
    border-radius: 3px;
}

#search-results-content::-webkit-scrollbar-thumb:hover {
    background: var(--primary);
}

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
    
    .admin-badge {
        position: static;
        margin-top: 15px;
        display: inline-block;
    }
    
    .quick-actions {
        grid-template-columns: repeat(2, 1fr);
    }
    
    #search-results {
        width: 90%;
        right: 5%;
        left: 5%;
        top: 75px;
    }
}
</style>
</head>
<body>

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
                        <input id="site-search" class="form-control" type="search" placeholder="Search users, appointments, inventory..." onkeyup="performSearch()">
                    </div>
                </div>
                <a href="index.php" class="home-btn">Home</a>
                <div class="user-menu" onclick="window.location.href='profile.php'">
                    <i class="fas fa-user-shield"></i>
                    <span><?php echo htmlspecialchars($userInfo['name']); ?></span>
                    <i class="fas fa-chevron-down"></i>
                </div>
            </div>
        </div>
    </div>
</nav>

<!-- Mobile Search Bar -->
<div class="container d-lg-none mt-2 mb-2">
    <div class="search-bar w-100">
        <div class="input-group">
            <span class="input-group-text"><i class="fas fa-search"></i></span>
            <input id="site-search-mobile" class="form-control" type="search" placeholder="Search..." onkeyup="performSearchMobile()">
        </div>
    </div>
</div>

<div id="search-results" style="display:none;">
    <div class="p-3" id="search-results-content"></div>
</div>

<main>
    <div class="container">
        <div class="welcome-banner">
            <h1>Welcome back, <?php echo htmlspecialchars($userInfo['name']); ?>!</h1>
            <p>Administrative Dashboard - Manage and oversee all health center operations.</p>
            <div class="admin-badge">
                <i class="fas fa-shield-alt"></i> System Administrator
            </div>
        </div>

        <?php if ($message): ?>
        <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="message error"><?php echo $error; ?></div>
        <?php endif; ?>

        <div class="row mb-4">
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                    <h3><?php echo $stats['users']['total']; ?></h3>
                    <p>Total Users</p>
                    <div class="stat-detail">
                        <span class="text-success"><?php echo $stats['users']['students']; ?> Students</span> | 
                        <span class="text-info"><?php echo $stats['users']['doctors']; ?> Doctors</span> | 
                        <span class="text-warning"><?php echo $stats['users']['nurses']; ?> Nurses</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
                    <h3><?php echo $stats['appointments']['total']; ?></h3>
                    <p>Total Appointments</p>
                    <div class="stat-detail">
                        <span class="text-success"><?php echo $stats['appointments']['approved']; ?> Approved</span> | 
                        <span class="text-warning"><?php echo $stats['appointments']['pending']; ?> Pending</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-flask"></i></div>
                    <h3><?php echo $stats['lab_tests']['total']; ?></h3>
                    <p>Lab Tests</p>
                    <div class="stat-detail">
                        <span class="text-success"><?php echo $stats['lab_tests']['completed']; ?> Completed</span> | 
                        <span class="text-warning"><?php echo $stats['lab_tests']['pending']; ?> Pending</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-dollar-sign"></i></div>
                    <h3>$<?php echo number_format(($stats['financial']['total_income'] ?? 0) - ($stats['financial']['total_expenses'] ?? 0), 0); ?></h3>
                    <p>Net Balance</p>
                    <div class="stat-detail">
                        <span class="text-success">Income: $<?php echo number_format($stats['financial']['total_income'] ?? 0, 0); ?></span> | 
                        <span class="text-danger">Expenses: $<?php echo number_format($stats['financial']['total_expenses'] ?? 0, 0); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-boxes"></i></div>
                    <h3><?php echo $stats['inventory']['total_items']; ?></h3>
                    <p>Inventory Items</p>
                    <div class="stat-detail">
                        <span class="text-danger"><?php echo $stats['inventory']['low_stock_items']; ?> Low Stock</span> | 
                        Total Qty: <?php echo $stats['inventory']['total_quantity']; ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-female"></i></div>
                    <h3><?php echo $stats['pads']['total_distributions'] ?? 0; ?></h3>
                    <p>Pad Distributions</p>
                    <div class="stat-detail">
                        <?php echo $stats['pads']['total_pads'] ?? 0; ?> Pads Distributed This Year
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-user-md"></i></div>
                    <h3><?php echo $stats['users']['doctors'] + $stats['users']['nurses']; ?></h3>
                    <p>Medical Staff</p>
                    <div class="stat-detail">
                        <span class="text-info"><?php echo $stats['users']['doctors']; ?> Doctors</span> | 
                        <span class="text-success"><?php echo $stats['users']['nurses']; ?> Nurses</span>
                    </div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-id-card"></i></div>
                    <h3><?php echo $stats['patients']; ?></h3>
                    <p>Registered Patients</p>
                    <div class="stat-detail">
                        <i class="fas fa-chart-line"></i> Active Medical Records
                    </div>
                </div>
            </div>
        </div>

        <!-- Pending Appointments & Low Stock -->
        <div class="row">
            <div class="col-lg-6">
                <div class="section-card">
                    <div class="section-header">
                        <h3><i class="fas fa-clock"></i> Pending Appointments</h3>
                        <a href="appointments.php" class="view-all">Manage <i class="fas fa-arrow-right ms-1"></i></a>
                    </div>
                    <div class="section-body">
                        <div class="table-responsive">
                            <table class="table table-custom">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Patient</th>
                                        <th>Doctor</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($pending_appointments) > 0): ?>
                                        <?php foreach ($pending_appointments as $appointment): ?>
                                        <tr>
                                            <td><?php echo $appointment['appointment_date']; ?></td>
                                            <td><?php echo htmlspecialchars($appointment['patient_name']); ?></td>
                                            <td>Dr. <?php echo htmlspecialchars($appointment['doctor_name'] ?? 'Not Assigned'); ?></td>
                                            <td><span class="badge-status badge-pending">Pending</span></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center py-4 text-muted">
                                                <i class="fas fa-check-circle me-2"></i> No pending appointments
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-6">
                <div class="section-card">
                    <div class="section-header">
                        <h3><i class="fas fa-exclamation-triangle"></i> Low Stock Items</h3>
                        <a href="inventory.php" class="view-all">Manage Inventory <i class="fas fa-arrow-right ms-1"></i></a>
                    </div>
                    <div class="section-body">
                        <div class="table-responsive">
                            <table class="table table-custom">
                                <thead>
                                    <tr>
                                        <th>Item Name</th>
                                        <th>Type</th>
                                        <th>Current Stock</th>
                                        <th>Reorder Level</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($low_stock_items) > 0): ?>
                                        <?php foreach ($low_stock_items as $item): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                                            <td><span class="badge bg-info"><?php echo ucfirst($item['item_type']); ?></span></td>
                                            <td class="text-danger fw-bold"><?php echo $item['quantity']; ?></td>
                                            <td><?php echo $item['reorder_level']; ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center py-4 text-muted">
                                                <i class="fas fa-check-circle me-2"></i> All items are well stocked
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Users Management -->
        <div class="section-card">
            <div class="section-header">
                <h3><i class="fas fa-users"></i> System Users</h3>
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addUserModal">
                    <i class="fas fa-user-plus"></i> Add User
                </button>
            </div>
            <div class="section-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Campus</th>
                                <th>Status</th>
                                <th>Joined</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $user): ?>
                            <tr>
                                <td class="small"><?php echo $user['id']; ?></td>
                                <td><strong><?php echo htmlspecialchars($user['name']); ?></strong></td>
                                <td class="small"><?php echo htmlspecialchars($user['email']); ?></td>
                                <td><span class="role-badge role-<?php echo $user['role']; ?>"><?php echo ucfirst($user['role']); ?></span></td>
                                <td><?php echo $user['campus'] ? htmlspecialchars($user['campus']) . ' Campus' : '-'; ?></td>
                                <td>
                                    <span class="badge-status badge-<?php echo $user['status']; ?>">
                                        <?php echo ucfirst($user['status']); ?>
                                    </span>
                                </td>
                                <td class="small"><?php echo date('M d, Y', strtotime($user['created_at'])); ?></td>
                                <td>
                                    <?php if ($user['id'] != $userInfo['id']): ?>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="action" value="update_user_status">
                                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                        <input type="hidden" name="status" value="<?php echo $user['status'] == 'active' ? 'inactive' : 'active'; ?>">
                                        <button type="submit" class="btn btn-sm btn-<?php echo $user['status'] == 'active' ? 'warning' : 'success'; ?>" title="<?php echo $user['status'] == 'active' ? 'Deactivate' : 'Activate'; ?>">
                                            <i class="fas fa-<?php echo $user['status'] == 'active' ? 'ban' : 'check'; ?>"></i>
                                        </button>
                                    </form>
                                    <button class="btn btn-sm btn-info" onclick="resetPassword(<?php echo $user['id']; ?>, '<?php echo htmlspecialchars($user['name']); ?>')" title="Reset Password">
                                        <i class="fas fa-key"></i>
                                    </button>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete user <?php echo htmlspecialchars($user['name']); ?>? This action cannot be undone.');">
                                        <input type="hidden" name="action" value="delete_user">
                                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger" title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                    <?php else: ?>
                                    <span class="text-muted">Current user</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Financial Records & Recent Activities -->
        <div class="row">
            <div class="col-lg-6">
                <div class="section-card">
                    <div class="section-header">
                        <h3><i class="fas fa-dollar-sign"></i> Recent Financial Records</h3>
                        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addFinancialModal">
                            <i class="fas fa-plus"></i> Add Transaction
                        </button>
                    </div>
                    <div class="section-body">
                        <div class="table-responsive">
                            <table class="table table-custom">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Type</th>
                                        <th>Description</th>
                                        <th>Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_financial as $record): ?>
                                    <tr>
                                        <td><?php echo $record['transaction_date']; ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo in_array($record['record_type'], ['income', 'donation']) ? 'success' : 'danger'; ?>">
                                                <?php echo ucfirst($record['record_type']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars(substr($record['description'], 0, 40)); ?></td>
                                        <td class="<?php echo in_array($record['record_type'], ['income', 'donation']) ? 'text-success' : 'text-danger'; ?> fw-bold">
                                            $<?php echo number_format($record['amount'], 2); ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-6">
                <div class="section-card">
                    <div class="section-header">
                        <h3><i class="fas fa-history"></i> Recent Admin Activities</h3>
                        <a href="admin_records.php" class="view-all">View All <i class="fas fa-arrow-right ms-1"></i></a>
                    </div>
                    <div class="section-body">
                        <div class="table-responsive">
                            <table class="table table-custom">
                                <thead>
                                    <tr>
                                        <th>Date & Time</th>
                                        <th>Type</th>
                                        <th>Description</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_activities as $activity): ?>
                                    <tr>
                                        <td><small><?php echo date('M d, H:i', strtotime($activity['created_at'])); ?></small></td>
                                        <td><span class="badge bg-info"><?php echo ucfirst($activity['record_type']); ?></span></td>
                                        <td><?php echo htmlspecialchars(substr($activity['description'], 0, 50)); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Contact Messages -->
        <?php if (count($contact_messages) > 0): ?>
        <div class="section-card">
            <div class="section-header">
                <h3><i class="fas fa-envelope"></i> Unread Contact Messages</h3>
                <a href="contact_messages.php" class="view-all">View All <i class="fas fa-arrow-right ms-1"></i></a>
            </div>
            <div class="section-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Subject</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($contact_messages as $msg): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($msg['created_at'])); ?></td>
                                <td><?php echo htmlspecialchars($msg['name']); ?></td>
                                <td><?php echo htmlspecialchars($msg['email']); ?></td>
                                <td><?php echo htmlspecialchars(substr($msg['subject'], 0, 30)); ?></td>
                                <td>
                                    <button class="btn btn-primary btn-sm" onclick='viewMessage(<?php echo json_encode($msg, JSON_HEX_QUOT|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_TAG); ?>)'>
                                        View
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Quick Actions -->
        <div class="section-card">
            <div class="section-header">
                <h3><i class="fas fa-bolt"></i> Administrative Quick Actions</h3>
            </div>
            <div class="section-body">
                <div class="quick-actions">
                    <button class="action-btn" data-bs-toggle="modal" data-bs-target="#addUserModal">
                        <i class="fas fa-user-plus"></i>
                        <span>Add User</span>
                    </button>
                    <button class="action-btn" data-bs-toggle="modal" data-bs-target="#addInventoryModal">
                        <i class="fas fa-boxes"></i>
                        <span>Add Inventory Item</span>
                    </button>
                    <button class="action-btn" data-bs-toggle="modal" data-bs-target="#addFinancialModal">
                        <i class="fas fa-dollar-sign"></i>
                        <span>Add Financial Record</span>
                    </button>
                    <a href="reports.php" class="action-btn">
                        <i class="fas fa-chart-line"></i>
                        <span>Generate Reports</span>
                    </a>
                    <a href="appointments.php" class="action-btn">
                        <i class="fas fa-calendar-alt"></i>
                        <span>Manage Appointments</span>
                    </a>
                    <a href="inventory.php" class="action-btn">
                        <i class="fas fa-boxes"></i>
                        <span>Manage Inventory</span>
                    </a>
                    <a href="admin_records.php" class="action-btn">
                        <i class="fas fa-history"></i>
                        <span>View Activity Logs</span>
                    </a>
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
                    <input type="hidden" name="action" value="add_user">
                    <div class="mb-3">
                        <label class="form-label">Full Name *</label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email *</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password *</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Phone</label>
                        <input type="text" name="phone" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Role *</label>
                        <select name="role" class="form-select" required>
                            <option value="student">Student</option>
                            <option value="doctor">Doctor</option>
                            <option value="nurse">Nurse</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="alert alert-info small">
                        <i class="fas fa-info-circle"></i> Student accounts will automatically create patient records.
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

<!-- Add Inventory Modal -->
<div class="modal fade" id="addInventoryModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Inventory Item</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_inventory">
                    <div class="mb-3">
                        <label class="form-label">Item Name *</label>
                        <input type="text" name="item_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Item Type *</label>
                        <select name="item_type" class="form-select" required>
                            <option value="medicine">Medicine</option>
                            <option value="supplies">Supplies</option>
                            <option value="equipment">Equipment</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="2"></textarea>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Quantity *</label>
                                <input type="number" name="quantity" class="form-control" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Unit Price ($)</label>
                                <input type="number" step="0.01" name="unit_price" class="form-control">
                            </div>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Reorder Level</label>
                                <input type="number" name="reorder_level" class="form-control" value="10">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Expiry Date</label>
                                <input type="date" name="expiry_date" class="form-control">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Item</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Add Financial Modal -->
<div class="modal fade" id="addFinancialModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Financial Transaction</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add_financial">
                    <div class="mb-3">
                        <label class="form-label">Transaction Type *</label>
                        <select name="record_type" class="form-select" required>
                            <option value="income">Income</option>
                            <option value="expense">Expense</option>
                            <option value="donation">Donation</option>
                            <option value="procurement">Procurement</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount *</label>
                        <input type="number" step="0.01" name="amount" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description *</label>
                        <textarea name="description" class="form-control" rows="2" required></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Transaction Date</label>
                        <input type="date" name="transaction_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Record</button>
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
                    <input type="hidden" name="user_id" id="reset_user_id">
                    <div class="mb-3">
                        <label class="form-label">User</label>
                        <input type="text" id="reset_user_name" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New Password *</label>
                        <input type="password" name="new_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Confirm Password *</label>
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
// Search functionality
function performSearch() {
    var query = document.getElementById('site-search').value.trim().toLowerCase();
    showSearchResults(query);
}

function performSearchMobile() {
    var query = document.getElementById('site-search-mobile').value.trim().toLowerCase();
    showSearchResults(query);
}

function showSearchResults(query) {
    var container = document.getElementById('search-results');
    var content = document.getElementById('search-results-content');
    
    if (!query) {
        container.style.display = 'none';
        content.innerHTML = '';
        return;
    }

    var searchableContent = [];
    
    var contentData = {
        'users': { text: 'Manage all system users including students, doctors, nurses, and admins.', link: '#', onclick: 'document.querySelector(\'.section-card:has(h3:contains("System Users"))\').scrollIntoView({behavior: "smooth"})' },
        'students': { text: 'View and manage student accounts and records.', link: '#', onclick: 'document.querySelector(\'.section-card:has(h3:contains("System Users"))\').scrollIntoView({behavior: "smooth"})' },
        'doctors': { text: 'Manage doctor accounts and schedules.', link: '#', onclick: 'document.querySelector(\'.section-card:has(h3:contains("System Users"))\').scrollIntoView({behavior: "smooth"})' },
        'appointments': { text: 'Review and manage all appointment requests.', link: 'appointments.php' },
        'inventory': { text: 'Manage medicine stock, supplies, and equipment.', link: 'inventory.php' },
        'lab tests': { text: 'Monitor laboratory test requests and results.', link: 'lab_tests.php' },
        'financial': { text: 'Track income, expenses, and generate financial reports.', link: '#', onclick: 'document.querySelector(\'.section-card:has(h3:contains("Financial"))\').scrollIntoView({behavior: "smooth"})' },
        'pads': { text: 'Monitor pad distribution program statistics.', link: 'pad_distribution.php' },
        'reports': { text: 'Generate administrative and operational reports.', link: 'reports.php' },
        'activities': { text: 'View system activity logs and admin records.', link: 'admin_records.php' },
        'messages': { text: 'View and respond to contact messages.', link: '#', onclick: 'document.querySelector(\'.section-card:has(h3:contains("Messages"))\').scrollIntoView({behavior: "smooth"})' }
    };
    
    for (var key in contentData) {
        if (key.includes(query) || contentData[key].text.toLowerCase().includes(query)) {
            if (contentData[key].onclick) {
                searchableContent.push('<a href="javascript:void(0)" onclick="' + contentData[key].onclick + '(); closeSearch();" class="search-item"><strong>' + key.toUpperCase() + ':</strong> ' + contentData[key].text + '</a>');
            } else {
                searchableContent.push('<a href="' + contentData[key].link + '" class="search-item" onclick="closeSearch()"><strong>' + key.toUpperCase() + ':</strong> ' + contentData[key].text + '</a>');
            }
        }
    }

    if (searchableContent.length) {
        content.innerHTML = '<div class="mb-2 fw-bold border-bottom pb-2" style="color: #1E6A6F;"><i class="fas fa-search"></i> Search results for "' + query + '":</div>' + searchableContent.slice(0, 10).join('');
        container.style.display = 'block';
    } else {
        content.innerHTML = '<div class="text-center text-muted py-3">No results found for "' + query + '". Try: users, appointments, inventory, financial</div>';
        container.style.display = 'block';
    }
}

function closeSearch() {
    setTimeout(function() {
        var container = document.getElementById('search-results');
        if (container) container.style.display = 'none';
    }, 200);
}

document.addEventListener('click', function(e) {
    var container = document.getElementById('search-results');
    var searchInput = document.getElementById('site-search');
    var searchInputMobile = document.getElementById('site-search-mobile');
    
    if (searchInput && !searchInput.contains(e.target) && searchInputMobile && !searchInputMobile.contains(e.target) && container && !container.contains(e.target)) {
        container.style.display = 'none';
    }
});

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

function viewMessage(msg) {
    alert("From: " + msg.name + " (" + msg.email + ")\n\nSubject: " + msg.subject + "\n\nMessage: " + msg.message + "\n\nSent: " + msg.created_at);
}

// Smooth scroll helper
Element.prototype.scrollIntoViewIfNeeded = function (centerIfNeeded) {
    centerIfNeeded = arguments.length === 0 ? true : !!centerIfNeeded;
    var parent = this.parentNode,
        parentComputedStyle = window.getComputedStyle(parent, null),
        parentBorderTopWidth = parseInt(parentComputedStyle.getPropertyValue('border-top-width')),
        parentBorderLeftWidth = parseInt(parentComputedStyle.getPropertyValue('border-left-width')),
        overTop = this.offsetTop - parent.offsetTop < parent.scrollTop,
        overBottom = this.offsetTop - parent.offsetTop + this.clientHeight - parentBorderTopWidth > parent.scrollTop + parent.clientHeight,
        overLeft = this.offsetLeft - parent.offsetLeft < parent.scrollLeft,
        overRight = this.offsetLeft - parent.offsetLeft + this.clientWidth - parentBorderLeftWidth > parent.scrollLeft + parent.clientWidth,
        alignWithTop = overTop && !overBottom;
    if ((overTop || overBottom) && centerIfNeeded) {
        parent.scrollTop = this.offsetTop - parent.offsetTop - parent.clientHeight / 2 - parentBorderTopWidth + this.clientHeight / 2;
    }
    if ((overLeft || overRight) && centerIfNeeded) {
        parent.scrollLeft = this.offsetLeft - parent.offsetLeft - parent.clientWidth / 2 - parentBorderLeftWidth + this.clientWidth / 2;
    }
    if ((overTop || overBottom || overLeft || overRight) && !centerIfNeeded) {
        this.scrollIntoView(alignWithTop);
    }
};
</script>
</body>
</html>