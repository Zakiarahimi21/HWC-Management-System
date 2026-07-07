<?php
// Force UTF-8 output and remove BOM issues
header('Content-Type: text/html; charset=utf-8');
ob_start();

session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();
Auth::requireRole(['student','doctor','admin','nurse']);

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

// Function to clean output and remove invisible characters
function clean_output($string) {
    if ($string === null || $string === '') return '';
    // Remove control characters except newlines and tabs
    $string = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $string);
    // Remove zero-width spaces and other invisible Unicode characters
    $string = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', $string);
    // Remove non-breaking spaces
    $string = str_replace([' ', "\xC2\xA0"], ' ', $string);
    // Remove any other weird characters
    $string = preg_replace('/[^\x{0020}-\x{007E}\x{00A0}-\x{00FF}\x{0100}-\x{FFFF}]/u', '', $string);
    return htmlspecialchars(trim($string), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Get patient ID
$query = "SELECT id FROM students WHERE user_id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $userInfo['id']);
$stmt->execute();
$student = $stmt->fetch(PDO::FETCH_ASSOC);
$patient_id = $student ? $student['id'] : null;

// Get prescriptions with cleaned data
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
    $prescriptions_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Clean each prescription
    foreach ($prescriptions_raw as $presc) {
        $prescriptions[] = [
            'id' => $presc['id'],
            'medication' => clean_output($presc['medication']),
            'dosage' => clean_output($presc['dosage']),
            'duration' => clean_output($presc['duration']),
            'instructions' => clean_output($presc['instructions']),
            'status' => clean_output($presc['status']),
            'doctor_name' => clean_output($presc['doctor_name']),
            'created_at' => $presc['created_at']
        ];
    }
}

