<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

// Ensure support for grouped multi-medicine prescriptions
try {
    $columnCheck = $db->query("SHOW COLUMNS FROM prescription_records LIKE 'prescription_group'")->fetch(PDO::FETCH_ASSOC);
    if (!$columnCheck) {
        $db->exec("ALTER TABLE prescription_records ADD COLUMN prescription_group VARCHAR(50) DEFAULT NULL");
    }
    $testsColumn = $db->query("SHOW COLUMNS FROM prescription_records LIKE 'tests'")->fetch(PDO::FETCH_ASSOC);
    if (!$testsColumn) {
        $db->exec("ALTER TABLE prescription_records ADD COLUMN tests TEXT DEFAULT NULL");
    }
} catch (Throwable $e) {
    // In case of older MySQL version or permissions issues, continue without breaking the page.
}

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

// Get patients for doctor dropdown
$patients = [];
$selected_patient_id = null;
if ($userInfo['type'] == 'doctor') {
    $query = "SELECT p.id, u.name, p.patient_id FROM patients p JOIN users u ON p.user_id = u.id ORDER BY u.name";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $patients = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (isset($_GET['patient_id']) && !empty($_GET['patient_id'])) {
        $selected_patient_id = intval($_GET['patient_id']);
    }
}

// Get medicines for dropdown - Removed since using text input instead
// No longer needed with medication name text input

// Handle prescription
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] == 'create') {
        $groupId = bin2hex(random_bytes(8));
        $patientId = $_POST['patient_id'];
        $diagnosis = trim($_POST['diagnosis']);
        $tests = trim($_POST['tests'] ?? '');
        $notes = trim($_POST['company']);

        $medications = $_POST['medication'] ?? [];
        $dosages = $_POST['dosage'] ?? [];
        $durations = $_POST['duration'] ?? [];
        $instructions = $_POST['instructions'] ?? [];
        $quantities = $_POST['quantity'] ?? [];

        $insertQuery = "INSERT INTO prescription_records (doctor_id, patient_id, patient_identifier, medication, dosage, duration, instructions, diagnosis, tests, notes, prescription_group) 
                        VALUES (:doctor_id, :patient_id, :patient_identifier, :medication, :dosage, :duration, :instructions, :diagnosis, :tests, :notes, :prescription_group)";
        $insertStmt = $db->prepare($insertQuery);
        $insertStmt->bindParam(':doctor_id', $userInfo['id']);
        $insertStmt->bindParam(':patient_id', $patientId);
        $insertStmt->bindParam(':patient_identifier', $patientId);
        $insertStmt->bindParam(':diagnosis', $diagnosis);
        $insertStmt->bindParam(':tests', $tests);
        $insertStmt->bindParam(':notes', $notes);
        $insertStmt->bindParam(':prescription_group', $groupId);

        $createdCount = 0;
        foreach ($medications as $index => $medication) {
            $medication = trim($medication);
            if ($medication === '') {
                continue;
            }
            $dosage = trim($dosages[$index] ?? '');
            $duration = trim($durations[$index] ?? '');
            $instruction = trim($instructions[$index] ?? '');

            $insertStmt->bindParam(':medication', $medication);
            $insertStmt->bindParam(':dosage', $dosage);
            $insertStmt->bindParam(':duration', $duration);
            $insertStmt->bindParam(':instructions', $instruction);

            if ($insertStmt->execute()) {
                $createdCount++;
                $prescriptionId = $db->lastInsertId();
                $quantity = max(1, intval($quantities[$index] ?? 1));

                $medicineQuery = "INSERT INTO medicine_requests (prescription_id, patient_id, medicine_name, quantity_requested, status, request_date) 
                                  VALUES (:prescription_id, :patient_id, :medicine_name, :quantity, 'pending', CURDATE())";
                $medicineStmt = $db->prepare($medicineQuery);
                $medicineStmt->bindParam(':prescription_id', $prescriptionId);
                $medicineStmt->bindParam(':patient_id', $patientId);
                $medicineStmt->bindParam(':medicine_name', $medication);
                $medicineStmt->bindParam(':quantity', $quantity);
                $medicineStmt->execute();
            }
        }

        if ($createdCount > 0) {
            $message = "Prescription created successfully with {$createdCount} medicine(s)!";
        } else {
            $error = "Error creating prescription. Please add at least one medicine.";
        }
    }
}

