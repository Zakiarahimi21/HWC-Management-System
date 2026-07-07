<?php  
session_start();
require_once 'config.php';
require_once 'auth.php';

$database = new Database();
$db = $database->getConnection();

$msg = "";

// Handle contact form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['contact_submit'])) {
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $subject = trim($_POST['subject']);
    $message_text = trim($_POST['message']);

    $query = "INSERT INTO contact_messages (name, email, subject, message, status, created_at) 
              VALUES (:name, :email, :subject, :message, 'unread', NOW())";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':name', $name);
    $stmt->bindParam(':email', $email);
    $stmt->bindParam(':subject', $subject);
    $stmt->bindParam(':message', $message_text);
    
    if ($stmt->execute()) {
        $msg = "✅ Message sent successfully! We'll get back to you soon.";
    } else {
        $msg = "❌ Error: Could not send your message. Please try again.";
    }
}

// Fetch doctors with availability from DB
$doctors_query = "SELECT u.id, u.name, u.specialization,
    COALESCE(u.availability_days, 'Mon-Fri') as availability_days,
    COALESCE(TIME_FORMAT(u.availability_start, '%h:%i %p'), '8:00 AM') as avail_start,
    COALESCE(TIME_FORMAT(u.availability_end, '%h:%i %p'), '5:00 PM') as avail_end
    FROM users u WHERE u.role = 'doctor' AND u.status = 'active' ORDER BY u.id LIMIT 6";
