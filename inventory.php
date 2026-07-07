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

// Handle inventory actions
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'add':
                $query = "INSERT INTO inventory_records (item_name, item_type, description, quantity, unit_price, reorder_level, expiry_date) 
                          VALUES (:name, :type, :description, :quantity, :price, :reorder, :expiry)";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':name', $_POST['item_name']);
                $stmt->bindParam(':type', $_POST['item_type']);
                $stmt->bindParam(':description', $_POST['description']);
                $stmt->bindParam(':quantity', $_POST['quantity']);
                $stmt->bindParam(':price', $_POST['unit_price']);
                $stmt->bindParam(':reorder', $_POST['reorder_level']);
                $stmt->bindParam(':expiry', $_POST['expiry_date']);
                
                if ($stmt->execute()) {
                    $message = "Item added to inventory!";
                    if ($userInfo['type'] == 'admin') {
                        $log_query = "INSERT INTO admin_records (admin_id, record_type, description, record_date) VALUES (:admin_id, 'inventory', :desc, CURDATE())";
                        $log_stmt = $db->prepare($log_query);
                        $desc = "Added inventory item: {$_POST['item_name']}";
                        $log_stmt->bindParam(':admin_id', $userInfo['id']);
                        $log_stmt->bindParam(':desc', $desc);
                        $log_stmt->execute();
                    }
                } else {
                    $error = "Error adding item.";
                }
                break;
                
            case 'update':
                $query = "UPDATE inventory_records SET quantity = :quantity, unit_price = :price, reorder_level = :reorder, expiry_date = :expiry WHERE id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':quantity', $_POST['quantity']);
                $stmt->bindParam(':price', $_POST['unit_price']);
                $stmt->bindParam(':reorder', $_POST['reorder_level']);
                $stmt->bindParam(':expiry', $_POST['expiry_date']);
                $stmt->bindParam(':id', $_POST['id']);
                $stmt->execute();
                $message = "Inventory updated!";
                break;
                
            case 'delete':
                $query = "DELETE FROM inventory_records WHERE id = :id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':id', $_POST['id']);
                $stmt->execute();
                $message = "Item removed from inventory.";
                break;
        }
    }
}

// Get inventory items
$inventory = [];
$filter_type = isset($_GET['type']) ? $_GET['type'] : 'all';
$filter_status = isset($_GET['status']) ? $_GET['status'] : 'all';

$query = "SELECT * FROM inventory_records WHERE 1=1";
if ($filter_type != 'all') {
    $query .= " AND item_type = :type";
}
if ($filter_status == 'low') {
    $query .= " AND quantity <= reorder_level";
} elseif ($filter_status == 'expiring') {
    $query .= " AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 90 DAY) AND expiry_date IS NOT NULL";
}
$query .= " ORDER BY expiry_date ASC, item_name ASC";

$stmt = $db->prepare($query);
if ($filter_type != 'all') {
    $stmt->bindParam(':type', $filter_type);
}
$stmt->execute();
$inventory = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get summary statistics
$summary = [];
$query = "SELECT 
            SUM(CASE WHEN item_type = 'medicine' THEN quantity ELSE 0 END) as total_medicines,
            SUM(CASE WHEN item_type = 'supplies' THEN quantity ELSE 0 END) as total_supplies,
            SUM(CASE WHEN item_type = 'equipment' THEN quantity ELSE 0 END) as total_equipment,
            SUM(quantity) as total_items,
            COUNT(*) as total_products,
            SUM(CASE WHEN quantity <= reorder_level THEN 1 ELSE 0 END) as low_stock_count,
            SUM(CASE WHEN expiry_date <= DATE_ADD(CURDATE(), INTERVAL 90 DAY) AND expiry_date IS NOT NULL THEN 1 ELSE 0 END) as expiring_count
          FROM inventory_records";
