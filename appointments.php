<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
require_once 'email_service.php';
Auth::requireLogin();

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();
$emailService = new EmailService();

$message = '';
$error = '';

// Get patient ID for students
$patient_id = null;
if ($userInfo['type'] == 'student') {
    $query = "SELECT p.id FROM patients p JOIN users u ON p.user_id = u.id WHERE u.id = :user_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':user_id', $userInfo['id']);
    $stmt->execute();
    $patient = $stmt->fetch(PDO::FETCH_ASSOC);
    $patient_id = $patient ? $patient['id'] : null;
}

// Get doctor ID for doctors
$doctor_id = null;
if ($userInfo['type'] == 'doctor') {
    $doctor_id = $userInfo['id'];
}

// Handle actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create':
                if ($userInfo['type'] == 'student' && $patient_id) {
                    // Check for duplicate appointment
                    $check = "SELECT id FROM appointment_records 
                              WHERE patient_id = :patient_id 
                              AND doctor_id = :doctor_id 
                              AND appointment_date = :appointment_date 
                              AND status NOT IN ('cancelled', 'rejected')";
                    $check_stmt = $db->prepare($check);
                    $check_stmt->bindParam(':patient_id', $patient_id);
                    $check_stmt->bindParam(':doctor_id', $_POST['doctor_id']);
                    $check_stmt->bindParam(':appointment_date', $_POST['appointment_date']);
                    $check_stmt->execute();
                    
                    if ($check_stmt->rowCount() > 0) {
                        $error = "You already have an appointment with this doctor on the selected date.";
                    } else {
                        $query = "INSERT INTO appointment_records (patient_id, doctor_id, appointment_date, appointment_time, reason, status) 
                                  VALUES (:patient_id, :doctor_id, :appointment_date, :appointment_time, :reason, 'pending')";
                        $stmt = $db->prepare($query);
                        $stmt->bindParam(':patient_id', $patient_id);
                        $stmt->bindParam(':doctor_id', $_POST['doctor_id']);
                        $stmt->bindParam(':appointment_date', $_POST['appointment_date']);
                        $stmt->bindParam(':appointment_time', $_POST['appointment_time']);
                        $stmt->bindParam(':reason', $_POST['reason']);
                        
                        if ($stmt->execute()) {
                            $message = "Appointment request submitted successfully!";

                            // Send email notification to doctor
                            $doctorQuery = "SELECT u.name, u.email FROM users u WHERE u.id = :doctor_id";
                            $doctorStmt = $db->prepare($doctorQuery);
                            $doctorStmt->bindParam(':doctor_id', $_POST['doctor_id']);
                            $doctorStmt->execute();
                            $doctorData = $doctorStmt->fetch(PDO::FETCH_ASSOC);

                            if ($doctorData) {
                                $subject = "New Appointment Request - AUW Health & Wellness Center";
                                $emailMessage = "<p>You have received a new appointment request from a student.</p>
                                                <p><strong>Student:</strong> {$userInfo['name']}</p>
                                                <p><strong>Date:</strong> {$_POST['appointment_date']}</p>
                                                <p><strong>Time:</strong> " . date('h:i A', strtotime($_POST['appointment_time'])) . "</p>
                                                <p><strong>Reason:</strong> " . htmlspecialchars($_POST['reason']) . "</p>
                                                <p>Please log in to your dashboard to approve or reject this appointment.</p>
                                                <p><a href='http://localhost/hwc_managment_system/doctor_dashboard.php' class='btn'>View Dashboard</a></p>";
                                $emailService->sendAppointmentNotification($doctorData['email'], $doctorData['name'], $subject, $emailMessage);
                            }
                        } else {
                            $error = "Error creating appointment.";
                        }
                    }
                }
                break;
                
            case 'update_status':
                $query = "UPDATE appointment_records SET status = :status, approved_by = :approved_by, 
                          rejection_reason = :rejection_reason WHERE id = :id AND doctor_id = :doctor_id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':status', $_POST['status']);
                $stmt->bindParam(':approved_by', $userInfo['id']);
                $rejection_reason = isset($_POST['rejection_reason']) ? $_POST['rejection_reason'] : null;
                $stmt->bindParam(':rejection_reason', $rejection_reason);
                $stmt->bindParam(':id', $_POST['appointment_id']);
                $stmt->bindParam(':doctor_id', $doctor_id);
                
                if ($stmt->execute()) {
                    $status_text = $_POST['status'] == 'approved' ? 'approved' : 'rejected';
                    $message = "Appointment $status_text successfully!";
                } else {
                    $error = "Error updating appointment status.";
                }
                break;
                
            case 'complete':
                $query = "UPDATE appointment_records SET status = 'completed' WHERE id = :id AND doctor_id = :doctor_id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':id', $_POST['appointment_id']);
                $stmt->bindParam(':doctor_id', $doctor_id);
                
                if ($stmt->execute()) {
                    $message = "Appointment marked as completed!";
                } else {
                    $error = "Error updating appointment.";
                }
                break;
                
            case 'cancel':
                $query = "UPDATE appointment_records SET status = 'cancelled', cancellation_reason = :reason, 
                          cancelled_by = :cancelled_by WHERE id = :id";
                
                // Students can only cancel their own appointments
                if ($userInfo['type'] == 'student') {
                    $query .= " AND patient_id = :patient_id";
                }
                // Doctors can cancel appointments assigned to them
                elseif ($userInfo['type'] == 'doctor') {
                    $query .= " AND doctor_id = :doctor_id";
                }
                
                $stmt = $db->prepare($query);
                $stmt->bindParam(':reason', $_POST['cancellation_reason']);
                $stmt->bindParam(':cancelled_by', $userInfo['id']);
                $stmt->bindParam(':id', $_POST['appointment_id']);
                
                if ($userInfo['type'] == 'student') {
                    $stmt->bindParam(':patient_id', $patient_id);
                } elseif ($userInfo['type'] == 'doctor') {
                    $stmt->bindParam(':doctor_id', $doctor_id);
                }
                
                if ($stmt->execute()) {
                    $message = "Appointment cancelled successfully!";
                } else {
                    $error = "Error cancelling appointment.";
                }
                break;
        }
    }
}

