<?php
session_start();
require_once 'config.php';
require_once 'auth.php';

$error = '';
$success = '';

$database = new Database();
$db = $database->getConnection();

// Check if account is locked
if (isset($_SESSION['account_locked']) && $_SESSION['account_locked'] > time()) {
    $locked_until = date('H:i:s', $_SESSION['account_locked'] - time());
    $error = "Account is locked. Please try again after " . ceil($locked_until / 60) . " minutes.";
}

// Handle login
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['login_submit'])) {
    $email = $_POST['email'];
    $password = $_POST['password'];
    
    // Check login status first
    $check_query = "SELECT account_locked_until, failed_login_attempts FROM users WHERE email = :email";
    $check_stmt = $db->prepare($check_query);
    $check_stmt->bindParam(':email', $email);
    $check_stmt->execute();
    $status = $check_stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($status && $status['account_locked_until'] && strtotime($status['account_locked_until']) > time()) {
        $locked_until = new DateTime($status['account_locked_until']);
        $now = new DateTime();
        $diff = $now->diff($locked_until);
        $minutes = $diff->i;
        $error = "Account is locked due to multiple failed login attempts. Please try again after $minutes minutes.";
    } else {
        $query = "SELECT * FROM users WHERE email = :email AND status = 'active'";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        
        if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (password_verify($password, $row['password'])) {
                // Reset failed login attempts on successful login
                $reset_query = "UPDATE users SET failed_login_attempts = 0, account_locked_until = NULL, last_failed_login = NULL WHERE id = :id";
                $reset_stmt = $db->prepare($reset_query);
                $reset_stmt->bindParam(':id', $row['id']);
                $reset_stmt->execute();
                
                $_SESSION['user_id'] = $row['id'];
                $_SESSION['username'] = $row['name'];
                $_SESSION['full_name'] = $row['name'];
                $_SESSION['user_type'] = $row['role'];
                $_SESSION['email'] = $row['email'];
                
                switch($row['role']) {
                    case 'student':
                        header("Location: student_dashboard.php");
                        break;
                    case 'doctor':
                        header("Location: doctor_dashboard.php");
                        break;
                    case 'nurse':
                        header("Location: nurse_dashboard.php");
                        break;
                    case 'admin':
                        header("Location: admin_dashboard.php");
                        break;
                }
                exit();
            } else {
                // Record failed login attempt
                $failed_attempts = $status['failed_login_attempts'] + 1;
                $update_query = "UPDATE users SET failed_login_attempts = :attempts, last_failed_login = NOW() WHERE id = :id";
                $update_stmt = $db->prepare($update_query);
                $update_stmt->bindParam(':attempts', $failed_attempts);
                $update_stmt->bindParam(':id', $row['id']);
                $update_stmt->execute();
                
                // Lock account after 3 failed attempts
                if ($failed_attempts >= 3) {
                    $lock_query = "UPDATE users SET account_locked_until = DATE_ADD(NOW(), INTERVAL 24 HOUR) WHERE id = :id";
                    $lock_stmt = $db->prepare($lock_query);
                    $lock_stmt->bindParam(':id', $row['id']);
                    $lock_stmt->execute();
                    $error = "Too many failed attempts. Account locked for 24 hours.";
                } else {
                    $attempts_left = 3 - $failed_attempts;
                    $error = "Invalid password! You have $attempts_left attempts remaining.";
                }
            }
        } else {
            $error = "User not found!";
        }
    }
}

