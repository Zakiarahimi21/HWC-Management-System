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

// Get today's patients for dropdown
$today_patients = [];
$query = "SELECT a.*, u.name as patient_name, p.patient_id as patient_num, p.id as patient_id_num
          FROM appointment_records a
          JOIN patients p ON a.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          WHERE a.appointment_date = CURDATE() AND a.status = 'approved'
          ORDER BY a.appointment_time ASC";
$stmt = $db->prepare($query);
$stmt->execute();
$today_patients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all patients for manual selection
$all_patients = [];
$query = "SELECT p.id, u.name, p.patient_id FROM patients p JOIN users u ON p.user_id = u.id ORDER BY u.name";
$stmt = $db->prepare($query);
$stmt->execute();
$all_patients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get patient details for age (AJAX)
if (isset($_GET['get_patient_age']) && isset($_GET['patient_id'])) {
    $patient_id = intval($_GET['patient_id']);
    $query = "SELECT p.date_of_birth, p.patient_id, u.name as patient_name FROM patients p JOIN users u ON p.user_id = u.id WHERE p.id = :patient_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id, PDO::PARAM_INT);
    $stmt->execute();
    $patient = $stmt->fetch(PDO::FETCH_ASSOC);
    $age = 'N/A';
    if ($patient && !empty($patient['date_of_birth'])) {
        $dob = new DateTime($patient['date_of_birth']);
        $age = $dob->diff(new DateTime('today'))->y . ' years';
    }
    header('Content-Type: application/json');
    echo json_encode(['age' => $age, 'patient_id' => $patient['patient_id'] ?? '', 'patient_name' => $patient['patient_name'] ?? '']);
    exit();
}

// Get appointments for patient (AJAX)
if (isset($_GET['get_appointments']) && isset($_GET['patient_id'])) {
    $patient_id = $_GET['patient_id'];
    $query = "SELECT a.id, a.appointment_date, a.appointment_time, u.name as doctor_name 
              FROM appointment_records a
              LEFT JOIN users u ON a.doctor_id = u.id
              WHERE a.patient_id = :patient_id AND a.status IN ('approved', 'completed')
              ORDER BY a.appointment_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    header('Content-Type: application/json');
    echo json_encode($appointments);
    exit();
}

// Handle vital signs recording
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'add_vitals':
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
            
        case 'update_vitals':
            $query = "UPDATE nurse_notes SET blood_pressure = :blood_pressure, heart_rate = :heart_rate, temperature = :temperature, oxygen_saturation = :oxygen_saturation, weight = :weight, height = :height, notes = :notes, medication_given = :medication_given WHERE id = :id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':blood_pressure', $_POST['blood_pressure']);
            $stmt->bindParam(':heart_rate', $_POST['heart_rate']);
            $stmt->bindParam(':temperature', $_POST['temperature']);
            $stmt->bindParam(':oxygen_saturation', $_POST['oxygen_saturation']);
            $stmt->bindParam(':weight', $_POST['weight']);
            $stmt->bindParam(':height', $_POST['height']);
            $stmt->bindParam(':notes', $_POST['notes']);
            $stmt->bindParam(':medication_given', $_POST['medication_given']);
            $stmt->bindParam(':id', $_POST['id']);
            $stmt->execute();
            $message = "Vital signs updated!";
            break;
    }
}

// Get recent nurse notes
$notes = [];
$query = "SELECT n.*, u.name as patient_name, u2.name as nurse_name, p.date_of_birth 
          FROM nurse_notes n
          JOIN patients p ON n.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          LEFT JOIN users u2 ON n.nurse_id = u2.id
          ORDER BY n.created_at DESC
          LIMIT 30";
$stmt = $db->prepare($query);
$stmt->execute();
$notes = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Nurse Notes - AUW Health & Wellness Center</title>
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
.vitals-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px; }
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
    .vitals-grid { grid-template-columns: repeat(2, 1fr); }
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
                <a href="nurse_dashboard.php" class="dashboard-btn">Dashboard</a>
                <div class="user-menu" onclick="window.location.href='profile.php'"><i class="fas fa-user-circle"></i><span><?php echo htmlspecialchars($userInfo['name']); ?></span><i class="fas fa-chevron-down"></i></div>
            </div>
        </div>
    </div>
</nav>

<div id="search-results" style="display:none;"><div class="p-3" id="search-results-content"></div></div>

