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

// Get patients for dropdown
$patients = [];
$query = "SELECT p.id, u.name, p.patient_id FROM patients p JOIN users u ON p.user_id = u.id ORDER BY u.name";
$stmt = $db->prepare($query);
$stmt->execute();
$patients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle clinical examination
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'create') {
    $query = "INSERT INTO clinical_examinations (patient_id, doctor_id, examination_date, blood_pressure, 
              heart_rate, temperature, weight, height, symptoms, diagnosis, notes) 
              VALUES (:patient_id, :doctor_id, :examination_date, :blood_pressure, :heart_rate, 
              :temperature, :weight, :height, :symptoms, :diagnosis, :notes)";
    
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $_POST['patient_id']);
    $stmt->bindParam(':doctor_id', $userInfo['id']);
    $stmt->bindParam(':examination_date', $_POST['examination_date']);
    $stmt->bindParam(':blood_pressure', $_POST['blood_pressure']);
    $stmt->bindParam(':heart_rate', $_POST['heart_rate']);
    $stmt->bindParam(':temperature', $_POST['temperature']);
    $stmt->bindParam(':weight', $_POST['weight']);
    $stmt->bindParam(':height', $_POST['height']);
    $stmt->bindParam(':symptoms', $_POST['symptoms']);
    $stmt->bindParam(':diagnosis', $_POST['diagnosis']);
    $stmt->bindParam(':notes', $_POST['notes']);
    
    if ($stmt->execute()) {
        $message = "Clinical examination recorded successfully!";
        
        if (isset($_POST['appointment_id']) && !empty($_POST['appointment_id'])) {
            $update = "UPDATE appointment_records SET status = 'completed' WHERE id = :id";
            $update_stmt = $db->prepare($update);
            $update_stmt->bindParam(':id', $_POST['appointment_id']);
            $update_stmt->execute();
        }
    } else {
        $error = "Error recording examination.";
    }
}

// Get recent examinations
$examinations = [];
$query = "SELECT ce.*, u.name as patient_name 
          FROM clinical_examinations ce
          JOIN patients p ON ce.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          WHERE ce.doctor_id = :doctor_id
          ORDER BY ce.examination_date DESC 
          LIMIT 20";
