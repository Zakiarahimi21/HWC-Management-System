<?php
session_start();
require_once 'config.php';
require_once 'auth.php';

$error = '';
$success = '';

// If user is already logged in, redirect to dashboard
if (Auth::isLoggedIn()) {
    header("Location: " . $_SESSION['user_type'] . "_dashboard.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $database = new Database();
    $db = $database->getConnection();
    
    $name = $_POST['name'];
    $email = $_POST['email'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $phone = $_POST['phone'] ?? '';
    $campus = $_POST['campus'];
    
    // Force role to 'student' for self-registration (SECURITY)
    $role = 'student';
    
    // Check if email exists
    $check = "SELECT id FROM users WHERE email = :email";
    $stmt = $db->prepare($check);
    $stmt->bindParam(':email', $email);
    $stmt->execute();
    
    if ($stmt->rowCount() > 0) {
        $error = "Email already registered!";
    } else {
        $query = "INSERT INTO users (name, email, password, phone, campus, role, status) 
                  VALUES (:name, :email, :password, :phone, :campus, :role, 'active')";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':name', $name);
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':password', $password);
        $stmt->bindParam(':phone', $phone);
        $stmt->bindParam(':campus', $campus);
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
<title>Student Registration - AUW Health & Wellness Center</title>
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

main {
    margin-top: 85px;
    min-height: calc(100vh - 85px);
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
}

.register-container {
    max-width: 500px;
    width: 100%;
    margin: 0 auto;
    background: var(--white);
    border-radius: 32px;
    box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25);
    overflow: hidden;
}

.form-container {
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

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    margin-bottom: 8px;
    font-weight: 500;
    color: var(--text-dark);
    font-size: 0.85rem;
}

.form-group input, .form-group select {
    width: 100%;
    padding: 12px 16px;
    border: 1px solid var(--border-color);
    border-radius: 12px;
    font-size: 0.9rem;
    background: var(--light-gray);
}

.form-group input:focus, .form-group select:focus {
    border-color: var(--primary);
    outline: none;
    box-shadow: 0 0 0 3px rgba(30, 106, 111, 0.1);
}

.info-box {
    background: rgba(30, 106, 111, 0.05);
    padding: 15px;
    border-radius: 12px;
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
    margin: 0;
    color: var(--text-dark);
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
}

.auth-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(30, 106, 111, 0.3);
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
}

.message {
    padding: 12px 16px;
    border-radius: 12px;
    margin-bottom: 20px;
    font-size: 0.85rem;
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

.note {
    font-size: 0.75rem;
    color: var(--text-light);
    text-align: center;
    margin-top: 15px;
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
        margin-bottom: 10px;
    }
    
    .home-btn {
        width: 100%;
        text-align: center;
    }
    
    .form-container {
        padding: 30px 20px;
    }
    
    .register-container {
        max-width: 95%;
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
            </div>
        </div>
    </div>
</nav>

<main>
    <div class="register-container">
        <div class="form-container">
            <div class="auth-header">
                <h2>Student Registration</h2>
                <p>Create your student account to access health services</p>
            </div>
            
            <?php if ($error): ?>
            <div class="message error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
            <div class="message success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <div class="info-box">
                <i class="fas fa-info-circle"></i>
                <p>This registration is for STUDENTS only. If you are a Doctor, Nurse, or Admin, please contact the system administrator.</p>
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
                <div class="form-group">
                    <label><i class="fas fa-map-marker-alt me-2"></i> Campus *</label>
                    <select name="campus" required>
                        <option value="">Select your campus</option>
                        <option value="M.M. Ali">M.M. Ali Campus</option>
                        <option value="KEPZ">KEPZ Campus</option>
                        <option value="SV">SV Campus</option>
                    </select>
                </div>
                <button type="submit" class="auth-btn">Create Student Account</button>
            </form>
            
            <div class="auth-footer">
                Already have an account? <a href="login.php">Sign In</a>
            </div>
            <div class="note">
                <i class="fas fa-shield-alt"></i> Only students can self-register. Medical staff accounts are created by administrators.
            </div>
        </div>
    </div>
</main>

<script>
document.getElementById('site-search').addEventListener('keyup', function() {
    var query = this.value.trim().toLowerCase();
    if (query && query.length > 2) {
        window.location.href = 'index.php?search=' + encodeURIComponent(query);
    }
});
</script>
</body>
</html>