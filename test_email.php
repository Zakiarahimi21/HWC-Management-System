<?php
// Email Test Script for AUW Health & Wellness Center
// Run this script to test email functionality

require_once 'config.php';
require_once 'email_service.php';

$emailService = new EmailService();

// Test email details
$testEmail = 'recipient@example.com'; // Replace with actual test email
$testName = 'Test User';
$subject = 'Email Test - AUW Health & Wellness Center';
$message = '<p>This is a test email to verify the email notification system is working correctly.</p>
           <p>If you received this email, the system is properly configured.</p>
           <p>Test sent at: ' . date('Y-m-d H:i:s') . '</p>';

echo "Sending test email to: $testEmail\n";
echo "Subject: $subject\n\n";

$result = $emailService->sendAppointmentNotification($testEmail, $testName, $subject, $message);

if ($result) {
    echo "✅ Email sent successfully!\n";
    echo "Check your inbox (and spam folder) for the test email.\n";
} else {
    echo "❌ Email sending failed.\n";
    echo "Please check your email configuration in EMAIL_SETUP.md\n";
    echo "Common issues:\n";
    echo "- SMTP settings not configured in php.ini\n";
    echo "- Sendmail not configured in sendmail.ini\n";
    echo "- Firewall blocking SMTP ports\n";
    echo "- Invalid email credentials\n";
}

echo "\nFor Gmail setup instructions, see EMAIL_SETUP.md\n";
?>