// Get prescriptions
$prescriptions = [];
if ($userInfo['type'] == 'student' && $patient_id) {
    $query = "SELECT p.*, u.name as doctor_name FROM prescription_records p LEFT JOIN users u ON p.doctor_id = u.id WHERE p.patient_id = :patient_id ORDER BY p.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $prescriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($userInfo['type'] == 'doctor') {
    $query = "SELECT p.*, u.name as patient_name FROM prescription_records p JOIN patients pt ON p.patient_id = pt.id JOIN users u ON pt.user_id = u.id WHERE p.doctor_id = :doctor_id ORDER BY p.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':doctor_id', $userInfo['id']);
    $stmt->execute();
    $prescriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($userInfo['type'] == 'admin' || $userInfo['type'] == 'nurse') {
    $query = "SELECT p.*, u1.name as patient_name, u2.name as doctor_name FROM prescription_records p JOIN patients pt ON p.patient_id = pt.id JOIN users u1 ON pt.user_id = u1.id LEFT JOIN users u2 ON p.doctor_id = u2.id ORDER BY p.created_at DESC";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $prescriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Prescriptions - AUW Health & Wellness Center</title>
<link rel="icon" href="images/icon.png" type="image/png">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
:root { --primary-dark: #0B3B3F; --primary: #1E6A6F; --primary-light: #2E8B8F; --white: #FFFFFF; --light-gray: #F8F9FA; --text-dark: #2C3E50; --text-light: #6c757d; --border-color: #E9ECEF; --success: #28a745; --danger: #dc3545; }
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
.badge-status { padding: 4px 10px; border-radius: 50px; font-size: 0.7rem; font-weight: 600; background: #d4edda; color: #155724; }
.modal-content { border-radius: 20px; }
.modal-header { background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%); color: var(--white); border-radius: 20px 20px 0 0; }
.modal-header .btn-close { filter: brightness(0) invert(1); }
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
                <div class="search-bar"><div class="input-group"><span class="input-group-text"><i class="fas fa-search"></i></span><input id="site-search" class="form-control" type="search" placeholder="Search prescriptions..." onkeyup="performSearch()"></div></div>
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
        <div class="welcome-banner"><h1>Prescriptions</h1><p>Manage and view medical prescriptions</p></div>
        <?php if ($message): ?><div class="message success"><?php echo $message; ?></div><?php endif; ?>
        <?php if ($error): ?><div class="message error"><?php echo $error; ?></div><?php endif; ?>

        <?php if ($userInfo['type'] == 'doctor'): ?>
        <div class="mb-3"><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newPrescriptionModal"><i class="fas fa-plus"></i> Write New Prescription</button></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header"><i class="fas fa-prescription"></i> Prescription Records</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead><tr><th>Date</th><th><?php echo ($userInfo['type'] == 'student') ? 'Doctor' : 'Patient'; ?></th><th>Medication</th><th>Dosage</th><th>Duration</th><th>Status</th><th>Action</th></tr></thead>
                        <tbody>
                            <?php if (count($prescriptions) > 0): ?>
                                <?php foreach ($prescriptions as $prescription): ?>
                                <tr><td><?php echo date('M d, Y', strtotime($prescription['created_at'])); ?></td>
                                    <td><?php if ($userInfo['type'] == 'student'): ?>Dr. <?php echo htmlspecialchars($prescription['doctor_name'] ?? 'Unknown'); ?><?php else: ?><?php echo htmlspecialchars($prescription['patient_name']); ?><?php endif; ?></td>
                                    <td><?php echo htmlspecialchars($prescription['medication']); ?></td>
                                    <td><?php echo htmlspecialchars($prescription['dosage']); ?></td>
                                    <td><?php echo htmlspecialchars($prescription['duration']); ?></td>
                                    <td><span class="badge-status">Active</span></td>
                                    <td><a href="my_prescriptions.php?print_id=<?php echo $prescription['id']; ?>" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="fas fa-print"></i> Print</a></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="7" class="text-center py-4 text-muted"><i class="fas fa-prescription me-2"></i> No prescriptions found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>

<div class="modal fade" id="newPrescriptionModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Write New Prescription</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="create">
                    <div class="row">
                        <div class="col-md-6"><div class="form-group"><label>Patient *</label><select name="patient_id" class="form-select" required><option value="">Select Patient</option><?php foreach ($patients as $patient): ?><option value="<?php echo $patient['id']; ?>" <?php echo ($selected_patient_id && $selected_patient_id == $patient['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($patient['name']); ?> (<?php echo $patient['patient_id']; ?>)</option><?php endforeach; ?></select></div></div>
                        <div class="col-md-6"><div class="form-group"><label>Company/Manufacturer</label><input type="text" name="company" class="form-control" placeholder="e.g., Pharma Inc."></div></div>
                    </div>
                    <div class="form-group"><label>Diagnosis</label><textarea name="diagnosis" class="form-control" rows="2" required></textarea></div>
                    <div class="form-group"><label>Tests</label><textarea name="tests" class="form-control" rows="2" placeholder="Add any requested laboratory or imaging tests"></textarea></div>
                    <div class="form-text text-muted mb-3">Diagnosis and Tests are separate fields and will both appear in the Test/Diagnostic section of the printed prescription.</div>
                    <div id="medicine-items">
                        <div class="medicine-item row align-items-end g-3 mb-3">
                            <div class="col-md-4"><label>Medication Name *</label><input type="text" name="medication[]" class="form-control" required></div>
                            <div class="col-md-2"><label>Breakfast</label><select name="breakfast[]" class="form-select medicine-schedule"><option value="1">1</option><option value="0">0</option></select></div>
                            <div class="col-md-2"><label>Lunch</label><select name="lunch[]" class="form-select medicine-schedule"><option value="1">1</option><option value="0">0</option></select></div>
                            <div class="col-md-2"><label>Dinner</label><select name="dinner[]" class="form-select medicine-schedule"><option value="1">1</option><option value="0">0</option></select></div>
                            <div class="col-md-2"><label>Dosage</label><input type="text" name="dosage[]" class="form-control dosage-output" readonly placeholder="1+1+1" value="1+1+1"></div>
                            <div class="col-md-4"><label>Duration</label><input type="text" name="duration[]" class="form-control" placeholder="e.g., 7 days"></div>
                            <div class="col-md-2"><label>Quantity</label><input type="number" name="quantity[]" class="form-control" value="1" min="1"></div>
                            <div class="col-md-2"><button type="button" class="btn btn-danger w-100 remove-medicine" style="margin-top: 28px;">Remove</button></div>
                            <div class="col-12"><label>Instructions</label><textarea name="instructions[]" class="form-control" rows="2" placeholder="Breakfast / Lunch / Dinner dosing, take with food."></textarea></div>
                        </div>
                    </div>
                    <button type="button" class="btn btn-outline-secondary mb-3" id="addMedicineBtn"><i class="fas fa-plus"></i> Add Medicine</button>
                    <div class="form-text text-muted">Use the 0/1 schedule to generate dosage in the format breakfast+lunch+dinner, e.g. 1+0+1.</div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Create Prescription</button></div>
            </form>
        </div>
    </div>
</div>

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
        'prescription': { text: 'View and manage medical prescriptions.', link: '#', onclick: 'document.querySelector(\'.card\').scrollIntoView({behavior: "smooth"})' },
        'medication': { text: 'View prescribed medications and dosages.', link: '#', onclick: 'document.querySelector(\'.card\').scrollIntoView({behavior: "smooth"})' }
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
        content.innerHTML = '<div class="text-center text-muted py-3">No results found for "' + query + '". Try: prescription, medication</div>';
        container.style.display = 'block';
    }
}
function updateRowDosage(row) {
    var breakfastSelect = row.querySelector('select[name="breakfast[]"]');
    var lunchSelect = row.querySelector('select[name="lunch[]"]');
    var dinnerSelect = row.querySelector('select[name="dinner[]"]');
    var dosageInput = row.querySelector('.dosage-output');
    if (!breakfastSelect || !lunchSelect || !dinnerSelect || !dosageInput) {
        return;
    }
    var breakfast = breakfastSelect.value || '0';
    var lunch = lunchSelect.value || '0';
    var dinner = dinnerSelect.value || '0';
    dosageInput.value = breakfast + '+' + lunch + '+' + dinner;
}

function bindMedicineRowEvents(row) {
    row.querySelectorAll('.medicine-schedule').forEach(function(select) {
        select.addEventListener('change', function() { updateRowDosage(row); });
    });
    var removeBtn = row.querySelector('.remove-medicine');
    if (removeBtn) {
        removeBtn.addEventListener('click', function() {
            var items = document.querySelectorAll('#medicine-items .medicine-item');
            if (items.length > 1) {
                row.remove();
            }
        });
    }
}

function addMedicineRow() {
    var container = document.getElementById('medicine-items');
    var row = document.createElement('div');
    row.className = 'medicine-item row align-items-end g-3 mb-3';
    row.innerHTML = '<div class="col-md-4"><label>Medication Name *</label><input type="text" name="medication[]" class="form-control" required></div>' +
                    '<div class="col-md-2"><label>Breakfast</label><select name="breakfast[]" class="form-select medicine-schedule"><option value="1">1</option><option value="0">0</option></select></div>' +
                    '<div class="col-md-2"><label>Lunch</label><select name="lunch[]" class="form-select medicine-schedule"><option value="1">1</option><option value="0">0</option></select></div>' +
                    '<div class="col-md-2"><label>Dinner</label><select name="dinner[]" class="form-select medicine-schedule"><option value="1">1</option><option value="0">0</option></select></div>' +
                    '<div class="col-md-2"><label>Dosage</label><input type="text" name="dosage[]" class="form-control dosage-output" readonly placeholder="1+1+1" value="1+1+1"></div>' +
                    '<div class="col-md-4"><label>Duration</label><input type="text" name="duration[]" class="form-control" placeholder="e.g., 7 days"></div>' +
                    '<div class="col-md-2"><label>Quantity</label><input type="number" name="quantity[]" class="form-control" value="1" min="1"></div>' +
                    '<div class="col-md-2"><button type="button" class="btn btn-danger w-100 remove-medicine" style="margin-top: 28px;">Remove</button></div>' +
                    '<div class="col-12"><label>Instructions</label><textarea name="instructions[]" class="form-control" rows="2" placeholder="Breakfast / Lunch / Dinner dosing, take with food."></textarea></div>';
    container.appendChild(row);
    bindMedicineRowEvents(row);
    updateRowDosage(row);
}

var addMedicineBtn = document.getElementById('addMedicineBtn');
if (addMedicineBtn) {
    addMedicineBtn.addEventListener('click', addMedicineRow);
}

var initialRow = document.querySelector('#medicine-items .medicine-item');
if (initialRow) {
    bindMedicineRowEvents(initialRow);
    updateRowDosage(initialRow);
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