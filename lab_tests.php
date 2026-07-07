<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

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
if ($userInfo['type'] == 'doctor') {
    $query = "SELECT p.id, u.name, p.patient_id FROM patients p JOIN users u ON p.user_id = u.id ORDER BY u.name";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $patients = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Handle lab test actions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    switch ($_POST['action']) {
        case 'request':
            $query = "INSERT INTO lab_records (patient_id, test_name, test_date, status, requested_by) 
                      VALUES (:patient_id, :test_name, :test_date, 'pending', :requested_by)";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':patient_id', $_POST['patient_id']);
            $stmt->bindParam(':test_name', $_POST['test_name']);
            $stmt->bindParam(':test_date', $_POST['test_date']);
            $stmt->bindParam(':requested_by', $userInfo['id']);
            
            if ($stmt->execute()) {
                $message = "Lab test requested successfully!";
            } else {
                $error = "Error requesting lab test.";
            }
            break;
            
        case 'update_result':
            $query = "UPDATE lab_records SET result = :result, result_notes = :result_notes, status = 'completed', performed_by = :performed_by WHERE id = :test_id";
            $stmt = $db->prepare($query);
            $stmt->bindParam(':result', $_POST['result']);
            $stmt->bindParam(':result_notes', $_POST['result_notes']);
            $stmt->bindParam(':performed_by', $userInfo['id']);
            $stmt->bindParam(':test_id', $_POST['test_id']);
            
            if ($stmt->execute()) {
                $message = "Lab result updated successfully!";
            } else {
                $error = "Error updating result.";
            }
            break;
    }
}