// Handle forgot password request
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['forgot_submit'])) {
    $email = $_POST['forgot_email'];
    
    $query = "SELECT id, name FROM users WHERE email = :email";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':email', $email);
    $stmt->execute();
    
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $token = bin2hex(random_bytes(32));
        $expiry = date('Y-m-d H:i:s', strtotime('+1 hour'));
        
        $update = "UPDATE users SET reset_token = :token, reset_token_expiry = :expiry WHERE id = :id";
        $update_stmt = $db->prepare($update);
        $update_stmt->bindParam(':token', $token);
        $update_stmt->bindParam(':expiry', $expiry);
        $update_stmt->bindParam(':id', $row['id']);
        $update_stmt->execute();
        
        $reset_link = "http://" . $_SERVER['HTTP_HOST'] . "/reset_password.php?token=" . $token;
        $success = "Password reset link has been sent to your email.<br><small class='text-muted'>Demo: <a href='$reset_link' target='_blank'>$reset_link</a></small>";
    } else {
        $error = "Email address not found!";
    }
}

// Handle password reset
if (isset($_GET['token']) && !empty($_GET['token'])) {
    $token = $_GET['token'];
    
    $query = "SELECT id, email FROM users WHERE reset_token = :token AND reset_token_expiry > NOW()";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':token', $token);
    $stmt->execute();
    
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['reset_password'])) {
            $new_password = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
            $update = "UPDATE users SET password = :password, reset_token = NULL, reset_token_expiry = NULL WHERE id = :id";
            $update_stmt = $db->prepare($update);
            $update_stmt->bindParam(':password', $new_password);
            $update_stmt->bindParam(':id', $row['id']);
            $update_stmt->execute();
            
            $success = "Password has been reset successfully! Please login with your new password.";
            header("refresh:3;url=login.php");
        }
    } else {
        $error = "Invalid or expired reset token.";
    }
}

// Registration is ONLY for students
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['register_submit'])) {
    $name = $_POST['name'];
    $email = $_POST['email'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $phone = $_POST['phone'] ?? '';
    $role = 'student';
    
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
            
            // Create patient record for student
            $patient_num = 'STU' . date('Y') . str_pad($user_id, 4, '0', STR_PAD_LEFT);
            $patient_query = "INSERT INTO patients (user_id, patient_id) VALUES (:user_id, :patient_id)";
            $patient_stmt = $db->prepare($patient_query);
            $patient_stmt->bindParam(':user_id', $user_id);
            $patient_stmt->bindParam(':patient_id', $patient_num);
            $patient_stmt->execute();
            
            $success = "Registration successful! You can now login.";
        } else {
            $error = "Registration failed. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login & Sign Up - AUW Health & Wellness Center</title>
<link rel="icon" href="images/icon.png" type="image/png">
<link rel="shortcut icon" href="images/icon.png" type="image/x-icon">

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
    --danger: #dc3545;
}

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: 'Inter', 'Segoe UI', sans-serif;
    color: var(--text-dark);
    overflow-x: hidden;
    min-height: 100vh;
    background: url('images/2.jpg') center/cover no-repeat fixed;
    position: relative;
}

body::before {
    content: '';
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: linear-gradient(135deg, rgba(11, 59, 63, 0.85) 0%, rgba(30, 106, 111, 0.85) 100%);
    z-index: 0;
}

.navbar {
    background: rgba(255, 255, 255, 0.95);
    backdrop-filter: blur(10px);
    box-shadow: 0 2px 15px rgba(0,0,0,0.1);
    padding: 0.8rem 2rem;
    position: fixed;
    top: 0;
    width: 100%;
    z-index: 1000;
    transition: all 0.3s ease;
}

.navbar.scrolled {
    padding: 0.5rem 2rem;
    background: rgba(255, 255, 255, 0.98);
}

.navbar .container {
    padding: 0;
    margin: 0;
    width: 100%;
    max-width: 100%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: nowrap;
}

.navbar-brand {
    display: flex;
    align-items: center;
    padding: 0;
    margin: 0;
    flex-shrink: 0;
}

.navbar-brand img {
    height: 45px;
    width: auto;
    transition: all 0.3s ease;
}

.nav-right {
    display: flex;
    align-items: center;
    gap: 15px;
    flex-shrink: 0;
}

.search-bar {
    width: 240px;
}

