<?php
// Database migration to add campus field to users table


require_once 'config.php';

try {
    $db = new Database();
    $conn = $db->getConnection();

    // Check if campus column already exists
    $checkQuery = "SHOW COLUMNS FROM users LIKE 'campus'";
    $stmt = $conn->prepare($checkQuery);
    $stmt->execute();

    if ($stmt->rowCount() == 0) {
        // Add campus column to users table
        $alterQuery = "ALTER TABLE users ADD COLUMN campus ENUM('M.M. Ali', 'KEPZ', 'SV') DEFAULT NULL AFTER email";
        $conn->exec($alterQuery);

        echo "Campus field added to users table successfully!\n";
        echo "Available campus options: M.M. Ali, KEPZ, SV\n";
    } else {
        echo "ℹCampus field already exists in users table.\n";
    }

    // Update existing students to have a default campus (you can modify this)
    $updateQuery = "UPDATE users SET campus = 'M.M. Ali' WHERE role = 'student' AND campus IS NULL";
    $conn->exec($updateQuery);

    echo "Existing students updated with default campus (M.M. Ali).\n";
    echo "You can update individual student campuses through the admin panel or profile.\n";

} catch(PDOException $e) {
    echo "Database error: " . $e->getMessage() . "\n";
    echo "Please check your database connection and try again.\n";
}
?>