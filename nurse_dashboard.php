<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();
Auth::requireRole('nurse');

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

$message = '';
$error = '';

// Handle nurse actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'record_vitals':
                $query = "INSERT INTO nurse_notes (patient_id, nurse_id, appointment_id, blood_pressure, heart_rate, temperature, oxygen_saturation, weight, height, notes, medication_given) 
                          VALUES (:patient_id, :nurse_id, :appointment_id, :blood_pressure, :heart_rate, :temperature, :oxygen_saturation, :weight, :height, :notes, :medication_given)";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':patient_id', $_POST['patient_id']);
                $stmt->bindParam(':nurse_id', $userInfo['id']);
                $stmt->bindParam(':appointment_id', $_POST['appointment_id']);
                $stmt->bindParam(':blood_pressure', $_POST['blood_pressure']);
                $stmt->bindParam(':heart_rate', $_POST['heart_rate']);
                $stmt->bindParam(':temperature', $_POST['temperature']);
                $stmt->bindParam(':oxygen_saturation', $_POST['oxygen_saturation']);
                $stmt->bindParam(':weight', $_POST['weight']);
                $stmt->bindParam(':height', $_POST['height']);
                $stmt->bindParam(':notes', $_POST['notes']);
                $stmt->bindParam(':medication_given', $_POST['medication_given']);
                
                if ($stmt->execute()) {
                    $message = "Vital signs recorded successfully!";
                } else {
                    $error = "Error recording vital signs.";
                }
                break;
                
            case 'dispense_medicine':
                $query = "UPDATE medicine_requests SET 
                          status = 'dispensed', 
                          quantity_given = :quantity_given, 
                          dispensed_date = CURDATE(), 
                          dispensed_by = :dispensed_by 
                          WHERE id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':quantity_given', $_POST['quantity_given']);
                $stmt->bindParam(':dispensed_by', $userInfo['id']);
                $stmt->bindParam(':id', $_POST['request_id']);
                
                if ($stmt->execute()) {
                    $update_inv = "UPDATE inventory_records SET quantity = quantity - :quantity WHERE id = :medicine_id";
                    $inv_stmt = $db->prepare($update_inv);
                    $inv_stmt->bindParam(':quantity', $_POST['quantity_given']);
                    $inv_stmt->bindParam(':medicine_id', $_POST['medicine_id']);
                    $inv_stmt->execute();
                    
                    $message = "Medicine dispensed successfully!";
                } else {
                    $error = "Error dispensing medicine.";
                }
                break;
                
            case 'distribute_pads':
                $patient_id = $_POST['patient_id'];
                $quantity = $_POST['quantity'];
                $month = date('F Y');
                
                $check = "SELECT id FROM pad_distribution_records WHERE patient_id = :patient_id AND month = :month";
                $check_stmt = $db->prepare($check);
                $check_stmt->bindParam(':patient_id', $patient_id);
                $check_stmt->bindParam(':month', $month);
                $check_stmt->execute();
                
                if ($check_stmt->rowCount() > 0) {
                    $error = "Student has already received pads for this month.";
                } else {
                    $query = "INSERT INTO pad_distribution_records (patient_id, month, quantity, distribution_date, distributed_by, notes) 
                              VALUES (:patient_id, :month, :quantity, CURDATE(), :distributed_by, :notes)";
                    $stmt = $db->prepare($query);
                    $stmt->bindParam(':patient_id', $patient_id);
                    $stmt->bindParam(':month', $month);
                    $stmt->bindParam(':quantity', $quantity);
                    $stmt->bindParam(':distributed_by', $userInfo['id']);
                    $stmt->bindParam(':notes', $_POST['notes']);
                    
                    if ($stmt->execute()) {
                        $update_inv = "UPDATE inventory_records SET quantity = quantity - :quantity WHERE item_name LIKE '%Sanitary Pads%' LIMIT 1";
                        $inv_stmt = $db->prepare($update_inv);
                        $inv_stmt->bindParam(':quantity', $quantity);
                        $inv_stmt->execute();
                        
                        $message = "Pads distributed successfully!";
                    } else {
                        $error = "Error distributing pads.";
                    }
                }
                break;
                
            case 'update_lab_result':
                $query = "UPDATE lab_records SET result = :result, result_notes = :result_notes, status = 'completed', performed_by = :performed_by, updated_at = NOW() 
                          WHERE id = :test_id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':result', $_POST['result']);
                $stmt->bindParam(':result_notes', $_POST['result_notes']);
                $stmt->bindParam(':performed_by', $userInfo['id']);
                $stmt->bindParam(':test_id', $_POST['test_id']);
                
                if ($stmt->execute()) {
                    $message = "Lab result updated successfully!";
                } else {
                    $error = "Error updating lab result.";
                }
                break;
        }
    }
}

