<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();
Auth::requireRole('doctor');

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

$message = '';
$error = '';

require_once 'email_service.php';

$emailService = new EmailService();

// Handle appointment status update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'approve_appointment':
            $query = "UPDATE appointment_records SET status = 'approved', approved_by = :doctor_id WHERE id = :id AND doctor_id = :doctor_id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':doctor_id', $userInfo['id']);
            $stmt->bindParam(':id', $_POST['appointment_id']);
            if ($stmt->execute()) {
                $message = "Appointment approved successfully!";

                // Send email notification to student
                $studentQuery = "SELECT u.name, u.email, a.appointment_date, a.appointment_time, d.name as doctor_name
                                FROM appointment_records a
                                JOIN patients p ON a.patient_id = p.id
                                JOIN users u ON p.user_id = u.id
                                JOIN users d ON a.doctor_id = d.id
                                WHERE a.id = :appointment_id";
                $studentStmt = $db->prepare($studentQuery);
                $studentStmt->bindParam(':appointment_id', $_POST['appointment_id']);
                $studentStmt->execute();
                $studentData = $studentStmt->fetch(PDO::FETCH_ASSOC);

                if ($studentData) {
                    $subject = "Appointment Approved - AUW Health & Wellness Center";
                    $emailMessage = "<p>Your appointment has been <strong>approved</strong>!</p>
                                    <p><strong>Doctor:</strong> Dr. {$studentData['doctor_name']}</p>
                                    <p><strong>Date:</strong> {$studentData['appointment_date']}</p>
                                    <p><strong>Time:</strong> " . date('h:i A', strtotime($studentData['appointment_time'])) . "</p>
                                    <p>Please arrive 15 minutes before your scheduled time.</p>";
                    $emailService->sendAppointmentNotification($studentData['email'], $studentData['name'], $subject, $emailMessage);
                }
            } else {
                $error = "Error approving appointment.";
            }
            break;

        case 'reject_appointment':
            $query = "UPDATE appointment_records SET status = 'rejected', rejection_reason = :reason, approved_by = :doctor_id WHERE id = :id AND doctor_id = :doctor_id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':doctor_id', $userInfo['id']);
            $stmt->bindParam(':id', $_POST['appointment_id']);
            $stmt->bindParam(':reason', $_POST['rejection_reason']);
            if ($stmt->execute()) {
                $message = "Appointment rejected.";

                // Send email notification to student
                $studentQuery = "SELECT u.name, u.email, a.appointment_date, a.appointment_time, d.name as doctor_name
                                FROM appointment_records a
                                JOIN patients p ON a.patient_id = p.id
                                JOIN users u ON p.user_id = u.id
                                JOIN users d ON a.doctor_id = d.id
                                WHERE a.id = :appointment_id";
                $studentStmt = $db->prepare($studentQuery);
                $studentStmt->bindParam(':appointment_id', $_POST['appointment_id']);
                $studentStmt->execute();
                $studentData = $studentStmt->fetch(PDO::FETCH_ASSOC);

                if ($studentData) {
                    $subject = "Appointment Rejected - AUW Health & Wellness Center";
                    $reason = !empty($_POST['rejection_reason']) ? "<p><strong>Reason:</strong> {$_POST['rejection_reason']}</p>" : "";
                    $emailMessage = "<p>Your appointment request has been <strong>rejected</strong>.</p>
                                    <p><strong>Doctor:</strong> Dr. {$studentData['doctor_name']}</p>
                                    <p><strong>Requested Date:</strong> {$studentData['appointment_date']}</p>
                                    <p><strong>Requested Time:</strong> " . date('h:i A', strtotime($studentData['appointment_time'])) . "</p>
                                    {$reason}
                                    <p>Please book another appointment or contact the Health & Wellness Center for assistance.</p>";
                    $emailService->sendAppointmentNotification($studentData['email'], $studentData['name'], $subject, $emailMessage);
                }
            } else {
                $error = "Error rejecting appointment.";
            }
            break;
            
        case 'cancel_appointment':
            $query = "UPDATE appointment_records SET status = 'cancelled', cancellation_reason = :reason, cancelled_by = :doctor_id WHERE id = :id AND doctor_id = :doctor_id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':doctor_id', $userInfo['id']);
            $stmt->bindParam(':id', $_POST['appointment_id']);
            $stmt->bindParam(':reason', $_POST['cancellation_reason']);
            if ($stmt->execute()) {
                $message = "Appointment cancelled successfully!";
            } else {
                $error = "Error cancelling appointment.";
            }
            break;
            
        case 'complete_appointment':
            $query = "UPDATE appointment_records SET status = 'completed' WHERE id = :id AND doctor_id = :doctor_id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':doctor_id', $userInfo['id']);
            $stmt->bindParam(':id', $_POST['appointment_id']);
            if ($stmt->execute()) {
                $message = "Appointment marked as completed!";
            } else {
                $error = "Error updating appointment.";
            }
            break;
    }
}

