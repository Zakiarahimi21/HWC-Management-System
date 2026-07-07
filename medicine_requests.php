<?php
session_start();
require_once 'config.php';
require_once 'email_service.php';
require_once 'auth.php';

$emailService = new EmailService();
Auth::requireRole(['admin', 'nurse']);

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

$message = '';
$error = '';
$patient_id = isset($_GET['patient_id']) ? $_GET['patient_id'] : null;
$patient_name = null;
if ($patient_id) {
    $patient_query = "SELECT u.name FROM patients p JOIN users u ON p.user_id = u.id WHERE p.id = :patient_id";
    $patient_stmt = $db->prepare($patient_query);
    $patient_stmt->bindParam(':patient_id', $patient_id);
    $patient_stmt->execute();
    $patient = $patient_stmt->fetch(PDO::FETCH_ASSOC);
    $patient_name = $patient ? $patient['name'] : null;
}

// Handle medicine request actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'dispense':
                $query = "UPDATE medicine_requests SET 
                          status = 'dispensed', 
                          quantity_given = :quantity_given, 
                          dispensed_date = CURDATE(), 
                          dispensed_by = :dispensed_by 
                          WHERE id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':quantity_given', $_POST['quantity_given']);
                $stmt->bindParam(':dispensed_by', $userInfo['id']);
                $stmt->bindParam(':id', $_POST['request_id']);
                
                if ($stmt->execute()) {
                    // Update inventory
                    $update_inv = "UPDATE inventory_records SET quantity = quantity - :quantity WHERE id = :medicine_id";
                    $inv_stmt = $db->prepare($update_inv);
                    $inv_stmt->bindParam(':quantity', $_POST['quantity_given']);
                    $inv_stmt->bindParam(':medicine_id', $_POST['medicine_id']);
                    $inv_stmt->execute();
                    
                    $message = "Medicine dispensed successfully!";
                    
                    // Send email notification to student
                    $studentQuery = "SELECT u.name, u.email, u.campus, mr.medicine_name, mr.quantity_requested, mr.quantity_given
                                    FROM medicine_requests mr
                                    JOIN patients p ON mr.patient_id = p.id
                                    JOIN users u ON p.user_id = u.id
                                    WHERE mr.id = :request_id";
                    $studentStmt = $db->prepare($studentQuery);
                    $studentStmt->bindParam(':request_id', $_POST['request_id']);
                    $studentStmt->execute();
                    $studentData = $studentStmt->fetch(PDO::FETCH_ASSOC);

                    if ($studentData) {
                        $subject = "Medicine Ready for Pickup - AUW Health & Wellness Center";
                        $campusLocation = $studentData['campus'] ? $studentData['campus'] . " Campus" : "Main Campus";
                        $emailMessage = "<p>Dear {$studentData['name']},</p>
                                        <p>Your prescribed medicine is now ready for pickup!</p>
                                        <p><strong>Medicine:</strong> {$studentData['medicine_name']}</p>
                                        <p><strong>Quantity Dispensed:</strong> {$studentData['quantity_given']}</p>
                                        <p><strong>Pickup Location:</strong> {$campusLocation} Health & Wellness Center</p>
                                        <p>Please collect your medicine from the Health & Wellness Center at your campus during office hours.</p>
                                        <p><strong>Office Hours:</strong> Monday - Friday, 8:00 AM - 5:00 PM</p>
                                        <p>If you have any questions, please contact the Health & Wellness Center.</p>";
                        $emailService->sendAppointmentNotification($studentData['email'], $studentData['name'], $subject, $emailMessage);
                    }
                    
                    // Log admin action
                    if ($userInfo['type'] == 'admin') {
                        $log_query = "INSERT INTO admin_records (admin_id, record_type, description, record_date) 
                                      VALUES (:admin_id, 'inventory', :desc, CURDATE())";
                        $log_stmt = $db->prepare($log_query);
                        $desc = "Dispensed {$_POST['quantity_given']} units of medicine (Request ID: {$_POST['request_id']})";
                        $log_stmt->bindParam(':admin_id', $userInfo['id']);
                        $log_stmt->bindParam(':desc', $desc);
                        $log_stmt->execute();
                    }
                } else {
                    $error = "Error dispensing medicine.";
                }
                break;
                
            case 'cancel':
                $query = "UPDATE medicine_requests SET status = 'cancelled' WHERE id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':id', $_POST['id']);
                $stmt->execute();
                $message = "Request cancelled successfully.";
                break;
        }
    }
}