.search-bar .input-group {
    background: var(--white);
    border-radius: 50px;
    overflow: hidden;
    border: 1px solid var(--border-color);
    transition: all 0.3s ease;
}

.search-bar .input-group:focus-within {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(30, 106, 111, 0.1);
}

.search-bar .input-group-text {
    background: transparent;
    border: none;
    color: var(--primary);
    padding: 0 0 0 15px;
}

.search-bar .form-control {
    border: none;
    padding: 8px 12px 8px 0;
    font-size: 0.85rem;
    background: transparent;
}

.search-bar .form-control:focus {
    box-shadow: none;
}

.home-btn {
    background: transparent;
    color: var(--text-dark) !important;
    padding: 8px 20px !important;
    border-radius: 8px;
    font-weight: 600;
    font-size: 0.95rem;
    transition: all 0.3s ease;
    text-decoration: none;
    display: inline-block;
}

.home-btn:hover {
    color: var(--primary) !important;
    background: rgba(30, 106, 111, 0.05);
    transform: translateY(-2px);
}

.navbar-toggler {
    border: 1px solid var(--border-color);
    margin-left: auto;
}

main {
    margin-top: 85px;
    min-height: calc(100vh - 85px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
    position: relative;
    z-index: 1;
}

.login-container {
    max-width: 500px;
    width: 100%;
    margin: 0 auto;
    background: rgba(255, 255, 255, 0.98);
    border-radius: 32px;
    box-shadow: 0 25px 50px -12px rgba(0,0,0,0.3);
    overflow: hidden;
    backdrop-filter: blur(5px);
}

.form-container {
    background: var(--white);
    padding: 40px;
}

.auth-header {
    text-align: center;
    margin-bottom: 32px;
}

.auth-header h2 {
    font-size: 2rem;
    font-weight: 700;
    color: var(--primary-dark);
    margin-bottom: 8px;
    font-family: 'Poppins', sans-serif;
}

.auth-header p {
    color: var(--text-light);
    font-size: 0.95rem;
}

.auth-tabs {
    display: flex;
    gap: 16px;
    margin-bottom: 32px;
    border-bottom: 2px solid var(--border-color);
}

.tab-btn {
    flex: 1;
    background: none;
    border: none;
    padding: 12px 0;
    font-size: 1rem;
    font-weight: 600;
    color: var(--text-light);
    cursor: pointer;
    transition: all 0.3s ease;
    position: relative;
    font-family: 'Inter', sans-serif;
}

.tab-btn.active {
    color: var(--primary);
}

.tab-btn.active::after {
    content: '';
    position: absolute;
    bottom: -2px;
    left: 0;
    width: 100%;
    height: 2px;
    background: var(--primary);
    animation: slideIn 0.3s ease-out;
}

@keyframes slideIn {
    from { width: 0; opacity: 0; }
    to { width: 100%; opacity: 1; }
}

@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.form-group {
    margin-bottom: 20px;
    animation: fadeInUp 0.4s ease-out;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
    color: var(--text-dark);
    font-size: 0.85rem;
}

.form-group input {
    width: 100%;
    padding: 12px 16px;
    border: 1px solid var(--border-color);
    border-radius: 12px;
    font-size: 0.9rem;
    transition: all 0.3s ease;
    font-family: 'Inter', sans-serif;
    background: var(--light-gray);
}

.form-group input:focus {
    border-color: var(--primary);
    outline: none;
    background: var(--white);
    box-shadow: 0 0 0 3px rgba(30, 106, 111, 0.1);
    transform: translateY(-2px);
}

.auth-btn {
    width: 100%;
    padding: 14px;
    background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
    color: var(--white);
    border: none;
    border-radius: 50px;
    font-size: 1rem;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s ease;
    margin-top: 10px;
    font-family: 'Inter', sans-serif;
    position: relative;
    overflow: hidden;
}

.auth-btn::before {
    content: '';
    position: absolute;
    top: 50%;
    left: 50%;
    width: 0;
    height: 0;
    border-radius: 50%;
    background: rgba(255,255,255,0.3);
    transform: translate(-50%, -50%);
    transition: width 0.6s, height 0.6s;
}

.auth-btn:hover::before {
    width: 300px;
    height: 300px;
}

.auth-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(30, 106, 111, 0.3);
}

