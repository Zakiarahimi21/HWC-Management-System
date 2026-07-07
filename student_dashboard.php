<?php
header('Content-Type: text/html; charset=utf-8');
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();
Auth::requireRole('student');

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

$message = '';
$error = '';

// Handle actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'cancel_appointment':
                $appointment_id = intval($_POST['appointment_id']);
                $cancellation_reason = $_POST['cancellation_reason'];
                $pid = intval($_POST['patient_id']);
                $query = "UPDATE appointment_records SET status='cancelled', cancellation_reason=:reason, cancelled_by=:uid WHERE id=:id AND patient_id=:pid";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':reason', $cancellation_reason);
                $stmt->bindParam(':uid', $userInfo['id']);
                $stmt->bindParam(':id', $appointment_id);
                $stmt->bindParam(':pid', $pid);
                $message = $stmt->execute() ? "Appointment cancelled successfully!" : "Error cancelling appointment.";
                break;

            case 'request_pads':
                $patient_id_post = intval($_POST['patient_id']);
                $quantity = intval($_POST['quantity']);
                $month = date('F Y');
                $check = $db->prepare("SELECT id FROM pad_distribution_records WHERE patient_id=:pid AND month=:month");
                $check->bindParam(':pid', $patient_id_post);
                $check->bindParam(':month', $month);
                $check->execute();
                if ($check->rowCount() > 0) {
                    $error = "You have already received pads for this month.";
                } else {
                    $stmt = $db->prepare("INSERT INTO pad_distribution_records (patient_id,month,quantity,distribution_date,notes) VALUES (:pid,:month,:qty,CURDATE(),:notes)");
                    $stmt->bindParam(':pid', $patient_id_post);
                    $stmt->bindParam(':month', $month);
                    $stmt->bindParam(':qty', $quantity);
                    $stmt->bindParam(':notes', $_POST['notes']);
                    if ($stmt->execute()) {
                        $inv = $db->prepare("UPDATE inventory_records SET quantity=quantity-:qty WHERE item_name LIKE '%Sanitary Pads%' LIMIT 1");
                        $inv->bindParam(':qty', $quantity);
                        $inv->execute();
                        $message = "Pad request submitted! Collect from health center.";
                    } else { $error = "Error submitting pad request."; }
                }
                break;

            case 'request_medical_report':
                $desc = "Medical Report Request - Patient ID: {$_POST['patient_id']}, Type: {$_POST['report_type']}, Reason: {$_POST['report_reason']}";
                $stmt = $db->prepare("INSERT INTO admin_records (admin_id,record_type,description,record_date) VALUES (NULL,'contact',:desc,CURDATE())");
                $stmt->bindParam(':desc', $desc);
                $message = $stmt->execute() ? "Medical report request submitted! Processing within 2-3 business days." : "Error submitting request.";
                break;
        }
    }
}

// ======= FIX: Get student and patient records - create if missing =======
$query = "SELECT s.id as student_db_id, s.student_id, s.blood_group, p.id as patient_id, p.patient_id as medical_id
          FROM students s
          JOIN users u ON s.user_id = u.id
          LEFT JOIN patients p ON p.user_id = u.id
          WHERE s.user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $userInfo['id']);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);

// If no student record, auto-create it
if (!$student) {
    $new_id = 'STU' . date('Y') . str_pad($userInfo['id'], 4, '0', STR_PAD_LEFT);
    // Create students record
    $ins = $db->prepare("INSERT IGNORE INTO students (user_id, student_id, created_at) VALUES (:uid, :sid, NOW())");
    $ins->bindParam(':uid', $userInfo['id']);
    $ins->bindParam(':sid', $new_id);
    $ins->execute();
    // Create patients record
    $inp = $db->prepare("INSERT IGNORE INTO patients (user_id, patient_id, created_at) VALUES (:uid, :pid, NOW())");
    $inp->bindParam(':uid', $userInfo['id']);
    $inp->bindParam(':pid', $new_id);
    $inp->execute();
    // Re-fetch
    $stmt = $db->prepare($query);
    $stmt->bindParam(':user_id', $userInfo['id']);
    $stmt->execute();
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$student) {
    // Last resort fallback
    die("<div style='font-family:Inter,sans-serif;padding:40px;text-align:center;'><h2>Account Setup Issue</h2><p>Your student account records could not be created automatically. Please contact the Health Center administrator to complete your account setup.</p><a href='login.php?logout=1'>Logout</a></div>");
}

$student_id   = $student['student_id'];
$patient_id   = $student['patient_id']; // numeric DB id