// Get all pending medicine requests
$pending_requests = [];
$query = "SELECT mr.*, u.name as patient_name, i.item_name as medicine_name, i.id as medicine_id, i.quantity as available_stock, p.patient_id as patient_num
          FROM medicine_requests mr
          JOIN patients p ON mr.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          LEFT JOIN inventory_records i ON mr.medicine_id = i.id
          WHERE mr.status = 'pending'";
if ($patient_id) {
    $query .= " AND mr.patient_id = :patient_id";
}
$query .= " ORDER BY mr.request_date ASC";
$stmt = $db->prepare($query);
if ($patient_id) {
    $stmt->bindParam(':patient_id', $patient_id);
}
$stmt->execute();
$pending_requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get dispensed history
$history = [];
$query = "SELECT mr.*, u.name as patient_name, i.item_name as medicine_name, u2.name as dispensed_by_name, p.patient_id as patient_num
          FROM medicine_requests mr
          JOIN patients p ON mr.patient_id = p.id
          JOIN users u ON p.user_id = u.id
          LEFT JOIN inventory_records i ON mr.medicine_id = i.id
          LEFT JOIN users u2 ON mr.dispensed_by = u2.id
          WHERE mr.status IN ('dispensed', 'cancelled')";
if ($patient_id) {
    $query .= " AND mr.patient_id = :patient_id";
}
$query .= " ORDER BY mr.dispensed_date DESC, mr.request_date DESC LIMIT 50";
$stmt = $db->prepare($query);
if ($patient_id) {
    $stmt->bindParam(':patient_id', $patient_id);
}
$stmt->execute();
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$stats = [];
$query = "SELECT 
            COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
            COUNT(CASE WHEN status = 'dispensed' THEN 1 END) as dispensed_count,
            COUNT(CASE WHEN status = 'cancelled' THEN 1 END) as cancelled_count,
            SUM(CASE WHEN status = 'dispensed' THEN quantity_given ELSE 0 END) as total_dispensed
          FROM medicine_requests";
