<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();
Auth::requireRole(['admin', 'director']);

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

// Get report type from URL
$report_type = isset($_GET['type']) ? $_GET['type'] : 'overview';
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');

// Get statistics
$stats = [];

// Total patients
$query = "SELECT COUNT(*) as total FROM patients";
$stmt = $db->prepare($query);
$stmt->execute();
$stats['total_patients'] = $stmt->fetch(PDO::FETCH_ASSOC)['total'];

// Appointments by status
$query = "SELECT status, COUNT(*) as count FROM appointment_records GROUP BY status";
$stmt = $db->prepare($query);
$stmt->execute();
$appointment_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Lab tests by status
$query = "SELECT status, COUNT(*) as count FROM lab_records GROUP BY status";
$stmt = $db->prepare($query);
$stmt->execute();
$lab_stats = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Monthly appointments
$query = "SELECT DATE_FORMAT(appointment_date, '%Y-%m') as month, COUNT(*) as count 
          FROM appointment_records 
          WHERE appointment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
          GROUP BY DATE_FORMAT(appointment_date, '%Y-%m')
          ORDER BY month DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$monthly_appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Top doctors
$query = "SELECT u.name, COUNT(a.id) as appointment_count 
          FROM users u 
          LEFT JOIN appointment_records a ON u.id = a.doctor_id 
          WHERE u.role = 'doctor' 
          GROUP BY u.id 
          ORDER BY appointment_count DESC 
          LIMIT 5";
$stmt = $db->prepare($query);
$stmt->execute();
$top_doctors = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Inventory summary
$query = "SELECT 
            SUM(quantity) as total_items,
            COUNT(*) as total_products,
            SUM(CASE WHEN quantity <= reorder_level THEN 1 ELSE 0 END) as low_stock
          FROM inventory_records";
$stmt = $db->prepare($query);
$stmt->execute();
$inventory_summary = $stmt->fetch(PDO::FETCH_ASSOC);

// Pad distribution summary
$query = "SELECT 
            COUNT(*) as total_distributions,
            SUM(quantity) as total_pads,
            COUNT(DISTINCT patient_id) as unique_recipients
          FROM pad_distribution_records 
          WHERE YEAR(distribution_date) = YEAR(CURDATE())";
$stmt = $db->prepare($query);
$stmt->execute();
$pad_summary = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reports - AUW Health & Wellness Center</title>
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

.btn-secondary {
    background: var(--text-light);
    border: none;
    padding: 10px 25px;
    border-radius: 25px;
    color: white;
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
    font-size: 2rem;
    font-weight: 700;
    color: var(--primary-dark);
}

.stat-card p {
    color: var(--text-light);
    font-size: 0.85rem;
}

