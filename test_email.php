<?php
require_once 'includes/EmailService.php';

echo "<h2>Testing Email Configuration</h2>";

$emailService = new EmailService();

// Test with your email
$test_email = 'your-email@gmail.com'; // Change this to your email

$result = $emailService->testEmailConfiguration($test_email);

if ($result) {
    echo "<p style='color: green; font-weight: bold;'>✅ Test email sent successfully!</p>";
    echo "<p>Check your email: <strong>$test_email</strong></p>";
} else {
    echo "<p style='color: red; font-weight: bold;'>❌ Failed to send test email.</p>";
    echo "<p>Check your SMTP configuration and error logs.</p>";
}

echo "<h3>Next Steps:</h3>";
echo "<ol>";
echo "<li>Check your email inbox (and spam folder)</li>";
echo "<li>If email not received, check PHPMailer error logs</li>";
echo "<li>Verify SMTP settings in config.php</li>";
echo "<li>For Gmail: Ensure 2FA is enabled and using App Password</li>";
echo "</ol>";

// Check if logs directory exists
$logs_dir = __DIR__ . '/logs/emails';
if (is_dir($logs_dir)) {
    $email_files = glob($logs_dir . '/*.html');
    if (count($email_files) > 0) {
        echo "<h3>Email Log Files:</h3>";
        echo "<ul>";
        foreach ($email_files as $file) {
            $filename = basename($file);
            echo "<li><a href='../logs/emails/$filename' target='_blank'>$filename</a></li>";
        }
        echo "</ul>";
    }
}
?>