.forgot-link {
    text-align: right;
    margin-top: -10px;
    margin-bottom: 15px;
}

.forgot-link a {
    font-size: 0.75rem;
    color: var(--text-light);
    text-decoration: none;
    transition: all 0.3s ease;
}

.forgot-link a:hover {
    color: var(--primary);
}

.auth-footer {
    text-align: center;
    margin-top: 24px;
    padding-top: 20px;
    border-top: 1px solid var(--border-color);
    color: var(--text-light);
    font-size: 0.85rem;
}

.auth-footer a {
    color: var(--primary);
    text-decoration: none;
    font-weight: 600;
    transition: all 0.3s ease;
}

.auth-footer a:hover {
    color: var(--primary-dark);
    text-decoration: underline;
}

.message {
    padding: 12px 16px;
    border-radius: 12px;
    margin-bottom: 20px;
    font-size: 0.85rem;
    animation: fadeInUp 0.4s ease-out;
}

.message.success {
    background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
    color: #155724;
    border-left: 3px solid var(--success);
}

.message.error {
    background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
    color: #721c24;
    border-left: 3px solid var(--danger);
}

.info-box {
    background: linear-gradient(135deg, rgba(30, 106, 111, 0.05) 0%, rgba(46, 139, 143, 0.05) 100%);
    padding: 15px;
    border-radius: 16px;
    margin-bottom: 20px;
    text-align: center;
    border: 1px solid rgba(30, 106, 111, 0.15);
}

.info-box i {
    color: var(--primary);
    font-size: 1.2rem;
    margin-right: 8px;
}

.info-box p {
    font-size: 0.85rem;
    color: var(--text-dark);
    margin: 0;
    line-height: 1.5;
}

.health-quote {
    background: linear-gradient(135deg, rgba(30, 106, 111, 0.05) 0%, rgba(46, 139, 143, 0.05) 100%);
    padding: 15px;
    border-radius: 16px;
    margin-bottom: 20px;
    text-align: center;
    border: 1px solid rgba(30, 106, 111, 0.15);
}

.health-quote i {
    color: var(--primary);
    font-size: 1.2rem;
    margin-right: 8px;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.05); }
}

.health-quote p {
    font-size: 0.85rem;
    color: var(--text-dark);
    margin: 0;
    line-height: 1.5;
}

.note {
    font-size: 0.75rem;
    color: var(--text-light);
    text-align: center;
    margin-top: 15px;
}

#search-results {
    position: fixed;
    top: 75px;
    right: 20px;
    width: 350px;
    z-index: 999;
    background: var(--white);
    border-radius: 12px;
    box-shadow: 0 10px 40px rgba(0,0,0,0.15);
    border: 1px solid var(--border-color);
}

#search-results-content {
    max-height: 400px;
    overflow-y: auto;
    font-size: 0.85rem;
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
        gap: 12px;
    }
    
    .search-bar {
        width: 100%;
    }
    
    .home-btn {
        width: 100%;
        text-align: center;
    }
    
    .form-container {
        padding: 30px 20px;
    }
    
    .auth-header h2 {
        font-size: 1.5rem;
    }
    
    .login-container {
        max-width: 95%;
    }
    
    #search-results {
        width: 90%;
        right: 5%;
        left: 5%;
        top: 70px;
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
                        <input id="site-search" class="form-control" type="search" placeholder="Search services, doctors..." onkeyup="performSearch()">
                    </div>
                </div>
                <a href="index.php" class="home-btn">Home</a>
            </div>
        </div>
    </div>
</nav>

<div id="search-results" style="display:none;">
    <div class="p-3" id="search-results-content"></div>
</div>