if (isset($_GET['print_id'])) {
    $print_id = intval($_GET['print_id']);
    $query = "SELECT p.*, u.name AS doctor_name, pt.date_of_birth, pt.patient_id AS medical_id, u2.name AS student_name FROM prescription_records p LEFT JOIN users u ON p.doctor_id = u.id LEFT JOIN patients pt ON p.patient_id = pt.id LEFT JOIN users u2 ON pt.user_id = u2.id ";

    if ($userInfo['type'] == 'student') {
        $query .= "WHERE p.id = :id AND p.patient_id = :patient_id LIMIT 1";
    } elseif ($userInfo['type'] == 'doctor') {
        $query .= "WHERE p.id = :id AND p.doctor_id = :doctor_id LIMIT 1";
    } else {
        $query .= "WHERE p.id = :id LIMIT 1";
    }

    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $print_id, PDO::PARAM_INT);
    if ($userInfo['type'] == 'student') {
        $stmt->bindParam(':patient_id', $patient_id, PDO::PARAM_INT);
    }
    if ($userInfo['type'] == 'doctor') {
        $stmt->bindParam(':doctor_id', $userInfo['id'], PDO::PARAM_INT);
    }
    $stmt->execute();
    $print_prescription = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($print_prescription) {
        $print_prescription = array_map(function($value) {
            return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }, $print_prescription);

        $patient_name = $print_prescription['student_name'] ?: ($print_prescription['name'] ?? $userInfo['name']);
        $patient_medical_id = $print_prescription['medical_id'] ?: 'N/A';
        $patient_age = 'N/A';
        if (!empty($print_prescription['date_of_birth'])) {
            $dob = new DateTime($print_prescription['date_of_birth']);
            $today = new DateTime('today');
            $patient_age = $dob->diff($today)->y . ' years';
        }

        $prescription_group = isset($print_prescription['prescription_group']) ? $print_prescription['prescription_group'] : null;
        $prescription_items = [];
        if (!empty($prescription_group)) {
            $itemsQuery = "SELECT p.*, u.name AS doctor_name FROM prescription_records p LEFT JOIN users u ON p.doctor_id = u.id WHERE p.prescription_group = :group ORDER BY p.id";
            $itemsStmt = $db->prepare($itemsQuery);
            $itemsStmt->bindParam(':group', $prescription_group);
            $itemsStmt->execute();
            $itemsRaw = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($itemsRaw as $item) {
                $prescription_items[] = array_map(function($value) {
                    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                }, $item);
            }
        } else {
            $prescription_items[] = $print_prescription;
        }

        $record_patient_id = $print_prescription['patient_id'];
        $nurseRecord = null;
        if ($record_patient_id) {
            $stmt = $db->prepare("SELECT * FROM nurse_notes WHERE patient_id = :patient_id ORDER BY created_at DESC LIMIT 1");
            $stmt->bindParam(':patient_id', $record_patient_id, PDO::PARAM_INT);
            $stmt->execute();
            $nurseRecord = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$nurseRecord) {
                $stmt = $db->prepare("SELECT * FROM clinical_examinations WHERE patient_id = :patient_id ORDER BY examination_date DESC LIMIT 1");
                $stmt->bindParam(':patient_id', $record_patient_id, PDO::PARAM_INT);
                $stmt->execute();
                $clinicalRecord = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($clinicalRecord) {
                    $nurseRecord = [
                        'blood_pressure' => $clinicalRecord['blood_pressure'],
                        'heart_rate' => $clinicalRecord['heart_rate'],
                        'temperature' => $clinicalRecord['temperature'],
                        'weight' => $clinicalRecord['weight'],
                        'height' => $clinicalRecord['height'],
                        'notes' => $clinicalRecord['symptoms'],
                        'medication_given' => $clinicalRecord['diagnosis']
                    ];
                }
            }
        }

        $doctor_name = $print_prescription['doctor_name'] ?: 'Not Assigned';
        if ($doctor_name && stripos($doctor_name, 'dr.') === false) {
            $doctor_name = 'Dr. ' . $doctor_name;
        }

        echo "<!DOCTYPE html>\n";
        echo "<html lang=\"en\">\n";
        echo "<head>\n";
        echo "<meta charset=\"UTF-8\">\n";
        echo "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n";
        echo "<title>Print Prescription</title>\n";
        echo "<style>*{margin:0;padding:0;box-sizing:border-box}body{font-family:'Arial',sans-serif;background:#fff;padding:20px;color:#000}@page{margin:8mm} .print-container{position:relative;max-width:900px;margin:0 auto;background:#fff;padding:16px;border:1px solid #1E6A6F;box-shadow:0 0 10px rgba(0,0,0,0.08);display:flex;flex-direction:column;page-break-after:avoid;page-break-inside:avoid;font-size:0.92rem}.print-container::before{content:'';position:absolute;inset:0;background:url('images/icon.png') no-repeat center center / 240px auto;opacity:0.06;pointer-events:none;}.print-header{display:grid;grid-template-columns:minmax(140px,1fr) auto minmax(140px,1fr);gap:14px;align-items:center;padding:12px 20px 12px;margin-bottom:12px;border-bottom:2px solid #1E6A6F;justify-items:center}.header-left{display:flex;flex-direction:column;justify-content:center;align-items:center;gap:8px;text-align:center}.logo-header img{height:80px;width:auto;display:block;margin:0 auto}.header-center{justify-self:center;align-self:center}.header-title{font-size:1.65rem;font-weight:800;color:#0B3B3F;line-height:1.05}.header-subtitle{font-size:1.2rem;color:#000;font-weight:800;line-height:1.1;max-width:220px}.header-contact{display:none}.header-right{border:1px solid #1E6A6F;padding:12px 14px;border-radius:8px;font-size:0.88rem;line-height:1.5}.header-right strong{display:block;margin-bottom:6px;font-size:0.9rem;color:#000}.patient-details{display:grid;grid-template-columns:repeat(3,minmax(auto,1fr));gap:14px;margin-bottom:18px;font-size:0.92rem}.patient-details div{display:flex;gap:4px;align-items:center;min-width:0}.patient-details strong{min-width:0;font-weight:700}.content-wrapper{display:grid;grid-template-columns:0.8fr 2fr;gap:24px;align-items:start;min-height:320px}.left-column{padding:18px 20px 18px 20px;border-right:2px solid #1E6A6F}.right-column{padding:18px 18px 18px 20px}.section-title{color:#000;font-weight:700;margin-top:0;margin-bottom:12px;font-size:1rem}.section-content{white-space:pre-wrap;color:#000;font-size:0.95rem;line-height:1.7}.rx-table{display:grid;gap:10px}.rx-row{display:grid;grid-template-columns:2fr 0.8fr 1.5fr 1fr;gap:8px;align-items:flex-start}.rx-header{font-weight:700;border-bottom:1px solid #ccc;padding-bottom:6px;margin-bottom:6px}.rx-duration{grid-column:1/-1;display:grid;grid-template-columns:120px 1fr;gap:12px;align-items:flex-start;margin-top:8px}.rx-duration strong{font-weight:700;color:#000}.rx-description{line-height:1.6;color:#000}.signature-section{margin-top:30px;display:flex;justify-content:flex-end}.signature-block{display:flex;flex-direction:column;align-items:flex-end;text-align:right}.signature-line{border-bottom:1px solid #000;width:220px;margin-bottom:8px;height:28px}.signature-date{margin-top:10px;font-size:0.95rem;color:#333}.footer-info{text-align:center;margin-top:auto;padding:18px 0 0;border-top:2px solid #1E6A6F;font-size:0.85rem;color:#000;background:#fff}@media print{body{background:#fff;padding:0}.print-container{box-shadow:none;padding:18px;margin:0}}</style>\n";
        echo "</head>\n";
        echo "<body onload=\"setTimeout(function(){ window.print(); }, 250);\">\n";
        echo "<div class=\"print-container\">\n";
        echo "<div class=\"print-header\">\n";
        echo "<div class=\"header-left\">\n";
        echo "<div class=\"header-subtitle\">Taking care of<br>your health is<br>our top priority.</div>\n";
        echo "</div>\n";
        echo "<div class=\"header-center\">\n";
        echo "<div class=\"logo-header\"><img src=\"images/icon.png\" alt=\"AUW Logo\"></div>\n";
        echo "</div>\n";
        echo "<div class=\"header-right\">\n";
        echo "<strong>Doctor</strong>" . $doctor_name . "<br>\n";
        echo "<strong>Date</strong>" . date('d-M-Y', strtotime($print_prescription['created_at'])) . "\n";
        echo "</div>\n";
        echo "</div>\n";
        echo "<div class=\"patient-details\">\n";
        echo "<div><strong>Patient Name:</strong><span>" . $patient_name . "</span></div>\n";
        echo "<div><strong>ID:</strong><span>" . $patient_medical_id . "</span></div>\n";
        echo "<div><strong>Age:</strong><span>" . $patient_age . "</span></div>\n";
        echo "</div>\n";
        echo "<div class=\"content-wrapper\">\n";
        echo "<div class=\"left-column\">\n";
        echo "<div class=\"section-title\">CC/Symptoms</div>\n";
        if (!empty($nurseRecord['notes'])) {
            echo "<div class=\"section-content\">" . htmlspecialchars($nurseRecord['notes'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</div>\n";
        } else {
            echo "<div class=\"section-content\">-</div>\n";
        }
        echo "<div class=\"section-title\" style=\"margin-top:15px\">Ex</div>\n";
        echo "<div class=\"section-content\">\n";
        if ($nurseRecord) {
            echo "BP: " . ($nurseRecord['blood_pressure'] ?? '-') . "<br>\n";
            echo "HR: " . ($nurseRecord['heart_rate'] ? $nurseRecord['heart_rate'] . ' bpm' : '-') . "<br>\n";
            echo "Temp: " . ($nurseRecord['temperature'] ? $nurseRecord['temperature'] . '°C' : '-') . "<br>\n";
            echo "WT: " . ($nurseRecord['weight'] ? $nurseRecord['weight'] . ' kg' : '-') . "<br>\n";
            echo "HT: " . ($nurseRecord['height'] ? $nurseRecord['height'] . ' cm' : '-') . "\n";
        } else {
            echo "N/A\n";
        }
        echo "</div>\n";
        echo "<div class=\"section-title\" style=\"margin-top:15px\">Diagnosis</div>\n";
        echo "<div class=\"section-content\">";
        if (!empty($print_prescription['diagnosis'])) {
            echo htmlspecialchars($print_prescription['diagnosis'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        } else {
            echo "-";
        }
        echo "</div>\n";
        echo "<div class=\"section-title\" style=\"margin-top:15px\">Tests</div>\n";
        echo "<div class=\"section-content\">";
        if (!empty($print_prescription['tests'])) {
            echo htmlspecialchars($print_prescription['tests'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        } else {
            echo "-";
        }
        echo "</div>\n";
        echo "</div>\n";
        echo "<div class=\"right-column\">\n";
        echo "<div class=\"section-title\">Rx</div>\n";
        echo "<div class=\"rx-table\">\n";
        echo "<div class=\"rx-row rx-header\"><div>Medicine</div><div>Form</div><div>Schedule</div><div>Duration</div></div>\n";
        foreach ($prescription_items as $item) {
            echo "<div class=\"rx-row\"><div>" . ($item['medication'] ?? '-') . "</div><div>Tablet</div><div>" . ($item['dosage'] ?? '-') . "";
            if (!empty($item['instructions'])) {
                echo " --- " . $item['instructions'];
            }
            echo "</div><div>" . ($item['duration'] ?? '-') . "</div></div>\n";
        }
        echo "</div>\n";
        echo "</div>\n";
        echo "</div>\n";
        echo "<div class=\"signature-section\">\n";
        echo "<div class=\"signature-block\">\n";
        echo "<div class=\"signature-line\"></div>\n";
        echo "<div>" . htmlspecialchars($doctor_name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</div>\n";
        echo "<div style=\"font-size:0.85rem;color:#666\">Doctor's Signature</div>\n";
        echo "<div class=\"signature-date\">Date: " . htmlspecialchars(date('d-M-Y', strtotime($print_prescription['created_at'])), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . "</div>\n";
        echo "</div>\n";
        echo "</div>\n";
        echo "<div class=\"footer-info\">\n";
        echo "M.M. Ali Road, Chittagong-4000, Bangladesh | Contact: +88 01916 933691\n";
        echo "</div>\n";
        echo "</div>\n";
        echo "</body>\n";
        echo "</html>\n";
        exit;
    }
}

// Get active prescriptions
$active = array_filter($prescriptions, function($p) {
    return $p['status'] == 'active';
});

// Get medicine requests status with cleaned data
$medicine_requests = [];
if ($patient_id) {
    $query = "SELECT mr.*, i.item_name 
              FROM medicine_requests mr
              LEFT JOIN inventory_records i ON mr.medicine_id = i.id
              WHERE mr.patient_id = :patient_id
              ORDER BY mr.request_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $requests_raw = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Clean each request
    foreach ($requests_raw as $req) {
        $medicine_requests[] = [
            'request_date' => $req['request_date'],
            'item_name' => clean_output($req['item_name']),
            'quantity_requested' => $req['quantity_requested'],
            'status' => clean_output($req['status']),
            'dispensed_date' => $req['dispensed_date']
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Prescriptions - AUW Health & Wellness Center</title>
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

.badge-active { background: #d4edda; color: #155724; }
.badge-completed { background: #d1ecf1; color: #0c5460; }
.badge-pending { background: #fff3cd; color: #856404; }
.badge-dispensed { background: #d4edda; color: #155724; }

.prescription-card {
    background: var(--light-gray);
    border-radius: 16px;
    padding: 20px;
    margin-bottom: 15px;
    transition: all 0.3s ease;
}

.prescription-card:hover {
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
                    <span><?php echo clean_output($userInfo['name']); ?></span>
                    <i class="fas fa-chevron-down"></i>
                </div>
            </div>
        </div>
    </div>
</nav>

<main>
    <div class="container">
        <div class="welcome-banner">
            <h1>My Prescriptions</h1>
            <p>View your prescribed medications and treatment plans</p>
        </div>

        <!-- Active Prescriptions -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-prescription"></i> Active Prescriptions
            </div>
            <div class="card-body">
                <?php if (count($active) > 0): ?>
                    <?php foreach ($active as $presc): ?>
                    <div class="prescription-card">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div><strong>Prescription</strong></div>
                            <a href="my_prescriptions.php?print_id=<?php echo $presc['id']; ?>" target="_blank" class="btn btn-outline-primary btn-sm">
                                <i class="fas fa-print"></i> Print
                            </a>
                        </div>
                        <div class="row">
                            <div class="col-md-8">
                                <h5><?php echo clean_output($presc['medication']); ?></h5>
                                <p class="mb-1"><strong>Dosage:</strong> <?php echo clean_output($presc['dosage']); ?></p>
                                <p class="mb-1"><strong>Duration:</strong> <?php echo clean_output($presc['duration']); ?></p>
                                <p class="mb-1"><strong>Prescribed by:</strong> Dr. <?php echo clean_output($presc['doctor_name']); ?></p>
                                <p class="mb-1"><strong>Date:</strong> <?php echo date('M d, Y', strtotime($presc['created_at'])); ?></p>
                                <?php if ($presc['instructions']): ?>
                                <p class="mt-2"><strong>Instructions:</strong> <?php echo clean_output($presc['instructions']); ?></p>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-4 text-end">
                                <span class="badge-status badge-active">Active</span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-4 text-muted">
                        <i class="fas fa-prescription fa-3x mb-3"></i>
                        <p>No active prescriptions.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Prescription History -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-history"></i> Prescription History
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Doctor</th>
                                <th>Medication</th>
                                <th>Dosage</th>
                                <th>Duration</th>
                                <th>Status</th>
                                <th>Action</th>
                            </thead>
                        <tbody>
                            <?php if (count($prescriptions) > 0): ?>
                                <?php foreach ($prescriptions as $presc): ?>
                                <tr>
                                    <td><?php echo date('M d, Y', strtotime($presc['created_at'])); ?></td>
                                    <td>Dr. <?php echo clean_output($presc['doctor_name']); ?></td>
                                    <td><?php echo clean_output($presc['medication']); ?></td>
                                    <td><?php echo clean_output($presc['dosage']); ?></td>
                                    <td><?php echo clean_output($presc['duration']); ?></td>
                                    <td>
                                        <span class="badge-status badge-<?php echo $presc['status']; ?>">
                                            <?php echo ucfirst($presc['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="my_prescriptions.php?print_id=<?php echo $presc['id']; ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                                            <i class="fas fa-print"></i>
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center py-4 text-muted">
                                        <i class="fas fa-prescription me-2"></i> No prescription history
                                    
                                
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Medicine Request Status -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-pills"></i> Medicine Request Status
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Request Date</th>
                                <th>Medicine</th>
                                <th>Quantity</th>
                                <th>Status</th>
                                <th>Dispensed Date</th>
                            </thead>
                        <tbody>
                            <?php if (count($medicine_requests) > 0): ?>
                                <?php foreach ($medicine_requests as $req): ?>
                                <tr>
                                    <td><?php echo $req['request_date']; ?>
                                    <td><?php echo clean_output($req['item_name'] ?? 'N/A'); ?>
                                    <td><?php echo $req['quantity_requested']; ?>
                                    <td>
                                        <span class="badge-status badge-<?php echo $req['status']; ?>">
                                            <?php echo ucfirst($req['status']); ?>
                                        </span>
                                    
                                    <td><?php echo $req['dispensed_date'] ?: '-'; ?>
                            
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">
                                        <i class="fas fa-pills me-2"></i> No medicine requests
                                    
                                
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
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