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

// Get user details
$query = "SELECT * FROM users WHERE id = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $userInfo['id']);
$stmt->execute();
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Get patient details if student
$patient = null;
if ($userInfo['type'] == 'student') {
    $query = "SELECT * FROM patients WHERE user_id = :user_id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':user_id', $userInfo['id']);
    $stmt->execute();
    $patient = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Update profile
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'update_profile':
                $name = $_POST['name'];
                $phone = $_POST['phone'];
                $campus = $_POST['campus'] ?? null;
                
                $query = "UPDATE users SET name = :name, phone = :phone" . ($campus ? ", campus = :campus" : "") . " WHERE id = :user_id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(':name', $name);
                $stmt->bindParam(':phone', $phone);
                if ($campus) {
                    $stmt->bindParam(':campus', $campus);
                }
                $stmt->bindParam(':user_id', $userInfo['id']);
                
                if ($stmt->execute()) {
                    $_SESSION['full_name'] = $name;
                    $message = "Profile updated successfully!";
                    if ($userInfo['type'] == 'student' && isset($_POST['blood_group'])) {
                        $update_patient = "UPDATE patients SET blood_group = :blood_group, emergency_contact = :emergency_contact, emergency_contact_name = :emergency_contact_name, address = :address WHERE user_id = :user_id";
                        $stmt2 = $db->prepare($update_patient);
                        $stmt2->bindParam(':blood_group', $_POST['blood_group']);
                        $stmt2->bindParam(':emergency_contact', $_POST['emergency_contact']);
                        $stmt2->bindParam(':emergency_contact_name', $_POST['emergency_contact_name']);
                        $stmt2->bindParam(':address', $_POST['address']);
                        $stmt2->bindParam(':user_id', $userInfo['id']);
                        $stmt2->execute();
                    }
                } else {
                    $error = "Error updating profile.";
                }
                break;
                
            case 'change_password':
                $current_password = $_POST['current_password'];
                $new_password = $_POST['new_password'];
                $confirm_password = $_POST['confirm_password'];
                
                if (!password_verify($current_password, $user['password'])) {
                    $error = "Current password is incorrect!";
                } elseif ($new_password !== $confirm_password) {
                    $error = "New passwords do not match!";
                } elseif (strlen($new_password) < 6) {
                    $error = "Password must be at least 6 characters long!";
                } else {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                    $update = "UPDATE users SET password = :password WHERE id = :id";
                    $update_stmt = $db->prepare($update);
                    $update_stmt->bindParam(':password', $hashed_password);
                    $update_stmt->bindParam(':id', $userInfo['id']);
                    if ($update_stmt->execute()) {
                        $message = "Password changed successfully!";
                    } else {
                        $error = "Error changing password.";
                    }
                }
                break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>My Profile - AUW Health & Wellness Center</title>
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
.form-group { margin-bottom: 20px; }
.form-group label { font-size: 0.85rem; font-weight: 500; margin-bottom: 8px; display: block; }
.message { padding: 12px 16px; border-radius: 12px; margin-bottom: 20px; }
.message.success { background: #d4edda; color: #155724; border-left: 3px solid var(--success); }
.message.error { background: #f8d7da; color: #721c24; border-left: 3px solid var(--danger); }
.profile-info { background: var(--light-gray); padding: 20px; border-radius: 16px; margin-bottom: 20px; }
.profile-info p { margin-bottom: 10px; }
.profile-info i { width: 30px; color: var(--primary); }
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
                <div class="search-bar"><div class="input-group"><span class="input-group-text"><i class="fas fa-search"></i></span><input id="site-search" class="form-control" type="search" placeholder="Search..." onkeyup="performSearch()"></div></div>
                <a href="index.php" class="home-btn">Home</a>
                <a href="<?php echo $userInfo['type']; ?>_dashboard.php" class="dashboard-btn">Dashboard</a>
                <div class="user-menu" onclick="toggleUserMenu()">
                    <i class="fas fa-user-circle"></i>
                    <span><?php echo htmlspecialchars($userInfo['name']); ?></span>
                    <i class="fas fa-chevron-down"></i>
                </div>
                <div id="userMenuDropdown" class="user-menu-dropdown" style="display:none; position: absolute; top: 60px; right: 20px; background: white; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.15); border: 1px solid #E9ECEF; z-index: 1001; min-width: 180px;">
                    <a href="profile.php" style="display: block; padding: 12px 18px; color: #2C3E50; text-decoration: none; border-bottom: 1px solid #E9ECEF;">
                        <i class="fas fa-user-edit"></i> Update Profile
                    </a>
                    <a href="logout.php" style="display: block; padding: 12px 18px; color: #dc3545; text-decoration: none;">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </div>
</nav>

<div id="search-results" style="display:none;"><div class="p-3" id="search-results-content"></div></div>

<main>
    <div class="container">
        <div class="welcome-banner"><h1>My Profile</h1><p>Manage your personal information and account settings</p></div>
        <?php if ($message): ?><div class="message success"><?php echo $message; ?></div><?php endif; ?>
        <?php if ($error): ?><div class="message error"><?php echo $error; ?></div><?php endif; ?>

        <div class="row">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header"><i class="fas fa-user-circle"></i> Profile Info</div>
                    <div class="card-body">
                        <div class="profile-info">
                            <p><i class="fas fa-user"></i> <strong><?php echo htmlspecialchars($user['name']); ?></strong></p>
                            <p><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($user['email']); ?></p>
                            <p><i class="fas fa-phone"></i> <?php echo htmlspecialchars($user['phone'] ?? 'Not provided'); ?></p>
                            <p><i class="fas fa-user-tag"></i> <?php echo ucfirst($user['role']); ?></p>
                            <?php if ($patient): ?>
                            <p><i class="fas fa-id-card"></i> Patient ID: <?php echo $patient['patient_id']; ?></p>
                            <?php if ($patient['blood_group']): ?><p><i class="fas fa-tint"></i> Blood Group: <?php echo $patient['blood_group']; ?></p><?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header"><i class="fas fa-edit"></i> Edit Profile</div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <input type="hidden" name="action" value="update_profile">
                            <div class="row">
                                <div class="col-md-6"><div class="form-group"><label>Full Name</label><input type="text" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" class="form-control" required></div></div>
                                <div class="col-md-6"><div class="form-group"><label>Email (Cannot be changed)</label><input type="email" value="<?php echo htmlspecialchars($user['email']); ?>" class="form-control" disabled></div></div>
                            </div>
                            <div class="row">
                                <div class="col-md-6"><div class="form-group"><label>Phone</label><input type="text" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" class="form-control"></div></div>
                                <?php if ($userInfo['type'] == 'student'): ?>
                                <div class="col-md-6"><div class="form-group"><label>Campus</label>
                                    <select name="campus" class="form-select" required>
                                        <option value="">Select Campus</option>
                                        <option value="M.M. Ali" <?php echo ($user['campus'] == 'M.M. Ali') ? 'selected' : ''; ?>>M.M. Ali Campus</option>
                                        <option value="KEPZ" <?php echo ($user['campus'] == 'KEPZ') ? 'selected' : ''; ?>>KEPZ Campus</option>
                                        <option value="SV" <?php echo ($user['campus'] == 'SV') ? 'selected' : ''; ?>>SV Campus</option>
                                    </select></div></div>
                                <?php endif; ?>
                            </div>
                            <?php if ($userInfo['type'] == 'student'): ?>
                            <div class="row">
                                <div class="col-md-6"><div class="form-group"><label>Emergency Contact Name</label><input type="text" name="emergency_contact_name" value="<?php echo htmlspecialchars($patient['emergency_contact_name'] ?? ''); ?>" class="form-control"></div></div>
                                <div class="col-md-6"><div class="form-group"><label>Emergency Contact Phone</label><input type="text" name="emergency_contact" value="<?php echo htmlspecialchars($patient['emergency_contact'] ?? ''); ?>" class="form-control"></div></div>
                            </div>
                            <div class="form-group"><label>Address</label><textarea name="address" class="form-control" rows="2"><?php echo htmlspecialchars($patient['address'] ?? ''); ?></textarea></div>
                            <?php endif; ?>
                            <button type="submit" class="btn btn-primary">Update Profile</button>
                        </form>
                    </div>
                </div>
                
                <div class="card mt-3">
                    <div class="card-header"><i class="fas fa-key"></i> Change Password</div>
                    <div class="card-body">
                        <form method="POST" action="" onsubmit="return validatePasswordChange()">
                            <input type="hidden" name="action" value="change_password">
                            <div class="form-group"><label>Current Password</label><input type="password" name="current_password" class="form-control" required></div>
                            <div class="form-group"><label>New Password</label><input type="password" name="new_password" id="new_password" class="form-control" required></div>
                            <div class="form-group"><label>Confirm New Password</label><input type="password" name="confirm_password" id="confirm_password" class="form-control" required></div>
                            <button type="submit" class="btn btn-primary">Change Password</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleUserMenu() {
    var dropdown = document.getElementById('userMenuDropdown');
    dropdown.style.display = dropdown.style.display === 'none' ? 'block' : 'none';
}

document.addEventListener('click', function(e) {
    var dropdown = document.getElementById('userMenuDropdown');
    var menu = document.querySelector('.user-menu');
    if (!menu.contains(e.target) && dropdown && !dropdown.contains(e.target)) {
        dropdown.style.display = 'none';
    }
});

function validatePasswordChange() {
    var pwd = document.getElementById('new_password').value;
    var confirm = document.getElementById('confirm_password').value;
    if (pwd !== confirm) { alert('New passwords do not match!'); return false; }
    if (pwd.length < 6) { alert('Password must be at least 6 characters long!'); return false; }
    return true;
}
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
        'profile': { text: 'View and edit your profile information.', link: '#', onclick: 'document.querySelector(\'.card\').scrollIntoView({behavior: "smooth"})' },
        'password': { text: 'Change your account password.', link: '#', onclick: 'document.querySelector(\'.card.mt-3\').scrollIntoView({behavior: "smooth"})' }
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
        content.innerHTML = '<div class="text-center text-muted py-3">No results found for "' + query + '". Try: profile, password</div>';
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