<main>
    <div class="login-container">
        <div class="form-container">
            <div class="auth-header">
                <h2>Welcome Back</h2>
                <p>Sign in to access your health dashboard</p>
            </div>
            
            <div class="auth-tabs">
                <button class="tab-btn active" onclick="switchTab('login')">Sign In</button>
                <button class="tab-btn" onclick="switchTab('register')">Create Account</button>
            </div>
            
            <?php if ($error): ?>
            <div class="message error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
            <div class="message success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <!-- Login Form -->
            <div id="login-form">
                <form method="POST" action="">
                    <div class="form-group">
                        <label><i class="fas fa-envelope me-2"></i> Email Address</label>
                        <input type="email" name="email" placeholder="Enter your email" required>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-lock me-2"></i> Password</label>
                        <input type="password" name="password" placeholder="Enter your password" required>
                    </div>
                    <div class="forgot-link">
                        <a href="#" onclick="showForgotPassword()"><i class="fas fa-key"></i> Forgot Password?</a>
                    </div>
                    <div class="health-quote">
                        <i class="fas fa-heartbeat"></i>
                        <p><strong>Wellness is a journey, not a destination.</strong> Take the first step today.</p>
                    </div>
                    <input type="hidden" name="login_submit" value="1">
                    <button type="submit" class="auth-btn">Sign In <i class="fas fa-arrow-right ms-2"></i></button>
                </form>
            </div>
            
            <!-- Forgot Password Form -->
            <div id="forgot-form" style="display: none;">
                <form method="POST" action="">
                    <div class="form-group">
                        <label><i class="fas fa-envelope me-2"></i> Email Address</label>
                        <input type="email" name="forgot_email" placeholder="Enter your registered email" required>
                    </div>
                    <div class="info-box">
                        <i class="fas fa-info-circle"></i>
                        <p>We'll send you a link to reset your password.</p>
                    </div>
                    <input type="hidden" name="forgot_submit" value="1">
                    <button type="submit" class="auth-btn">Send Reset Link <i class="fas fa-paper-plane ms-2"></i></button>
                    <div class="text-center mt-3">
                        <a href="#" onclick="switchTab('login')" class="text-primary">← Back to Login</a>
                    </div>
                </form>
            </div>
            
            <!-- Register Form - STUDENTS ONLY -->
            <div id="register-form" style="display: none;">
                <div class="info-box">
                    <i class="fas fa-info-circle"></i>
                    <p><strong>Student Registration Only</strong><br>This registration is for STUDENTS only. Doctors, Nurses, and Admin staff accounts are created by the system administrator.</p>
                </div>
                <form method="POST" action="">
                    <div class="form-group">
                        <label><i class="fas fa-user me-2"></i> Full Name</label>
                        <input type="text" name="name" placeholder="Enter your full name" required>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-envelope me-2"></i> Email Address</label>
                        <input type="email" name="email" placeholder="Enter your university email" required>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-lock me-2"></i> Password</label>
                        <input type="password" name="password" placeholder="Create a strong password" required>
                    </div>
                    <div class="form-group">
                        <label><i class="fas fa-phone me-2"></i> Phone (Optional)</label>
                        <input type="tel" name="phone" placeholder="Enter your phone number">
                    </div>
                    <div class="health-quote">
                        <i class="fas fa-hand-holding-heart"></i>
                        <p><strong>Your health journey starts here.</strong> Join our student community dedicated to wellness and care.</p>
                    </div>
                    <input type="hidden" name="register_submit" value="1">
                    <button type="submit" class="auth-btn">Create Student Account <i class="fas fa-user-plus ms-2"></i></button>
                </form>
                <div class="note">
                    <i class="fas fa-shield-alt"></i> Only students can self-register. Medical staff accounts are created by administrators.
                </div>
            </div>
            
            <div class="auth-footer">
                <p id="login-footer">Don't have an account? <a href="#" onclick="switchTab('register'); return false;">Sign Up</a></p>
                <p id="register-footer" style="display: none;">Already have an account? <a href="#" onclick="switchTab('login'); return false;">Log in</a></p>
            </div>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Tab switching
