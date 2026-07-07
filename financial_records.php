<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();
Auth::requireRole(['admin', 'director']);

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

$message = '';
$error = '';

// Handle financial record actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $query = "INSERT INTO financial_records (record_type, amount, description, reference_id, reference_type, transaction_date, created_by) 
                          VALUES (:record_type, :amount, :description, :reference_id, :reference_type, :transaction_date, :created_by)";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':record_type', $_POST['record_type']);
                $stmt->bindParam(':amount', $_POST['amount']);
                $stmt->bindParam(':description', $_POST['description']);
                $stmt->bindParam(':reference_id', $_POST['reference_id']);
                $stmt->bindParam(':reference_type', $_POST['reference_type']);
                $stmt->bindParam(':transaction_date', $_POST['transaction_date']);
                $stmt->bindParam(':created_by', $userInfo['id']);
                
                if ($stmt->execute()) {
                    $message = "Financial record added!";
                    
                    // Log admin action
                    $log_query = "INSERT INTO admin_records (admin_id, record_type, description, record_date) 
                                  VALUES (:admin_id, 'financial', :description, CURDATE())";
                    $log_stmt = $db->prepare($log_query);
                    $desc = "Added financial record: {$_POST['record_type']} - \${$_POST['amount']}";
                    $log_stmt->bindParam(':admin_id', $userInfo['id']);
                    $log_stmt->bindParam(':description', $desc);
                    $log_stmt->execute();
                } else {
                    $error = "Error adding record.";
                }
                break;
                
            case 'delete':
                $query = "DELETE FROM financial_records WHERE id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':id', $_POST['id']);
                $stmt->execute();
                $message = "Record deleted!";
                break;
        }
    }
}

// Get financial records with date filter
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-01');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');

$records = [];
$query = "SELECT * FROM financial_records 
          WHERE transaction_date BETWEEN :start_date AND :end_date 
          ORDER BY transaction_date DESC";
$stmt = $db->prepare($query);
$stmt->bindParam(':start_date', $start_date);
$stmt->bindParam(':end_date', $end_date);
$stmt->execute();
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals
$total_income = 0;
$total_expense = 0;
foreach ($records as $record) {
    if ($record['record_type'] == 'income' || $record['record_type'] == 'donation') {
        $total_income += $record['amount'];
    } else {
        $total_expense += $record['amount'];
    }
}
$net_balance = $total_income - $total_expense;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Financial Records - AUW Health & Wellness Center</title>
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

.form-control, .form-select {
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 10px 15px;
}

.form-group {
    margin-bottom: 15px;
}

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

.date-filter {
    background: var(--white);
    border-radius: 20px;
    padding: 20px;
    margin-bottom: 30px;
}

.modal-content {
    border-radius: 20px;
}

.modal-header {
    background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%);
    color: var(--white);
    border-radius: 20px 20px 0 0;
}

.modal-header .btn-close {
    filter: brightness(0) invert(1);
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
            <h1>Financial Records</h1>
            <p>Track income, expenses, and financial transactions</p>
        </div>

        <?php if ($message): ?>
        <div class="message success"><?php echo $message; ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="message error"><?php echo $error; ?></div>
        <?php endif; ?>

        <!-- Financial Summary -->
        <div class="row mb-4">
            <div class="col-md-4 mb-3">
                <div class="stat-card">
                    <i class="fas fa-dollar-sign fa-2x text-success mb-2"></i>
                    <h3 class="text-success">$<?php echo number_format($total_income, 2); ?></h3>
                    <p>Total Income</p>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="stat-card">
                    <i class="fas fa-chart-line fa-2x text-danger mb-2"></i>
                    <h3 class="text-danger">$<?php echo number_format($total_expense, 2); ?></h3>
                    <p>Total Expenses</p>
                </div>
            </div>
            <div class="col-md-4 mb-3">
                <div class="stat-card">
                    <i class="fas fa-balance-scale fa-2x text-primary mb-2"></i>
                    <h3 class="<?php echo $net_balance >= 0 ? 'text-success' : 'text-danger'; ?>">
                        $<?php echo number_format($net_balance, 2); ?>
                    </h3>
                    <p>Net Balance</p>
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

        <!-- Add Record Button -->
        <div class="mb-3">
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addRecordModal">
                <i class="fas fa-plus"></i> Add Transaction
            </button>
        </div>

        <!-- Transactions Table -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-list"></i> Financial Transactions
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Type</th>
                                <th>Description</th>
                                <th>Amount</th>
                                <th>Reference</th>
                                <th>Actions</th>
                            </thead>
                        <tbody>
                            <?php foreach ($records as $record): ?>
                            <tr>
                                <td><?php echo $record['transaction_date']; ?>如果
                                <td>
                                    <span class="badge bg-<?php 
                                        echo in_array($record['record_type'], ['income', 'donation']) ? 'success' : 'danger'; 
                                    ?>">
                                        <?php echo ucfirst($record['record_type']); ?>
                                    </span>
                                如果
                                <td><?php echo htmlspecialchars($record['description']); ?>如果
                                <td class="<?php echo in_array($record['record_type'], ['income', 'donation']) ? 'text-success' : 'text-danger'; ?> fw-bold">
                                    $<?php echo number_format($record['amount'], 2); ?>
                                如果
                                <td><?php echo $record['reference_type'] ?: '-'; ?>如果
                                <td>
                                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this record?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo $record['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                    </form>
                                如果
                            比
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Add Record Modal -->
<div class="modal fade" id="addRecordModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Add Financial Transaction</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    <div class="form-group">
                        <label>Transaction Type *</label>
                        <select name="record_type" class="form-select" required>
                            <option value="income">Income</option>
                            <option value="expense">Expense</option>
                            <option value="donation">Donation</option>
                            <option value="procurement">Procurement</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Amount *</label>
                        <input type="number" step="0.01" name="amount" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Description *</label>
                        <textarea name="description" class="form-control" rows="2" required></textarea>
                    </div>
                    <div class="form-group">
                        <label>Transaction Date</label>
                        <input type="date" name="transaction_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Reference Type (Optional)</label>
                        <input type="text" name="reference_type" class="form-control" placeholder="e.g., Appointment #123">
                    </div>
                    <div class="form-group">
                        <label>Reference ID (Optional)</label>
                        <input type="number" name="reference_id" class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Add Record</button>
                </div>
            </form>
        </div>
    </div>
</div>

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