$stmt = $db->prepare($query);
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Medicine Requests - AUW Health & Wellness Center</title>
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
.btn-success { background: var(--success); border: none; padding: 5px 15px; border-radius: 20px; color: white; font-size: 0.8rem; }
.btn-success:hover { background: #218838; transform: translateY(-2px); }
.btn-danger { background: var(--danger); border: none; padding: 5px 15px; border-radius: 20px; color: white; font-size: 0.8rem; }
.btn-danger:hover { background: #c82333; transform: translateY(-2px); }
.table-custom th { font-weight: 600; font-size: 0.85rem; color: var(--text-light); padding: 12px 8px; }
.table-custom td { padding: 12px 8px; vertical-align: middle; }
.badge-status { padding: 4px 10px; border-radius: 50px; font-size: 0.7rem; font-weight: 600; }
.badge-pending { background: #fff3cd; color: #856404; }
.badge-dispensed { background: #d4edda; color: #155724; }
.badge-cancelled { background: #f8d7da; color: #721c24; }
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
                <div class="search-bar"><div class="input-group"><span class="input-group-text"><i class="fas fa-search"></i></span><input id="site-search" class="form-control" type="search" placeholder="Search medicine requests..." onkeyup="performSearch()"></div></div>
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
            <h1>Medicine Requests</h1>
            <p>Manage and dispense medicine requests from prescriptions</p>
        </div>

        <?php if ($patient_name): ?><div class="alert alert-info">Showing requests for <strong><?php echo htmlspecialchars($patient_name); ?></strong>.</div><?php endif; ?>
        <?php if ($message): ?><div class="message success"><?php echo $message; ?></div><?php endif; ?>
        <?php if ($error): ?><div class="message error"><?php echo $error; ?></div><?php endif; ?>

        <!-- Statistics -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3"><div class="stat-card"><h3 class="text-warning"><?php echo $stats['pending_count']; ?></h3><p>Pending Requests</p></div></div>
            <div class="col-md-3 mb-3"><div class="stat-card"><h3 class="text-success"><?php echo $stats['dispensed_count']; ?></h3><p>Dispensed</p></div></div>
            <div class="col-md-3 mb-3"><div class="stat-card"><h3 class="text-danger"><?php echo $stats['cancelled_count']; ?></h3><p>Cancelled</p></div></div>
            <div class="col-md-3 mb-3"><div class="stat-card"><h3 class="text-primary"><?php echo $stats['total_dispensed']; ?></h3><p>Total Units Dispensed</p></div></div>
        </div>

        <!-- Pending Requests -->
        <div class="card">
            <div class="card-header"><i class="fas fa-clock"></i> Pending Medicine Requests</div>
            <div class="card-body">
                <?php if (count($pending_requests) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Request Date</th>
                                <th>Patient ID</th>
                                <th>Patient Name</th>
                                <th>Medicine Name</th>
                                <th>Requested Qty</th>
                                <th>Available Stock</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </thead>
                        <tbody>
                            <?php foreach ($pending_requests as $req): ?>
                            <tr>
                                <td><?php echo date('M d, Y', strtotime($req['request_date'])); ?></td>
                                <td><?php echo $req['patient_num']; ?></td>
                                <td><?php echo htmlspecialchars($req['patient_name']); ?></td>
                                <td><strong><?php echo htmlspecialchars($req['medicine_name']); ?></strong></td>
                                <td><?php echo $req['quantity_requested']; ?></td>
                                <td class="<?php echo ($req['available_stock'] < $req['quantity_requested']) ? 'text-danger fw-bold' : 'text-success'; ?>">
                                    <?php echo $req['available_stock'] ?? 0; ?> units
                                    <?php if ($req['available_stock'] < $req['quantity_requested']): ?>
                                    <br><small class="text-danger">Insufficient stock!</small>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge-status badge-pending">Pending</span></td>
                                <td>
                                    <button class="btn btn-success btn-sm" onclick="openDispenseModal(
                                        <?php echo $req['id']; ?>, 
                                        '<?php echo addslashes($req['medicine_name']); ?>', 
                                        <?php echo $req['quantity_requested']; ?>, 
                                        <?php echo $req['medicine_id']; ?>,
                                        <?php echo $req['available_stock'] ?? 0; ?>
                                    )" <?php echo ($req['available_stock'] < $req['quantity_requested']) ? 'disabled' : ''; ?>>
                                        <i class="fas fa-pills"></i> Dispense
                                    </button>
                                    <button class="btn btn-danger btn-sm" onclick="cancelRequest(<?php echo $req['id']; ?>)">
                                        <i class="fas fa-times"></i> Cancel
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="text-center py-4 text-muted">
                    <i class="fas fa-check-circle fa-3x mb-3"></i>
                    <p>No pending medicine requests</p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Dispensing History -->
        <div class="card">
            <div class="card-header"><i class="fas fa-history"></i> Dispensing History</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Request Date</th>
                                <th>Dispensed Date</th>
                                <th>Patient ID</th>
                                <th>Patient Name</th>
                                <th>Medicine Name</th>
                                <th>Requested</th>
                                <th>Dispensed</th>
                                <th>Status</th>
                                <th>Dispensed By</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($history) > 0): ?>
                                <?php foreach ($history as $item): ?>
                                <tr>
                                    <td><small><?php echo date('M d, Y', strtotime($item['request_date'])); ?></small></td>
                                    <td><small><?php echo $item['dispensed_date'] ? date('M d, Y', strtotime($item['dispensed_date'])) : '-'; ?></small></td>
                                    <td><?php echo $item['patient_num']; ?></td>
                                    <td><?php echo htmlspecialchars($item['patient_name']); ?></td>
                                    <td><?php echo htmlspecialchars($item['medicine_name']); ?></td>
                                    <td><?php echo $item['quantity_requested']; ?></td>
                                    <td><?php echo $item['quantity_given'] ?: '-'; ?></td>
                                    <td>
                                        <span class="badge-status badge-<?php echo $item['status']; ?>">
                                            <?php echo ucfirst($item['status']); ?>
                                        </span>
                                    </td>
                                    <td><small><?php echo htmlspecialchars($item['dispensed_by_name'] ?? 'System'); ?></small></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center py-4 text-muted">
                                        <i class="fas fa-history me-2"></i> No dispensing history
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

<!-- Dispense Medicine Modal -->
<div class="modal fade" id="dispenseModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-pills"></i> Dispense Medicine</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="dispense">
                    <input type="hidden" name="request_id" id="dispense_request_id">
                    <input type="hidden" name="medicine_id" id="dispense_medicine_id">
                    
                    <div class="form-group mb-3">
                        <label class="form-label">Medicine Name</label>
                        <input type="text" id="dispense_medicine_name" class="form-control" readonly>
                    </div>
                    
                    <div class="form-group mb-3">
                        <label class="form-label">Requested Quantity</label>
                        <input type="text" id="dispense_requested_qty" class="form-control" readonly>
                    </div>
                    
                    <div class="form-group mb-3">
                        <label class="form-label">Available Stock</label>
                        <input type="text" id="dispense_available_stock" class="form-control" readonly>
                    </div>
                    
                    <div class="form-group mb-3">
                        <label class="form-label">Quantity to Dispense *</label>
                        <input type="number" name="quantity_given" id="dispense_qty" class="form-control" min="1" required>
                        <small class="text-muted">Cannot exceed requested quantity or available stock</small>
                    </div>
                    
                    <div class="form-group mb-3">
                        <label class="form-label">Notes (Optional)</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="Add any notes about this dispensing..."></textarea>
                    </div>
                    
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle"></i> Please verify the medicine and quantity before dispensing.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Confirm Dispense</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Search functionality
function performSearch() {
    var query = document.getElementById('site-search').value.trim().toLowerCase();
    showSearchResults(query);
}

function showSearchResults(query) {
    var container = document.getElementById('search-results');
    var content = document.getElementById('search-results-content');
    
    if (!query) {
        container.style.display = 'none';
        content.innerHTML = '';
        return;
    }

    var searchableContent = [];
    
    var contentData = {
        'pending': { text: 'View and manage pending medicine requests.', link: '#', onclick: 'document.querySelector(\'.card:first-of-type\').scrollIntoView({behavior: "smooth"})' },
        'dispense': { text: 'Dispense medicines to patients.', link: '#', onclick: 'document.querySelector(\'.btn-success\').focus()' },
        'medicine': { text: 'View medicine stock and dispensing history.', link: '#', onclick: 'document.querySelector(\'.card:last-of-type\').scrollIntoView({behavior: "smooth"})' },
        'stock': { text: 'Check available medicine stock levels.', link: '#', onclick: 'document.querySelector(\'.table\').scrollIntoView({behavior: "smooth"})' }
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
        content.innerHTML = '<div class="text-center text-muted py-3">No results found for "' + query + '". Try: pending, dispense, medicine, stock</div>';
        container.style.display = 'block';
    }
}

function openDispenseModal(requestId, medicineName, requestedQty, medicineId, availableStock) {
    document.getElementById('dispense_request_id').value = requestId;
    document.getElementById('dispense_medicine_name').value = medicineName;
    document.getElementById('dispense_requested_qty').value = requestedQty;
    document.getElementById('dispense_medicine_id').value = medicineId;
    document.getElementById('dispense_available_stock').value = availableStock;
    
    var maxQty = Math.min(requestedQty, availableStock);
    document.getElementById('dispense_qty').value = maxQty;
    document.getElementById('dispense_qty').max = maxQty;
    document.getElementById('dispense_qty').min = 1;
    
    var modal = new bootstrap.Modal(document.getElementById('dispenseModal'));
    modal.show();
}

function cancelRequest(requestId) {
    if (confirm('Are you sure you want to cancel this medicine request?')) {
        var form = document.createElement('form');
        form.method = 'POST';
        var actionInput = document.createElement('input');
        actionInput.type = 'hidden';
        actionInput.name = 'action';
        actionInput.value = 'cancel';
        var idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'id';
        idInput.value = requestId;
        form.appendChild(actionInput);
        form.appendChild(idInput);
        document.body.appendChild(form);
        form.submit();
    }
}

function closeSearch() {
    setTimeout(function() {
        var container = document.getElementById('search-results');
        if (container) container.style.display = 'none';
    }, 200);
}

document.addEventListener('click', function(e) {
    var container = document.getElementById('search-results');
    var searchInput = document.getElementById('site-search');
    if (searchInput && !searchInput.contains(e.target) && container && !container.contains(e.target)) {
        container.style.display = 'none';
    }
});

// Validate dispense quantity
document.getElementById('dispense_qty')?.addEventListener('change', function() {
    var max = parseInt(this.max);
    var min = parseInt(this.min);
    var val = parseInt(this.value);
    if (val > max) this.value = max;
    if (val < min) this.value = min;
});
</script>
</body>
</html>