// Get appointments based on role
$appointments = [];
if ($userInfo['type'] == 'student' && $patient_id) {
    $query = "SELECT a.*, u.name as doctor_name, u.id as doctor_user_id 
              FROM appointment_records a
              LEFT JOIN users u ON a.doctor_id = u.id
              WHERE a.patient_id = :patient_id
              ORDER BY a.appointment_date DESC, a.appointment_time DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($userInfo['type'] == 'doctor') {
    $query = "SELECT a.*, u.name as patient_name, p.patient_id as patient_medical_id 
              FROM appointment_records a
              JOIN patients p ON a.patient_id = p.id
              JOIN users u ON p.user_id = u.id
              WHERE a.doctor_id = :doctor_id
              ORDER BY a.appointment_date DESC, a.appointment_time DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':doctor_id', $doctor_id);
    $stmt->execute();
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($userInfo['type'] == 'nurse' || $userInfo['type'] == 'admin') {
    $query = "SELECT a.*, u1.name as patient_name, u2.name as doctor_name, p.patient_id as patient_medical_id 
              FROM appointment_records a
              JOIN patients p ON a.patient_id = p.id
              JOIN users u1 ON p.user_id = u1.id
              LEFT JOIN users u2 ON a.doctor_id = u2.id
              ORDER BY a.appointment_date DESC, a.appointment_time DESC";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get upcoming appointments for student
$upcoming_appointments = [];
if ($userInfo['type'] == 'student' && $patient_id) {
    $query = "SELECT a.*, u.name as doctor_name 
              FROM appointment_records a
              LEFT JOIN users u ON a.doctor_id = u.id
              WHERE a.patient_id = :patient_id 
              AND a.appointment_date >= CURDATE() 
              AND a.status IN ('approved', 'pending')
              ORDER BY a.appointment_date ASC, a.appointment_time ASC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $upcoming_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get doctors for dropdown
$doctors = [];
$query = "SELECT id, name FROM users WHERE role = 'doctor' AND status = 'active'";
$stmt = $db->prepare($query);
$stmt->execute();
$doctors = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Appointments - AUW Health & Wellness Center</title>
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
    color: #1E6A6F;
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

.btn-success {
    background: var(--success);
    border: none;
    padding: 5px 15px;
    border-radius: 20px;
    color: white;
    font-size: 0.8rem;
}

.btn-danger {
    background: var(--danger);
    border: none;
    padding: 5px 15px;
    border-radius: 20px;
    color: white;
    font-size: 0.8rem;
}

.btn-info {
    background: var(--info);
    border: none;
    padding: 5px 15px;
    border-radius: 20px;
    color: white;
    font-size: 0.8rem;
}

.btn-sm {
    padding: 4px 12px;
    font-size: 0.75rem;
}

.form-control, .form-select {
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 10px 15px;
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
.badge-rejected { background: #f8d7da; color: #721c24; }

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

.upcoming-card {
    background: var(--light-gray);
    border-radius: 16px;
    padding: 20px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
}

.upcoming-card:hover {
    transform: translateX(5px);
    background: rgba(30, 106, 111, 0.05);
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
                <a href="<?php echo $userInfo['type']; ?>_dashboard.php" class="dashboard-btn">Dashboard</a>
                <div class="user-menu" onclick="window.location.href='profile.php'">
                    <i class="fas fa-user-circle"></i>
                    <span><?php echo htmlspecialchars($userInfo['name']); ?></span>
                    <i class="fas fa-chevron-down"></i>
                </div>
            </div>
        </div>
    </div>
</nav>

<div id="search-results" style="display:none; position: fixed; top: 85px; right: 20px; width: 350px; z-index: 999; background: #FFFFFF; border-radius: 20px; box-shadow: 0 10px 40px rgba(0,0,0,0.15); border: 1px solid #E9ECEF; overflow: hidden;">
    <div class="p-3" id="search-results-content"></div>
</div>

<main>
    <div class="container">
        <div class="welcome-banner">
            <h1>Appointment Management</h1>
            <p>Schedule and manage your medical appointments</p>
        </div>

        <?php if ($message): ?>
        <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="message error"><?php echo $error; ?></div>
        <?php endif; ?>

        <?php if ($userInfo['type'] == 'student'): ?>
        <div class="mb-3">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newAppointmentModal">
                <i class="fas fa-plus"></i> Book New Appointment
            </button>
        </div>
        <?php endif; ?>

        <!-- Upcoming Appointments (for students) -->
        <?php if ($userInfo['type'] == 'student' && count($upcoming_appointments) > 0): ?>
        <div class="card mb-4">
            <div class="card-header">
                <i class="fas fa-calendar-alt"></i> Upcoming Appointments
            </div>
            <div class="card-body">
                <?php foreach ($upcoming_appointments as $appt): ?>
                <div class="upcoming-card">
                    <div class="row align-items-center">
                        <div class="col-md-3">
                            <strong><i class="fas fa-calendar-day"></i> <?php echo $appt['appointment_date']; ?></strong><br>
                            <small><i class="fas fa-clock"></i> <?php echo substr($appt['appointment_time'], 0, 5); ?></small>
                        </div>
                        <div class="col-md-4">
                            <i class="fas fa-user-md"></i> Dr. <?php echo htmlspecialchars($appt['doctor_name']); ?>
                        </div>
                        <div class="col-md-3">
                            <span class="badge-status badge-<?php echo $appt['status']; ?>">
                                <?php echo ucfirst($appt['status']); ?>
                            </span>
                        </div>
                        <div class="col-md-2 text-end">
                            <?php if ($appt['status'] == 'approved'): ?>
                                <a href="clinical.php?appointment_id=<?php echo $appt['id']; ?>" class="btn btn-primary btn-sm">Join</a>
                                <button class="btn btn-danger btn-sm mt-1" onclick="openCancelModal(<?php echo $appt['id']; ?>)">Cancel</button>
                            <?php elseif ($appt['status'] == 'pending'): ?>
                                <button class="btn btn-danger btn-sm" onclick="openCancelModal(<?php echo $appt['id']; ?>)">Cancel Request</button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($appt['reason']): ?>
                    <div class="mt-2 small text-muted">
                        <i class="fas fa-comment"></i> <?php echo htmlspecialchars($appt['reason']); ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- All Appointments -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-calendar-alt"></i> All Appointments
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Time</th>
                                <th><?php echo ($userInfo['type'] == 'student') ? 'Doctor' : 'Patient'; ?></th>
                                <th>Reason</th>
                                <th>Status</th>
                                <?php if ($userInfo['type'] == 'doctor' || $userInfo['type'] == 'admin'): ?>
                                <th>Action</th>
                                <?php elseif ($userInfo['type'] == 'student'): ?>
                                <th>Action</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($appointments) > 0): ?>
                                <?php foreach ($appointments as $appointment): ?>
                                <tr>
                                    <td><?php echo $appointment['appointment_date']; ?></td>
                                    <td><?php echo substr($appointment['appointment_time'], 0, 5); ?></td>
                                    <td>
                                        <?php if ($userInfo['type'] == 'student'): ?>
                                            Dr. <?php echo htmlspecialchars($appointment['doctor_name'] ?? 'Not Assigned'); ?>
                                        <?php else: ?>
                                            <?php echo htmlspecialchars($appointment['patient_name']); ?>
                                            <small class="text-muted d-block">(<?php echo $appointment['patient_medical_id']; ?>)</small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars(substr($appointment['reason'] ?? 'General Checkup', 0, 30)); ?></td>
                                    <td>
                                        <span class="badge-status badge-<?php echo $appointment['status']; ?>">
                                            <?php echo ucfirst($appointment['status']); ?>
                                        </span>
                                        <?php if ($appointment['cancellation_reason']): ?>
                                        <br><small class="text-muted" title="<?php echo htmlspecialchars($appointment['cancellation_reason']); ?>">
                                            <i class="fas fa-info-circle"></i> Cancelled
                                        </small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($userInfo['type'] == 'doctor' && $appointment['status'] == 'pending'): ?>
                                            <button class="btn btn-success btn-sm" onclick="approveAppointment(<?php echo $appointment['id']; ?>)">Approve</button>
                                            <button class="btn btn-danger btn-sm" onclick="rejectAppointment(<?php echo $appointment['id']; ?>)">Reject</button>
                                        <?php elseif ($userInfo['type'] == 'doctor' && $appointment['status'] == 'approved'): ?>
                                            <form method="POST" style="display:inline;">
                                                <input type="hidden" name="action" value="complete">
                                                <input type="hidden" name="appointment_id" value="<?php echo $appointment['id']; ?>">
                                                <button type="submit" class="btn btn-info btn-sm">Complete</button>
                                            </form>
                                            <button class="btn btn-danger btn-sm" onclick="openCancelModal(<?php echo $appointment['id']; ?>)">Cancel</button>
                                        <?php elseif ($userInfo['type'] == 'doctor' && $appointment['status'] == 'completed'): ?>
                                            <span class="text-success"><i class="fas fa-check-circle"></i> Done</span>
                                        <?php elseif ($userInfo['type'] == 'student' && in_array($appointment['status'], ['pending', 'approved'])): ?>
                                            <button class="btn btn-danger btn-sm" onclick="openCancelModal(<?php echo $appointment['id']; ?>)">
                                                <?php echo $appointment['status'] == 'pending' ? 'Cancel Request' : 'Cancel'; ?>
                                            </button>
                                        <?php elseif ($userInfo['type'] == 'admin' && $appointment['status'] == 'pending'): ?>
                                            <span class="text-muted">Awaiting doctor approval</span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4 text-muted">
                                        <i class="fas fa-calendar-times me-2"></i> No appointments found
                                        <?php if ($userInfo['type'] == 'student'): ?>
                                        <div class="mt-2">
                                            <a href="#" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#newAppointmentModal">Book your first appointment</a>
                                        </div>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- New Appointment Modal -->
<div class="modal fade" id="newAppointmentModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Book New Appointment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="create">
                    <div class="mb-3">
                        <label class="form-label">Select Doctor</label>
                        <select name="doctor_id" class="form-select" required>
                            <option value="">Choose Doctor</option>
                            <?php foreach ($doctors as $doctor): ?>
                            <option value="<?php echo $doctor['id']; ?>">Dr. <?php echo htmlspecialchars($doctor['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Date</label>
                                <input type="date" name="appointment_date" class="form-control" required min="<?php echo date('Y-m-d'); ?>">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label">Time</label>
                                <input type="time" name="appointment_time" class="form-control" required>
                                <small class="text-muted">Available hours: 9:00 AM - 5:00 PM</small>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reason for Visit</label>
                        <textarea name="reason" class="form-control" rows="3" placeholder="Describe your symptoms or reason for appointment..."></textarea>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i> Your appointment request will be reviewed by the doctor. You will be notified once approved.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Submit Request</button>
                </div>
            </form>
        </div>
    </div>
</div>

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
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="appointment_id" id="cancel_appointment_id">
                    <div class="mb-3">
                        <label class="form-label">Reason for Cancellation</label>
                        <textarea name="cancellation_reason" class="form-control" rows="3" required placeholder="Please provide a reason for cancellation..."></textarea>
                    </div>
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i> Are you sure you want to cancel this appointment? This action cannot be undone.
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

<!-- Reject Appointment Modal (for doctors) -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Reject Appointment</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="appointment_id" id="reject_appointment_id">
                    <input type="hidden" name="status" value="rejected">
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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function openCancelModal(appointmentId) {
    document.getElementById('cancel_appointment_id').value = appointmentId;
    var modal = new bootstrap.Modal(document.getElementById('cancelModal'));
    modal.show();
}

function approveAppointment(appointmentId) {
    if (confirm('Are you sure you want to approve this appointment?')) {
        var form = document.createElement('form');
        form.method = 'POST';
        var actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'update_status';
        var idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'appointment_id';
        idInput.value = appointmentId;
        var statusInput = document.createElement('input');
        statusInput.type = 'hidden';
        statusInput.name = 'status';
        statusInput.value = 'approved';
        form.appendChild(actionInput);
        form.appendChild(idInput);
        form.appendChild(statusInput);
        document.body.appendChild(form);
        form.submit();
    }
}

function rejectAppointment(appointmentId) {
    document.getElementById('reject_appointment_id').value = appointmentId;
    var modal = new bootstrap.Modal(document.getElementById('rejectModal'));
    modal.show();
}

document.getElementById('site-search').addEventListener('keyup', function() {
    var query = this.value.trim().toLowerCase();
    performSearch(query);
});

let searchTimeout;
function performSearch(query) {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(function() {
        displaySearchResults(query);
        filterAppointmentRows(query);
    }, 200);
}

function filterAppointmentRows(query) {
    var rows = document.querySelectorAll('.table-custom tbody tr');
    if (!rows) return;
    if (query && query.length > 0) {
        rows.forEach(function(row) {
            var text = row.textContent.toLowerCase();
            row.style.display = text.includes(query) ? '' : 'none';
        });
    } else {
        rows.forEach(function(row) {
            row.style.display = '';
        });
    }
}

function displaySearchResults(query) {
    var container = document.getElementById('search-results');
    var content = document.getElementById('search-results-content');
    if (!container || !content) return;

    var results = [];
    var contentData = {
        'appointment': { text: 'Book appointments with our qualified doctors. Schedule your visit online.', link: 'appointments.php' },
        'doctor': { text: 'Search for doctors assigned to your appointment requests and schedule slots.', link: 'appointments.php' },
        'status': { text: 'Check status and manage pending/approved/rejected appointments.', link: 'appointments.php' },
        'cancel': { text: 'Cancel an appointment or request rescheduling with the healthcare team.', link: 'appointments.php' }
    };

    if (!query) {
        container.style.display = 'none';
        content.innerHTML = '';
        return;
    }

    for (var key in contentData) {
        if (key.includes(query) || contentData[key].text.toLowerCase().includes(query)) {
            results.push('<a href="' + contentData[key].link + '" class="search-item" onclick="closeSearch()"><strong style="color: #1E6A6F;">' + key.toUpperCase() + ':</strong> ' + contentData[key].text + '</a>');
        }
    }

    if (results.length) {
        content.innerHTML = '<div class="mb-2 fw-bold border-bottom pb-2" style="color: #1E6A6F;"><i class="fas fa-search"></i> Search results for "' + query + '":</div>' + results.slice(0, 10).join('');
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
</script>
</body>
</html>