<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_NAME', 'zambia_judiciary');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Application settings
define('APP_NAME', 'Zambia Judiciary Management System');
define('APP_VERSION', '1.0');
define('UPLOAD_PATH', __DIR__ . '/../assets/uploads/');
define('MAX_FILE_SIZE', 10485760); // 10MB

// Security settings
define('PEPPER', 'judiciary-secret-pepper-2025');

// Email configuration - Update these with your actual SMTP settings
define('SMTP_HOST', 'smtp.gmail.com'); // Or your SMTP server
define('SMTP_PORT', 587);
define('SMTP_USERNAME', 'zjms.devteam@gmail.com'); // Your email
define('SMTP_PASSWORD', 'dtxuhkivekyibiiq'); // Use App Password for Gmail
define('SMTP_FROM_EMAIL', 'noreply@judiciary.gov.zm');
define('SMTP_FROM_NAME', 'Zambia Judiciary System');
define('SMTP_SECURE', 'tls'); // tls or ssl
define('SMTP_DEBUG', false); // Set to true for debugging

// Base URL for links (adjust for your environment)
define('BASE_URL', 'http://localhost/zambia-judiciary');

// Database connection class
class Database {
    private $host = DB_HOST;
    private $dbname = DB_NAME;
    private $user = DB_USER;
    private $pass = DB_PASS;
    private $charset = DB_CHARSET;
    private $pdo;
    private $error;

    public function __construct() {
        $dsn = "mysql:host={$this->host};dbname={$this->dbname};charset={$this->charset}";
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        try {
            $this->pdo = new PDO($dsn, $this->user, $this->pass, $options);
        } catch (PDOException $e) {
            $this->error = $e->getMessage();
            throw new Exception("Database connection failed: " . $this->error);
        }
    }

    public function getConnection() {
        return $this->pdo;
    }
}
?>