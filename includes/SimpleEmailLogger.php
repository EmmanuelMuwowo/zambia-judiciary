<?php
class SimpleEmailLogger {
    private $log_path;
    
    public function __construct() {
        $this->log_path = __DIR__ . '/../logs/emails/';
        // Create logs directory if it doesn't exist
        if (!is_dir($this->log_path)) {
            mkdir($this->log_path, 0755, true);
        }
    }
    
    public function logEmail($to, $subject, $message) {
        $filename = $this->log_path . 'email_' . date('Y-m-d_H-i-s') . '.html';
        $content = "
        <!DOCTYPE html>
        <html>
        <head>
            <title>Email Log: {$subject}</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                .email-info { background: #f5f5f5; padding: 10px; margin-bottom: 20px; }
            </style>
        </head>
        <body>
            <div class='email-info'>
                <h2>Email Details</h2>
                <p><strong>To:</strong> {$to}</p>
                <p><strong>Subject:</strong> {$subject}</p>
                <p><strong>Sent:</strong> " . date('Y-m-d H:i:s') . "</p>
            </div>
            <hr>
            {$message}
        </body>
        </html>
        ";
        
        file_put_contents($filename, $content);
        return true;
    }
}
?>