function switchTab(tab) {
    const loginForm = document.getElementById('login-form');
    const registerForm = document.getElementById('register-form');
    const forgotForm = document.getElementById('forgot-form');
    const loginFooter = document.getElementById('login-footer');
    const registerFooter = document.getElementById('register-footer');
    const tabs = document.querySelectorAll('.tab-btn');
    
    // Hide all forms
    loginForm.style.display = 'none';
    registerForm.style.display = 'none';
    forgotForm.style.display = 'none';
    
    if (tab === 'login') {
        loginForm.style.display = 'block';
        loginFooter.style.display = 'block';
        registerFooter.style.display = 'none';
        tabs[0].classList.add('active');
        tabs[1].classList.remove('active');
        loginForm.style.animation = 'fadeInUp 0.4s ease-out';
    } else if (tab === 'forgot') {
        forgotForm.style.display = 'block';
        loginFooter.style.display = 'none';
        registerFooter.style.display = 'none';
        tabs[0].classList.remove('active');
        tabs[1].classList.remove('active');
        forgotForm.style.animation = 'fadeInUp 0.4s ease-out';
    } else {
        registerForm.style.display = 'block';
        loginFooter.style.display = 'none';
        registerFooter.style.display = 'block';
        tabs[0].classList.remove('active');
        tabs[1].classList.add('active');
        registerForm.style.animation = 'fadeInUp 0.4s ease-out';
    }
}

function showForgotPassword() {
    switchTab('forgot');
}

// Search functionality
let searchTimeout;
function performSearch() {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(function() {
        var query = document.getElementById('site-search').value.trim().toLowerCase();
        showSearchResults(query);
    }, 300);
}

function performSearchMobile() {
    var mobileInput = document.getElementById('site-search-mobile');
    if (!mobileInput) return;
    var query = mobileInput.value.trim().toLowerCase();
    showSearchResults(query);
}