// Get lab tests
$lab_tests = [];
if ($userInfo['type'] == 'student' && $patient_id) {
    $query = "SELECT l.*, u.name as doctor_name FROM lab_records l LEFT JOIN users u ON l.requested_by = u.id WHERE l.patient_id = :patient_id ORDER BY l.test_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':patient_id', $patient_id);
    $stmt->execute();
    $lab_tests = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($userInfo['type'] == 'doctor') {
    $query = "SELECT l.*, u.name as patient_name FROM lab_records l JOIN patients p ON l.patient_id = p.id JOIN users u ON p.user_id = u.id WHERE l.requested_by = :doctor_id ORDER BY l.test_date DESC";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':doctor_id', $userInfo['id']);
    $stmt->execute();
    $lab_tests = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $query = "SELECT l.*, u1.name as patient_name, u2.name as doctor_name FROM lab_records l JOIN patients p ON l.patient_id = p.id JOIN users u1 ON p.user_id = u1.id LEFT JOIN users u2 ON l.requested_by = u2.id ORDER BY l.test_date DESC";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $lab_tests = $stmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Lab Tests - AUW Health & Wellness Center</title>
<link rel="icon" href="images/icon.png" type="image/png">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
:root { --primary-dark: #0B3B3F; --primary: #1E6A6F; --primary-light: #2E8B8F; --white: #FFFFFF; --light-gray: #F8F9FA; --text-dark: #2C3E50; --text-light: #6c757d; --border-color: #E9ECEF; --success: #28a745; --danger: #dc3545; --warning: #ffc107; }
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
.badge-completed { background: #d4edda; color: #155724; }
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
                <div class="search-bar"><div class="input-group"><span class="input-group-text"><i class="fas fa-search"></i></span><input id="site-search" class="form-control" type="search" placeholder="Search lab tests..." onkeyup="performSearch()"></div></div>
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
        <div class="welcome-banner"><h1>Laboratory Tests</h1><p>Request and view lab test results</p></div>
        <?php if ($message): ?><div class="message success"><?php echo $message; ?></div><?php endif; ?>
        <?php if ($error): ?><div class="message error"><?php echo $error; ?></div><?php endif; ?>

        <?php if ($userInfo['type'] == 'doctor'): ?>
        <div class="mb-3"><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#requestTestModal"><i class="fas fa-plus"></i> Request Lab Test</button></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header"><i class="fas fa-flask"></i> Lab Test Records</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead><tr><th>Date</th><th><?php echo ($userInfo['type'] == 'student') ? 'Requested By' : 'Patient'; ?></th><th>Test Name</th><th>Status</th><th>Result</th><?php if ($userInfo['type'] == 'nurse' || $userInfo['type'] == 'admin'): ?><th>Action</th><?php endif; ?></tr></thead>
                        <tbody>
                            <?php if (count($lab_tests) > 0): ?>
                                <?php foreach ($lab_tests as $test): ?>
                                <tr><td><?php echo $test['test_date']; ?></td>
                                    <td><?php if ($userInfo['type'] == 'student'): ?>Dr. <?php echo htmlspecialchars($test['doctor_name'] ?? 'Unknown'); ?><?php else: ?><?php echo htmlspecialchars($test['patient_name']); ?><?php endif; ?></td>
                                    <td><?php echo htmlspecialchars($test['test_name']); ?></td>
                                    <td><span class="badge-status badge-<?php echo $test['status']; ?>"><?php echo ucfirst($test['status']); ?></span></td>
                                    <td><?php if ($test['result']): ?><?php echo htmlspecialchars(substr($test['result'], 0, 50)); ?><?php else: ?><span class="text-muted">Pending</span><?php endif; ?></td>
                                    <?php if (($userInfo['type'] == 'nurse' || $userInfo['type'] == 'admin') && $test['status'] == 'pending'): ?>
                                    <td><button class="btn btn-primary btn-sm" onclick="openResultModal(<?php echo $test['id']; ?>, '<?php echo htmlspecialchars($test['test_name']); ?>')">Enter Result</button></td>
                                    <?php elseif ($userInfo['type'] == 'nurse' || $userInfo['type'] == 'admin'): ?><td>-</td><?php endif; ?>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr><td colspan="6" class="text-center py-4 text-muted"><i class="fas fa-flask me-2"></i> No lab tests found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>

<div class="modal fade" id="requestTestModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Request Lab Test</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="request">
                    <div class="form-group"><label>Patient *</label><select name="patient_id" class="form-select" required><option value="">Select Patient</option><?php foreach ($patients as $patient): ?><option value="<?php echo $patient['id']; ?>"><?php echo htmlspecialchars($patient['name']); ?> (<?php echo $patient['patient_id']; ?>)</option><?php endforeach; ?></select></div>
                    <div class="form-group"><label>Test Name *</label><input type="text" name="test_name" class="form-control" required placeholder="e.g., Complete Blood Count, COVID-19 Test"></div>
                    <div class="form-group"><label>Test Date</label><input type="date" name="test_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Request Test</button></div>
            </form>
        </div>
    </div>
</div>

<div class="modal fade" id="resultModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Enter Lab Result</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="update_result">
                    <input type="hidden" name="test_id" id="result_test_id">
                    <div class="form-group"><label>Test Name</label><input type="text" id="result_test_name" class="form-control" readonly></div>
                    <div class="form-group"><label>Test Result *</label><textarea name="result" class="form-control" rows="3" required placeholder="Enter the test result details..."></textarea></div>
                    <div class="form-group"><label>Result Notes / Interpretation</label><textarea name="result_notes" class="form-control" rows="2" placeholder="Add any additional notes or interpretation..."></textarea></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Result</button></div>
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
        'lab test': { text: 'Request and view laboratory test results.', link: '#', onclick: 'document.querySelector(\'.card\').scrollIntoView({behavior: "smooth"})' },
        'result': { text: 'Enter lab test results with detailed notes.', link: '#', onclick: 'document.querySelector(\'.btn-primary\').scrollIntoView({behavior: "smooth"})' }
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
        content.innerHTML = '<div class="text-center text-muted py-3">No results found for "' + query + '". Try: lab test, result</div>';
        container.style.display = 'block';
    }
}
function openResultModal(testId, testName) {
    document.getElementById('result_test_id').value = testId;
    document.getElementById('result_test_name').value = testName;
    var modal = new bootstrap.Modal(document.getElementById('resultModal'));
    modal.show();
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