// Dashboard Statistics
$stats = [];
if ($patient_id) {
    $s = $db->prepare("SELECT COUNT(*) as total, SUM(status='pending') as pending, SUM(status='approved') as approved, SUM(status='completed') as completed, SUM(status='cancelled') as cancelled FROM appointment_records WHERE patient_id=:pid");
    $s->bindParam(':pid', $patient_id); $s->execute();
    $stats['appointments'] = $s->fetch(PDO::FETCH_ASSOC);

    $s = $db->prepare("SELECT COUNT(*) as count FROM prescription_records WHERE patient_id=:pid");
    $s->bindParam(':pid', $patient_id); $s->execute();
    $stats['prescriptions'] = $s->fetch(PDO::FETCH_ASSOC)['count'];

    $s = $db->prepare("SELECT COUNT(*) as total, SUM(status='pending') as pending, SUM(status='completed') as completed FROM lab_records WHERE patient_id=:pid");
    $s->bindParam(':pid', $patient_id); $s->execute();
    $stats['lab_tests'] = $s->fetch(PDO::FETCH_ASSOC);

    $s = $db->prepare("SELECT SUM(quantity) as total_pads, COUNT(*) as distributions FROM pad_distribution_records WHERE patient_id=:pid");
    $s->bindParam(':pid', $patient_id); $s->execute();
    $stats['pads'] = $s->fetch(PDO::FETCH_ASSOC);
} else {
    $stats['appointments'] = ['total'=>0,'pending'=>0,'approved'=>0,'completed'=>0,'cancelled'=>0];
    $stats['prescriptions'] = 0;
    $stats['lab_tests'] = ['total'=>0,'pending'=>0,'completed'=>0];
    $stats['pads'] = ['total_pads'=>0,'distributions'=>0];
}

$current_month = date('F Y');
$has_pads_this_month = false;
if ($patient_id) {
    $s = $db->prepare("SELECT id FROM pad_distribution_records WHERE patient_id=:pid AND month=:month");
    $s->bindParam(':pid', $patient_id); $s->bindParam(':month', $current_month); $s->execute();
    $has_pads_this_month = $s->rowCount() > 0;
}

// Upcoming Appointments
$upcoming_appointments = [];
$recent_appointments = [];
$recent_prescriptions = [];
$completed_tests = [];
$pending_tests = [];
$examinations = [];