// Dashboard Statistics
$stats = [];

// Today's appointments
$query = "SELECT COUNT(*) as count FROM appointment_records 
          WHERE doctor_id = :doctor_id AND appointment_date = CURDATE() AND status IN ('approved', 'completed')";
$stmt = $db->prepare($query);
$stmt->bindParam(':doctor_id', $userInfo['id']);
$stmt->execute();
$stats['today_appointments'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Pending appointments
$query = "SELECT COUNT(*) as count FROM appointment_records 
          WHERE doctor_id = :doctor_id AND status = 'pending'";
$stmt = $db->prepare($query);
$stmt->bindParam(':doctor_id', $userInfo['id']);
$stmt->execute();
$stats['pending_appointments'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Total patients seen
$query = "SELECT COUNT(DISTINCT patient_id) as count FROM appointment_records 
          WHERE doctor_id = :doctor_id AND status = 'completed'";
$stmt = $db->prepare($query);
$stmt->bindParam(':doctor_id', $userInfo['id']);
$stmt->execute();
$stats['total_patients'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Prescriptions written
$query = "SELECT COUNT(*) as count FROM prescription_records 
          WHERE doctor_id = :doctor_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':doctor_id', $userInfo['id']);
$stmt->execute();
$stats['prescriptions'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Pending lab tests
$query = "SELECT COUNT(*) as count FROM lab_records 
          WHERE requested_by = :doctor_id AND status = 'pending'";
$stmt = $db->prepare($query);
$stmt->bindParam(':doctor_id', $userInfo['id']);
$stmt->execute();
$stats['pending_lab_tests'] = $stmt->fetch(PDO::FETCH_ASSOC)['count'];

// Today's appointments list
$query = "SELECT a.*, u.name as patient_name, p.patient_id as patient_num
          FROM appointment_records a
          JOIN patients p ON a.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          WHERE a.doctor_id = :doctor_id AND a.appointment_date = CURDATE()
          ORDER BY a.appointment_time ASC";
$stmt = $db->prepare($query);
$stmt->bindParam(':doctor_id', $userInfo['id']);
$stmt->execute();
$today_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Pending appointments list
$query = "SELECT a.*, u.name as patient_name, p.patient_id as patient_num
          FROM appointment_records a
          JOIN patients p ON a.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          WHERE a.doctor_id = :doctor_id AND a.status = 'pending'
          ORDER BY a.appointment_date ASC, a.appointment_time ASC";
$stmt = $db->prepare($query);
$stmt->bindParam(':doctor_id', $userInfo['id']);
$stmt->execute();
$pending_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Approved appointments (upcoming)
$query = "SELECT a.*, u.name as patient_name, p.patient_id as patient_num
          FROM appointment_records a
          JOIN patients p ON a.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          WHERE a.doctor_id = :doctor_id AND a.status = 'approved' AND a.appointment_date >= CURDATE()
          ORDER BY a.appointment_date ASC, a.appointment_time ASC";
$stmt = $db->prepare($query);
$stmt->bindParam(':doctor_id', $userInfo['id']);
$stmt->execute();
$approved_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Recent prescriptions
$query = "SELECT p.*, u.name as patient_name 
          FROM prescription_records p
          JOIN patients pt ON p.patient_id = pt.id
          JOIN users u ON pt.user_id = u.id
          WHERE p.doctor_id = :doctor_id
          ORDER BY p.created_at DESC
          LIMIT 5";
$stmt = $db->prepare($query);
$stmt->bindParam(':doctor_id', $userInfo['id']);
$stmt->execute();
$recent_prescriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Pending lab tests list
$query = "SELECT l.*, u.name as patient_name, p.patient_id as patient_num 
          FROM lab_records l
          JOIN patients p ON l.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          WHERE l.requested_by = :doctor_id AND l.status = 'pending'
          ORDER BY l.test_date ASC
          LIMIT 5";
$stmt = $db->prepare($query);
$stmt->bindParam(':doctor_id', $userInfo['id']);
$stmt->execute();
$pending_lab_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Recent lab results
$query = "SELECT l.*, u.name as patient_name 
          FROM lab_records l
          JOIN patients p ON l.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          WHERE l.requested_by = :doctor_id AND l.status = 'completed'
          ORDER BY l.updated_at DESC
          LIMIT 5";
$stmt = $db->prepare($query);
$stmt->bindParam(':doctor_id', $userInfo['id']);
$stmt->execute();
$recent_lab_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Doctor Dashboard - AUW Health & Wellness Center</title>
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

.doctor-badge {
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

.btn-info {
    background: var(--info);
    border: none;
}

.btn-info:hover {
    background: #138496;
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
    
    .doctor-badge {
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
                        <input id="site-search" class="form-control" type="search" placeholder="Search patients, appointments..." onkeyup="performSearch()">
                    </div>
                </div>
                <a href="index.php" class="home-btn">Home</a>
                <div class="user-menu" onclick="window.location.href='profile.php'">
                    <i class="fas fa-user-md"></i>
                    <span>Dr. <?php echo htmlspecialchars($userInfo['name']); ?></span>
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
            <h1>Welcome back, Dr. <?php echo htmlspecialchars($userInfo['name']); ?>!</h1>
            <p>Your patients are waiting. Manage appointments, write prescriptions, and provide care.</p>
            <div class="doctor-badge">
                <i class="fas fa-stethoscope"></i> Senior Physician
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
                    <div class="stat-icon"><i class="fas fa-calendar-day"></i></div>
                    <h3><?php echo $stats['today_appointments']; ?></h3>
                    <p>Today's Appointments</p>
                    <div class="stat-detail"><i class="fas fa-clock"></i> Ready for consultation</div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-clock"></i></div>
                    <h3><?php echo $stats['pending_appointments']; ?></h3>
                    <p>Pending Approvals</p>
                    <div class="stat-detail"><i class="fas fa-hourglass-half"></i> Awaiting your review</div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                    <h3><?php echo $stats['total_patients']; ?></h3>
                    <p>Patients Treated</p>
                    <div class="stat-detail"><i class="fas fa-chart-line"></i> All time</div>
                </div>
            </div>
            <div class="col-lg-3 col-md-6 mb-3">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-prescription"></i></div>
                    <h3><?php echo $stats['prescriptions']; ?></h3>
                    <p>Prescriptions Written</p>
                    <div class="stat-detail"><i class="fas fa-flask"></i> <?php echo $stats['pending_lab_tests']; ?> Lab requests pending</div>
                </div>
            </div>
        </div>

        <!-- Today's Schedule -->
        <div class="section-card">
            <div class="section-header">
                <h3><i class="fas fa-calendar-alt"></i> Today's Schedule</h3>
                <a href="appointments.php" class="view-all">View All <i class="fas fa-arrow-right ms-1"></i></a>
            </div>
            <div class="section-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Time</th>
                                <th>Patient ID</th>
                                <th>Patient Name</th>
                                <th>Reason</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($today_appointments) > 0): ?>
                                <?php foreach ($today_appointments as $appointment): ?>
                                <tr>
                                    <td><strong><?php echo substr($appointment['appointment_time'], 0, 5); ?></strong></td>
                                    <td><?php echo $appointment['patient_num']; ?></td>
                                    <td><?php echo htmlspecialchars($appointment['patient_name']); ?></td>
                                    <td><?php echo htmlspecialchars(substr($appointment['reason'] ?? 'General Checkup', 0, 30)); ?></td>
                                    <td>
                                        <span class="badge-status badge-<?php echo $appointment['status']; ?>">
                                            <?php echo ucfirst($appointment['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($appointment['status'] == 'approved'): ?>
                                            <a href="clinical.php?patient_id=<?php echo $appointment['patient_id']; ?>&appointment_id=<?php echo $appointment['id']; ?>" class="btn btn-primary btn-sm">Start Examination</a>
                                            <a href="/hwc_managment_system/medical_records.php?patient_id=<?php echo $appointment['patient_id']; ?>" class="btn btn-primary btn-sm ms-1">View Records</a>
                                        <?php elseif ($appointment['status'] == 'pending'): ?>
                                            <button class="btn btn-success btn-sm" onclick="approveAppointment(<?php echo $appointment['id']; ?>)">Approve</button>
                                            <button class="btn btn-danger btn-sm" onclick="rejectAppointment(<?php echo $appointment['id']; ?>)">Reject</button>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4 text-muted">
                                        <i class="fas fa-calendar-times me-2"></i> No appointments scheduled for today
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Pending & Approved Appointments - Consolidated -->
        <div class="section-card">
            <div class="section-header">
                <h3><i class="fas fa-list-check"></i> All Appointments</h3>
                <a href="appointments.php" class="view-all">Manage All <i class="fas fa-arrow-right ms-1"></i></a>
            </div>
            <div class="section-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Patient</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $all_appointments = array_merge($pending_appointments, $approved_appointments);
                            if (count($all_appointments) > 0): 
                                usort($all_appointments, function($a, $b) {
                                    return strtotime($a['appointment_date'] . ' ' . $a['appointment_time']) - strtotime($b['appointment_date'] . ' ' . $b['appointment_time']);
                                });
                            ?>
                                <?php foreach (array_slice($all_appointments, 0, 10) as $appointment): ?>
                                <tr>
                                    <td><?php echo $appointment['appointment_date']; ?></td>
                                    <td><?php echo substr($appointment['appointment_time'], 0, 5); ?></td>
                                    <td><?php echo htmlspecialchars($appointment['patient_name']); ?></td>
                                    <td>
                                        <span class="badge-status badge-<?php echo $appointment['status']; ?>">
                                            <?php echo ucfirst($appointment['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($appointment['status'] == 'approved'): ?>
                                            <a href="clinical.php?patient_id=<?php echo $appointment['patient_id']; ?>&appointment_id=<?php echo $appointment['id']; ?>" class="btn btn-primary btn-sm">Start Examination</a>
                                            <a href="/hwc_managment_system/medical_records.php?patient_id=<?php echo $appointment['patient_id']; ?>" class="btn btn-primary btn-sm ms-1">View Records</a>
                                            <button class="btn btn-danger btn-sm ms-1" onclick="cancelAppointment(<?php echo $appointment['id']; ?>)">Cancel</button>
                                        <?php elseif ($appointment['status'] == 'pending'): ?>
                                            <button class="btn btn-success btn-sm" onclick="approveAppointment(<?php echo $appointment['id']; ?>)">Approve</button>
                                            <button class="btn btn-danger btn-sm" onclick="rejectAppointment(<?php echo $appointment['id']; ?>)">Reject</button>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">
                                        <i class="fas fa-calendar-times me-2"></i> No appointments
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Prescriptions & Lab Tests -->
        <div class="row">
            <div class="col-lg-6">
                <div class="section-card">
                    <div class="section-header">
                        <h3><i class="fas fa-prescription"></i> Recent Prescriptions</h3>
                        <a href="prescriptions.php" class="view-all">View All <i class="fas fa-arrow-right ms-1"></i></a>
                    </div>
                    <div class="section-body">
                        <div class="table-responsive">
                            <table class="table table-custom">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Patient</th>
                                        <th>Medication</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($recent_prescriptions) > 0): ?>
                                        <?php foreach ($recent_prescriptions as $prescription): ?>
                                        <tr>
                                            <td><?php echo date('M d, Y', strtotime($prescription['created_at'])); ?></td>
                                            <td><?php echo htmlspecialchars($prescription['patient_name']); ?></td>
                                            <td><?php echo htmlspecialchars(substr($prescription['medication'], 0, 30)); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="3" class="text-center py-4 text-muted">
                                                <i class="fas fa-prescription me-2"></i> No prescriptions yet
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
                        <h3><i class="fas fa-flask"></i> Lab Tests</h3>
                        <a href="lab_tests.php" class="view-all">Manage <i class="fas fa-arrow-right ms-1"></i></a>
                    </div>
                    <div class="section-body">
                        <div class="table-responsive">
                            <table class="table table-custom">
                                <thead>
                                    <tr>
                                        <th>Patient</th>
                                        <th>Test Name</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($pending_lab_requests) > 0): ?>
                                        <?php foreach ($pending_lab_requests as $test): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($test['patient_name']); ?></td>
                                            <td><?php echo htmlspecialchars($test['test_name']); ?></td>
                                            <td><span class="badge-status badge-pending">Pending</span></td>
                                            <td><a href="lab_tests.php?id=<?php echo $test['id']; ?>" class="btn btn-primary btn-sm">View</a></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4" class="text-center py-4 text-muted">
                                                <i class="fas fa-flask me-2"></i> No pending lab requests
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

        <!-- Lab Results -->
        <?php if (count($recent_lab_results) > 0): ?>
        <div class="section-card">
            <div class="section-header">
                <h3><i class="fas fa-chart-line"></i> Recent Lab Results</h3>
                <a href="lab_tests.php?status=completed" class="view-all">View All <i class="fas fa-arrow-right ms-1"></i></a>
            </div>
            <div class="section-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Patient</th>
                                <th>Test Name</th>
                                <th>Result</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_lab_results as $test): ?>
                            <tr>
                                <td><?php echo $test['test_date']; ?></td>
                                <td><?php echo htmlspecialchars($test['patient_name']); ?></td>
                                <td><?php echo htmlspecialchars($test['test_name']); ?></td>
                                <td><?php echo htmlspecialchars(substr($test['result'] ?? 'N/A', 0, 40)); ?></td>
                                <td>
                                    <button class="btn btn-primary btn-sm" onclick="viewResult(<?php echo htmlspecialchars(json_encode($test)); ?>)">
                                        View Details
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
                <h3><i class="fas fa-bolt"></i> Quick Actions</h3>
            </div>
            <div class="section-body">
                <div class="quick-actions">
                    <a href="clinical.php" class="action-btn">
                        <i class="fas fa-stethoscope"></i>
                        <span>New Examination</span>
                    </a>
                    <a href="prescriptions.php" class="action-btn">
                        <i class="fas fa-prescription"></i>
                        <span>Write Prescription</span>
                    </a>
                    <a href="lab_tests.php?action=request" class="action-btn">
                        <i class="fas fa-flask"></i>
                        <span>Request Lab Test</span>
                    </a>
                    <a href="/hwc_managment_system/medical_records.php" class="action-btn">
                        <i class="fas fa-folder-open"></i>
                        <span>Patient Records</span>
                    </a>
                    <a href="appointments.php" class="action-btn">
                        <i class="fas fa-calendar-alt"></i>
                        <span>Manage Appointments</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Cancel Appointment Modal -->
<div class="modal fade" id="cancelModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Cancel Appointment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="cancel_appointment">
                    <input type="hidden" name="appointment_id" id="cancel_appointment_id">
                    <div class="mb-3">
                        <label class="form-label">Reason for Cancellation</label>
                        <textarea name="cancellation_reason" class="form-control" rows="3" required placeholder="Please provide a reason for cancellation..."></textarea>
                    </div>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i> Are you sure you want to cancel this appointment?
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-danger">Confirm Cancellation</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Reject Appointment Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Reject Appointment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="reject_appointment">
                    <input type="hidden" name="appointment_id" id="reject_appointment_id">
                    <div class="mb-3">
                        <label class="form-label">Reason for Rejection</label>
                        <textarea name="rejection_reason" class="form-control" rows="3" required placeholder="Please provide a reason for rejecting this appointment..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-danger">Confirm Rejection</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Lab Result Modal -->
<div class="modal fade" id="labResultModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="labResultTitle">Lab Test Result</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <p><strong>Test Date:</strong> <span id="labTestDate">-</span></p>
                        <p><strong>Test Name:</strong> <span id="labTestName">-</span></p>
                        <p><strong>Patient:</strong> <span id="labPatientName">-</span></p>
                    </div>
                    <div class="col-md-6">
                        <p><strong>Result:</strong> <span id="labResultValue" style="font-size: 1.2rem; font-weight: bold; color: var(--primary);">-</span></p>
                        <p><strong>Normal Range:</strong> <span id="labNormalRange">-</span></p>
                    </div>
                </div>
                <div class="row mt-3">
                    <div class="col-12">
                        <p><strong>Notes:</strong></p>
                        <p id="labNotes" style="background: #f8f9fa; padding: 10px; border-radius: 8px; min-height: 80px;">-</p>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Search functionality - Same as index.php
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
        'appointment': { text: 'Manage patient appointments, approve or reject requests.', link: 'appointments.php' },
        'patient': { text: 'View and manage patient medical records and history.', link: '/hwc_managment_system/medical_records.php' },
        'prescription': { text: 'Write and manage prescriptions for your patients.', link: 'prescriptions.php' },
        'lab test': { text: 'Request and view laboratory test results.', link: 'lab_tests.php' },
        'clinical': { text: 'Record clinical examinations and patient diagnoses.', link: 'clinical.php' },
        'profile': { text: 'Update your profile and account settings.', link: 'profile.php' },
        'schedule': { text: 'View your daily schedule and upcoming appointments.', link: 'appointments.php' },
        'medical records': { text: 'Access complete patient medical history.', link: '/hwc_managment_system/medical_records.php' },
        'examination': { text: 'Conduct clinical examinations and record findings.', link: 'clinical.php' }
    };
    
    for (var key in contentData) {
        if (key.includes(query) || contentData[key].text.toLowerCase().includes(query)) {
            searchableContent.push('<a href="' + contentData[key].link + '" class="search-item" onclick="closeSearch()"><strong>' + key.toUpperCase() + ':</strong> ' + contentData[key].text + '</a>');
        }
    }

    if (searchableContent.length) {
        content.innerHTML = '<div class="mb-2 fw-bold border-bottom pb-2" style="color: #1E6A6F;"><i class="fas fa-search"></i> Search results for "' + query + '":</div>' + searchableContent.slice(0, 10).join('');
        container.style.display = 'block';
    } else {
        content.innerHTML = '<div class="text-center text-muted py-3">No results found for "' + query + '". Try: appointment, patient, prescription, lab test</div>';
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

function approveAppointment(appointmentId) {
    if (confirm('Are you sure you want to approve this appointment?')) {
        var form = document.createElement('form');
        form.method = 'POST';
        var actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'approve_appointment';
        var idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'appointment_id';
        idInput.value = appointmentId;
        form.appendChild(actionInput);
        form.appendChild(idInput);
        document.body.appendChild(form);
        form.submit();
    }
}

function rejectAppointment(appointmentId) {
    document.getElementById('reject_appointment_id').value = appointmentId;
    var modal = new bootstrap.Modal(document.getElementById('rejectModal'));
    modal.show();
}

function cancelAppointment(appointmentId) {
    document.getElementById('cancel_appointment_id').value = appointmentId;
    var modal = new bootstrap.Modal(document.getElementById('cancelModal'));
    modal.show();
}

function viewResult(testData) {
    try {
        var test = typeof testData === 'string' ? JSON.parse(testData) : testData;
        
        document.getElementById('labResultTitle').textContent = 'Lab Test: ' + (test.test_name || 'Test Result');
        document.getElementById('labTestDate').textContent = test.test_date || '-';
        document.getElementById('labTestName').textContent = test.test_name || '-';
        document.getElementById('labPatientName').textContent = test.patient_name || '-';
        document.getElementById('labResultValue').textContent = test.result || 'N/A';
        document.getElementById('labNormalRange').textContent = test.normal_range || 'Not specified';
        document.getElementById('labNotes').textContent = test.result_notes || test.notes || 'No additional notes';
        
        var modal = new bootstrap.Modal(document.getElementById('labResultModal'));
        modal.show();
    } catch(e) {
        alert('Error displaying lab result: ' + e.message);
    }
}
</script>
</body>
</html>