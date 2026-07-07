<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();
Auth::requireRole('admin');

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

$message = '';

// Clear logs if requested
if (isset($_GET['clear']) && $_GET['clear'] == 'all') {
    if (isset($_GET['confirm']) && $_GET['confirm'] == 'yes') {
        $query = "DELETE FROM admin_records WHERE record_date < DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        $stmt = $db->prepare($query);
        $stmt->execute();
        $message = "Old records cleared (kept last 30 days).";
    }
}

// Get filter parameters
$filter_type = isset($_GET['type']) ? $_GET['type'] : 'all';
$filter_date = isset($_GET['date']) ? $_GET['date'] : '';

// Build query
$query = "SELECT * FROM admin_records WHERE 1=1";
$params = [];

if ($filter_type != 'all') {
    $query .= " AND record_type = :record_type";
    $params[':record_type'] = $filter_type;
}
if ($filter_date) {
    $query .= " AND DATE(created_at) = :record_date";
    $params[':record_date'] = $filter_date;
}

$query .= " ORDER BY created_at DESC LIMIT 100";
$stmt = $db->prepare($query);
foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->execute();
$logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get statistics
$query = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN record_type = 'user_management' THEN 1 ELSE 0 END) as user_management,
            SUM(CASE WHEN record_type = 'appointment' THEN 1 ELSE 0 END) as appointment,
            SUM(CASE WHEN record_type = 'inventory' THEN 1 ELSE 0 END) as inventory,
            SUM(CASE WHEN record_type = 'financial' THEN 1 ELSE 0 END) as financial,
            SUM(CASE WHEN record_type = 'contact' THEN 1 ELSE 0 END) as contact
          FROM admin_records 
          WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
$stmt = $db->prepare($query);
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Records - AUW Health & Wellness Center</title>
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
    --info: #17a2b8;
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

.btn-danger {
    background: var(--danger);
    border: none;
    padding: 8px 20px;
    border-radius: 25px;
    color: white;
    font-size: 0.85rem;
}

.form-control, .form-select {
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 10px 15px;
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

.stat-card {
    background: var(--white);
    border-radius: 20px;
    padding: 20px;
    text-align: center;
    box-shadow: 0 5px 15px rgba(0,0,0,0.05);
    height: 100%;
    border-bottom: 3px solid var(--primary);
}

.stat-card h3 {
    font-size: 1.8rem;
    font-weight: 700;
}

.stat-card .text-user { color: var(--primary); }
.stat-card .text-appointment { color: var(--info); }
.stat-card .text-inventory { color: var(--warning); }
.stat-card .text-financial { color: var(--success); }

.filter-bar {
    background: var(--light-gray);
    padding: 15px;
    border-radius: 15px;
    margin-bottom: 20px;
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
                <a href="admin_dashboard.php" class="dashboard-btn">Dashboard</a>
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
            <h1>Admin Records</h1>
            <p>View and manage system activity logs</p>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-success"><?php echo $message; ?></div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-2 col-sm-4 mb-3">
                <div class="stat-card">
                    <h3 class="text-user"><?php echo $stats['total']; ?></h3>
                    <p>Total Activities</p>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 mb-3">
                <div class="stat-card">
                    <h3 class="text-user"><?php echo $stats['user_management']; ?></h3>
                    <p>User Management</p>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 mb-3">
                <div class="stat-card">
                    <h3 class="text-appointment"><?php echo $stats['appointment']; ?></h3>
                    <p>Appointments</p>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 mb-3">
                <div class="stat-card">
                    <h3 class="text-inventory"><?php echo $stats['inventory']; ?></h3>
                    <p>Inventory</p>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 mb-3">
                <div class="stat-card">
                    <h3 class="text-financial"><?php echo $stats['financial']; ?></h3>
                    <p>Financial</p>
                </div>
            </div>
            <div class="col-md-2 col-sm-4 mb-3">
                <div class="stat-card">
                    <h3 class="text-warning"><?php echo $stats['contact']; ?></h3>
                    <p>Contact</p>
                </div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="filter-bar">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Filter by Type</label>
                    <select name="type" class="form-select">
                        <option value="all" <?php echo $filter_type == 'all' ? 'selected' : ''; ?>>All Activities</option>
                        <option value="user_management" <?php echo $filter_type == 'user_management' ? 'selected' : ''; ?>>User Management</option>
                        <option value="appointment" <?php echo $filter_type == 'appointment' ? 'selected' : ''; ?>>Appointments</option>
                        <option value="inventory" <?php echo $filter_type == 'inventory' ? 'selected' : ''; ?>>Inventory</option>
                        <option value="financial" <?php echo $filter_type == 'financial' ? 'selected' : ''; ?>>Financial</option>
                        <option value="contact" <?php echo $filter_type == 'contact' ? 'selected' : ''; ?>>Contact</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Filter by Date</label>
                    <input type="date" name="date" class="form-control" value="<?php echo $filter_date; ?>">
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary w-100">Apply Filter</button>
                </div>
            </form>
        </div>

        <!-- Admin Records Table -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-history"></i> System Activity Logs
                <div class="float-end">
                    <a href="?clear=all&confirm=yes" class="btn btn-sm btn-danger" onclick="return confirm('Clear records older than 30 days?');">Clear Old Records</a>
                </div>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Date & Time</th>
                                <th>Record Type</th>
                                <th>Description</th>
                                <th>Admin</th>
                            </thead>
                        <tbody>
                            <?php if (count($logs) > 0): ?>
                                <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td><small><?php echo date('M d, Y H:i:s', strtotime($log['created_at'])); ?></small></td>
                                    <td>
                                        <span class="badge bg-<?php 
                                            echo $log['record_type'] == 'user_management' ? 'primary' : 
                                                ($log['record_type'] == 'appointment' ? 'info' : 
                                                ($log['record_type'] == 'inventory' ? 'warning' : 
                                                ($log['record_type'] == 'financial' ? 'success' : 'secondary'))); 
                                        ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $log['record_type'])); ?>
                                        </span>
                                    </td>
                                    <td><?php echo htmlspecialchars($log['description']); ?></td>
                                    <td><i class="fas fa-user-shield"></i> Admin</td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="text-center py-4 text-muted">
                                        <i class="fas fa-info-circle me-2"></i> No records found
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