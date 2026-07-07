<?php
session_start();
require_once 'config.php';
require_once 'auth.php';
Auth::requireLogin();
Auth::requireRole('doctor');

if (!isset($_GET['patient_id'])) {
    echo '<div class="alert alert-warning">No patient selected.</div>';
    exit;
}

$database = new Database();
$db = $database->getConnection();
$patient_id = intval($_GET['patient_id']);

// Get patient info
$s = $db->prepare("SELECT p.*, u.name, u.email FROM patients p JOIN users u ON p.user_id=u.id WHERE p.id=:id");
$s->bindParam(':id', $patient_id); $s->execute();
$patient = $s->fetch(PDO::FETCH_ASSOC);

if (!$patient) {
    echo '<div class="alert alert-danger">Patient not found.</div>';
    exit;
}

// Get records
$s = $db->prepare("SELECT pr.*, u.name as doctor_name FROM prescription_records pr LEFT JOIN users u ON pr.doctor_id=u.id WHERE pr.patient_id=:pid ORDER BY pr.created_at DESC LIMIT 10");
$s->bindParam(':pid',$patient_id);$s->execute();
$prescriptions = $s->fetchAll(PDO::FETCH_ASSOC);

$s = $db->prepare("SELECT * FROM lab_records WHERE patient_id=:pid ORDER BY test_date DESC LIMIT 10");
$s->bindParam(':pid',$patient_id);$s->execute();
$labs = $s->fetchAll(PDO::FETCH_ASSOC);

$s = $db->prepare("SELECT ce.*, u.name as doctor_name FROM clinical_examinations ce LEFT JOIN users u ON ce.doctor_id=u.id WHERE ce.patient_id=:pid ORDER BY ce.examination_date DESC LIMIT 5");
$s->bindParam(':pid',$patient_id);$s->execute();
$exams = $s->fetchAll(PDO::FETCH_ASSOC);

$s = $db->prepare("SELECT a.*, u.name as doctor_name FROM appointment_records a LEFT JOIN users u ON a.doctor_id=u.id WHERE a.patient_id=:pid ORDER BY a.appointment_date DESC LIMIT 10");
$s->bindParam(':pid',$patient_id);$s->execute();
$appointments = $s->fetchAll(PDO::FETCH_ASSOC);
?>
<div class="row mb-3">
    <div class="col-md-3"><strong>Name:</strong> <?php echo htmlspecialchars($patient['name']); ?></div>
    <div class="col-md-3"><strong>Patient ID:</strong> <code><?php echo $patient['patient_id']; ?></code></div>
    <div class="col-md-3"><strong>Blood Group:</strong> <?php echo $patient['blood_group'] ?? 'N/A'; ?></div>
    <div class="col-md-3"><strong>DOB:</strong> <?php echo $patient['date_of_birth'] ?? 'N/A'; ?></div>
    <?php if ($patient['allergies']): ?>
    <div class="col-12 mt-2"><div class="alert alert-warning py-2 mb-0"><i class="fas fa-exclamation-triangle me-1"></i> <strong>Allergies:</strong> <?php echo htmlspecialchars($patient['allergies']); ?></div></div>
    <?php endif; ?>
    <?php if ($patient['medical_history']): ?>
    <div class="col-12 mt-2"><div class="alert alert-info py-2 mb-0"><i class="fas fa-notes-medical me-1"></i> <strong>Medical History:</strong> <?php echo htmlspecialchars($patient['medical_history']); ?></div></div>
    <?php endif; ?>
</div>