if ($patient_id) {
    $s = $db->prepare("SELECT a.*, u.name as doctor_name FROM appointment_records a LEFT JOIN users u ON a.doctor_id=u.id WHERE a.patient_id=:pid AND a.appointment_date>=CURDATE() AND a.status IN ('approved','pending') ORDER BY a.appointment_date ASC, a.appointment_time ASC");
    $s->bindParam(':pid', $patient_id); $s->execute();
    $upcoming_appointments = $s->fetchAll(PDO::FETCH_ASSOC);

    $s = $db->prepare("SELECT a.*, u.name as doctor_name FROM appointment_records a LEFT JOIN users u ON a.doctor_id=u.id WHERE a.patient_id=:pid ORDER BY a.appointment_date DESC, a.appointment_time DESC LIMIT 10");
    $s->bindParam(':pid', $patient_id); $s->execute();
    $recent_appointments = $s->fetchAll(PDO::FETCH_ASSOC);

    $s = $db->prepare("SELECT p.*, u.name as doctor_name FROM prescription_records p LEFT JOIN users u ON p.doctor_id=u.id WHERE p.patient_id=:pid ORDER BY p.created_at DESC LIMIT 5");
    $s->bindParam(':pid', $patient_id); $s->execute();
    $recent_prescriptions = $s->fetchAll(PDO::FETCH_ASSOC);

    $s = $db->prepare("SELECT * FROM lab_records WHERE patient_id=:pid AND status='completed' ORDER BY test_date DESC LIMIT 5");
    $s->bindParam(':pid', $patient_id); $s->execute();
    $completed_tests = $s->fetchAll(PDO::FETCH_ASSOC);

    $s = $db->prepare("SELECT * FROM lab_records WHERE patient_id=:pid AND status='pending' ORDER BY test_date ASC");
    $s->bindParam(':pid', $patient_id); $s->execute();
    $pending_tests = $s->fetchAll(PDO::FETCH_ASSOC);

    $s = $db->prepare("SELECT ce.*, u.name as doctor_name FROM clinical_examinations ce LEFT JOIN users u ON ce.doctor_id=u.id WHERE ce.patient_id=:pid ORDER BY ce.examination_date DESC LIMIT 5");
    $s->bindParam(':pid', $patient_id); $s->execute();
    $examinations = $s->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Student Dashboard - AUW Health & Wellness Center</title>
<link rel="icon" href="images/icon.png" type="image/png">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
:root{--primary-dark:#0B3B3F;--primary:#1E6A6F;--primary-light:#2E8B8F;--accent:#4ECDC4;--white:#FFFFFF;--light-gray:#F8F9FA;--text-dark:#2C3E50;--text-light:#6c757d;--border-color:#E9ECEF;--success:#28a745;--warning:#ffc107;--danger:#dc3545;--info:#17a2b8}
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Inter','Segoe UI',sans-serif;color:var(--text-dark);background:linear-gradient(135deg,#f0f7fa 0%,#e2eff4 100%);min-height:100vh}
.navbar{background:var(--white);box-shadow:0 2px 15px rgba(0,0,0,0.05);padding:.8rem 2rem;position:fixed;top:0;width:100%;z-index:1000}
.navbar .container{padding:0;margin:0;width:100%;max-width:100%;display:flex;align-items:center;justify-content:space-between}
.navbar-brand img{height:45px;width:auto}
.nav-right{display:flex;align-items:center;gap:15px}
.search-bar{width:240px}
.search-bar .input-group{background:var(--white);border-radius:50px;border:1px solid var(--border-color)}
.search-bar .input-group-text{background:transparent;border:none;color:var(--primary)}
.search-bar .form-control{border:none;background:transparent}
.home-btn{background:transparent;color:var(--text-dark)!important;padding:8px 20px!important;border-radius:8px;font-weight:600;text-decoration:none}
.home-btn:hover{color:var(--primary)!important;background:rgba(30,106,111,0.05)}
.user-menu{display:flex;align-items:center;gap:10px;padding:8px 15px;background:var(--light-gray);border-radius:50px;cursor:pointer}
main{margin-top:85px;padding:20px 40px}
.welcome-banner{background:linear-gradient(135deg,var(--primary-dark) 0%,var(--primary) 100%);border-radius:24px;padding:30px 40px;margin-bottom:30px;color:var(--white);position:relative;overflow:hidden}
.welcome-banner::before{content:'';position:absolute;top:-50%;right:-20%;width:300px;height:300px;background:rgba(255,255,255,0.05);border-radius:50%}
.welcome-banner h1{font-size:1.8rem;font-weight:700;margin-bottom:8px;font-family:'Poppins',sans-serif}
.welcome-banner p{opacity:.9;margin-bottom:0}
.student-id{position:absolute;bottom:20px;right:40px;background:rgba(255,255,255,0.15);padding:6px 15px;border-radius:50px;font-size:.85rem}
.stat-card{background:var(--white);border-radius:20px;padding:20px;transition:all .3s ease;box-shadow:0 5px 15px rgba(0,0,0,0.05);height:100%;border-bottom:3px solid var(--primary)}
.stat-card:hover{transform:translateY(-5px);box-shadow:0 10px 25px rgba(0,0,0,0.1)}
.stat-icon{width:50px;height:50px;background:rgba(30,106,111,0.1);border-radius:15px;display:flex;align-items:center;justify-content:center;margin-bottom:15px}
.stat-icon i{font-size:1.5rem;color:var(--primary)}
.stat-card h3{font-size:2rem;font-weight:700;margin-bottom:5px;color:var(--primary-dark)}
.stat-card p{color:var(--text-light);font-size:.85rem;margin-bottom:10px}
.stat-detail{font-size:.75rem;color:var(--text-light);margin-top:10px;padding-top:10px;border-top:1px solid var(--border-color)}
.section-card{background:var(--white);border-radius:20px;box-shadow:0 5px 15px rgba(0,0,0,0.05);overflow:hidden;margin-bottom:30px}
.section-header{padding:20px 25px;background:var(--light-gray);border-bottom:1px solid var(--border-color);display:flex;justify-content:space-between;align-items:center}
.section-header h3{font-size:1.2rem;font-weight:700;margin:0;color:var(--primary-dark)}
.section-header i{color:var(--primary);margin-right:8px}
.view-all{color:var(--primary);text-decoration:none;font-size:.85rem;font-weight:500}
.view-all:hover{text-decoration:underline}
.section-body{padding:20px 25px}
.table-custom{margin:0}
.table-custom th{border-top:none;font-weight:600;font-size:.85rem;color:var(--text-light);padding:12px 8px}
.table-custom td{padding:12px 8px;vertical-align:middle;font-size:.9rem}
.badge-status{padding:4px 10px;border-radius:50px;font-size:.7rem;font-weight:600}
.badge-pending{background:#fff3cd;color:#856404}
.badge-approved{background:#d4edda;color:#155724}
.badge-completed{background:#d1ecf1;color:#0c5460}
.badge-cancelled{background:#f8d7da;color:#721c24}
.badge-rejected{background:#f8d7da;color:#721c24}
.quick-actions{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:15px;margin-top:15px}
.action-btn{background:var(--light-gray);border:none;padding:15px;border-radius:15px;text-align:center;transition:all .3s ease;text-decoration:none;display:block;cursor:pointer;width:100%}
.action-btn:hover{background:rgba(30,106,111,0.1);transform:translateY(-3px)}
.action-btn i{font-size:1.5rem;color:var(--primary);margin-bottom:8px;display:block}
.action-btn span{font-size:.85rem;font-weight:500;color:var(--text-dark)}
.message{padding:12px 16px;border-radius:12px;margin-bottom:20px}
.message.success{background:#d4edda;color:#155724;border-left:3px solid var(--success)}
.message.error{background:#f8d7da;color:#721c24;border-left:3px solid var(--danger)}
.modal-content{border-radius:20px}
.modal-header{background:linear-gradient(135deg,var(--primary-dark) 0%,var(--primary) 100%);color:var(--white);border-radius:20px 20px 0 0}
.modal-header .btn-close{filter:brightness(0) invert(1)}
.btn-sm{padding:5px 12px;border-radius:20px;font-size:.75rem}
.btn-danger{background:var(--danger);border:none;color:white}
.btn-danger:hover{background:#c82333;color:white}
.btn-primary{background:var(--primary);border:none;color:white}
.btn-primary:hover{background:var(--primary-dark);color:white}
.lab-result-detail{background:var(--light-gray);border-radius:12px;padding:15px;margin-top:10px}
#search-results{position:fixed;top:85px;right:20px;width:350px;z-index:999;background:var(--white);border-radius:20px;box-shadow:0 10px 40px rgba(0,0,0,0.15);border:1px solid var(--border-color);overflow:hidden}
.search-item{padding:12px 18px;cursor:pointer;border-bottom:1px solid var(--border-color);transition:all .3s ease;text-decoration:none;display:block;color:var(--text-dark)!important}
.search-item:hover{background:rgba(30,106,111,0.05)}
.search-item strong{color:var(--primary)!important;font-weight:600;font-size:.85rem}
#search-results-content{max-height:400px;overflow-y:auto}
@media(max-width:768px){main{padding:20px;margin-top:120px}.welcome-banner{padding:25px}.student-id{position:static;margin-top:15px;display:inline-block}.quick-actions{grid-template-columns:repeat(2,1fr)}}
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
                        <input id="site-search" class="form-control" type="search" placeholder="Search..." onkeyup="performSearch()">
                    </div>
                </div>
                <a href="index.php" class="home-btn">Home</a>
                <div class="user-menu" onclick="toggleUserMenu()">
                    <i class="fas fa-user-circle"></i>
                    <span><?php echo htmlspecialchars($userInfo['name']); ?></span>
                    <i class="fas fa-chevron-down"></i>
                </div>
                <div id="userMenuDropdown" class="user-menu-dropdown" style="display:none; position: absolute; top: 60px; right: 20px; background: white; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.15); border: 1px solid #E9ECEF; z-index: 1001; min-width: 180px;">
                    <a href="profile.php" style="display: block; padding: 12px 18px; color: #2C3E50; text-decoration: none; border-bottom: 1px solid #E9ECEF;">
                        <i class="fas fa-user-edit"></i> Update Profile
                    </a>
                    <a href="logout.php" style="display: block; padding: 12px 18px; color: #dc3545; text-decoration: none;">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </div>
</nav>

<div id="search-results" style="display:none;">
    <div class="p-3" id="search-results-content"></div>
</div>

<main>
<div class="container">

    <div class="welcome-banner">
        <h1>Welcome back, <?php echo htmlspecialchars($userInfo['name']); ?>!</h1>
        <p>Your health journey matters. Here's your wellness overview.</p>
        <div class="student-id">
            <i class="fas fa-id-card"></i> <?php echo htmlspecialchars($student_id ?? 'N/A'); ?>
            <?php if ($student['blood_group']): ?>
            | <i class="fas fa-tint"></i> <?php echo $student['blood_group']; ?>
            <?php endif; ?>
            | Medical ID: <?php echo htmlspecialchars($student['medical_id'] ?? 'Not assigned'); ?>
        </div>
    </div>

    <?php if ($message): ?><div class="message success"><i class="fas fa-check-circle me-2"></i><?php echo $message; ?></div><?php endif; ?>
    <?php if ($error): ?><div class="message error"><i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?></div><?php endif; ?>

    <!-- Stats -->
    <div class="row mb-4">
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
                <div class="stat-icon"><i class="fas fa-prescription"></i></div>
                <h3><?php echo $stats['prescriptions']; ?></h3>
                <p>Prescriptions</p>
                <div class="stat-detail"><i class="fas fa-clock"></i> All time records</div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-flask"></i></div>
                <h3><?php echo $stats['lab_tests']['total']; ?></h3>
                <p>Lab Tests</p>
                <div class="stat-detail">
                    <span class="text-success"><?php echo $stats['lab_tests']['completed']; ?> Done</span> |
                    <span class="text-warning"><?php echo $stats['lab_tests']['pending']; ?> Pending</span>
                </div>
            </div>
        </div>
        <div class="col-lg-3 col-md-6 mb-3">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-female"></i></div>
                <h3><?php echo $stats['pads']['total_pads'] ?? 0; ?></h3>
                <p>Pads Received</p>
                <div class="stat-detail"><?php echo $stats['pads']['distributions'] ?? 0; ?> Distributions</div>
            </div>
        </div>
    </div>

    <!-- Upcoming Appointments -->
    <div class="section-card">
        <div class="section-header">
            <h3><i class="fas fa-calendar-alt"></i> Upcoming Appointments</h3>
            <a href="appointments.php" class="view-all">View All <i class="fas fa-arrow-right ms-1"></i></a>
        </div>
        <div class="section-body">
            <div class="table-responsive">
                <table class="table table-custom">
                    <thead><tr><th>Date</th><th>Time</th><th>Doctor</th><th>Reason</th><th>Status</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php if (count($upcoming_appointments) > 0): ?>
                            <?php foreach ($upcoming_appointments as $a): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($a['appointment_date'])); ?></td>
                                <td><?php echo substr($a['appointment_time'], 0, 5); ?></td>
                                <td><?php echo htmlspecialchars($a['doctor_name'] ?? 'Not Assigned'); ?></td>
                                <td><?php echo htmlspecialchars(substr($a['reason'] ?? 'General Checkup', 0, 30)); ?></td>
                                <td><span class="badge-status badge-<?php echo $a['status']; ?>"><?php echo ucfirst($a['status']); ?></span></td>
                                <td>
                                    <?php if (in_array($a['status'], ['pending','approved'])): ?>
                                    <button class="btn btn-danger btn-sm" onclick="openCancelModal(<?php echo $a['id']; ?>, <?php echo $patient_id; ?>)">Cancel</button>
                                    <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="6" class="text-center py-4 text-muted">
                                <i class="fas fa-calendar-times me-2"></i> No upcoming appointments
                                <div class="mt-2"><a href="appointments.php" class="btn btn-primary btn-sm">Book an Appointment</a></div>
                            </td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Appointment History -->
    <div class="section-card">
        <div class="section-header">
            <h3><i class="fas fa-history"></i> Appointment History</h3>
        </div>
        <div class="section-body">
            <div class="table-responsive">
                <table class="table table-custom">
                    <thead><tr><th>Date</th><th>Time</th><th>Doctor</th><th>Reason</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php if (count($recent_appointments) > 0): ?>
                            <?php foreach ($recent_appointments as $a): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($a['appointment_date'])); ?></td>
                                <td><?php echo substr($a['appointment_time'], 0, 5); ?></td>
                                <td><?php echo htmlspecialchars($a['doctor_name'] ?? 'Not Assigned'); ?></td>
                                <td><?php echo htmlspecialchars(substr($a['reason'] ?? '-', 0, 30)); ?></td>
                                <td><span class="badge-status badge-<?php echo $a['status']; ?>"><?php echo ucfirst($a['status']); ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr><td colspan="5" class="text-center py-3 text-muted">No appointment history</td></tr>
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
                </div>
                <div class="section-body">
                    <div class="table-responsive">
                        <table class="table table-custom">
                            <thead><tr><th>Date</th><th>Doctor</th><th>Medication</th><th>Dosage</th><th>Action</th></tr></thead>
                            <tbody>
                                <?php if (count($recent_prescriptions) > 0): ?>
                                    <?php foreach ($recent_prescriptions as $p): ?>
                                    <tr>
                                        <td><?php echo date('M d, Y', strtotime($p['created_at'])); ?></td>
                                        <td><?php echo htmlspecialchars($p['doctor_name'] ?? 'Unknown'); ?></td>
                                        <td><?php echo htmlspecialchars(substr($p['medication'] ?? 'N/A', 0, 25)); ?></td>
                                        <td><?php echo htmlspecialchars($p['dosage'] ?? '-'); ?></td>
                                        <td>
                                            <a href="my_prescriptions.php?print_id=<?php echo $p['id']; ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                                                <i class="fas fa-print"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="5" class="text-center text-muted py-3">No prescriptions yet</td></tr>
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
                    <h3><i class="fas fa-flask"></i> Lab Test Results</h3>
                </div>
                <div class="section-body">
                    <div class="table-responsive">
                        <table class="table table-custom">
                            <thead><tr><th>Test Name</th><th>Date</th><th>Status</th><th>Action</th></tr></thead>
                            <tbody>
                                <?php foreach ($completed_tests as $t): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($t['test_name']); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($t['test_date'])); ?></td>
                                    <td><span class="badge-status badge-completed">Completed</span></td>
                                    <td>
                                        <button class="btn btn-primary btn-sm" onclick='viewLabResult(<?php echo json_encode($t, JSON_HEX_APOS|JSON_HEX_QUOT); ?>)'>
                                            <i class="fas fa-eye"></i> View
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                                <?php foreach ($pending_tests as $t): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($t['test_name']); ?></td>
                                    <td><?php echo date('M d, Y', strtotime($t['test_date'])); ?></td>
                                    <td><span class="badge-status badge-pending">Pending</span></td>
                                    <td><span class="text-muted small">Awaiting results</span></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (count($completed_tests) == 0 && count($pending_tests) == 0): ?>
                                    <tr><td colspan="4" class="text-center text-muted py-3">No lab tests yet</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Clinical Examinations -->
    <div class="section-card">
        <div class="section-header">
            <h3><i class="fas fa-stethoscope"></i> Clinical Examinations</h3>
        </div>
        <div class="section-body">
            <?php if (count($examinations) > 0): ?>
            <div class="table-responsive">
                <table class="table table-custom">
                    <thead><tr><th>Date</th><th>Doctor</th><th>BP</th><th>HR</th><th>Temp</th><th>Diagnosis</th><th>Action</th></tr></thead>
                    <tbody>
                        <?php foreach ($examinations as $e): ?>
                        <tr>
                            <td><?php echo date('M d, Y', strtotime($e['examination_date'])); ?></td>
                            <td><?php echo htmlspecialchars($e['doctor_name'] ?? 'Unknown'); ?></td>
                            <td><?php echo $e['blood_pressure'] ?: '-'; ?></td>
                            <td><?php echo $e['heart_rate'] ? $e['heart_rate'].' bpm' : '-'; ?></td>
                            <td><?php echo $e['temperature'] ? $e['temperature'].'°C' : '-'; ?></td>
                            <td><?php echo htmlspecialchars(substr($e['diagnosis'] ?? '-', 0, 35)); ?></td>
                            <td>
                                <button class="btn btn-primary btn-sm" onclick='viewExamination(<?php echo json_encode($e, JSON_HEX_APOS|JSON_HEX_QUOT); ?>)'>
                                    <i class="fas fa-eye"></i> Details
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <p class="text-center text-muted py-3">No clinical examinations on record.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="section-card">
        <div class="section-header">
            <h3><i class="fas fa-bolt"></i> Quick Actions</h3>
        </div>
        <div class="section-body">
            <div class="quick-actions">
                <a href="appointments.php" class="action-btn">
                    <i class="fas fa-calendar-plus"></i><span>Book Appointment</span>
                </a>
                <button class="action-btn" onclick="openPadModal()">
                    <i class="fas fa-female"></i><span>Request Pads</span>
                </button>
                <button class="action-btn" onclick="openMedicalReportModal()">
                    <i class="fas fa-file-medical"></i><span>Request Medical Report</span>
                </button>
                <a href="my_prescriptions.php" class="action-btn">
                    <i class="fas fa-prescription"></i><span>View Prescriptions</span>
                </a>
            </div>
        </div>
    </div>

</div>
</main>

<!-- Cancel Appointment Modal -->
<div class="modal fade" id="cancelModal" tabindex="-1">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title">Cancel Appointment</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="cancel_appointment">
                <input type="hidden" name="appointment_id" id="cancel_appointment_id">
                <input type="hidden" name="patient_id" id="cancel_patient_id">
                <div class="mb-3">
                    <label class="form-label">Reason for Cancellation</label>
                    <textarea name="cancellation_reason" class="form-control" rows="3" required placeholder="Please provide a reason..."></textarea>
                </div>
                <div class="alert alert-warning"><i class="fas fa-exclamation-triangle"></i> This action cannot be undone.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-danger">Confirm Cancellation</button>
            </div>
        </form>
    </div></div>
</div>

<!-- Lab Result Modal -->
<div class="modal fade" id="labResultModal" tabindex="-1">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title"><i class="fas fa-flask me-2"></i> Lab Test Result Details</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label class="text-muted small">Test Name</label>
                    <p class="fw-bold" id="lr_test_name">-</p>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="text-muted small">Test Date</label>
                    <p class="fw-bold" id="lr_test_date">-</p>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="text-muted small">Status</label>
                    <p><span class="badge-status badge-completed" id="lr_status">Completed</span></p>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="text-muted small">Normal Range</label>
                    <p class="fw-bold" id="lr_normal_range">-</p>
                </div>
                <div class="col-12 mb-3">
                    <label class="text-muted small">Result</label>
                    <div class="lab-result-detail" id="lr_result">-</div>
                </div>
                <div class="col-12 mb-3">
                    <label class="text-muted small">Notes</label>
                    <div class="lab-result-detail" id="lr_notes">-</div>
                </div>
                <div class="col-md-6 mb-3">
                    <label class="text-muted small">Lab Type</label>
                    <p id="lr_lab_type">-</p>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
    </div></div>
</div>

<!-- Examination Detail Modal -->
<div class="modal fade" id="examModal" tabindex="-1">
    <div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title"><i class="fas fa-stethoscope me-2"></i> Clinical Examination Details</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
            <div class="row">
                <div class="col-md-4 mb-3"><label class="text-muted small">Date</label><p class="fw-bold" id="ex_date">-</p></div>
                <div class="col-md-4 mb-3"><label class="text-muted small">Doctor</label><p class="fw-bold" id="ex_doctor">-</p></div>
                <div class="col-md-4 mb-3"><label class="text-muted small">Blood Pressure</label><p class="fw-bold" id="ex_bp">-</p></div>
                <div class="col-md-4 mb-3"><label class="text-muted small">Heart Rate</label><p class="fw-bold" id="ex_hr">-</p></div>
                <div class="col-md-4 mb-3"><label class="text-muted small">Temperature</label><p class="fw-bold" id="ex_temp">-</p></div>
                <div class="col-md-4 mb-3"><label class="text-muted small">Weight</label><p class="fw-bold" id="ex_weight">-</p></div>
                <div class="col-md-4 mb-3"><label class="text-muted small">Height</label><p class="fw-bold" id="ex_height">-</p></div>
                <div class="col-12 mb-3"><label class="text-muted small">Symptoms</label><div class="lab-result-detail" id="ex_symptoms">-</div></div>
                <div class="col-12 mb-3"><label class="text-muted small">Diagnosis</label><div class="lab-result-detail" id="ex_diagnosis">-</div></div>
                <div class="col-12 mb-3"><label class="text-muted small">Doctor's Notes</label><div class="lab-result-detail" id="ex_notes">-</div></div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        </div>
    </div></div>
</div>

<!-- Pad Request Modal -->
<div class="modal fade" id="padModal" tabindex="-1">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title">Request Sanitary Pads</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="request_pads">
                <input type="hidden" name="patient_id" value="<?php echo $patient_id; ?>">
                <?php if ($has_pads_this_month): ?>
                <div class="alert alert-warning"><i class="fas fa-info-circle"></i> You have already received pads for <?php echo $current_month; ?>.</div>
                <?php endif; ?>
                <div class="mb-3">
                    <label class="form-label">Quantity</label>
                    <select name="quantity" class="form-control" required <?php echo $has_pads_this_month ? 'disabled' : ''; ?>>
                        <option value="1">1 Pack</option>
                        <option value="2" selected>2 Packs (Standard)</option>
                        <option value="3">3 Packs</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Notes (Optional)</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="Any special requests..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary" <?php echo $has_pads_this_month ? 'disabled' : ''; ?>>Submit Request</button>
            </div>
        </form>
    </div></div>
</div>

<!-- Medical Report Modal -->
<div class="modal fade" id="medicalReportModal" tabindex="-1">
    <div class="modal-dialog"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title">Request Medical Report</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <form method="POST">
            <div class="modal-body">
                <input type="hidden" name="action" value="request_medical_report">
                <input type="hidden" name="patient_id" value="<?php echo $patient_id; ?>">
                <div class="mb-3">
                    <label class="form-label">Report Type</label>
                    <select name="report_type" class="form-control" required>
                        <option value="">Select Report Type</option>
                        <option value="Medical History">Complete Medical History</option>
                        <option value="Prescription Summary">Prescription Summary</option>
                        <option value="Lab Test Results">Lab Test Results Summary</option>
                        <option value="Medical Certificate">Medical Certificate</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Reason for Request</label>
                    <textarea name="report_reason" class="form-control" rows="3" required placeholder="Why do you need this report?"></textarea>
                </div>
                <div class="alert alert-info"><i class="fas fa-info-circle"></i> Reports processed within 2-3 business days.</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Submit Request</button>
            </div>
        </form>
    </div></div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function openCancelModal(id, pid) {
    document.getElementById('cancel_appointment_id').value = id;
    document.getElementById('cancel_patient_id').value = pid;
    new bootstrap.Modal(document.getElementById('cancelModal')).show();
}
function openPadModal() { new bootstrap.Modal(document.getElementById('padModal')).show(); }
function openMedicalReportModal() { new bootstrap.Modal(document.getElementById('medicalReportModal')).show(); }

function viewLabResult(test) {
    document.getElementById('lr_test_name').textContent = test.test_name || '-';
    document.getElementById('lr_test_date').textContent = test.test_date || '-';
    document.getElementById('lr_normal_range').textContent = test.normal_range || 'Not specified';
    document.getElementById('lr_result').textContent = test.result || 'No result recorded';
    document.getElementById('lr_notes').textContent = (test.result_notes || test.notes) || 'No additional notes';
    document.getElementById('lr_lab_type').textContent = test.outside_lab == 1 ? ('Outside Lab: ' + (test.lab_name||'Unknown')) : 'In-house Lab';
    new bootstrap.Modal(document.getElementById('labResultModal')).show();
}

function viewExamination(exam) {
    document.getElementById('ex_date').textContent = exam.examination_date || '-';
    document.getElementById('ex_doctor').textContent = exam.doctor_name || '-';
    document.getElementById('ex_bp').textContent = exam.blood_pressure || '-';
    document.getElementById('ex_hr').textContent = exam.heart_rate ? exam.heart_rate + ' bpm' : '-';
    document.getElementById('ex_temp').textContent = exam.temperature ? exam.temperature + '°C' : '-';
    document.getElementById('ex_weight').textContent = exam.weight ? exam.weight + ' kg' : '-';
    document.getElementById('ex_height').textContent = exam.height ? exam.height + ' cm' : '-';
    document.getElementById('ex_symptoms').textContent = exam.symptoms || 'No symptoms recorded';
    document.getElementById('ex_diagnosis').textContent = exam.diagnosis || '-';
    document.getElementById('ex_notes').textContent = exam.notes || 'No notes';
    new bootstrap.Modal(document.getElementById('examModal')).show();
}

function toggleUserMenu() {
    var dropdown = document.getElementById('userMenuDropdown');
    dropdown.style.display = dropdown.style.display === 'none' ? 'block' : 'none';
}

document.addEventListener('click', function(e) {
    var dropdown = document.getElementById('userMenuDropdown');
    var menu = document.querySelector('.user-menu');
    if (menu && !menu.contains(e.target) && dropdown && !dropdown.contains(e.target)) {
        dropdown.style.display = 'none';
    }
});

function performSearch() {
    var q = document.getElementById('site-search').value.trim().toLowerCase();
    var c = document.getElementById('search-results'), cont = document.getElementById('search-results-content');
    if (!q) { c.style.display='none'; return; }
    var d = {
        'appointment':{ text:'Manage your appointments.', link:'appointments.php' },
        'lab':{ text:'View your laboratory test results.', link:'#' },
        'pads':{ text:'Request sanitary pads.', link:'#', fn:'openPadModal' },
        'prescription':{ text:'View your prescriptions.', link:'appointments.php' },
        'report':{ text:'Request a medical report.', link:'#', fn:'openMedicalReportModal' }
    };
    var res = [];
    for (var k in d) {
        if (k.includes(q) || d[k].text.toLowerCase().includes(q)) {
            var l = d[k].fn ? 'javascript:'+d[k].fn+'()' : d[k].link;
            res.push('<a href="'+l+'" class="search-item"><strong>'+k.toUpperCase()+':</strong> '+d[k].text+'</a>');
        }
    }
    cont.innerHTML = res.length ? res.join('') : '<div class="text-muted py-3 text-center">No results</div>';
    c.style.display = 'block';
}
document.addEventListener('click', function(e) {
    var c = document.getElementById('search-results'), s = document.getElementById('site-search');
    if (s && !s.contains(e.target) && c && !c.contains(e.target)) c.style.display='none';
});
</script>
</body>
</html>
