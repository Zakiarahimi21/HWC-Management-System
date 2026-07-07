<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();
Auth::requireRole('student');

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

// Get patient ID
$query = "SELECT id FROM students WHERE user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $userInfo['id']);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);
$patient_id = $student ? $student['id'] : null;

// Get all appointments
$appointments = [];
if ($patient_id) {
    $query = "SELECT a.*, u.name as doctor_name 
              FROM appointment_records a
              LEFT JOIN users u ON a.doctor_id = u.id
              WHERE a.patient_id = :patient_id
              ORDER BY a.appointment_date DESC, a.appointment_time DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get upcoming appointments
$upcoming = [];
if ($patient_id) {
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
    $upcoming = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Appointments - AUW Health & Wellness Center</title>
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

.badge-pending { background: #fff3cd; color: #856404; }
.badge-approved { background: #d4edda; color: #155724; }
.badge-completed { background: #d1ecf1; color: #0c5460; }
.badge-cancelled { background: #f8d7da; color: #721c24; }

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
                <a href="student_dashboard.php" class="dashboard-btn">Dashboard</a>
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
            <h1>My Appointments</h1>
            <p>View and manage your medical appointments</p>
        </div>

        <!-- Upcoming Appointments -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-calendar-alt"></i> Upcoming Appointments
            </div>
            <div class="card-body">
                <?php if (count($upcoming) > 0): ?>
                    <?php foreach ($upcoming as $appt): ?>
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
                <?php else: ?>
                    <div class="text-center py-4 text-muted">
                        <i class="fas fa-calendar-times fa-3x mb-3"></i>
                        <p>No upcoming appointments. <a href="appointments.php">Book an appointment</a> today!</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Appointment History -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-history"></i> Appointment History
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Doctor</th>
                                <th>Reason</th>
                                <th>Status</th>
                            </thead>
                        <tbody>
                            <?php if (count($appointments) > 0): ?>
                                <?php foreach ($appointments as $appt): ?>
                                <tr>
                                    <td><?php echo $appt['appointment_date']; ?>如果
                                    <td><?php echo substr($appt['appointment_time'], 0, 5); ?>如果
                                    <td>Dr. <?php echo htmlspecialchars($appt['doctor_name']); ?>如果
                                    <td><?php echo htmlspecialchars(substr($appt['reason'] ?? 'General', 0, 30)); ?>如果
                                    <td>
                                        <span class="badge-status badge-<?php echo $appt['status']; ?>">
                                            <?php echo ucfirst($appt['status']); ?>
                                        </span>
                                    如果
                                比
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">
                                        <i class="fas fa-calendar-times me-2"></i> No appointment history
                                    如果
                                比
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Book New Appointment Button -->
        <div class="text-center mt-3">
            <a href="appointments.php" class="btn btn-primary btn-lg">
                <i class="fas fa-plus"></i> Book New Appointment
            </a>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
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