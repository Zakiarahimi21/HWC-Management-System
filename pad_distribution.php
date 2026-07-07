<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();
Auth::requireRole(['admin', 'nurse']);

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

$message = '';
$error = '';

// Handle pad distribution
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'distribute') {
    $patient_id = $_POST['patient_id'];
    $quantity = $_POST['quantity'];
    $month = date('F Y');
    
    $check = "SELECT id FROM pad_distribution_records WHERE patient_id = :patient_id AND month = :month";
    $check_stmt = $db->prepare($check);
    $check_stmt->bindParam(':patient_id', $patient_id);
    $check_stmt->bindParam(':month', $month);
    $check_stmt->execute();
    
    if ($check_stmt->rowCount() > 0) {
        $error = "Student has already received pads for this month.";
    } else {
        $query = "INSERT INTO pad_distribution_records (patient_id, month, quantity, distribution_date, distributed_by, notes) 
                  VALUES (:patient_id, :month, :quantity, CURDATE(), :distributed_by, :notes)";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':patient_id', $patient_id);
        $stmt->bindParam(':month', $month);
        $stmt->bindParam(':quantity', $quantity);
        $stmt->bindParam(':distributed_by', $userInfo['id']);
        $stmt->bindParam(':notes', $_POST['notes']);
        
        if ($stmt->execute()) {
            $update_inv = "UPDATE inventory_records SET quantity = quantity - :quantity WHERE item_name LIKE '%Sanitary Pads%' LIMIT 1";
            $inv_stmt = $db->prepare($update_inv);
            $inv_stmt->bindParam(':quantity', $quantity);
            $inv_stmt->execute();
            $message = "Pads distributed successfully!";
            if ($userInfo['type'] == 'admin') {
                $log_query = "INSERT INTO admin_records (admin_id, record_type, description, record_date) VALUES (:admin_id, 'inventory', :desc, CURDATE())";
                $log_stmt = $db->prepare($log_query);
                $desc = "Distributed $quantity packs of sanitary pads";
                $log_stmt->bindParam(':admin_id', $userInfo['id']);
                $log_stmt->bindParam(':desc', $desc);
                $log_stmt->execute();
            }
        } else {
            $error = "Error distributing pads.";
        }
    }
}

// Get all pad distributions
$distributions = [];
$query = "SELECT pd.*, u.name as student_name, u2.name as distributor_name 
          FROM pad_distribution_records pd
          JOIN patients p ON pd.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          LEFT JOIN users u2 ON pd.distributed_by = u2.id
          ORDER BY pd.distribution_date DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$distributions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get students for dropdown
$students = [];
$query = "SELECT p.id, u.name FROM patients p JOIN users u ON p.user_id = u.id WHERE u.role = 'student' ORDER BY u.name";
$stmt = $db->prepare($query);
$stmt->execute();
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get summary statistics
$summary = [];
$query = "SELECT 
            COUNT(*) as total_distributions,
            SUM(quantity) as total_pads,
            COUNT(DISTINCT patient_id) as unique_recipients,
            SUM(CASE WHEN MONTH(distribution_date) = MONTH(CURDATE()) THEN quantity ELSE 0 END) as this_month_pads
          FROM pad_distribution_records";
$stmt = $db->prepare($query);
$stmt->execute();
$summary = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pad Distribution - AUW Health & Wellness Center</title>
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
.stat-card { background: var(--white); border-radius: 20px; padding: 20px; text-align: center; box-shadow: 0 5px 15px rgba(0,0,0,0.05); height: 100%; border-bottom: 3px solid var(--primary); }
.stat-card h3 { font-size: 1.8rem; font-weight: 700; }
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
                <div class="search-bar"><div class="input-group"><span class="input-group-text"><i class="fas fa-search"></i></span><input id="site-search" class="form-control" type="search" placeholder="Search pad distributions..." onkeyup="performSearch()"></div></div>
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
            <h1>Pad Distribution Program</h1>
            <p>Manage sanitary pad distribution for students</p>
        </div>

        <?php if ($message): ?><div class="message success"><?php echo $message; ?></div><?php endif; ?>
        <?php if ($error): ?><div class="message error"><?php echo $error; ?></div><?php endif; ?>

        <!-- Summary Statistics -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3"><div class="stat-card"><h3><?php echo $summary['total_distributions']; ?></h3><p>Total Distributions</p></div></div>
            <div class="col-md-3 mb-3"><div class="stat-card"><h3><?php echo $summary['total_pads']; ?></h3><p>Total Pads Distributed</p></div></div>
            <div class="col-md-3 mb-3"><div class="stat-card"><h3><?php echo $summary['unique_recipients']; ?></h3><p>Unique Recipients</p></div></div>
            <div class="col-md-3 mb-3"><div class="stat-card"><h3><?php echo $summary['this_month_pads']; ?></h3><p>This Month Pads</p></div></div>
        </div>

        <!-- Distribution Form -->
        <div class="card">
            <div class="card-header"><i class="fas fa-female"></i> Distribute Pads</div>
            <div class="card-body">
                <form method="POST" action="" class="row g-3">
                    <input type="hidden" name="action" value="distribute">
                    <div class="col-md-5"><label class="form-label">Select Student</label><select name="patient_id" class="form-select" required><option value="">Choose Student</option><?php foreach ($students as $student): ?><option value="<?php echo $student['id']; ?>"><?php echo htmlspecialchars($student['name']); ?></option><?php endforeach; ?></select></div>
                    <div class="col-md-2"><label class="form-label">Quantity</label><input type="number" name="quantity" class="form-control" value="2" min="1" max="4" required></div>
                    <div class="col-md-5"><label class="form-label">Notes</label><input type="text" name="notes" class="form-control" placeholder="Optional notes..."></div>
                    <div class="col-md-12"><button type="submit" class="btn btn-primary">Distribute Pads</button></div>
                </form>
            </div>
        </div>

        <!-- Distribution Records -->
        <div class="card">
            <div class="card-header"><i class="fas fa-history"></i> Distribution Records</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead><tr><th>Date</th><th>Student</th><th>Month</th><th>Quantity</th><th>Distributed By</th><th>Notes</th></tr></thead>
                        <tbody>
                            <?php foreach ($distributions as $dist): ?>
                            <tr><td><?php echo $dist['distribution_date']; ?></td><td><?php echo htmlspecialchars($dist['student_name']); ?></td><td><?php echo $dist['month']; ?></td><td><?php echo $dist['quantity']; ?> packs</td><td><?php echo htmlspecialchars($dist['distributor_name'] ?? 'N/A'); ?></td><td><?php echo htmlspecialchars($dist['notes']); ?></td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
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
    var contentData = { 'distribution': { text: 'Distribute sanitary pads to students.', link: '#', onclick: 'document.querySelector(\'form\').scrollIntoView({behavior: "smooth"})' } };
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
        content.innerHTML = '<div class="text-center text-muted py-3">No results found for "' + query + '". Try: distribution, pads</div>';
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