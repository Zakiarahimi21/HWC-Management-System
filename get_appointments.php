<?php
session_start();
require_once 'config.php';
require_once 'auth.php';

if (!Auth::isLoggedIn()) {
    http_response_code(401);
    exit();
}

$database = new Database();
$db = $database->getConnection();

$patient_id = isset($_GET['patient_id']) ? $_GET['patient_id'] : null;

if (!$patient_id) {
    echo json_encode([]);
    exit();
}

$query = "SELECT a.*, u.name as doctor_name
          FROM appointment_records a
          LEFT JOIN users u ON a.doctor_id = u.id
          WHERE a.patient_id = :patient_id
          AND a.appointment_date = CURDATE()
          AND a.status IN ('approved', 'pending', 'completed')
          ORDER BY a.appointment_time ASC";

$stmt = $db->prepare($query);
$stmt->bindParam(':patient_id', $patient_id);
$stmt->execute();

$appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);

header('Content-Type: application/json');
echo json_encode($appointments);
?>