function showSearchResults(query) {
    var container = document.getElementById('search-results');
    var content = document.getElementById('search-results-content');
    if (!container || !content) return;
    if (!query) {
        container.style.display = 'none';
        content.innerHTML = '';
        return;
    }

    var searchableContent = [];

    var contentData = {
        'appointment': { text: 'Book appointments with our qualified doctors. Schedule your visit online.', link: 'login.php' },
        'doctor': { text: 'Our team includes cardiologists, neurologists, pediatricians, orthopedists, and general practitioners.', link: '#doctors' },
        'doctors': { text: 'Dr. Sarah Smith (Cardiologist), Dr. Emily Johnson (Neurologist), Dr. Jessica Davis (Pediatrician), Dr. Lisa Anderson (Orthopedist)', link: '#doctors' },
        'service': { text: 'Services: GP consultations, specialist clinics, emergency care, mental health support, women\'s health, children\'s health', link: '#services' },
        'services': { text: 'General Practitioner, Specialist Clinics, Emergency Services, Mental Health Services, Women\'s Health, Children\'s Health', link: '#services' },
        'lab': { text: 'Laboratory tests including blood work, urine analysis, and diagnostic imaging available.', link: '#services' },
        'test': { text: 'Lab tests for accurate diagnosis and treatment monitoring.', link: '#services' },
        'prescription': { text: 'Digital prescriptions with easy medicine collection from our pharmacy.', link: 'login.php' },
        'pharmacy': { text: 'Access to essential medications and health supplies at affordable prices.', link: 'login.php' },
        'emergency': { text: '24/7 emergency medical care with ambulance service available.', link: '#services' },
        'mental': { text: 'Mental health support and counseling services for students and staff.', link: '#services' },
        'women': { text: 'Women\'s health services including reproductive care and wellness programs.', link: '#services' },
        'children': { text: 'Pediatric care for children\'s health and well-being.', link: '#services' },
        'contact': { text: 'Contact us at +123 456 7890 or healthcenter@university.edu', link: '#contact' },
        'location': { text: 'University Campus, Wellness Building', link: '#contact' },
        'hours': { text: 'Monday-Friday: 8:00 AM - 6:00 PM', link: '#contact' },
        'insurance': { text: 'Student health insurance accepted. Contact us for details.', link: '#contact' },
        'vaccination': { text: 'Vaccination services available. Schedule your appointment today.', link: 'login.php' },
        'sarah': { text: 'Dr. Sarah Smith - Cardiologist specializing in heart health', link: '#doctors' },
        'emily': { text: 'Dr. Emily Johnson - Neurologist specializing in brain and nervous system', link: '#doctors' },
        'jessica': { text: 'Dr. Jessica Davis - Pediatrician specializing in children\'s health', link: '#doctors' },
        'lisa': { text: 'Dr. Lisa Anderson - Orthopedist specializing in bones and joints', link: '#doctors' },
        'cardiologist': { text: 'Dr. Sarah Smith - Heart specialist', link: '#doctors' },
        'neurologist': { text: 'Dr. Emily Johnson - Brain and nervous system specialist', link: '#doctors' },
        'pediatrician': { text: 'Dr. Jessica Davis - Children\'s health specialist', link: '#doctors' },
        'orthopedist': { text: 'Dr. Lisa Anderson - Bones and joints specialist', link: '#doctors' }
    };

    for (var key in contentData) {
        if (key.includes(query) || contentData[key].text.toLowerCase().includes(query)) {
            searchableContent.push('<a href="' + contentData[key].link + '" class="search-item" onclick="closeSearch()"><strong style="color: #1E6A6F;">' + key.toUpperCase() + ':</strong> ' + contentData[key].text + '</a>');
        }
    }

    document.querySelectorAll('section .feature-card, section .service-card, .doctor-card, .about-box').forEach(function(section) {
        var texts = section.querySelectorAll('h3, h4, p');
        texts.forEach(function(text) {
            if (text.textContent.toLowerCase().includes(query)) {
                var snippet = text.textContent.trim().substring(0, 100);
                var sectionName = section.querySelector('h3, h4') ? (section.querySelector('h3, h4').textContent || 'Info') : 'Info';
                var link = '#';
                if (section.closest('#services')) link = '#services';
                else if (section.closest('#doctors')) link = '#doctors';
                else if (section.closest('#about')) link = '#about';
                else if (section.closest('#contact')) link = '#contact';
                searchableContent.push('<a href="' + link + '" class="search-item" onclick="closeSearch()"><strong style="color: #1E6A6F;">' + sectionName + ':</strong> ' + snippet + '...</a>');
            }
        });
    });

    if (searchableContent.length) {
        content.innerHTML = '<div class="mb-2 fw-bold border-bottom pb-2" style="color: #1E6A6F;"><i class="fas fa-search"></i> Search results for "' + query + '":</div>' + searchableContent.slice(0, 10).join('');
        container.style.display = 'block';
    } else {
        content.innerHTML = '<div class="text-center text-muted py-3">No results found for "' + query + '".</div>';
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
    const container = document.getElementById('search-results');
    const searchInput = document.getElementById('site-search');
    
    if (searchInput && !searchInput.contains(e.target) && !container.contains(e.target)) {
        container.style.display = 'none';
    }
});

window.addEventListener('scroll', function() {
    const navbar = document.querySelector('.navbar');
    if (window.scrollY > 50) {
        navbar.classList.add('scrolled');
    } else {
        navbar.classList.remove('scrolled');
    }
});

setTimeout(function() {
    const alerts = document.querySelectorAll('.message');
    alerts.forEach(alert => {
        alert.style.transition = 'opacity 0.5s';
        alert.style.opacity = '0';
        setTimeout(() => alert.remove(), 500);
    });
}, 5000);
</script>
</body>
</html>