<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();
Auth::requireRole('admin');

$database = new Database();
$db = $database->getConnection();
$userInfo = Auth::getUserInfo();

$statusMessage = '';
if (isset($_GET['mark_read']) && is_numeric($_GET['mark_read'])) {
    $query = "UPDATE contact_messages SET status = 'read' WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $_GET['mark_read'], PDO::PARAM_INT);
    if ($stmt->execute()) {
        $statusMessage = 'Message marked as read.';
    } else {
        $statusMessage = 'Unable to update message status.';
    }
}

$query = "SELECT * FROM contact_messages ORDER BY created_at DESC";
$stmt = $db->prepare($query);
$stmt->execute();
$messages = $stmt->fetchAll(PDO::FETCH_ASSOC);

$unreadCount = 0;
foreach ($messages as $msg) {
    if ($msg['status'] === 'unread') {
        $unreadCount++;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Contact Messages - AUW Health & Wellness Center</title>
<link rel="icon" href="images/icon.png" type="image/png">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
:root {
    --primary-dark: #0B3B3F;
    --primary: #1E6A6F;
    --white: #FFFFFF;
    --light-gray: #F8F9FA;
    --text-dark: #2C3E50;
    --text-light: #6c757d;
    --border-color: #E9ECEF;
}
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Inter', sans-serif; background: #f4f7f9; min-height: 100vh; }
.navbar { background: var(--white); box-shadow: 0 2px 15px rgba(0,0,0,0.05); padding: 0.8rem 2rem; position: fixed; top: 0; width: 100%; z-index: 1000; }
.navbar .container { display: flex; align-items: center; justify-content: space-between; }
.navbar-brand img { height: 45px; width: auto; }
.nav-right { display: flex; align-items: center; gap: 15px; }
.home-btn, .dashboard-btn { background: transparent; color: var(--text-dark); padding: 8px 20px; border-radius: 8px; font-weight: 600; text-decoration: none; }
.home-btn:hover, .dashboard-btn:hover { color: var(--primary); background: rgba(30, 106, 111, 0.05); }
main { margin-top: 90px; padding: 30px; }
.card { border: none; border-radius: 18px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); margin-bottom: 25px; }
.card-header { background: #fff; border-bottom: 1px solid var(--border-color); font-weight: 700; color: var(--primary-dark); }
.card-body { padding: 25px; }
.table-custom th, .table-custom td { border-top: 0; padding: 14px 12px; }
.badge-status { padding: 0.35em 0.75em; border-radius: 10px; font-size: 0.8rem; }
.badge-unread { background: #ffe9d6; color: #b45309; }
.badge-read { background: #d4edda; color: #155724; }
</style>
</head>
<body>
<nav class="navbar navbar-expand-lg">
    <div class="container">
        <a class="navbar-brand" href="index.php"><img src="images/icon.png" alt="AUW Health"></a>
        <div class="nav-right">
            <a href="index.php" class="home-btn">Home</a>
            <a href="admin_dashboard.php" class="dashboard-btn">Dashboard</a>
            <a href="profile.php" class="dashboard-btn">Profile</a>
        </div>
    </div>
</nav>
<main>
    <div class="container-fluid">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h2 class="h5 mb-1">Contact Messages</h2>
                    <p class="mb-0 text-muted">Total messages: <?php echo count($messages); ?> | Unread: <?php echo $unreadCount; ?></p>
                </div>
                <div>
                    <a href="admin_dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i> Back to Dashboard</a>
                </div>
            </div>
            <div class="card-body">
                <?php if ($statusMessage): ?>
                    <div class="alert alert-success"><?php echo htmlspecialchars($statusMessage); ?></div>
                <?php endif; ?>
                <?php if (count($messages) === 0): ?>
                    <div class="text-center text-muted py-5">No contact messages found.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-custom align-middle">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Subject</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($messages as $msg): ?>
                                <tr>
                                    <td><?php echo date('M d, Y', strtotime($msg['created_at'])); ?></td>
                                    <td><?php echo htmlspecialchars($msg['name']); ?></td>
                                    <td><?php echo htmlspecialchars($msg['email']); ?></td>
                                    <td><?php echo htmlspecialchars(substr($msg['subject'], 0, 50)); ?></td>
                                    <td>
                                        <span class="badge-status badge-<?php echo $msg['status'] === 'unread' ? 'unread' : 'read'; ?>">
                                            <?php echo ucfirst($msg['status']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-primary btn-sm view-message-btn"
                                            data-message='<?php echo htmlspecialchars(json_encode($msg, JSON_HEX_QUOT|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_TAG), ENT_QUOTES, 'UTF-8'); ?>'>
                                            View
                                        </button>
                                        <?php if ($msg['status'] === 'unread'): ?>
                                            <a href="contact_messages.php?mark_read=<?php echo $msg['id']; ?>" class="btn btn-success btn-sm ms-1">Mark Read</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</main>

<div class="modal fade" id="messageModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Contact Message</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3"><strong>From:</strong> <span id="modalSender"></span></div>
                <div class="mb-3"><strong>Email:</strong> <span id="modalEmail"></span></div>
                <div class="mb-3"><strong>Subject:</strong> <span id="modalSubject"></span></div>
                <div class="mb-3"><strong>Date:</strong> <span id="modalDate"></span></div>
                <div class="mb-3"><strong>Message:</strong><div class="border rounded p-3 bg-light" id="modalMessage" style="white-space: pre-wrap;"></div></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.view-message-btn').forEach(function(button) {
    button.addEventListener('click', function() {
        var msg = JSON.parse(this.dataset.message);
        document.getElementById('modalSender').textContent = msg.name;
        document.getElementById('modalEmail').textContent = msg.email;
        document.getElementById('modalSubject').textContent = msg.subject;
        document.getElementById('modalDate').textContent = msg.created_at;
        document.getElementById('modalMessage').textContent = msg.message;
        var modal = new bootstrap.Modal(document.getElementById('messageModal'));
        modal.show();
    });
});
</script>
</body>
</html>