// Dashboard Statistics

// Today's patients count
$query = "SELECT COUNT(*) as count FROM appointment_records WHERE appointment_date = CURDATE() AND status IN ('approved', 'completed')";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['today_patients'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Pending medicine requests
$query = "SELECT COUNT(*) as count FROM medicine_requests WHERE status = 'pending'";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['pending_medicines'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Pad distributions this month
$query = "SELECT COUNT(*) as count, SUM(quantity) as total_pads 
          FROM pad_distribution_records 
          WHERE MONTH(distribution_date) = MONTH(CURDATE())";
$stmt = $db->prepare($query);
$stmt->execute();
$pad_stats = $stmt->fetch(PDO::FETCH_ASSOC);
$stats['pad_distributions'] = $pad_stats['count'] ?? 0;
$stats['total_pads'] = $pad_stats['total_pads'] ?? 0;

// Low stock items count
$query = "SELECT COUNT(*) as count FROM inventory_records WHERE quantity <= reorder_level";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['low_stock'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Pending lab tests
$query = "SELECT COUNT(*) as count FROM lab_records WHERE status = 'pending'";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['pending_lab_tests'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Today's patients for vitals recording
$query = "SELECT DISTINCT u.name as patient_name, p.patient_id as patient_num, p.id as patient_id_num
          FROM appointment_records a
          JOIN patients p ON a.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          WHERE a.appointment_date = CURDATE() AND a.status IN ('approved', 'completed')
          ORDER BY u.name ASC";
$stmt = $db->prepare($query);
$stmt->execute();
$today_patients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Pending medicine requests list
$query = "SELECT mr.*, u.name as patient_name, i.item_name, i.id as medicine_id
          FROM medicine_requests mr
          JOIN patients p ON mr.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          JOIN inventory_records i ON mr.medicine_id = i.id
          WHERE mr.status = 'pending'
          ORDER BY mr.request_date ASC";
$stmt = $db->prepare($query);
$stmt->execute();
$pending_medicine_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

// All students for pad distribution
$students = [];
$query = "SELECT p.id, u.name FROM patients p JOIN users u ON p.user_id = u.id WHERE u.role = 'student'";
$stmt = $db->prepare($query);
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Recent pad distributions
$query = "SELECT pd.*, u.name as patient_name, u2.name as nurse_name
          FROM pad_distribution_records pd
          JOIN patients p ON pd.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          LEFT JOIN users u2 ON pd.distributed_by = u2.id
          ORDER BY pd.distribution_date DESC
          LIMIT 10";
$stmt = $db->prepare($query);
$stmt->execute();
$recent_pad_distributions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Low stock items
$query = "SELECT * FROM inventory_records 
          WHERE quantity <= reorder_level 
          ORDER BY quantity ASC";
$stmt = $db->prepare($query);
$stmt->execute();
$low_stock_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Pending lab tests list
$query = "SELECT l.*, u.name as patient_name, p.patient_id as patient_num
          FROM lab_records l
          JOIN patients p ON l.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          WHERE l.status = 'pending'
          ORDER BY l.test_date ASC";
$stmt = $db->prepare($query);
$stmt->execute();
$pending_lab_tests_list = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Recent nurse notes
$query = "SELECT n.*, u.name as patient_name 
          FROM nurse_notes n
          JOIN patients p ON n.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          ORDER BY n.created_at DESC
          LIMIT 10";
$stmt = $db->prepare($query);
$stmt->execute();
$recent_notes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Nurse Dashboard - AUW Health & Wellness Center</title>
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

.nurse-badge {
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
.badge-dispensed { background: #d4edda; color: #155724; }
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

.vitals-form {
    background: var(--light-gray);
    border-radius: 16px;
    padding: 20px;
    margin-bottom: 20px;
}

.vitals-form .form-group {
    margin-bottom: 15px;
}

.vitals-form label {
    font-size: 0.85rem;
    font-weight: 500;
    margin-bottom: 5px;
    display: block;
}

.vitals-form input, .vitals-form select, .vitals-form textarea {
    width: 100%;
    padding: 10px 12px;
    border: 1px solid var(--border-color);
    border-radius: 10px;
    font-size: 0.9rem;
    font-family: 'Inter', sans-serif;
}

.vitals-form input:focus, .vitals-form select:focus, .vitals-form textarea:focus {
    border-color: var(--primary);
    outline: none;
}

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
    
    .nurse-badge {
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
                        <input id="site-search" class="form-control" type="search" placeholder="Search patients, medicines..." onkeyup="performSearch()">
                    </div>
                </div>
                <a href="index.php" class="home-btn">Home</a>
                <div class="user-menu" onclick="window.location.href='profile.php'">
                    <i class="fas fa-user-nurse"></i>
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
            <h1>Welcome back, Nurse <?php echo htmlspecialchars($userInfo['name']); ?>!</h1>
            <p>Support patient care, manage inventory, and assist with clinical procedures.</p>
            <div class="nurse-badge">
                <i class="fas fa-heartbeat"></i> Clinical Support Staff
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
                    <div class="stat-icon"><i class="fas fa-calendar-check"></i></div>
                    <h3><?php echo $stats['today_patients']; ?></h3>
                    <p>Today's Patients</p>
                    <div class="stat-detail"><i class="fas fa-stethoscope"></i> Ready for vitals</div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-pills"></i></div>
                    <h3><?php echo $stats['pending_medicines']; ?></h3>
                    <p>Pending Medicine Requests</p>
                    <div class="stat-detail"><i class="fas fa-clock"></i> Awaiting dispensing</div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-female"></i></div>
                    <h3><?php echo $stats['pad_distributions']; ?></h3>
                    <p>Pad Distributions</p>
                    <div class="stat-detail"><?php echo $stats['total_pads']; ?> pads distributed this month</div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-boxes"></i></div>
                    <h3><?php echo $stats['low_stock']; ?></h3>
                    <p>Low Stock Items</p>
                    <div class="stat-detail text-danger"><i class="fas fa-exclamation-triangle"></i> Need reorder</div>
                </div>
            </div>
        </div>

        <!-- Vital Signs Recording -->
        <div class="section-card">
            <div class="section-header">
                <h3><i class="fas fa-stethoscope"></i> Record Vital Signs</h3>
            </div>
            <div class="section-body">
                <div class="vitals-form">
                    <form method="POST" action="">
                        <input type="hidden" name="action" value="record_vitals">
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Select Patient *</label>
                                    <select name="patient_id" class="form-control" required onchange="loadAppointments(this.value)">
                                        <option value="">Choose patient...</option>
                                        <?php foreach ($today_patients as $patient): ?>
                                        <option value="<?php echo $patient['patient_id_num']; ?>"><?php echo htmlspecialchars($patient['patient_name']); ?> (<?php echo $patient['patient_num']; ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Appointment</label>
                                    <select name="appointment_id" id="appointment_select" class="form-control">
                                        <option value="">Select appointment</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label>Medication Given</label>
                                    <input type="text" name="medication_given" class="form-control" placeholder="Medicines administered">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Blood Pressure (mmHg)</label>
                                    <input type="text" name="blood_pressure" class="form-control" placeholder="120/80">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Heart Rate (bpm)</label>
                                    <input type="number" name="heart_rate" class="form-control" placeholder="72">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Temperature (°C)</label>
                                    <input type="number" step="0.1" name="temperature" class="form-control" placeholder="36.6">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Oxygen Saturation (%)</label>
                                    <input type="number" name="oxygen_saturation" class="form-control" placeholder="98">
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Weight (kg)</label>
                                    <input type="number" step="0.1" name="weight" class="form-control" placeholder="65">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label>Height (cm)</label>
                                    <input type="number" step="0.1" name="height" class="form-control" placeholder="165">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label>Additional Notes</label>
                                    <input type="text" name="notes" class="form-control" placeholder="Any observations or concerns...">
                                </div>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">Record Vital Signs</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Medicine Dispensing -->
        <div class="row">
            <div class="col-lg-6">
                <div class="section-card">
                    <div class="section-header">
                        <h3><i class="fas fa-pills"></i> Pending Medicine Requests</h3>
                        <a href="/hwc_managment_system/medicine_requests.php" class="view-all">View All <i class="fas fa-arrow-right ms-1"></i></a>
                    </div>
                    <div class="section-body">
                        <div class="table-responsive">
                            <table class="table table-custom">
                                <thead>
                                    <tr>
                                        <th>Patient</th>
                                        <th>Medicine</th>
                                        <th>Quantity</th>
                                        <th>Action</th>
                                    </thead>
                                <tbody>
                                    <?php if (count($pending_medicine_requests) > 0): ?>
                                        <?php foreach ($pending_medicine_requests as $request): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($request['patient_name']); ?></td>
                                            <td><?php echo htmlspecialchars($request['item_name']); ?></td>
                                            <td><?php echo $request['quantity_requested']; ?></td>
                                            <td>
                                                <button class="btn btn-success btn-sm" onclick="openDispenseModal(<?php echo $request['id']; ?>, '<?php echo htmlspecialchars($request['item_name']); ?>', <?php echo $request['quantity_requested']; ?>, <?php echo $request['medicine_id']; ?>)">
                                                    Dispense
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center py-4 text-muted">
                                                <i class="fas fa-check-circle me-2"></i> No pending medicine requests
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
                        <h3><i class="fas fa-female"></i> Pad Distribution</h3>
                        <a href="/hwc_managment_system/pad_distribution.php" class="view-all">View All <i class="fas fa-arrow-right ms-1"></i></a>
                    </div>
                    <div class="section-body">
                        <form method="POST" action="" class="row g-3 mb-4">
                            <input type="hidden" name="action" value="distribute_pads">
                            <div class="col-md-5">
                                <select name="patient_id" class="form-control" required>
                                    <option value="">Select Student</option>
                                    <?php foreach ($students as $student): ?>
                                    <option value="<?php echo $student['id']; ?>"><?php echo htmlspecialchars($student['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <input type="number" name="quantity" class="form-control" placeholder="Quantity" value="2" min="1" max="4" required>
                            </div>
                            <div class="col-md-4">
                                <button type="submit" class="btn btn-primary w-100">Distribute Pads</button>
                            </div>
                            <div class="col-md-12 mt-2">
                                <textarea name="notes" class="form-control" rows="2" placeholder="Notes (Optional)"></textarea>
                            </div>
                        </form>
                        
                        <div class="table-responsive mt-3">
                            <table class="table table-custom">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Student</th>
                                        <th>Quantity</th>
                                        <th>Distributed By</th>
                                    </thead>
                                <tbody>
                                    <?php foreach ($recent_pad_distributions as $dist): ?>
                                    <tr>
                                        <td><?php echo $dist['distribution_date']; ?></td>
                                        <td><?php echo htmlspecialchars($dist['patient_name']); ?></td>
                                        <td><?php echo $dist['quantity']; ?></td>
                                        <td><?php echo htmlspecialchars($dist['nurse_name'] ?? 'Nurse'); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Low Stock & Lab Tests -->
        <div class="row">
            <div class="col-lg-6">
                <div class="section-card">
                    <div class="section-header">
                        <h3><i class="fas fa-exclamation-triangle"></i> Low Stock Items</h3>
                        <a href="/hwc_managment_system/inventory.php" class="view-all">View Inventory <i class="fas fa-arrow-right ms-1"></i></a>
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
                                        <th>Status</th>
                                    </thead>
                                <tbody>
                                    <?php if (count($low_stock_items) > 0): ?>
                                        <?php foreach ($low_stock_items as $item): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($item['item_name']); ?></td>
                                            <td><span class="badge bg-info"><?php echo ucfirst($item['item_type']); ?></span></td>
                                            <td class="text-danger fw-bold"><?php echo $item['quantity']; ?></td>
                                            <td><?php echo $item['reorder_level']; ?></td>
                                            <td><span class="badge-status badge-low-stock">Reorder Needed</span></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-4 text-muted">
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
            
            <div class="col-lg-6">
                <div class="section-card">
                    <div class="section-header">
                        <h3><i class="fas fa-flask"></i> Pending Lab Tests</h3>
                        <a href="/hwc_managment_system/lab_tests.php" class="view-all">Manage Tests <i class="fas fa-arrow-right ms-1"></i></a>
                    </div>
                    <div class="section-body">
                        <div class="table-responsive">
                            <table class="table table-custom">
                                <thead>
                                    <tr>
                                        <th>Patient</th>
                                        <th>Test Name</th>
                                        <th>Date</th>
                                        <th>Action</th>
                                    </thead>
                                <tbody>
                                    <?php if (count($pending_lab_tests_list) > 0): ?>
                                        <?php foreach ($pending_lab_tests_list as $test): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($test['patient_name']); ?></td>
                                            <td><?php echo htmlspecialchars($test['test_name']); ?></td>
                                            <td><?php echo $test['test_date']; ?></td>
                                            <td>
                                                <button class="btn btn-primary btn-sm" onclick="openLabResultModal(<?php echo $test['id']; ?>, '<?php echo htmlspecialchars($test['test_name']); ?>')">
                                                    Enter Result
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center py-4 text-muted">
                                                <i class="fas fa-check-circle me-2"></i> No pending lab tests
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

        <!-- Recent Nurse Notes -->
        <div class="section-card">
            <div class="section-header">
                <h3><i class="fas fa-notes-medical"></i> Recent Vital Signs Records</h3>
                <a href="/hwc_managment_system/nurse_notes.php" class="view-all">View All <i class="fas fa-arrow-right ms-1"></i></a>
            </div>
            <div class="section-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Date & Time</th>
                                <th>Patient</th>
                                <th>Blood Pressure</th>
                                <th>Heart Rate</th>
                                <th>Temperature</th>
                                <th>Oxygen</th>
                                <th>Notes</th>
                            </thead>
                        <tbody>
                            <?php foreach ($recent_notes as $note): ?>
                            <tr>
                                <td><small><?php echo date('M d, H:i', strtotime($note['created_at'])); ?></small></td>
                                <td><?php echo htmlspecialchars($note['patient_name']); ?></td>
                                <td><?php echo $note['blood_pressure'] ?: '-'; ?></td>
                                <td><?php echo $note['heart_rate'] ?: '-'; ?></td>
                                <td><?php echo $note['temperature'] ?: '-'; ?>°C</td>
                                <td><?php echo $note['oxygen_saturation'] ?: '-'; ?>%</td>
                                <td><?php echo htmlspecialchars(substr($note['notes'] ?? '', 0, 30)); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="section-card">
            <div class="section-header">
                <h3><i class="fas fa-bolt"></i> Quick Actions</h3>
            </div>
            <div class="section-body">
                <div class="quick-actions">
                    <a href="/hwc_managment_system/inventory.php" class="action-btn">
                        <i class="fas fa-boxes"></i>
                        <span>View Inventory</span>
                    </a>
                    <a href="/hwc_managment_system/pad_distribution.php" class="action-btn">
                        <i class="fas fa-female"></i>
                        <span>Pad Distribution</span>
                    </a>
                    <a href="/hwc_managment_system/medicine_requests.php" class="action-btn">
                        <i class="fas fa-pills"></i>
                        <span>Medicine Requests</span>
                    </a>
                    <a href="/hwc_managment_system/medical_records.php" class="action-btn">
                        <i class="fas fa-folder-open"></i>
                        <span>Patient Records</span>
                    </a>
                    <a href="/hwc_managment_system/lab_tests.php" class="action-btn">
                        <i class="fas fa-flask"></i>
                        <span>Lab Tests</span>

                    </a>
                    <a href="/hwc_managment_system/appointments.php" class="action-btn">
                        <i class="fas fa-calendar-alt"></i>
                        <span>View Appointments</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Dispense Medicine Modal -->
<div class="modal fade" id="dispenseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Dispense Medicine</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="dispense_medicine">
                    <input type="hidden" name="request_id" id="dispense_request_id">
                    <input type="hidden" name="medicine_id" id="dispense_medicine_id">
                    <div class="mb-3">
                        <label class="form-label">Medicine Name</label>
                        <input type="text" id="dispense_medicine_name" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Requested Quantity</label>
                        <input type="text" id="dispense_requested_qty" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Quantity to Dispense *</label>
                        <input type="number" name="quantity_given" id="dispense_qty" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Notes (Optional)</label>
                        <textarea name="notes" class="form-control" rows="2"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Dispense</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Lab Result Modal -->
<div class="modal fade" id="labResultModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Enter Lab Test Result</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="update_lab_result">
                    <input type="hidden" name="test_id" id="lab_test_id">
                    <div class="mb-3">
                        <label class="form-label">Test Name</label>
                        <input type="text" id="lab_test_name" class="form-control" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Test Result *</label>
                        <textarea name="result" class="form-control" rows="3" required placeholder="Enter the test result details..."></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Result Notes / Interpretation</label>
                        <textarea name="result_notes" class="form-control" rows="3" placeholder="Add any additional notes or interpretation..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Result</button>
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
        'patient': { text: 'Record vital signs and assist with patient care.', link: '#', onclick: 'document.querySelector(\'select[name="patient_id"]\').focus()' },
        'vital signs': { text: 'Record patient blood pressure, heart rate, temperature, and more.', link: '#', onclick: 'document.querySelector(\'select[name="patient_id"]\').focus()' },
        'medicine': { text: 'Dispense medicines to patients from pending requests.', link: '/hwc_managment_system/medicine_requests.php' },
        'pads': { text: 'Distribute sanitary pads to students.', link: '#', onclick: 'document.querySelector(\'form[action=""] select[name="patient_id"]\').focus()' },
        'lab test': { text: 'Enter laboratory test results and view pending tests.', link: '#', onclick: 'document.querySelector(\'.pending-lab-tests\')' },
        'inventory': { text: 'Check low stock items and manage inventory.', link: '/hwc_managment_system/inventory.php' },
        'appointment': { text: 'View today\'s patient appointments.', link: '/hwc_managment_system/appointments.php' },
        'profile': { text: 'Update your profile and account settings.', link: '/hwc_managment_system/profile.php' }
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
        content.innerHTML = '<div class="text-center text-muted py-3">No results found for "' + query + '". Try: patient, medicine, pads, lab test</div>';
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

function loadAppointments(patientId) {
    if (patientId) {
        var select = document.getElementById('appointment_select');
        select.innerHTML = '<option value="">Loading...</option>';
        
        var xhr = new XMLHttpRequest();
        xhr.open('GET', '/hwc_managment_system/get_appointments.php?patient_id=' + patientId, true);
        xhr.onload = function() {
            if (this.status == 200) {
                try {
                    var appointments = JSON.parse(this.responseText);
                    select.innerHTML = '<option value="">Select appointment</option>';
                    if (appointments.length > 0) {
                        appointments.forEach(function(app) {
                            var time = app.appointment_time ? app.appointment_time.substring(0, 5) : 'N/A';
                            var doctor = app.doctor_name || 'N/A';
                            select.innerHTML += '<option value="' + app.id + '">' + time + ' - Dr. ' + doctor + '</option>';
                        });
                    } else {
                        select.innerHTML = '<option value="">No appointments today</option>';
                    }
                } catch (e) {
                    select.innerHTML = '<option value="">Error loading appointments</option>';
                    console.error('Error parsing appointments:', e);
                }
            } else {
                select.innerHTML = '<option value="">Error loading appointments</option>';
            }
        };
        xhr.onerror = function() {
            var select = document.getElementById('appointment_select');
            select.innerHTML = '<option value="">Error loading appointments</option>';
        };
        xhr.send();
    } else {
        var select = document.getElementById('appointment_select');
        select.innerHTML = '<option value="">Select a patient first</option>';
    }
}

function openDispenseModal(requestId, medicineName, quantity, medicineId) {
    document.getElementById('dispense_request_id').value = requestId;
    document.getElementById('dispense_medicine_name').value = medicineName;
    document.getElementById('dispense_requested_qty').value = quantity;
    document.getElementById('dispense_qty').value = quantity;
    document.getElementById('dispense_medicine_id').value = medicineId;
    var modal = new bootstrap.Modal(document.getElementById('dispenseModal'));
    modal.show();
}

function openLabResultModal(testId, testName) {
    document.getElementById('lab_test_id').value = testId;
    document.getElementById('lab_test_name').value = testName;
    var modal = new bootstrap.Modal(document.getElementById('labResultModal'));
    modal.show();
}
</script>
</body>
</html>