try {
    $stmt = $db->prepare($doctors_query);
    $stmt->execute();
    $doctors_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(Exception $e) {
    // Fallback if column doesn't exist yet
    $stmt = $db->prepare("SELECT id, name FROM users WHERE role = 'doctor' AND status = 'active' LIMIT 6");
    $stmt->execute();
    $raw = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $doctors_list = array_map(function($d) {
        return array_merge($d, ['specialization'=>'General Physician','availability_days'=>'Mon-Fri','avail_start'=>'8:00 AM','avail_end'=>'5:00 PM']);
    }, $raw);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>AUW Health & Wellness Center</title>
<link rel="icon" href="images/icon.png" type="image/png">
<link rel="shortcut icon" href="images/icon.png" type="image/x-icon">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>
:root {
    --primary-dark: #0B3B3F;
    --primary: #1E6A6F;
    --primary-light: #2E8B8F;
    --accent: #4ECDC4;
    --white: #FFFFFF;
    --light-gray: #F8F9FA;
    --text-dark: #2C3E50;
    --text-light: #6c757d;
    --border-color: #E9ECEF;
    --success: #28a745;
    --warning: #ffc107;
    --danger: #dc3545;
    --info: #17a2b8;
}
* { margin: 0; padding: 0; box-sizing: border-box; }
body { font-family: 'Inter', 'Segoe UI', sans-serif; color: var(--text-dark); overflow-x: hidden; background: var(--light-gray); }
.navbar { background: var(--white); box-shadow: 0 2px 15px rgba(0,0,0,0.08); padding: 0.8rem 2rem; position: fixed; top: 0; width: 100%; z-index: 1000; transition: all 0.3s ease; }
.navbar.scrolled { padding: 0.5rem 2rem; box-shadow: 0 4px 20px rgba(0,0,0,0.1); }
.navbar .container { padding: 0; margin: 0; width: 100%; max-width: 100%; display: flex; align-items: center; justify-content: space-between; }
.navbar-brand { display: flex; align-items: center; padding: 0; margin: 0; }
.navbar-brand img { height: 45px; width: auto; transition: all 0.3s ease; }
.navbar.scrolled .navbar-brand img { height: 38px; }
.nav-right { display: flex; align-items: center; gap: 20px; margin-left: auto; }
.navbar-nav { display: flex; flex-direction: row; gap: 0.5rem; margin: 0; padding: 0; }
.nav-link { color: var(--text-dark) !important; font-weight: 600; font-size: 0.95rem; transition: all 0.3s ease; padding: 0.5rem 1rem !important; border-radius: 8px; position: relative; font-family: 'Inter', sans-serif; }
.nav-link:hover { color: var(--primary) !important; background: rgba(30, 106, 111, 0.05); }
.nav-link::after { content: ''; position: absolute; bottom: 0; left: 50%; transform: translateX(-50%); width: 0; height: 2px; background: var(--primary); transition: width 0.3s ease; }
.nav-link:hover::after { width: 50%; }
.search-bar { width: 220px; }
.search-bar .input-group { background: var(--white); border-radius: 50px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.05); border: 1px solid var(--border-color); }
.search-bar .input-group-text { background: transparent; border: none; color: var(--primary); padding: 0 0 0 12px; font-size: 0.85rem; }
.search-bar .form-control { border: none; padding: 8px 12px 8px 0; font-size: 0.85rem; background: transparent; font-family: 'Inter', sans-serif; }
.search-bar .form-control:focus { box-shadow: none; background: transparent; }
.navbar-toggler { border: 1px solid var(--border-color); padding: 0.5rem; }
.navbar-toggler:focus { box-shadow: none; }
main { margin-top: 75px; min-height: calc(100vh - 75px); }
.hero-section { background: linear-gradient(135deg, rgba(11, 59, 63, 0.85) 0%, rgba(30, 106, 111, 0.85) 100%), url('images/1.jpg'); background-size: cover; background-position: center; background-repeat: no-repeat; position: relative; overflow: hidden; min-height: 550px; display: flex; align-items: center; justify-content: center; text-align: center; }
.hero-container { display: flex; align-items: center; justify-content: center; text-align: center; width: 100%; padding: 60px 0; }
.hero-text-section { max-width: 800px; margin: 0 auto; padding: 0 20px; }
.hero-content h1 { font-size: 3.5rem; font-weight: 800; line-height: 1.2; margin-bottom: 1.5rem; color: var(--white); font-family: 'Poppins', sans-serif; letter-spacing: -0.5px; }
.hero-content p { font-size: 1.2rem; line-height: 1.6; margin-bottom: 2rem; color: rgba(255,255,255,0.9); font-family: 'Inter', sans-serif; max-width: 700px; margin-left: auto; margin-right: auto; }
.btn-hero { background: var(--white); color: var(--primary-dark); padding: 14px 45px; border-radius: 50px; font-weight: 700; font-size: 1.1rem; transition: all 0.3s ease; display: inline-block; text-decoration: none; box-shadow: 0 4px 15px rgba(0,0,0,0.1); font-family: 'Inter', sans-serif; }
.btn-hero:hover { transform: translateY(-3px); box-shadow: 0 8px 25px rgba(0,0,0,0.15); color: var(--primary-dark); }
.feature-card { background: var(--white); border-radius: 20px; padding: 2rem; text-align: center; transition: all 0.3s ease; box-shadow: 0 5px 20px rgba(0,0,0,0.05); height: 100%; border-bottom: 4px solid var(--primary); }
.feature-card:hover { transform: translateY(-8px); box-shadow: 0 15px 35px rgba(0,0,0,0.1); }
.feature-card i { font-size: 3rem; color: var(--primary); margin-bottom: 1rem; }
.feature-card h3 { color: var(--primary-dark); font-size: 1.4rem; margin-bottom: 1rem; font-weight: 700; font-family: 'Poppins', sans-serif; }
.feature-card p { color: var(--text-light); line-height: 1.6; font-family: 'Inter', sans-serif; }
.service-card { background: var(--white); border-radius: 20px; padding: 1.8rem; text-align: center; transition: all 0.3s ease; box-shadow: 0 5px 20px rgba(0,0,0,0.05); height: 100%; }
.service-card:hover { transform: translateY(-5px); box-shadow: 0 10px 30px rgba(0,0,0,0.1); }
.service-card i { font-size: 2.5rem; color: var(--primary); margin-bottom: 1rem; }
.service-card h4 { color: var(--primary-dark); margin-bottom: 0.8rem; font-size: 1.2rem; font-weight: 700; font-family: 'Poppins', sans-serif; }
.service-card p { color: var(--text-light); font-size: 0.9rem; line-height: 1.5; font-family: 'Inter', sans-serif; }
.doctor-card { background: var(--white); border-radius: 20px; padding: 1.8rem; text-align: center; transition: all 0.3s ease; box-shadow: 0 5px 20px rgba(0,0,0,0.05); height: 100%; }
.doctor-card:hover { transform: translateY(-5px); box-shadow: 0 10px 30px rgba(0,0,0,0.1); }
.doctor-avatar { width: 110px; height: 110px; background: linear-gradient(135deg, var(--primary-light), var(--primary)); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1.2rem; }
.doctor-avatar i { font-size: 3.5rem; color: var(--white); }
.doctor-card h4 { font-size: 1.2rem; font-weight: 700; margin-bottom: 0.3rem; color: var(--primary-dark); font-family: 'Poppins', sans-serif; }
.doctor-card .specialization { color: var(--primary); font-weight: 500; font-family: 'Inter', sans-serif; margin-bottom: 0.8rem; }
.doctor-availability { background: rgba(30, 106, 111, 0.06); border-radius: 10px; padding: 8px 12px; margin-top: 10px; font-size: 0.8rem; color: var(--text-light); }
.doctor-availability i { color: var(--primary); margin-right: 4px; }
.availability-badge { display: inline-block; background: #d4edda; color: #155724; padding: 2px 8px; border-radius: 20px; font-size: 0.72rem; font-weight: 600; margin-bottom: 6px; }
.about-box { background: var(--white); padding: 2rem; border-radius: 20px; border-left: 5px solid var(--primary); box-shadow: 0 5px 20px rgba(0,0,0,0.05); height: 100%; }
.about-box p { line-height: 1.7; color: var(--text-dark); font-family: 'Inter', sans-serif; }
.about-placeholder { background: linear-gradient(135deg, var(--primary-light), var(--primary)); border-radius: 20px; height: 100%; min-height: 350px; display: flex; align-items: center; justify-content: center; flex-direction: column; color: var(--white); box-shadow: 0 5px 20px rgba(0,0,0,0.1); }
.about-placeholder i { font-size: 4rem; margin-bottom: 1rem; opacity: 0.8; }
.about-placeholder p { font-size: 1.2rem; font-weight: 500; margin: 0; font-family: 'Inter', sans-serif; }
.contact-form { background: var(--white); padding: 2rem; border-radius: 20px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); height: 100%; }
.contact-form h3 { color: var(--primary-dark); margin-bottom: 1.5rem; font-weight: 700; font-family: 'Poppins', sans-serif; }
.section-title { text-align: center; margin-bottom: 3rem; }
.section-title h2 { color: var(--primary-dark); font-size: 2.3rem; font-weight: 800; font-family: 'Poppins', sans-serif; margin-bottom: 0.8rem; position: relative; display: inline-block; }
.section-title h2:after { content: ''; position: absolute; bottom: -10px; left: 50%; transform: translateX(-50%); width: 60px; height: 3px; background: var(--primary); border-radius: 2px; }
.section-title p { color: var(--text-light); font-size: 1.1rem; margin-top: 1rem; font-family: 'Inter', sans-serif; }
.btn-primary { background: var(--primary); border: none; padding: 12px 28px; border-radius: 50px; transition: all 0.3s ease; color: white; font-weight: 600; font-family: 'Inter', sans-serif; }
.btn-primary:hover { background: var(--primary-dark); transform: translateY(-2px); }
.form-control { border: 2px solid var(--border-color); border-radius: 12px; padding: 12px 15px; transition: all 0.3s ease; font-family: 'Inter', sans-serif; }
.form-control:focus { border-color: var(--primary); box-shadow: 0 0 0 0.2rem rgba(30, 106, 111, 0.2); }
footer { background: var(--primary-dark); color: var(--white); padding: 60px 0 20px; margin-top: 50px; }
footer h5 { margin-bottom: 1.5rem; font-size: 1.2rem; font-weight: 700; font-family: 'Poppins', sans-serif; }
footer a, footer p, footer li { font-family: 'Inter', sans-serif; }
footer a { color: rgba(255,255,255,0.8); text-decoration: none; transition: all 0.3s ease; }
footer a:hover { color: var(--accent); padding-left: 5px; }
.social-icons { margin-top: 1rem; }
.social-icons a { display: inline-block; width: 38px; height: 38px; background: rgba(255,255,255,0.1); border-radius: 50%; text-align: center; line-height: 38px; margin-right: 10px; transition: all 0.3s ease; color: var(--white); }
.social-icons a:hover { background: var(--primary); transform: translateY(-3px); padding-left: 0; }
.footer-bottom { text-align: center; padding-top: 30px; margin-top: 30px; border-top: 1px solid rgba(255,255,255,0.1); }
#search-results { position: fixed; top: 85px; right: 20px; width: 350px; z-index: 999; background: var(--white); border-radius: 20px; box-shadow: 0 10px 40px rgba(0,0,0,0.15); border: 1px solid var(--border-color); overflow: hidden; }
.search-item { padding: 12px 18px; cursor: pointer; border-bottom: 1px solid var(--border-color); transition: all 0.3s ease; text-decoration: none; display: block; color: var(--text-dark) !important; font-family: 'Inter', sans-serif; }
.search-item:last-child { border-bottom: none; }
.search-item:hover { background: rgba(30, 106, 111, 0.05); transform: translateX(3px); }
.search-item strong { color: var(--primary) !important; font-weight: 600; font-size: 0.85rem; }
#search-results-content { max-height: 400px; overflow-y: auto; }
#search-results-content::-webkit-scrollbar { width: 6px; }
#search-results-content::-webkit-scrollbar-track { background: var(--light-gray); border-radius: 3px; }
#search-results-content::-webkit-scrollbar-thumb { background: var(--primary-light); border-radius: 3px; }
@media (max-width: 992px) {
    .hero-content h1 { font-size: 2.5rem; }
    .navbar { padding: 0.8rem 1rem; }
    .navbar .container { flex-wrap: wrap; }
    .navbar-brand { order: 1; }
    .navbar-toggler { order: 2; }
    .navbar-collapse { order: 3; width: 100%; margin-top: 1rem; }
    .nav-right { flex-direction: column; width: 100%; gap: 15px; }
    .navbar-nav { flex-direction: column; width: 100%; text-align: center; gap: 0; }
    .search-bar { width: 100%; }
}
@media (max-width: 768px) {
    .hero-content h1 { font-size: 2rem; }
    .section-title h2 { font-size: 1.8rem; }
    main { margin-top: 70px; }
    .hero-section { min-height: 450px; }
    #search-results { width: 90%; right: 5%; left: 5%; top: 75px; }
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
            <div class="nav-right">
                <div class="search-bar">
                    <div class="input-group">
                        <span class="input-group-text"><i class="fas fa-search"></i></span>
                        <input id="site-search" class="form-control" type="search" placeholder="Search..." onkeyup="performSearch()">
                    </div>
                </div>
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item"><a class="nav-link" href="index.php">Home</a></li>
                    <li class="nav-item"><a class="nav-link" href="#about">About</a></li>
                    <li class="nav-item"><a class="nav-link" href="#services">Services</a></li>
                    <li class="nav-item"><a class="nav-link" href="#doctors">Doctors</a></li>
                    <li class="nav-item"><a class="nav-link" href="#contact">Contact</a></li>
                    <li class="nav-item"><a class="nav-link" href="login.php">Login</a></li>
                </ul>
            </div>
        </div>
    </div>
</nav>

<div id="search-results" style="display:none;">
    <div class="p-3" id="search-results-content"></div>
</div>

<main>
    <!-- Hero Section -->
    <section class="hero-section">
        <div class="container">
            <div class="hero-container">
                <div class="hero-text-section">
                    <div class="hero-content">
                        <h1>Taking care of<br>your health is our<br>top priority.</h1>
                        <p>Being healthy is more than just not getting sick. It entails mental, physical, and social well-being. It's not just about treatment, it's about healing.</p>
                        <a href="login.php" class="btn-hero">Make An Appointment</a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section class="container py-5">
        <div class="row">
            <div class="col-md-4 mb-4">
                <div class="feature-card">
                    <i class="fas fa-user-md"></i>
                    <h3>Qualified Doctors</h3>
                    <p>Developing whole individuals is our goal. We have a flexible, high-trust environment with fully trained healthcare professionals.</p>
                </div>
            </div>
            <div class="col-md-4 mb-4">
                <div class="feature-card">
                    <i class="fas fa-truck-medical"></i>
                    <h3>Emergency Medicine</h3>
                    <p>We are available 24/7 to assist with any medical emergency, ensuring you receive prompt and effective care.</p>
                </div>
            </div>
            <div class="col-md-4 mb-4">
                <div class="feature-card">
                    <i class="fas fa-clock"></i>
                    <h3>24/7 Medical Care</h3>
                    <p>Seek help when needed at anytime with our dedicated medical team available around the clock.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- About Section -->
    <section id="about" class="container py-5">
        <div class="section-title">
            <h2>About AUW Health & Wellness</h2>
            <p>Your health, our commitment</p>
        </div>
        <div class="row align-items-stretch">
            <div class="col-lg-6 mb-4">
                <div class="about-box">
                    <p><strong>AUW Health & Wellness Center</strong> is dedicated to providing comprehensive healthcare services to all students and staff. We believe that good health is the foundation for academic and personal success.</p>
                    <p class="mt-3">Our center offers a wide range of services including general consultations, specialized care, laboratory tests, and wellness programs. We are committed to delivering compassionate, high-quality care in a supportive environment.</p>
                    <p class="mt-3">With a team of experienced doctors, dedicated nurses, and support staff, we ensure that every patient receives personalized attention and the best possible medical care.</p>
                </div>
            </div>
            <div class="col-lg-6 mb-4">
                <div class="about-placeholder">
                    <i class="fas fa-stethoscope"></i>
                    <p>Your Health, Our Priority</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Services Section (Mental Health REMOVED) -->
    <section id="services" class="container py-5">
        <div class="section-title">
            <h2>Our Healthcare Services</h2>
            <p>Comprehensive medical care for all your needs</p>
        </div>
        <div class="row">
            <div class="col-lg-4 col-md-6 mb-4">
                <div class="service-card">
                    <i class="fas fa-user-md"></i>
                    <h4>General Practitioner (GP)</h4>
                    <p>Access to primary care for routine check-ups and minor illnesses.</p>
                </div>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <div class="service-card">
                    <i class="fas fa-hospital"></i>
                    <h4>Specialist Clinics</h4>
                    <p>Specialized clinics for complex conditions and expert consultations.</p>
                </div>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <div class="service-card">
                    <i class="fas fa-ambulance"></i>
                    <h4>Emergency Services</h4>
                    <p>Immediate medical attention for urgent health issues.</p>
                </div>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <div class="service-card">
                    <i class="fas fa-flask"></i>
                    <h4>Laboratory Services</h4>
                    <p>Comprehensive diagnostic testing including blood work, urinalysis, and more.</p>
                </div>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <div class="service-card">
                    <i class="fas fa-female"></i>
                    <h4>Women's Health</h4>
                    <p>Focused on women's health, reproductive care, and pad distribution program.</p>
                </div>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <div class="service-card">
                    <i class="fas fa-pills"></i>
                    <h4>Pharmacy & Prescriptions</h4>
                    <p>On-site pharmacy with essential medications and digital prescription management.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Doctors Section with Availability -->
    <section id="doctors" class="container py-5">
        <div class="section-title">
            <h2>Meet Our Expert Doctors</h2>
            <p>Dedicated professionals committed to your health</p>
        </div>
        <div class="row">
            <?php if (!empty($doctors_list)): ?>
                <?php 
                $icons = ['fa-user-md', 'fa-user-nurse', 'fa-user-graduate', 'fa-user-md', 'fa-user-md', 'fa-user-md'];
                foreach ($doctors_list as $idx => $doctor): 
                    $icon = $icons[$idx % count($icons)];
                    $spec = $doctor['specialization'] ?? 'General Physician';
                    $days = $doctor['availability_days'] ?? 'Mon-Fri';
                    $start = $doctor['avail_start'] ?? '8:00 AM';
                    $end = $doctor['avail_end'] ?? '5:00 PM';
                    // Clean doctor name
                    $dname = $doctor['name'];
                    if (strpos(strtolower($dname), 'dr.') === false && strpos(strtolower($dname), 'doctor') !== false) {
                        $dname = str_ireplace('Doctor ', '', $dname);
                    }
                ?>
                <div class="col-lg-4 col-md-6 mb-4">
                    <div class="doctor-card">
                        <div class="doctor-avatar">
                            <i class="fas <?php echo $icon; ?>"></i>
                        </div>
                        <h4><?php echo htmlspecialchars($dname); ?></h4>
                        <p class="specialization"><?php echo htmlspecialchars($spec); ?></p>
                        <span class="availability-badge"><i class="fas fa-circle text-success" style="font-size:0.6rem;"></i> Available</span>
                        <div class="doctor-availability">
                            <div><i class="fas fa-calendar-alt"></i> <?php echo htmlspecialchars($days); ?></div>
                            <div class="mt-1"><i class="fas fa-clock"></i> <?php echo $start; ?> – <?php echo $end; ?></div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <!-- Fallback static doctors -->
                <div class="col-lg-3 col-md-6 mb-4">
                    <div class="doctor-card">
                        <div class="doctor-avatar"><i class="fas fa-user-md"></i></div>
                        <h4>Dr. Emily Johnson</h4>
                        <p class="specialization">General Physician</p>
                        <span class="availability-badge"><i class="fas fa-circle text-success" style="font-size:0.6rem;"></i> Available</span>
                        <div class="doctor-availability">
                            <div><i class="fas fa-calendar-alt"></i> Mon–Fri</div>
                            <div class="mt-1"><i class="fas fa-clock"></i> 8:00 AM – 5:00 PM</div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6 mb-4">
                    <div class="doctor-card">
                        <div class="doctor-avatar"><i class="fas fa-user-md"></i></div>
                        <h4>Dr. Sarah Williams</h4>
                        <p class="specialization">Women's Health Specialist</p>
                        <span class="availability-badge"><i class="fas fa-circle text-success" style="font-size:0.6rem;"></i> Available</span>
                        <div class="doctor-availability">
                            <div><i class="fas fa-calendar-alt"></i> Mon–Thu</div>
                            <div class="mt-1"><i class="fas fa-clock"></i> 9:00 AM – 4:00 PM</div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6 mb-4">
                    <div class="doctor-card">
                        <div class="doctor-avatar"><i class="fas fa-user-nurse"></i></div>
                        <h4>Dr. Jessica Davis</h4>
                        <p class="specialization">Internal Medicine</p>
                        <span class="availability-badge"><i class="fas fa-circle text-success" style="font-size:0.6rem;"></i> Available</span>
                        <div class="doctor-availability">
                            <div><i class="fas fa-calendar-alt"></i> Tue–Sat</div>
                            <div class="mt-1"><i class="fas fa-clock"></i> 8:00 AM – 3:00 PM</div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-3 col-md-6 mb-4">
                    <div class="doctor-card">
                        <div class="doctor-avatar"><i class="fas fa-user-graduate"></i></div>
                        <h4>Dr. Lisa Anderson</h4>
                        <p class="specialization">Orthopedics</p>
                        <span class="availability-badge"><i class="fas fa-circle text-success" style="font-size:0.6rem;"></i> Available</span>
                        <div class="doctor-availability">
                            <div><i class="fas fa-calendar-alt"></i> Mon–Fri</div>
                            <div class="mt-1"><i class="fas fa-clock"></i> 10:00 AM – 6:00 PM</div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Contact Section -->
    <section id="contact" class="container py-5">
        <div class="section-title">
            <h2>Get In Touch</h2>
            <p>Have questions? We'd love to hear from you</p>
        </div>
        <div class="row">
            <div class="col-lg-5 mb-4">
                <div class="contact-form" style="text-align: center;">
                    <i class="fas fa-phone-alt fa-4x" style="color: var(--primary); margin-bottom: 1.5rem;"></i>
                    <h4 style="color: var(--primary-dark);">Contact Information</h4>
                    <p class="mb-4">Visit us or reach out through any of these channels</p>
                    <div class="text-start">
                        <p><i class="fas fa-map-marker-alt me-2" style="color: var(--primary);"></i> University Campus, Wellness Building</p>
                        <p><i class="fas fa-phone me-2" style="color: var(--primary);"></i> +123 456 7890</p>
                        <p><i class="fas fa-envelope me-2" style="color: var(--primary);"></i> healthcenter@university.edu</p>
                        <p><i class="fas fa-clock me-2" style="color: var(--primary);"></i> Mon-Fri: 8:00 AM - 6:00 PM</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-7 mb-4">
                <div class="contact-form">
                    <h3>Send us a Message</h3>
                    <form method="POST">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <input type="text" name="name" class="form-control" placeholder="Your Name" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <input type="email" name="email" class="form-control" placeholder="Your Email" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <input type="text" name="subject" class="form-control" placeholder="Subject" required>
                        </div>
                        <div class="mb-3">
                            <textarea name="message" class="form-control" rows="5" placeholder="Your Message" required></textarea>
                        </div>
                        <input type="hidden" name="contact_submit" value="1">
                        <button type="submit" class="btn btn-primary w-100">Send Message</button>
                        <?php if ($msg): ?>
                        <div class="alert alert-success mt-3"><?php echo $msg; ?></div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>
    </section>
</main>

<!-- Footer -->
<footer>
    <div class="container">
        <div class="row">
            <div class="col-lg-4 mb-4">
                <h5><i class="fas fa-bullseye me-2"></i> Our Mission</h5>
                <p>To deliver compassionate, accessible, and comprehensive care for the entire campus community, empowering wellbeing for every student and staff.</p>
                <div class="social-icons">
                    <a href="#"><i class="fab fa-facebook-f"></i></a>
                    <a href="#"><i class="fab fa-twitter"></i></a>
                    <a href="#"><i class="fab fa-instagram"></i></a>
                    <a href="#"><i class="fab fa-linkedin-in"></i></a>
                </div>
            </div>
            <div class="col-lg-4 col-md-6 mb-4">
                <h5>Quick Links</h5>
                <ul class="list-unstyled">
                    <li><a href="index.php">Home</a></li>
                    <li><a href="#about">About Us</a></li>
                    <li><a href="#services">Services</a></li>
                    <li><a href="#doctors">Doctors</a></li>
                    <li><a href="#contact">Contact</a></li>
                </ul>
            </div>
            <div class="col-lg-4 mb-4">
                <h5>Contact Info</h5>
                <ul class="list-unstyled">
                    <li><i class="fas fa-map-marker-alt me-2"></i> University Campus</li>
                    <li><i class="fas fa-phone me-2"></i> +123 456 7890</li>
                    <li><i class="fas fa-envelope me-2"></i> healthcenter@university.edu</li>
                    <li><i class="fas fa-clock me-2"></i> Mon-Fri: 8AM - 6PM</li>
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            <p>&copy; <?php echo date('Y'); ?> AUW Health & Wellness Center. All rights reserved.</p>
        </div>
    </div>
</footer>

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
    var contentData = {
        'appointment': { text: 'Book appointments with our qualified doctors online.', link: 'login.php' },
        'doctor': { text: 'Our team includes specialists in various medical fields.', link: '#doctors' },
        'service': { text: 'GP, Specialist Clinics, Emergency, Lab, Women\'s Health, Pharmacy', link: '#services' },
        'lab': { text: 'Laboratory diagnostic tests including blood work and urinalysis.', link: '#services' },
        'prescription': { text: 'Digital prescriptions with pharmacy collection.', link: 'login.php' },
        'emergency': { text: '24/7 emergency medical care available.', link: '#services' },
        'women': { text: 'Women\'s health services and pad distribution program.', link: '#services' },
        'contact': { text: 'Contact us at +123 456 7890 or healthcenter@university.edu', link: '#contact' },
        'hours': { text: 'Monday-Friday: 8:00 AM - 6:00 PM', link: '#contact' },
        'login': { text: 'Login to access your dashboard and book appointments.', link: 'login.php' }
    };
    var searchableContent = [];
    for (var key in contentData) {
        if (key.includes(query) || contentData[key].text.toLowerCase().includes(query)) {
            searchableContent.push('<a href="' + contentData[key].link + '" class="search-item" onclick="closeSearch()"><strong>' + key.toUpperCase() + ':</strong> ' + contentData[key].text + '</a>');
        }
    }
    if (searchableContent.length) {
        content.innerHTML = '<div class="mb-2 fw-bold border-bottom pb-2" style="color:#1E6A6F;"><i class="fas fa-search"></i> Results for "' + query + '":</div>' + searchableContent.slice(0,8).join('');
        container.style.display = 'block';
    } else {
        content.innerHTML = '<div class="text-center text-muted py-3">No results for "' + query + '"</div>';
        container.style.display = 'block';
    }
}
function closeSearch() { setTimeout(function() { document.getElementById('search-results').style.display='none'; }, 200); }
document.addEventListener('click', function(e) {
    var c = document.getElementById('search-results'), s = document.getElementById('site-search');
    if (s && !s.contains(e.target) && c && !c.contains(e.target)) c.style.display='none';
});
document.querySelectorAll('a[href^="#"]').forEach(a => {
    a.addEventListener('click', function(e) {
        e.preventDefault();
        var t = document.querySelector(this.getAttribute('href'));
        if (t) { t.scrollIntoView({behavior:'smooth',block:'start'}); closeSearch(); }
    });
});
window.addEventListener('scroll', function() {
    document.querySelector('.navbar').classList.toggle('scrolled', window.scrollY > 50);
});
setTimeout(function() {
    document.querySelectorAll('.alert').forEach(function(a) {
        a.style.transition='opacity 0.5s'; a.style.opacity='0';
        setTimeout(function() { if (a.parentNode) a.remove(); }, 500);
    });
}, 3000);
</script>
</body>
</html>
