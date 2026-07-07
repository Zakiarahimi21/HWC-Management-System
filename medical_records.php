<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();
Auth::requireRole(['doctor', 'admin', 'nurse']);

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

$patient_id = isset($_GET['patient_id']) ? $_GET['patient_id'] : null;
$message = '';
$error = '';

// Update patient medical history
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'update_history') {
    $query = "UPDATE patients SET medical_history = :medical_history, allergies = :allergies, blood_group = :blood_group WHERE id = :patient_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':medical_history', $_POST['medical_history']);
    $stmt->bindParam(':allergies', $_POST['allergies']);
    $stmt->bindParam(':blood_group', $_POST['blood_group']);
    $stmt->bindParam(':patient_id', $_POST['patient_id']);
    if ($stmt->execute()) {
        $message = "Patient medical history updated successfully!";
    } else {
        $error = "Error updating medical history.";
    }
}

// Get all patients for dropdown
$patients = [];
$query = "SELECT p.id, u.name, p.patient_id FROM patients p JOIN users u ON p.user_id = u.id ORDER BY u.name";
$stmt = $db->prepare($query);
$stmt->execute();
$patients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected patient details (D1: Patient Records)
$selected_patient = null;
if ($patient_id) {
    $query = "SELECT p.*, u.name, u.email, u.phone 
              FROM patients p 
              JOIN users u ON p.user_id = u.id 
              WHERE p.id = :patient_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $selected_patient = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get patient's clinical examinations (D12: Nursing & Clinical Support)
$examinations = [];
if ($patient_id) {
    $query = "SELECT ce.*, u.name as doctor_name 
              FROM clinical_examinations ce
              LEFT JOIN users u ON ce.doctor_id = u.id
              WHERE ce.patient_id = :patient_id
              ORDER BY ce.examination_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $examinations = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get patient's prescriptions
$prescriptions = [];
if ($patient_id) {
    $query = "SELECT p.*, u.name as doctor_name 
              FROM prescription_records p
              LEFT JOIN users u ON p.doctor_id = u.id
              WHERE p.patient_id = :patient_id
              ORDER BY p.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $prescriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get patient's medicine request history and status
$medicine_requests = [];
if ($patient_id) {
    $query = "SELECT mr.*, pr.medication, pr.dosage, pr.duration, pr.instructions, u.name as doctor_name 
              FROM medicine_requests mr
              LEFT JOIN prescription_records pr ON mr.prescription_id = pr.id
              LEFT JOIN users u ON pr.doctor_id = u.id
              WHERE mr.patient_id = :patient_id
              ORDER BY mr.request_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $medicine_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $pending_medicine_requests_count = 0;
    foreach ($medicine_requests as $req) {
        if ($req['status'] === 'pending') {
            $pending_medicine_requests_count++;
        }
    }
} else {
    $pending_medicine_requests_count = 0;
}

// Get patient's lab tests (D2: Lab Records)
$lab_tests = [];

if ($patient_id) {
    $query = "SELECT l.*, u.name as doctor_name 
              FROM lab_records l
              LEFT JOIN users u ON l.requested_by = u.id
              WHERE l.patient_id = :patient_id
              ORDER BY l.test_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $lab_tests = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get patient's appointments (D3: Appointment Records)
$appointments = [];
if ($patient_id) {
    $query = "SELECT a.*, u.name as doctor_name 
              FROM appointment_records a
              LEFT JOIN users u ON a.doctor_id = u.id
              WHERE a.patient_id = :patient_id
              ORDER BY a.appointment_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get patient's nurse notes (D12: Nursing & Clinical Support)
$nurse_notes = [];
if ($patient_id) {
    $query = "SELECT n.*, u.name as nurse_name 
              FROM nurse_notes n
              LEFT JOIN users u ON n.nurse_id = u.id
              WHERE n.patient_id = :patient_id
              ORDER BY n.created_at DESC
              LIMIT 10";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $nurse_notes = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Get patient's pad distributions (D8: Pad Records)
$pad_distributions = [];
if ($patient_id) {
    $query = "SELECT * FROM pad_distribution_records 
              WHERE patient_id = :patient_id 
              ORDER BY distribution_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $pad_distributions = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Medical Records - AUW Health & Wellness Center</title>
<link rel="icon" href="images/icon.png" type="image/png">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
:root { --primary-dark: #0B3B3F; --primary: #1E6A6F; --primary-light: #2E8B8F; --white: #FFFFFF; --light-gray: #F8F9FA; --text-dark: #2C3E50; --text-light: #6c757d; --border-color: #E9ECEF; --success: #28a745; --danger: #dc3545; --warning: #ffc107; --info: #17a2b8; }
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Inter', sans-serif; background: linear-gradient(135deg, #f0f7fa 0%, #e2eff4 100%); min-height: 100vh; }
.navbar { background: var(--white); box-shadow: 0 2px 15px rgba(0,0,0,0.05); padding: 0.8rem 2rem; position: fixed; top: 0; width: 100%; z-index: 1000; }
.navbar .container { padding: 0; margin: 0; width: 100%; max-width: 100%; display: flex; align-items: center; justify-content: space-between; }
.navbar-brand img { height: 45px; width: auto; }
.nav-right { display: flex; align-items: center; gap: 15px; }
.search-bar { width: 240px; }
.search-bar .input-group { background: var(--white); border-radius: 50px; border: 1px solid var(--border-color); }
.search-bar .input-group-text { background: transparent; border: none; color: var(--primary); }
.search-bar .form-control { border: none; background: transparent; }
.home-btn, .dashboard-btn { background: transparent; color: var(--text-dark) !important; padding: 8px 20px !important; border-radius: 8px; font-weight: 600; text-decoration: none; }
.home-btn:hover, .dashboard-btn:hover { color: var(--primary) !important; background: rgba(30, 106, 111, 0.05); }
.user-menu { display: flex; align-items: center; gap: 10px; padding: 8px 15px; background: var(--light-gray); border-radius: 50px; cursor: pointer; }
main { margin-top: 85px; padding: 40px; }
.welcome-banner { background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%); border-radius: 24px; padding: 30px 40px; margin-bottom: 30px; color: var(--white); }
.welcome-banner h1 { font-size: 1.8rem; font-weight: 700; margin-bottom: 8px; }
.card { background: var(--white); border-radius: 20px; box-shadow: 0 5px 15px rgba(0,0,0,0.05); overflow: hidden; margin-bottom: 30px; border: none; }
.card-header { padding: 20px 25px; background: var(--light-gray); border-bottom: 1px solid var(--border-color); font-weight: 700; font-size: 1.2rem; color: var(--primary-dark); }
.card-body { padding: 25px; }
.btn-primary { background: var(--primary); border: none; padding: 10px 25px; border-radius: 25px; color: white; font-weight: 600; transition: all 0.3s ease; }
.btn-primary:hover { background: var(--primary-dark); transform: translateY(-2px); }
.form-control, .form-select { border: 1px solid var(--border-color); border-radius: 12px; padding: 10px 15px; }
.form-group { margin-bottom: 15px; }
.form-group label { font-size: 0.85rem; font-weight: 500; margin-bottom: 5px; display: block; }
.message { padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; }
.message.success { background: #d4edda; color: #155724; border-left: 3px solid var(--success); }
.message.error { background: #f8d7da; color: #721c24; border-left: 3px solid var(--danger); }
.table-custom th { font-weight: 600; font-size: 0.85rem; color: var(--text-light); padding: 12px 8px; }
.table-custom td { padding: 12px 8px; vertical-align: middle; }
.badge-status { padding: 4px 10px; border-radius: 50px; font-size: 0.7rem; font-weight: 600; }
.badge-pending { background: #fff3cd; color: #856404; }
.badge-approved { background: #d4edda; color: #155724; }
.badge-completed { background: #d1ecf1; color: #0c5460; }
.badge-cancelled { background: #f8d7da; color: #721c24; }
.patient-info-card { background: var(--light-gray); border-radius: 16px; padding: 20px; margin-bottom: 20px; }
.patient-info-card p { margin-bottom: 8px; }
.patient-info-card i { width: 25px; color: var(--primary); }
.nav-tabs { border-bottom: 2px solid var(--border-color); margin-bottom: 20px; }
.nav-tabs .nav-link { color: var(--text-dark); font-weight: 500; border: none; padding: 10px 20px; }
.nav-tabs .nav-link.active { color: var(--primary); border-bottom: 2px solid var(--primary); background: transparent; }
#search-results { position: fixed; top: 85px; right: 20px; width: 350px; z-index: 999; background: var(--white); border-radius: 20px; box-shadow: 0 10px 40px rgba(0,0,0,0.15); border: 1px solid var(--border-color); overflow: hidden; }
.search-item { padding: 12px 18px; cursor: pointer; border-bottom: 1px solid var(--border-color); transition: all 0.3s ease; text-decoration: none; display: block; color: var(--text-dark) !important; }
.search-item:hover { background: rgba(30, 106, 111, 0.05); transform: translateX(3px); }
.search-item strong { color: var(--primary) !important; font-weight: 600; }
#search-results-content { max-height: 400px; overflow-y: auto; }
@media (max-width: 768px) {
    .navbar { padding: 0.8rem 1rem; }
    .navbar .container { flex-wrap: wrap; }
    .navbar-brand { order: 1; }
    .navbar-toggler { order: 2; }
    .navbar-collapse { order: 3; width: 100%; margin-top: 1rem; }
    .nav-right { flex-direction: column; width: 100%; }
    .search-bar { width: 100%; }
    main { padding: 20px; margin-top: 120px; }
    .welcome-banner { padding: 25px; }
    .welcome-banner h1 { font-size: 1.5rem; }
    #search-results { width: 90%; right: 5%; left: 5%; top: 75px; }
}
</style>
</head>
<body>

<nav class="navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="index.php"><img src="images/icon.png" alt="AUW Health & Wellness"></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav"><span class="navbar-toggler-icon"></span></button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <div class="nav-right ms-auto">
                <div class="search-bar"><div class="input-group"><span class="input-group-text"><i class="fas fa-search"></i></span><input id="site-search" class="form-control" type="search" placeholder="Search patients..." onkeyup="performSearch()"></div></div>
                <a href="index.php" class="home-btn">Home</a>
                <a href="<?php echo $userInfo['type']; ?>_dashboard.php" class="dashboard-btn">Dashboard</a>
                <div class="user-menu" onclick="window.location.href='profile.php'"><i class="fas fa-user-circle"></i><span><?php echo htmlspecialchars($userInfo['name']); ?></span><i class="fas fa-chevron-down"></i></div>
            </div>
        </div>
    </div>
</nav>

<div id="search-results" style="display:none;"><div class="p-3" id="search-results-content"></div></div>

<main>
    <div class="container">
        <div class="welcome-banner">
            <h1>Medical Records</h1>
            <p>View and manage patient medical history, prescriptions, lab tests, and appointments</p>
        </div>

        <?php if ($message): ?><div class="message success"><?php echo $message; ?></div><?php endif; ?>
        <?php if ($error): ?><div class="message error"><?php echo $error; ?></div><?php endif; ?>

        <!-- Patient Selection -->
        <div class="card mb-4">
            <div class="card-header"><i class="fas fa-user-md"></i> Select Patient</div>
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-8">
                        <select name="patient_id" id="patientSelect" class="form-select">
                            <option value="">-- Select Patient --</option>
                            <?php foreach ($patients as $patient): ?>
                            <option value="<?php echo $patient['id']; ?>" <?php echo $patient_id == $patient['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($patient['name']); ?> (<?php echo $patient['patient_id']; ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4"><button type="submit" class="btn btn-primary w-100">View Records</button></div>
                </form>
            </div>
        </div>

        <?php if ($selected_patient): ?>
        <!-- Patient Information -->
        <div class="card">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-user-circle"></i> Patient Information</span>
                    <div class="patient-navigation">
                        <?php 
                        $current_index = -1;
                        foreach ($patients as $index => $patient) {
                            if ($patient['id'] == $patient_id) {
                                $current_index = $index;
                                break;
                            }
                        }
                        $prev_index = $current_index > 0 ? $current_index - 1 : count($patients) - 1;
                        $next_index = $current_index < count($patients) - 1 ? $current_index + 1 : 0;
                        ?>
                        <a href="?patient_id=<?php echo $patients[$prev_index]['id']; ?>" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-chevron-left"></i> Previous
                        </a>
                        <span class="mx-2 text-muted"><?php echo ($current_index + 1) . ' of ' . count($patients); ?></span>
                        <a href="?patient_id=<?php echo $patients[$next_index]['id']; ?>" class="btn btn-outline-secondary btn-sm">
                            Next <i class="fas fa-chevron-right"></i>
                        </a>
                    </div>
                </div>
            </div>
            <div class="card-body">
                <div class="patient-info-card">
                    <div class="row">
                        <div class="col-md-4">
                            <p><i class="fas fa-user"></i> <strong>Name:</strong> <?php echo htmlspecialchars($selected_patient['name']); ?></p>
                            <p><i class="fas fa-id-card"></i> <strong>Patient ID:</strong> <?php echo $selected_patient['patient_id']; ?></p>
                            <p><i class="fas fa-calendar-alt"></i> <strong>Date of Birth:</strong> <?php echo $selected_patient['date_of_birth'] ?: 'Not provided'; ?></p>
                        </div>
                        <div class="col-md-4">
                            <p><i class="fas fa-envelope"></i> <strong>Email:</strong> <?php echo htmlspecialchars($selected_patient['email']); ?></p>
                            <p><i class="fas fa-phone"></i> <strong>Phone:</strong> <?php echo htmlspecialchars($selected_patient['phone'] ?? 'Not provided'); ?></p>
                            <p><i class="fas fa-tint"></i> <strong>Blood Group:</strong> <?php echo $selected_patient['blood_group'] ?: 'Not recorded'; ?></p>
                        </div>
                        <div class="col-md-4">
                            <p><i class="fas fa-notes-medical"></i> <strong>Medical History:</strong> <?php echo $selected_patient['medical_history'] ?: 'None'; ?></p>
                            <p><i class="fas fa-allergies"></i> <strong>Allergies:</strong> <?php echo $selected_patient['allergies'] ?: 'None'; ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Medical Summary -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card text-center">
                    <div class="card-body">
                        <i class="fas fa-prescription fa-2x text-primary mb-2"></i>
                        <h5><?php echo count($prescriptions); ?></h5>
                        <p class="text-muted mb-0">Total Prescriptions</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-center">
                    <div class="card-body">
                        <i class="fas fa-flask fa-2x text-success mb-2"></i>
                        <h5><?php echo count($lab_tests); ?></h5>
                        <p class="text-muted mb-0">Lab Tests</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-center">
                    <div class="card-body">
                        <i class="fas fa-calendar-alt fa-2x text-warning mb-2"></i>
                        <h5><?php echo count($appointments); ?></h5>
                        <p class="text-muted mb-0">Appointments</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card text-center">
                    <div class="card-body">
                        <i class="fas fa-heartbeat fa-2x text-danger mb-2"></i>
                        <h5><?php echo count($nurse_notes); ?></h5>
                        <p class="text-muted mb-0">Vital Signs</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Update Medical History Form -->
        <div class="card">
            <div class="card-header"><i class="fas fa-edit"></i> Update Medical History</div>
            <div class="card-body">
                <form method="POST" action="">
                    <input type="hidden" name="action" value="update_history">
                    <input type="hidden" name="patient_id" value="<?php echo $patient_id; ?>">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="form-group"><label>Blood Group</label>
                                <select name="blood_group" class="form-select">
                                    <option value="">Select Blood Group</option>
                                    <option value="A+" <?php echo ($selected_patient['blood_group'] == 'A+') ? 'selected' : ''; ?>>A+</option>
                                    <option value="A-" <?php echo ($selected_patient['blood_group'] == 'A-') ? 'selected' : ''; ?>>A-</option>
                                    <option value="B+" <?php echo ($selected_patient['blood_group'] == 'B+') ? 'selected' : ''; ?>>B+</option>
                                    <option value="B-" <?php echo ($selected_patient['blood_group'] == 'B-') ? 'selected' : ''; ?>>B-</option>
                                    <option value="O+" <?php echo ($selected_patient['blood_group'] == 'O+') ? 'selected' : ''; ?>>O+</option>
                                    <option value="O-" <?php echo ($selected_patient['blood_group'] == 'O-') ? 'selected' : ''; ?>>O-</option>
                                    <option value="AB+" <?php echo ($selected_patient['blood_group'] == 'AB+') ? 'selected' : ''; ?>>AB+</option>
                                    <option value="AB-" <?php echo ($selected_patient['blood_group'] == 'AB-') ? 'selected' : ''; ?>>AB-</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group"><label>Medical History</label><textarea name="medical_history" class="form-control" rows="2"><?php echo htmlspecialchars($selected_patient['medical_history'] ?? ''); ?></textarea></div>
                        </div>
                        <div class="col-md-4">
                            <div class="form-group"><label>Allergies</label><textarea name="allergies" class="form-control" rows="2"><?php echo htmlspecialchars($selected_patient['allergies'] ?? ''); ?></textarea></div>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">Update Medical History</button>
                </form>
            </div>
        </div>

        <!-- Medical Records Tabs -->
        <div class="card">
            <div class="card-header"><i class="fas fa-folder-open"></i> Complete Medical History</div>
            <div class="card-body">
                <ul class="nav nav-tabs" id="medicalTabs" role="tablist">
                    <li class="nav-item"><button class="nav-link active" id="examinations-tab" data-bs-toggle="tab" data-bs-target="#examinations"><i class="fas fa-stethoscope"></i> Examinations</button></li>
                    <li class="nav-item"><button class="nav-link" id="prescriptions-tab" data-bs-toggle="tab" data-bs-target="#prescriptions"><i class="fas fa-prescription"></i> Prescriptions</button></li>
                    <li class="nav-item"><button class="nav-link" id="medicine-requests-tab" data-bs-toggle="tab" data-bs-target="#medicine-requests"><i class="fas fa-notes-medical"></i> Medicine Requests<?php echo $pending_medicine_requests_count ? ' (' . $pending_medicine_requests_count . ')' : ''; ?></button></li>
                    <li class="nav-item"><button class="nav-link" id="lab-tests-tab" data-bs-toggle="tab" data-bs-target="#lab-tests"><i class="fas fa-flask"></i> Lab Tests</button></li>
                    <li class="nav-item"><button class="nav-link" id="appointments-tab" data-bs-toggle="tab" data-bs-target="#appointments"><i class="fas fa-calendar-alt"></i> Appointments</button></li>
                    <li class="nav-item"><button class="nav-link" id="vitals-tab" data-bs-toggle="tab" data-bs-target="#vitals"><i class="fas fa-heartbeat"></i> Vital Signs</button></li>
                    <li class="nav-item"><button class="nav-link" id="pads-tab" data-bs-toggle="tab" data-bs-target="#pads"><i class="fas fa-female"></i> Pad Records</button></li>
                </ul>
                
                <div class="tab-content mt-3">
                    <!-- Examinations Tab -->
                    <div class="tab-pane fade show active" id="examinations">
                        <div class="table-responsive"><table class="table table-custom"><thead><tr><th>Date</th><th>Doctor</th><th>Blood Pressure</th><th>Heart Rate</th><th>Temperature</th><th>Diagnosis</th></tr></thead>
                        <tbody><?php foreach ($examinations as $exam): ?><tr><td><?php echo $exam['examination_date']; ?></td><td>Dr. <?php echo htmlspecialchars($exam['doctor_name']); ?></td><td><?php echo $exam['blood_pressure'] ?: '-'; ?></td><td><?php echo $exam['heart_rate'] ?: '-'; ?></td><td><?php echo $exam['temperature'] ?: '-'; ?>°C</td><td><?php echo htmlspecialchars(substr($exam['diagnosis'], 0, 40)); ?></td></tr><?php endforeach; ?></tbody></table></div>
                    </div>
                    
                    <!-- Prescriptions Tab -->
                    <div class="tab-pane fade" id="prescriptions">
                        <div class="table-responsive"><table class="table table-custom"><thead><tr><th>Date</th><th>Doctor</th><th>Medication</th><th>Dosage</th><th>Duration</th><th>Action</th></tr></thead>
                        <tbody><?php foreach ($prescriptions as $presc): ?><tr><td><?php echo date('M d, Y', strtotime($presc['created_at'])); ?></td><td>Dr. <?php echo htmlspecialchars($presc['doctor_name']); ?></td><td><?php echo htmlspecialchars($presc['medication']); ?></td><td><?php echo htmlspecialchars($presc['dosage']); ?></td><td><?php echo htmlspecialchars($presc['duration']); ?></td><td><a href="my_prescriptions.php?print_id=<?php echo $presc['id']; ?>" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="fas fa-print"></i> Print</a></td></tr><?php endforeach; ?></tbody></table></div>
                    </div>
                    
                    <!-- Medicine Requests Tab -->
                    <div class="tab-pane fade" id="medicine-requests">
                        <div class="table-responsive"><table class="table table-custom"><thead><tr><th>Request Date</th><th>Doctor</th><th>Medication</th><th>Qty Req.</th><th>Status</th><th>Dispensed</th><th>Action</th></tr></thead>
                        <tbody><?php foreach ($medicine_requests as $req): ?><tr><td><?php echo date('M d, Y', strtotime($req['request_date'])); ?></td><td>Dr. <?php echo htmlspecialchars($req['doctor_name'] ?? 'N/A'); ?></td><td><?php echo htmlspecialchars($req['medication'] ?? $req['medicine_name'] ?? 'N/A'); ?></td><td><?php echo htmlspecialchars($req['quantity_requested'] ?? '-'); ?></td><td><span class="badge-status badge-<?php echo $req['status'] == 'pending' ? 'pending' : ($req['status'] == 'dispensed' ? 'approved' : 'cancelled'); ?>"><?php echo ucfirst($req['status']); ?></span></td><td><?php echo $req['quantity_given'] ? htmlspecialchars($req['quantity_given']) : '-'; ?></td><td><a href="/hwc_managment_system/medicine_requests.php?patient_id=<?php echo $patient_id; ?>" class="btn btn-sm btn-info">Open Requests</a></td></tr><?php endforeach; ?></tbody></table></div>
                    </div>
                    
                    <!-- Lab Tests Tab -->
                    <div class="tab-pane fade" id="lab-tests">
                        <div class="table-responsive"><table class="table table-custom"><thead><tr><th>Date</th><th>Test Name</th><th>Requested By</th><th>Status</th><th>Result</th></tr></thead>
                        <tbody><?php foreach ($lab_tests as $test): ?><tr><td><?php echo $test['test_date']; ?></td><td><?php echo htmlspecialchars($test['test_name']); ?></td><td>Dr. <?php echo htmlspecialchars($test['doctor_name']); ?></td><td><span class="badge-status badge-<?php echo $test['status']; ?>"><?php echo ucfirst($test['status']); ?></span></td><td><?php echo htmlspecialchars(substr($test['result'] ?? 'Pending', 0, 30)); ?></td></tr><?php endforeach; ?></tbody></table></div>
                    </div>
                    
                    <!-- Appointments Tab -->
                    <div class="tab-pane fade" id="appointments">
                        <div class="table-responsive"><table class="table table-custom"><thead><tr><th>Date</th><th>Time</th><th>Doctor</th><th>Reason</th><th>Status</th></tr></thead>
                        <tbody><?php foreach ($appointments as $appt): ?><tr><td><?php echo $appt['appointment_date']; ?></td><td><?php echo substr($appt['appointment_time'], 0, 5); ?></td><td>Dr. <?php echo htmlspecialchars($appt['doctor_name']); ?></td><td><?php echo htmlspecialchars(substr($appt['reason'] ?? 'General', 0, 30)); ?></td><td><span class="badge-status badge-<?php echo $appt['status']; ?>"><?php echo ucfirst($appt['status']); ?></span></td></tr><?php endforeach; ?></tbody></table></div>
                    </div>
                    
                    <!-- Vital Signs Tab -->
                    <div class="tab-pane fade" id="vitals">
                        <div class="table-responsive"><table class="table table-custom"><thead><tr><th>Date & Time</th><th>Nurse</th><th>Blood Pressure</th><th>Heart Rate</th><th>Temperature</th><th>Oxygen</th><th>Weight</th></tr></thead>
                        <tbody><?php foreach ($nurse_notes as $note): ?><tr><td><small><?php echo date('M d, H:i', strtotime($note['created_at'])); ?></small></td><td><?php echo htmlspecialchars($note['nurse_name']); ?></td><td><?php echo $note['blood_pressure'] ?: '-'; ?></td><td><?php echo $note['heart_rate'] ?: '-'; ?></td><td><?php echo $note['temperature'] ?: '-'; ?>°C</td><td><?php echo $note['oxygen_saturation'] ?: '-'; ?>%</td><td><?php echo $note['weight'] ?: '-'; ?> kg</td></tr><?php endforeach; ?></tbody></table></div>
                    </div>
                    
                    <!-- Pad Records Tab -->
                    <div class="tab-pane fade" id="pads">
                        <div class="table-responsive"><table class="table table-custom"><thead><tr><th>Date</th><th>Month</th><th>Quantity</th><th>Notes</th></tr></thead>
                        <tbody><?php foreach ($pad_distributions as $pad): ?><tr><td><?php echo $pad['distribution_date']; ?></td><td><?php echo $pad['month']; ?></td><td><?php echo $pad['quantity']; ?> packs</td><td><?php echo htmlspecialchars($pad['notes']); ?></td></tr><?php endforeach; ?></tbody></table></div>
                    </div>
                </div>
            </div>
        </div>
        <?php elseif ($patient_id): ?>
        <div class="alert alert-warning">Patient not found. Please select a valid patient.</div>
        <?php endif; ?>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function performSearch() {
    var query = document.getElementById('site-search').value.trim().toLowerCase();
    showSearchResults(query);
}
function showSearchResults(query) {
    var container = document.getElementById('search-results');
    var content = document.getElementById('search-results-content');
    if (!query) { container.style.display = 'none'; content.innerHTML = ''; return; }
    var searchableContent = [];
    var contentData = {
        'patient': { text: 'View and manage patient medical records.', link: '#', onclick: 'document.querySelector(\'select[name="patient_id"]\').focus()' },
        'prescription': { text: 'View patient prescription history.', link: '#', onclick: 'document.querySelector(\'#prescriptions-tab\').click()' },
        'lab test': { text: 'View patient lab test results.', link: '#', onclick: 'document.querySelector(\'#lab-tests-tab\').click()' },
        'appointment': { text: 'View patient appointment history.', link: '#', onclick: 'document.querySelector(\'#appointments-tab\').click()' }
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
        content.innerHTML = '<div class="mb-2 fw-bold border-bottom pb-2" style="color: #1E6A6F;"><i class="fas fa-search"></i> Search results for "' + query + '":</div>' + searchableContent.slice(0, 8).join('');
        container.style.display = 'block';
    } else {
        content.innerHTML = '<div class="text-center text-muted py-3">No results found for "' + query + '". Try: patient, prescription, lab test</div>';
        container.style.display = 'block';
    }
}
function closeSearch() { setTimeout(function() { var c = document.getElementById('search-results'); if (c) c.style.display = 'none'; }, 200); }
document.addEventListener('click', function(e) {
    var c = document.getElementById('search-results');
    var s = document.getElementById('site-search');
    if (s && !s.contains(e.target) && c && !c.contains(e.target)) c.style.display = 'none';
});
</script>
</body>
</html>