$stmt = $db->prepare($query);
$stmt->execute();
$summary = $stmt->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Inventory Management - AUW Health & Wellness Center</title>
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
.form-control, .form-select { border: 1px solid var(--border-color); border-radius: 12px; padding: 10px 15px; }
.form-group { margin-bottom: 15px; }
.form-group label { font-size: 0.85rem; font-weight: 500; margin-bottom: 5px; display: block; }
.message { padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; }
.message.success { background: #d4edda; color: #155724; border-left: 3px solid var(--success); }
.message.error { background: #f8d7da; color: #721c24; border-left: 3px solid var(--danger); }
.table-custom th { font-weight: 600; font-size: 0.85rem; color: var(--text-light); padding: 12px 8px; }
.table-custom td { padding: 12px 8px; vertical-align: middle; }
.badge-low-stock { background: #f8d7da; color: #721c24; padding: 4px 10px; border-radius: 50px; font-size: 0.7rem; font-weight: 600; }
.badge-expiring { background: #fff3cd; color: #856404; padding: 4px 10px; border-radius: 50px; font-size: 0.7rem; font-weight: 600; }
.stat-card { background: var(--white); border-radius: 20px; padding: 20px; text-align: center; box-shadow: 0 5px 15px rgba(0,0,0,0.05); height: 100%; border-bottom: 3px solid var(--primary); }
.stat-card h3 { font-size: 1.8rem; font-weight: 700; }
.modal-content { border-radius: 20px; }
.modal-header { background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary) 100%); color: var(--white); border-radius: 20px 20px 0 0; }
.modal-header .btn-close { filter: brightness(0) invert(1); }
.filter-bar { background: var(--light-gray); padding: 15px; border-radius: 15px; margin-bottom: 20px; }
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
                <div class="search-bar"><div class="input-group"><span class="input-group-text"><i class="fas fa-search"></i></span><input id="site-search" class="form-control" type="search" placeholder="Search inventory..." onkeyup="performSearch()"></div></div>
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
            <h1>Inventory Management</h1>
            <p>Manage medicines, supplies, and equipment</p>
        </div>

        <?php if ($message): ?><div class="message success"><?php echo $message; ?></div><?php endif; ?>
        <?php if ($error): ?><div class="message error"><?php echo $error; ?></div><?php endif; ?>

        <!-- Summary Statistics -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3"><div class="stat-card"><h3 class="text-primary"><?php echo $summary['total_products']; ?></h3><p>Total Products</p></div></div>
            <div class="col-md-3 mb-3"><div class="stat-card"><h3 class="text-success"><?php echo $summary['total_items']; ?></h3><p>Total Quantity</p></div></div>
            <div class="col-md-3 mb-3"><div class="stat-card"><h3 class="text-danger"><?php echo $summary['low_stock_count']; ?></h3><p>Low Stock Items</p></div></div>
            <div class="col-md-3 mb-3"><div class="stat-card"><h3 class="text-warning"><?php echo $summary['expiring_count']; ?></h3><p>Expiring Soon (90 days)</p></div></div>
        </div>

        <!-- Filter Bar -->
        <div class="filter-bar">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-3"><label class="form-label">Item Type</label>
                    <select name="type" class="form-select">
                        <option value="all" <?php echo $filter_type == 'all' ? 'selected' : ''; ?>>All Types</option>
                        <option value="medicine" <?php echo $filter_type == 'medicine' ? 'selected' : ''; ?>>Medicines</option>
                        <option value="supplies" <?php echo $filter_type == 'supplies' ? 'selected' : ''; ?>>Supplies</option>
                        <option value="equipment" <?php echo $filter_type == 'equipment' ? 'selected' : ''; ?>>Equipment</option>
                    </select>
                </div>
                <div class="col-md-3"><label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <option value="all" <?php echo $filter_status == 'all' ? 'selected' : ''; ?>>All Items</option>
                        <option value="low" <?php echo $filter_status == 'low' ? 'selected' : ''; ?>>Low Stock</option>
                        <option value="expiring" <?php echo $filter_status == 'expiring' ? 'selected' : ''; ?>>Expiring Soon</option>
                    </select>
                </div>
                <div class="col-md-6"><button type="submit" class="btn btn-primary w-100">Apply Filter</button></div>
            </form>
        </div>

        <?php if ($userInfo['type'] == 'admin'): ?>
        <div class="mb-3"><button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addItemModal"><i class="fas fa-plus"></i> Add New Item</button></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header"><i class="fas fa-boxes"></i> Inventory Items</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-custom">
                        <thead><tr><th>ID</th><th>Item Name</th><th>Type</th><th>Description</th><th>Quantity</th><th>Unit Price</th><th>Reorder Level</th><th>Expiry Date</th><th>Status</th><?php if ($userInfo['type'] == 'admin'): ?><th>Actions</th><?php endif; ?></tr></thead>
                        <tbody>
                            <?php foreach ($inventory as $item): 
                                $isLowStock = $item['quantity'] <= $item['reorder_level'];
                                $isExpiring = $item['expiry_date'] && strtotime($item['expiry_date']) <= strtotime('+90 days');
                            ?>
                            <tr>
                                <td class="small"><?php echo $item['id']; ?></td>
                                <td><strong><?php echo htmlspecialchars($item['item_name']); ?></strong></td>
                                <td><span class="badge bg-<?php echo $item['item_type'] == 'medicine' ? 'success' : ($item['item_type'] == 'supplies' ? 'warning' : 'info'); ?>"><?php echo ucfirst($item['item_type']); ?></span></td>
                                <td class="small"><?php echo htmlspecialchars(substr($item['description'] ?? '', 0, 30)); ?></td>
                                <td class="<?php echo $isLowStock ? 'text-danger fw-bold' : ''; ?>"><?php echo $item['quantity']; ?></td>
                                <td>$<?php echo number_format($item['unit_price'], 2); ?></td>
                                <td><?php echo $item['reorder_level']; ?></td>
                                <td class="<?php echo $isExpiring ? 'text-warning' : ''; ?>"><?php echo $item['expiry_date'] ?: 'N/A'; ?></td>
                                <td>
                                    <?php if ($isLowStock): ?><span class="badge-low-stock">Low Stock</span><?php endif; ?>
                                    <?php if ($isExpiring && $item['expiry_date']): ?><span class="badge-expiring">Expiring Soon</span><?php endif; ?>
                                    <?php if (!$isLowStock && !$isExpiring): ?><span class="badge bg-success">In Stock</span><?php endif; ?>
                                </td>
                                <?php if ($userInfo['type'] == 'admin'): ?>
                                <td>
                                    <button class="btn btn-sm btn-primary" onclick="updateStock(<?php echo $item['id']; ?>, <?php echo $item['quantity']; ?>, <?php echo $item['unit_price']; ?>, <?php echo $item['reorder_level']; ?>, '<?php echo $item['expiry_date']; ?>')">Edit</button>
                                    <button class="btn btn-sm btn-danger" onclick="deleteItem(<?php echo $item['id']; ?>)">Delete</button>
                                </td>
                                <?php endif; ?>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Add Item Modal -->
<div class="modal fade" id="addItemModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Add New Item</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="add">
                    <div class="form-group"><label>Item Name *</label><input type="text" name="item_name" class="form-control" required></div>
                    <div class="form-group"><label>Item Type *</label><select name="item_type" class="form-select" required><option value="medicine">Medicine</option><option value="supplies">Supplies</option><option value="equipment">Equipment</option></select></div>
                    <div class="form-group"><label>Description</label><textarea name="description" class="form-control" rows="2"></textarea></div>
                    <div class="row"><div class="col-md-6"><div class="form-group"><label>Quantity *</label><input type="number" name="quantity" class="form-control" required></div></div>
                    <div class="col-md-6"><div class="form-group"><label>Unit Price ($)</label><input type="number" step="0.01" name="unit_price" class="form-control"></div></div></div>
                    <div class="row"><div class="col-md-6"><div class="form-group"><label>Reorder Level</label><input type="number" name="reorder_level" class="form-control" value="10"></div></div>
                    <div class="col-md-6"><div class="form-group"><label>Expiry Date</label><input type="date" name="expiry_date" class="form-control"></div></div></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Add Item</button></div>
            </form>
        </div>
    </div>
</div>

<!-- Update Item Modal -->
<div class="modal fade" id="updateItemModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header"><h5 class="modal-title">Update Item</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button></div>
            <form method="POST" action="">
                <div class="modal-body">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" id="update_item_id">
                    <div class="form-group"><label>Quantity *</label><input type="number" name="quantity" id="update_quantity" class="form-control" required></div>
                    <div class="form-group"><label>Unit Price ($)</label><input type="number" step="0.01" name="unit_price" id="update_price" class="form-control"></div>
                    <div class="form-group"><label>Reorder Level</label><input type="number" name="reorder_level" id="update_reorder" class="form-control"></div>
                    <div class="form-group"><label>Expiry Date</label><input type="date" name="expiry_date" id="update_expiry" class="form-control"></div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Update Item</button></div>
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
        'medicine': { text: 'Manage medicine inventory and stock levels.', link: '#', onclick: 'document.querySelector(\'select[name="type"]\').value="medicine"; document.querySelector(\'form\').submit()' },
        'equipment': { text: 'Manage medical equipment inventory.', link: '#', onclick: 'document.querySelector(\'select[name="type"]\').value="equipment"; document.querySelector(\'form\').submit()' },
        'supplies': { text: 'Manage medical supplies inventory.', link: '#', onclick: 'document.querySelector(\'select[name="type"]\').value="supplies"; document.querySelector(\'form\').submit()' },
        'low stock': { text: 'View items that need reordering.', link: '#', onclick: 'document.querySelector(\'select[name="status"]\').value="low"; document.querySelector(\'form\').submit()' },
        'expiring': { text: 'View items expiring soon.', link: '#', onclick: 'document.querySelector(\'select[name="status"]\').value="expiring"; document.querySelector(\'form\').submit()' }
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
        content.innerHTML = '<div class="text-center text-muted py-3">No results found for "' + query + '". Try: medicine, equipment, low stock</div>';
        container.style.display = 'block';
    }
}
function updateStock(id, qty, price, reorder, expiry) {
    document.getElementById('update_item_id').value = id;
    document.getElementById('update_quantity').value = qty;
    document.getElementById('update_price').value = price;
    document.getElementById('update_reorder').value = reorder;
    document.getElementById('update_expiry').value = expiry;
    var modal = new bootstrap.Modal(document.getElementById('updateItemModal'));
    modal.show();
}
function deleteItem(id) {
    if (confirm('Are you sure you want to delete this item?')) {
        var form = document.createElement('form'); form.method = 'POST';
        var action = document.createElement('input'); action.type = 'hidden'; action.name = 'action'; action.value = 'delete';
        var idInput = document.createElement('input'); idInput.type = 'hidden'; idInput.name = 'id'; idInput.value = id;
        form.appendChild(action); form.appendChild(idInput); document.body.appendChild(form); form.submit();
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