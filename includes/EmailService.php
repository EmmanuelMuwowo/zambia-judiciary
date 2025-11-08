<?php
require_once 'config.php';
require_once 'PHPMailer/PHPMailer.php';
require_once 'PHPMailer/SMTP.php';
require_once 'PHPMailer/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

class EmailService {
    private $smtp_host;
    private $smtp_port;
    private $smtp_username;
    private $smtp_password;
    private $smtp_secure;
    private $from_email;
    private $from_name;
    private $debug_mode;

    public function __construct() {
        $this->smtp_host = SMTP_HOST;
        $this->smtp_port = SMTP_PORT;
        $this->smtp_username = SMTP_USERNAME;
        $this->smtp_password = SMTP_PASSWORD;
        $this->smtp_secure = SMTP_SECURE;
        $this->from_email = SMTP_FROM_EMAIL;
        $this->from_name = SMTP_FROM_NAME;
        $this->debug_mode = SMTP_DEBUG ?? false; // Add to config if needed
    }

    /**
     * Send welcome email to new user with temporary password
     */
    public function sendWelcomeEmail($user_email, $user_name, $temp_password, $user_role) {
        $subject = "Welcome to Zambia Judiciary Management System";
        
        $login_url = BASE_URL . '/public/login.php';
        $change_password_url = BASE_URL . '/public/change_password.php';
        
        $role_display = ucfirst($user_role);
        
        $message = "
        <!DOCTYPE html>
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #002147; color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
                .footer { text-align: center; margin-top: 20px; font-size: 12px; color: #666; }
                .credentials { background: #fff7e6; border: 2px solid #f0c14b; padding: 20px; border-radius: 8px; margin: 20px 0; }
                .button { display: inline-block; background: #002147; color: white; padding: 12px 24px; text-decoration: none; border-radius: 5px; margin: 15px 0; font-weight: bold; }
                .security-notice { background: #fff2f0; border: 2px solid #ff4d4f; padding: 15px; border-radius: 8px; margin: 15px 0; }
                .step { background: white; padding: 15px; margin: 10px 0; border-left: 4px solid #002147; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>⚖️ Zambia Judiciary Management System</h1>
                </div>
                
                <div class='content'>
                    <h2>Welcome, {$user_name}!</h2>
                    
                    <p>Your account has been successfully created in the Zambia Judiciary Management System.</p>
                    
                    <div class='credentials'>
                        <h3 style='color: #002147; margin-top: 0;'>Your Account Details:</h3>
                        <p><strong>Email:</strong> {$user_email}</p>
                        <p><strong>Role:</strong> {$role_display}</p>
                        <p><strong>Temporary Password:</strong> 
                            <code style='font-size: 18px; background: #002147; color: #f0c14b; padding: 8px 12px; border-radius: 4px; font-weight: bold; letter-spacing: 1px;'>
                                {$temp_password}
                            </code>
                        </p>
                    </div>
                    
                    <div class='security-notice'>
                        <strong>🔒 Security Notice:</strong> This is a temporary password. You must change it immediately after your first login for security reasons.
                    </div>
                    
                    <h3>📋 Getting Started:</h3>
                    <div class='step'>
                        <strong>Step 1:</strong> Go to the login page: <a href='{$login_url}'>{$login_url}</a>
                    </div>
                    <div class='step'>
                        <strong>Step 2:</strong> Log in using your email and the temporary password above
                    </div>
                    <div class='step'>
                        <strong>Step 3:</strong> You will be automatically redirected to set your preferred password
                    </div>
                    <div class='step'>
                        <strong>Step 4:</strong> After setting your password, you'll have access to your dashboard
                    </div>
                    
                    <div style='text-align: center; margin: 25px 0;'>
                        <a href='{$login_url}' class='button'>🚀 Login to System</a>
                    </div>
                    
                    <p><strong>Need Help?</strong> If you have any issues logging in, please contact the system administrator at <a href='mailto:it-support@judiciary.gov.zm'>it-support@judiciary.gov.zm</a>.</p>
                </div>
                
                <div class='footer'>
                    <p>This is an automated message from the Zambia Judiciary Management System.</p>
                    <p>Please do not reply to this email.</p>
                    <p>Republic of Zambia - Judiciary</p>
                </div>
            </div>
        </body>
        </html>
        ";
        
        return $this->sendEmail($user_email, $subject, $message, $user_name);
    }

    /**
     * Send password reset email
     */
    public function sendPasswordResetEmail($user_email, $user_name, $temp_password) {
        $subject = "Password Reset - Zambia Judiciary Management System";
        $login_url = BASE_URL . '/public/login.php';
        
        $message = "
        <!DOCTYPE html>
        <html>
        <head>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
                .container { max-width: 600px; margin: 0 auto; padding: 20px; }
                .header { background: #002147; color: white; padding: 20px; text-align: center; border-radius: 10px 10px 0 0; }
                .content { background: #f9f9f9; padding: 30px; border-radius: 0 0 10px 10px; }
                .footer { text-align: center; margin-top: 20px; font-size: 12px; color: #666; }
                .credentials { background: #fff7e6; border: 2px solid #f0c14b; padding: 20px; border-radius: 8px; margin: 20px 0; }
                .security-notice { background: #fff2f0; border: 2px solid #ff4d4f; padding: 15px; border-radius: 8px; margin: 15px 0; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>⚖️ Zambia Judiciary Management System</h1>
                </div>
                
                <div class='content'>
                    <h2>Password Reset</h2>
                    
                    <p>Hello <strong>{$user_name}</strong>,</p>
                    
                    <p>Your password has been reset by an administrator.</p>
                    
                    <div class='credentials'>
                        <h3 style='color: #002147; margin-top: 0;'>Your New Temporary Password:</h3>
                        <p><strong>New Password:</strong> 
                            <code style='font-size: 18px; background: #002147; color: #f0c14b; padding: 8px 12px; border-radius: 4px; font-weight: bold; letter-spacing: 1px;'>
                                {$temp_password}
                            </code>
                        </p>
                    </div>
                    
                    <div class='security-notice'>
                        <strong>🔒 Security Notice:</strong> This is a temporary password. You must change it immediately after logging in.
                    </div>
                    
                    <p>Please log in at: <a href='{$login_url}'><strong>{$login_url}</strong></a> and change your password.</p>
                    
                    <p style='background: #fff7e6; padding: 15px; border-radius: 5px;'>
                        <strong>⚠️ Important:</strong> If you did not request this password reset, please contact the system administrator immediately at <a href='mailto:it-support@judiciary.gov.zm'>it-support@judiciary.gov.zm</a>.
                    </p>
                </div>
                
                <div class='footer'>
                    <p>This is an automated message from the Zambia Judiciary Management System.</p>
                    <p>Republic of Zambia - Judiciary</p>
                </div>
            </div>
        </body>
        </html>
        ";
        
        return $this->sendEmail($user_email, $subject, $message, $user_name);
    }

    /**
     * Send email using PHPMailer with SMTP
     */
    // In EmailService.php, update the sendEmail method:
private function sendEmail($to, $subject, $message, $recipient_name = '') {
    $mail = new PHPMailer(true);
    
    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host = $this->smtp_host;
        $mail->SMTPAuth = true;
        $mail->Username = $this->smtp_username;
        $mail->Password = $this->smtp_password;
        $mail->SMTPSecure = $this->smtp_secure;
        $mail->Port = $this->smtp_port;
        
        // Debug mode
        $mail->SMTPDebug = $this->debug_mode ? 2 : 0;
        
        // Recipients
        $mail->setFrom($this->from_email, $this->from_name);
        $mail->addAddress($to, $recipient_name);
        $mail->addReplyTo($this->from_email, $this->from_name);
        
        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $message;
        
        // Alternative plain text body
        $plain_text = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $message));
        $mail->AltBody = $plain_text;
        
        // Send email
        if ($mail->send()) {
            error_log("Email sent successfully to: $to");
            return true;
        } else {
            error_log("Email sending failed to: $to - " . $mail->ErrorInfo);
            $this->logEmailToFile($to, $subject, $message);
            return false;
        }
        
    } catch (Exception $e) {
        error_log("PHPMailer Exception: " . $e->getMessage());
        $this->logEmailToFile($to, $subject, $message);
        return false;
    }
}

    /**
     * Fallback: Log email to file for development/debugging
     */
    private function logEmailToFile($to, $subject, $message) {
        $log_path = __DIR__ . '/../logs/emails/';
        
        // Create logs directory if it doesn't exist
        if (!is_dir($log_path)) {
            mkdir($log_path, 0755, true);
        }
        
        $filename = $log_path . 'email_' . date('Y-m-d_H-i-s') . '_' . uniqid() . '.html';
        $content = "
        <!DOCTYPE html>
        <html>
        <head>
            <title>Email Log: {$subject}</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                .email-info { background: #f5f5f5; padding: 15px; margin-bottom: 20px; border-radius: 5px; }
                .email-info h2 { margin-top: 0; color: #002147; }
            </style>
        </head>
        <body>
            <div class='email-info'>
                <h2>📧 Email Delivery Failed - Logged to File</h2>
                <p><strong>To:</strong> {$to}</p>
                <p><strong>Subject:</strong> {$subject}</p>
                <p><strong>Date:</strong> " . date('Y-m-d H:i:s') . "</p>
                <p><strong>Status:</strong> <span style='color: #ff4d4f;'>Failed to send via SMTP</span></p>
                <p><em>This email was logged because SMTP delivery failed. In production, this should be sent via email.</em></p>
            </div>
            <hr>
            {$message}
        </body>
        </html>
        ";
        
        file_put_contents($filename, $content);
        error_log("Email logged to file: $filename");
        return true;
    }

    /**
     * Test email configuration
     */
    public function testEmailConfiguration($test_email) {
        $subject = "Test Email - Zambia Judiciary System";
        $message = "
        <html>
        <body>
            <h2>Test Email</h2>
            <p>This is a test email from the Zambia Judiciary Management System.</p>
            <p>If you received this email, your SMTP configuration is working correctly.</p>
            <p><strong>Timestamp:</strong> " . date('Y-m-d H:i:s') . "</p>
        </body>
        </html>
        ";
        
        return $this->sendEmail($test_email, $subject, $message, 'Test Recipient');
    }
}
?>