$stmt = $db->prepare($query);
$stmt->bindParam(':doctor_id', $userInfo['id']);
$stmt->execute();
$examinations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get patient data if selected
$selected_patient = null;
$patient_appointments = [];
if (isset($_GET['patient_id'])) {
    $query = "SELECT p.id, u.name, p.patient_id, p.date_of_birth, p.blood_group, p.medical_history, p.allergies 
              FROM patients p 
              JOIN users u ON p.user_id = u.id 
              WHERE p.id = :patient_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $_GET['patient_id']);
    $stmt->execute();
    $selected_patient = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // Get patient appointments
    $query = "SELECT a.*, u.name as doctor_name 
              FROM appointment_records a
              LEFT JOIN users u ON a.doctor_id = u.id
              WHERE a.patient_id = :patient_id
              ORDER BY a.appointment_date DESC
              LIMIT 5";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $_GET['patient_id']);
    $stmt->execute();
    $patient_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Clinical Examinations - AUW Health & Wellness Center</title>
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
* { margin: 0; padding: 0; box-sizing: border-box; }
body {
    font-family: 'Inter', sans-serif;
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
.navbar-brand img { height: 45px; width: auto; }
.nav-right { display: flex; align-items: center; gap: 15px; }
.search-bar { width: 240px; }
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
.welcome-banner h1 { font-size: 1.8rem; font-weight: 700; margin-bottom: 8px; }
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
.card-body { padding: 25px; }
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
.form-control, .form-select {
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 10px 15px;
}
.form-group { margin-bottom: 15px; }
.form-group label {
    font-size: 0.85rem;
    font-weight: 500;
    margin-bottom: 5px;
    display: block;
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
.table-custom th {
    font-weight: 600;
    font-size: 0.85rem;
    color: var(--text-light);
    padding: 12px 8px;
}
.table-custom td { padding: 12px 8px; vertical-align: middle; }
.patient-info-card {
    background: var(--light-gray);
    border-radius: 16px;
    padding: 20px;
    margin-bottom: 20px;
}
.patient-info-card p { margin-bottom: 8px; }
.patient-info-card i { width: 25px; color: var(--primary); }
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
}
.search-item:hover {
    background: rgba(30, 106, 111, 0.05);
    transform: translateX(3px);
}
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
                <div class="search-bar">
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                        <input id="site-search" class="form-control" type="search" placeholder="Search patients..." onkeyup="performSearch()">
                    </div>
                </div>
                <a href="index.php" class="home-btn">Home</a>
                <a href="doctor_dashboard.php" class="dashboard-btn">Dashboard</a>
                <div class="user-menu" onclick="window.location.href='profile.php'">
                    <i class="fas fa-user-circle"></i>
                    <span>Dr. <?php echo htmlspecialchars($userInfo['name']); ?></span>
                    <i class="fas fa-chevron-down"></i>
                </div>
            </div>
        </div>
    </div>
</nav>

<div id="search-results" style="display:none;"><div class="p-3" id="search-results-content"></div></div>

<main>
    <div class="container">
        <div class="welcome-banner">
            <h1>Clinical Examinations</h1>
            <p>Record and manage patient examinations</p>
        </div>

        <?php if ($message): ?><div class="message success"><?php echo $message; ?></div><?php endif; ?>
        <?php if ($error): ?><div class="message error"><?php echo $error; ?></div><?php endif; ?>

        <div class="row">
            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header"><i class="fas fa-stethoscope"></i> New Examination</div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="create">
                            <input type="hidden" name="appointment_id" value="<?php echo isset($_GET['appointment_id']) ? $_GET['appointment_id'] : ''; ?>">
                            <div class="form-group">
                                <label>Patient *</label>
                                <select name="patient_id" class="form-select" required <?php echo isset($_GET['patient_id']) ? 'disabled' : ''; ?>>
                                    <option value="">Select Patient</option>
                                    <?php foreach ($patients as $patient): ?>
                                    <option value="<?php echo $patient['id']; ?>" <?php echo (isset($_GET['patient_id']) && $_GET['patient_id'] == $patient['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($patient['name']); ?> (<?php echo $patient['patient_id']; ?>)
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (isset($_GET['patient_id'])): ?>
                                <input type="hidden" name="patient_id" value="<?php echo $_GET['patient_id']; ?>">
                                <?php endif; ?>
                            </div>
                            <div class="form-group">
                                <label>Examination Date</label>
                                <input type="date" name="examination_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            <div class="row">
                                <div class="col-md-6"><div class="form-group"><label>Blood Pressure</label><input type="text" name="blood_pressure" class="form-control" placeholder="120/80"></div></div>
                                <div class="col-md-6"><div class="form-group"><label>Heart Rate (bpm)</label><input type="number" name="heart_rate" class="form-control"></div></div>
                            </div>
                            <div class="row">
                                <div class="col-md-4"><div class="form-group"><label>Temp (°C)</label><input type="number" step="0.1" name="temperature" class="form-control"></div></div>
                                <div class="col-md-4"><div class="form-group"><label>Weight (kg)</label><input type="number" step="0.1" name="weight" class="form-control"></div></div>
                                <div class="col-md-4"><div class="form-group"><label>Height (cm)</label><input type="number" step="0.1" name="height" class="form-control"></div></div>
                            </div>
                            <div class="form-group"><label>Symptoms</label><textarea name="symptoms" class="form-control" rows="2"></textarea></div>
                            <div class="form-group"><label>Diagnosis *</label><textarea name="diagnosis" class="form-control" rows="2" required></textarea></div>
                            <div class="form-group"><label>Notes</label><textarea name="notes" class="form-control" rows="2"></textarea></div>
                            <button type="submit" class="btn btn-primary w-100">Save Examination</button>
                        </form>
                    </div>
                </div>
                
                <?php if ($selected_patient): ?>
                <div class="card mt-3">
                    <div class="card-header"><i class="fas fa-user-md"></i> Patient Information</div>
                    <div class="card-body">
                        <div class="patient-info-card">
                            <p><i class="fas fa-user"></i> <strong>Name:</strong> <?php echo htmlspecialchars($selected_patient['name']); ?></p>
                            <p><i class="fas fa-id-card"></i> <strong>Patient ID:</strong> <?php echo $selected_patient['patient_id']; ?></p>
                            <p><i class="fas fa-calendar-alt"></i> <strong>Date of Birth:</strong> <?php echo $selected_patient['date_of_birth'] ?: 'Not provided'; ?></p>
                            <p><i class="fas fa-tint"></i> <strong>Blood Group:</strong> <?php echo $selected_patient['blood_group'] ?: 'Not recorded'; ?></p>
                            <p><i class="fas fa-notes-medical"></i> <strong>Medical History:</strong> <?php echo $selected_patient['medical_history'] ?: 'None'; ?></p>
                            <p><i class="fas fa-allergies"></i> <strong>Allergies:</strong> <?php echo $selected_patient['allergies'] ?: 'None'; ?></p>
                        </div>
                        <a href="prescriptions.php?patient_id=<?php echo $selected_patient['id']; ?>" class="btn btn-primary w-100 mt-3">
                            <i class="fas fa-prescription-bottle-medical me-2"></i> Prescribe Medicine
                        </a>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header"><i class="fas fa-history"></i> Recent Examinations</div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-custom">
                                <thead><tr><th>Date</th><th>Patient</th><th>Blood Pressure</th><th>Heart Rate</th><th>Diagnosis</th></tr></thead>
                                <tbody>
                                    <?php if (count($examinations) > 0): ?>
                                        <?php foreach ($examinations as $exam): ?>
                                        <tr>
                                            <td><?php echo $exam['examination_date']; ?></td>
                                            <td><?php echo htmlspecialchars($exam['patient_name']); ?></td>
                                            <td><?php echo $exam['blood_pressure'] ?: '-'; ?></td>
                                            <td><?php echo $exam['heart_rate'] ?: '-'; ?></td>
                                            <td><?php echo htmlspecialchars(substr($exam['diagnosis'], 0, 40)); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="5" class="text-center py-4 text-muted"><i class="fas fa-folder-open me-2"></i> No examinations found</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                
                <?php if ($selected_patient && count($patient_appointments) > 0): ?>
                <div class="card mt-3">
                    <div class="card-header"><i class="fas fa-calendar-alt"></i> Patient Appointment History</div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-custom">
                                <thead><tr><th>Date</th><th>Doctor</th><th>Status</th></tr></thead>
                                <tbody>
                                    <?php foreach ($patient_appointments as $appt): ?>
                                    <tr>
                                        <td><?php echo $appt['appointment_date']; ?></td>
                                        <td>Dr. <?php echo htmlspecialchars($appt['doctor_name']); ?></td>
                                        <td><span class="badge-status badge-<?php echo $appt['status']; ?>"><?php echo ucfirst($appt['status']); ?></span></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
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
        'examination': { text: 'Record clinical examinations and patient diagnoses.', link: '#', onclick: 'document.querySelector(\'form\').scrollIntoView({behavior: "smooth"})' },
        'patient': { text: 'View patient information and medical history.', link: '#', onclick: 'document.querySelector(\'.patient-info-card\').scrollIntoView({behavior: "smooth"})' },
        'diagnosis': { text: 'Record diagnosis and treatment plans.', link: '#', onclick: 'document.querySelector(\'textarea[name="diagnosis"]\').focus()' },
        'vital signs': { text: 'Record blood pressure, heart rate, temperature, weight, height.', link: '#', onclick: 'document.querySelector(\'input[name="blood_pressure"]\').focus()' }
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
        content.innerHTML = '<div class="text-center text-muted py-3">No results found for "' + query + '". Try: examination, patient, diagnosis</div>';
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