<main>
    <div class="container">
        <div class="welcome-banner">
            <h1>Nurse Notes & Vital Signs</h1>
            <p>Record patient observations and vital measurements</p>
        </div>

        <?php if ($message): ?><div class="message success"><?php echo $message; ?></div><?php endif; ?>
        <?php if ($error): ?><div class="message error"><?php echo $error; ?></div><?php endif; ?>

        <div class="row">
            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header"><i class="fas fa-stethoscope"></i> Record Vital Signs</div>
                    <div class="card-body">
                        <form method="POST" action="" id="vitalsForm">
                            <input type="hidden" name="action" value="add_vitals">
                            <div class="form-group">
                                <label>Select Patient *</label>
                                <select name="patient_id" id="patient_select" class="form-select" required>
                                    <option value="">Choose patient...</option>
                                    <optgroup label="Today's Patients">
                                        <?php foreach ($today_patients as $patient): ?>
                                        <option value="<?php echo $patient['patient_id_num']; ?>"><?php echo htmlspecialchars($patient['patient_name']); ?> (<?php echo $patient['patient_num']; ?>) - Today</option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                    <optgroup label="All Patients">
                                        <?php foreach ($all_patients as $patient): ?>
                                        <option value="<?php echo $patient['id']; ?>"><?php echo htmlspecialchars($patient['name']); ?> (<?php echo $patient['patient_id']; ?>)</option>
                                        <?php endforeach; ?>
                                    </optgroup>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Appointment (Optional)</label>
                                <select name="appointment_id" id="appointment_select" class="form-select">
                                    <option value="">Select appointment (optional)</option>
                                </select>
                            </div>
                            <div class="vitals-grid">
                                <div class="form-group"><label>Blood Pressure (mmHg)</label><input type="text" name="blood_pressure" class="form-control" placeholder="120/80"></div>
                                <div class="form-group"><label>Heart Rate (bpm)</label><input type="number" name="heart_rate" class="form-control" placeholder="72"></div>
                                <div class="form-group"><label>Temperature (°C)</label><input type="number" step="0.1" name="temperature" class="form-control" placeholder="36.6"></div>
                                <div class="form-group"><label>Oxygen Saturation (%)</label><input type="number" name="oxygen_saturation" class="form-control" placeholder="98"></div>
                                <div class="form-group"><label>Weight (kg)</label><input type="number" step="0.1" name="weight" class="form-control" placeholder="65"></div>
                                <div class="form-group"><label>Height (cm)</label><input type="number" step="0.1" name="height" class="form-control" placeholder="165"></div>
                            </div>
                            <div class="form-group"><label>Age</label><input type="text" id="patient_age" class="form-control" readonly placeholder="Select a patient first"></div>
                            <div class="form-group"><label>Medication Given</label><input type="text" name="medication_given" class="form-control" placeholder="Medicines administered"></div>
                            <div class="form-group"><label>Nurse Notes</label><textarea name="notes" class="form-control" rows="3" placeholder="Any observations or concerns..."></textarea></div>
                            <button type="submit" class="btn btn-primary w-100">Record Vital Signs</button>
                        </form>
                    </div>
                </div>
            </div>
            
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header"><i class="fas fa-history"></i> Recent Vital Signs Records</div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-custom">
                                <thead><tr><th>Date & Time</th><th>Patient</th><th>Age</th><th>Nurse</th><th>Blood Pressure</th><th>Heart Rate</th><th>Temperature</th><th>Oxygen</th><th>Notes</th></thead>
                                <tbody>
                                    <?php foreach ($notes as $note): ?>
                                    <tr>
                                        <td><small><?php echo date('M d, H:i', strtotime($note['created_at'])); ?></small></td>
                                        <td><?php echo htmlspecialchars($note['patient_name']); ?></td>
                                        <td><?php echo !empty($note['date_of_birth']) ? (new DateTime($note['date_of_birth']))->diff(new DateTime('today'))->y . ' yrs' : '-'; ?></td>
                                        <td><?php echo htmlspecialchars($note['nurse_name']); ?></td>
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
            </div>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Load appointments when patient is selected
document.getElementById('patient_select').addEventListener('change', function() {
    var patientId = this.value;
    var appointmentSelect = document.getElementById('appointment_select');
    var ageInput = document.getElementById('patient_age');
    if (patientId) {
        fetch('nurse_notes.php?get_appointments=1&patient_id=' + patientId)
            .then(response => response.json())
            .then(data => {
                appointmentSelect.innerHTML = '<option value="">Select appointment (optional)</option>';
                data.forEach(function(app) {
                    appointmentSelect.innerHTML += '<option value="' + app.id + '">' + app.appointment_date + ' ' + app.appointment_time + ' - Dr. ' + app.doctor_name + '</option>';
                });
            });
        fetch('nurse_notes.php?get_patient_age=1&patient_id=' + patientId)
            .then(response => response.json())
            .then(data => {
                ageInput.value = data.age || 'N/A';
            });
    } else {
        appointmentSelect.innerHTML = '<option value="">Select appointment (optional)</option>';
        ageInput.value = '';
    }
});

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
        'vital signs': { text: 'Record patient vital signs including BP, heart rate, temperature.', link: '#', onclick: 'document.querySelector(\'select[name="patient_id"]\').focus()' },
        'blood pressure': { text: 'Record blood pressure readings.', link: '#', onclick: 'document.querySelector(\'input[name="blood_pressure"]\').focus()' },
        'temperature': { text: 'Record body temperature.', link: '#', onclick: 'document.querySelector(\'input[name="temperature"]\').focus()' }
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
        content.innerHTML = '<div class="mb-2 fw-bold border-bottom pb-2" style="color: #1E6A6F;"><i class="fas fa-search"></i> Search results for "' + query + '":</div>' + searchableContent.slice(0, 5).join('');
        container.style.display = 'block';
    } else {
        content.innerHTML = '<div class="text-center text-muted py-3">No results found for "' + query + '". Try: vital signs, blood pressure</div>';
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