.date-filter {
    background: var(--white);
    border-radius: 20px;
    padding: 20px;
    margin-bottom: 30px;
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
                <a href="<?php echo $userInfo['type']; ?>_dashboard.php" class="dashboard-btn">Dashboard</a>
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
            <h1>Reports & Analytics</h1>
            <p>View comprehensive reports and statistics</p>
        </div>

        <!-- Quick Stats -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <div class="stat-card">
                    <h3><?php echo $stats['total_patients']; ?></h3>
                    <p>Total Patients</p>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="stat-card">
                    <h3><?php echo $inventory_summary['total_products']; ?></h3>
                    <p>Inventory Items</p>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="stat-card">
                    <h3><?php echo $pad_summary['total_distributions']; ?></h3>
                    <p>Pad Distributions</p>
                </div>
            </div>
            <div class="col-md-3 mb-3">
                <div class="stat-card">
                    <h3><?php echo $inventory_summary['low_stock']; ?></h3>
                    <p>Low Stock Items</p>
                </div>
            </div>
        </div>

        <!-- Date Filter -->
        <div class="date-filter">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Start Date</label>
                    <input type="date" name="start_date" class="form-control" value="<?php echo $start_date; ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">End Date</label>
                    <input type="date" name="end_date" class="form-control" value="<?php echo $end_date; ?>">
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-primary w-100">Apply Filter</button>
                </div>
            </form>
        </div>

        <!-- Appointment Statistics -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-chart-pie"></i> Appointment Statistics
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Status</th>
                                <th>Count</th>
                                <th>Percentage</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $total = array_sum(array_column($appointment_stats, 'count'));
                            foreach ($appointment_stats as $stat): 
                            ?>
                            <tr>
                                <td><?php echo ucfirst($stat['status']); ?></td>
                                <td><?php echo $stat['count']; ?></td>
                                <td><?php echo $total > 0 ? round(($stat['count'] / $total) * 100, 1) : 0; ?>%</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                     </table>
                </div>
            </div>
        </div>

        <!-- Monthly Appointments -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-chart-line"></i> Monthly Appointments (Last 6 Months)
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th>Appointments</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($monthly_appointments as $month): ?>
                            <tr>
                                <td><?php echo date('F Y', strtotime($month['month'] . '-01')); ?></td>
                                <td><?php echo $month['count']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                     </table>
                </div>
            </div>
        </div>

        <!-- Top Doctors -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-user-md"></i> Top Performing Doctors
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Doctor Name</th>
                                <th>Appointments Conducted</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top_doctors as $doctor): ?>
                            <tr>
                                <td>Dr. <?php echo htmlspecialchars($doctor['name']); ?></td>
                                <td><?php echo $doctor['appointment_count']; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Inventory Summary -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-boxes"></i> Inventory Summary
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4 text-center">
                        <h3><?php echo $inventory_summary['total_products']; ?></h3>
                        <p>Total Products</p>
                    </div>
                    <div class="col-md-4 text-center">
                        <h3><?php echo $inventory_summary['total_items']; ?></h3>
                        <p>Total Quantity</p>
                    </div>
                    <div class="col-md-4 text-center">
                        <h3 class="text-danger"><?php echo $inventory_summary['low_stock']; ?></h3>
                        <p>Low Stock Items</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Pad Distribution Summary -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-female"></i> Pad Distribution Summary
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-4 text-center">
                        <h3><?php echo $pad_summary['total_distributions']; ?></h3>
                        <p>Total Distributions</p>
                    </div>
                    <div class="col-md-4 text-center">
                        <h3><?php echo $pad_summary['total_pads']; ?></h3>
                        <p>Pads Distributed</p>
                    </div>
                    <div class="col-md-4 text-center">
                        <h3><?php echo $pad_summary['unique_recipients']; ?></h3>
                        <p>Unique Recipients</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Export Buttons -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-download"></i> Export Reports
            </div>
            <div class="card-body text-center">
                <button class="btn btn-primary me-2" onclick="window.print();">
                    <i class="fas fa-print"></i> Print Report
                </button>
                <button class="btn btn-secondary" onclick="exportToCSV();">
                    <i class="fas fa-file-excel"></i> Export to CSV
                </button>
            </div>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function exportToCSV() {
    var csv = [];
    var rows = document.querySelectorAll('table tr');
    
    for (var i = 0; i < rows.length; i++) {
        var row = [], cols = rows[i].querySelectorAll('td, th');
        for (var j = 0; j < cols.length; j++) {
            row.push('"' + cols[j].innerText.replace(/"/g, '""') + '"');
        }
        csv.push(row.join(','));
    }
    
    var csvFile = new Blob([csv.join('\n')], {type: 'text/csv'});
    var downloadLink = document.createElement('a');
    downloadLink.download = 'hwc_report_' + new Date().toISOString().slice(0,10) + '.csv';
    downloadLink.href = window.URL.createObjectURL(csvFile);
    downloadLink.style.display = 'none';
    document.body.appendChild(downloadLink);
    downloadLink.click();
}

document.getElementById('site-search').addEventListener('keyup', function() {
    var query = this.value.trim().toLowerCase();
    if (query && query.length > 2) {
        window.location.href = 'index.php?search=' + encodeURIComponent(query);
    }
});
</script>
</body>
</html>