<ul class="nav nav-tabs mb-3" id="patientTabs">
    <li class="nav-item"><a class="nav-link active" data-bs-toggle="tab" href="#pr-prescriptions">Prescriptions (<?php echo count($prescriptions); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#pr-labs">Lab Tests (<?php echo count($labs); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#pr-exams">Examinations (<?php echo count($exams); ?>)</a></li>
    <li class="nav-item"><a class="nav-link" data-bs-toggle="tab" href="#pr-appointments">Appointments (<?php echo count($appointments); ?>)</a></li>
</ul>

<div class="tab-content">
    <div class="tab-pane active" id="pr-prescriptions">
        <?php if (count($prescriptions) > 0): ?>
        <table class="table table-sm">
            <thead><tr><th>Date</th><th>Doctor</th><th>Medication</th><th>Dosage</th><th>Duration</th><th>Diagnosis</th><th>Action</th></tr></thead>
            <tbody>
                <?php foreach ($prescriptions as $p): ?>
                <tr>
                    <td><?php echo date('M d, Y', strtotime($p['created_at'])); ?></td>
                    <td><?php echo htmlspecialchars($p['doctor_name']??'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($p['medication']); ?></td>
                    <td><?php echo htmlspecialchars($p['dosage']??'-'); ?></td>
                    <td><?php echo htmlspecialchars($p['duration']??'-'); ?></td>
                    <td><?php echo htmlspecialchars(substr($p['diagnosis']??'-',0,35)); ?></td>
                    <td><a href="my_prescriptions.php?print_id=<?php echo $p['id']; ?>" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="fas fa-print"></i> Print</a></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?><p class="text-muted text-center py-3">No prescription records</p><?php endif; ?>
    </div>
    <div class="tab-pane" id="pr-labs">
        <?php if (count($labs) > 0): ?>
        <table class="table table-sm">
            <thead><tr><th>Date</th><th>Test Name</th><th>Result</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($labs as $l): ?>
                <tr>
                    <td><?php echo date('M d, Y', strtotime($l['test_date'])); ?></td>
                    <td><?php echo htmlspecialchars($l['test_name']); ?></td>
                    <td><?php echo htmlspecialchars(substr($l['result']??'Pending',0,50)); ?></td>
                    <td><span class="badge bg-<?php echo $l['status']=='completed'?'success':($l['status']=='pending'?'warning':'secondary'); ?>"><?php echo ucfirst($l['status']); ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?><p class="text-muted text-center py-3">No lab records</p><?php endif; ?>
    </div>
    <div class="tab-pane" id="pr-exams">
        <?php if (count($exams) > 0): ?>
        <table class="table table-sm">
            <thead><tr><th>Date</th><th>Doctor</th><th>BP</th><th>HR</th><th>Temp</th><th>Diagnosis</th></tr></thead>
            <tbody>
                <?php foreach ($exams as $e): ?>
                <tr>
                    <td><?php echo date('M d, Y', strtotime($e['examination_date'])); ?></td>
                    <td><?php echo htmlspecialchars($e['doctor_name']??'N/A'); ?></td>
                    <td><?php echo $e['blood_pressure']??'-'; ?></td>
                    <td><?php echo $e['heart_rate']?$e['heart_rate'].' bpm':'-'; ?></td>
                    <td><?php echo $e['temperature']?$e['temperature'].'°C':'-'; ?></td>
                    <td><?php echo htmlspecialchars(substr($e['diagnosis']??'-',0,40)); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?><p class="text-muted text-center py-3">No examination records</p><?php endif; ?>
    </div>
    <div class="tab-pane" id="pr-appointments">
        <?php if (count($appointments) > 0): ?>
        <table class="table table-sm">
            <thead><tr><th>Date</th><th>Time</th><th>Doctor</th><th>Reason</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($appointments as $a): ?>
                <tr>
                    <td><?php echo date('M d, Y', strtotime($a['appointment_date'])); ?></td>
                    <td><?php echo substr($a['appointment_time'],0,5); ?></td>
                    <td><?php echo htmlspecialchars($a['doctor_name']??'N/A'); ?></td>
                    <td><?php echo htmlspecialchars(substr($a['reason']??'-',0,30)); ?></td>
                    <td><span class="badge bg-<?php echo ['approved'=>'success','pending'=>'warning','completed'=>'info','cancelled'=>'secondary','rejected'=>'danger'][$a['status']]??'secondary'; ?>"><?php echo ucfirst($a['status']); ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?><p class="text-muted text-center py-3">No appointment records</p><?php endif; ?>
    </div>
</div>
