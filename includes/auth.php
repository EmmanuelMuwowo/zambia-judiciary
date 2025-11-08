<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'config.php';


class Auth {
    private $db;
    
    public function __construct() {
        $database = new Database();
        $this->db = $database->getConnection();
    }

    // In auth.php, update the login method to include all roles:
public function login($email, $password) {
    try {
        $stmt = $this->db->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password . PEPPER, $user['password_hash'])) {
            // Start session
            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }

            $_SESSION['user_id'] = $user['id'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['first_name'] = $user['first_name'];
            $_SESSION['last_name'] = $user['last_name'];

            // ✅ Check if user is using a temp password
            if ($user['is_temp_password'] == 1) {
                $_SESSION['must_change_password'] = true;
                header("Location: ../public/change_password.php?first_login=1");
                exit();
            }

            // Normal login — no temp password
            $_SESSION['must_change_password'] = false;

            // Update last login
            $this->updateLastLogin($user['id']);

            // Redirect by role
            switch ($user['role']) {
                case 'admin':
                    header("Location: ../admin/dashboard.php");
                    break;
                case 'judge':
                    header("Location: ../judge/dashboard.php");
                    break;
                case 'clerk':
                    header("Location: ../clerk/dashboard.php");
                    break;
                case 'lawyer':
                    header("Location: ../lawyer/dashboard.php");
                    break;
                default:
                    header("Location: ../public/login.php?error=invalid_role");
                    break;
            }
            exit();

        } else {
            return ['success' => false, 'message' => 'Invalid email or password'];
        }

    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Login failed: ' . $e->getMessage()];
    }
}



    public function registerClient($clientData) {
        try {
            $this->db->beginTransaction();

            // Check if email already exists
            $stmt = $this->db->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$clientData['email']]);
            if ($stmt->fetch()) {
                return ['success' => false, 'message' => 'Email already registered'];
            }

            // Generate client code
            $clientCode = $this->generateUserCode('client');

            // Insert client
            $stmt = $this->db->prepare("
                INSERT INTO users (user_code, email, password_hash, first_name, last_name, role, phone, id_number, address, date_of_birth, is_verified)
                VALUES (?, ?, ?, ?, ?, 'client', ?, ?, ?, ?, FALSE)
            ");

            $passwordHash = password_hash($clientData['password'] . PEPPER, PASSWORD_DEFAULT);
            
            $stmt->execute([
                $clientCode,
                $clientData['email'],
                $passwordHash,
                $clientData['first_name'],
                $clientData['last_name'],
                $clientData['phone'],
                $clientData['id_number'],
                $clientData['address'],
                $clientData['date_of_birth']
            ]);

            $userId = $this->db->lastInsertId();
            
            // Log registration
            $this->logActivity($userId, 'CLIENT_REGISTERED', 'New client registration');
            
            $this->db->commit();
            
            return ['success' => true, 'message' => 'Registration successful. Your account is pending verification.', 'user_id' => $userId];
            
        } catch (Exception $e) {
            $this->db->rollBack();
            $this->logActivity(null, 'REGISTRATION_FAILED', 'Client registration failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Registration failed. Please try again.'];
        }
    }

    // In auth.php, update the createStaffUser method:
// In auth.php - COMPLETE createStaffUser method:
public function createStaffUser($staffData, $createdBy) {
    $this->requireRole(['admin']);

    try {
        $this->db->beginTransaction();

        // Check if email exists
        $stmt = $this->db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$staffData['email']]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => 'Email already exists'];
        }

        // Generate staff code
        $staffCode = $this->generateUserCode($staffData['role']);

        // Generate temporary password
        $tempPassword = $this->generateTempPassword();
        $passwordHash = password_hash($tempPassword . PEPPER, PASSWORD_DEFAULT);

        // Insert staff
        $stmt = $this->db->prepare("
            INSERT INTO users (user_code, email, password_hash, first_name, last_name, role, court_id, specialization, license_number, phone, created_by, is_verified, is_temp_password)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, TRUE, 1)
        ");
        $stmt->execute([
            $staffCode,
            $staffData['email'],
            $passwordHash,
            $staffData['first_name'],
            $staffData['last_name'],
            $staffData['role'],
            $staffData['court_id'],
            $staffData['specialization'] ?? null,
            $staffData['license_number'] ?? null,
            $staffData['phone'],
            $createdBy
        ]);

        $userId = $this->db->lastInsertId();
        $this->db->commit();

        // Try to send welcome email
        $emailSent = false;
        $emailError = '';
        try {
            require_once 'EmailService.php';
            $emailService = new EmailService();
            $emailSent = $emailService->sendWelcomeEmail(
                $staffData['email'],
                $staffData['first_name'] . ' ' . $staffData['last_name'],
                $tempPassword,
                $staffData['role']
            );
            
            if (!$emailSent) {
                $emailError = "Email service failed";
            }
        } catch (Exception $e) {
            error_log("Email sending failed: " . $e->getMessage());
            $emailSent = false;
            $emailError = $e->getMessage();
        }

        // Log success
        $this->logActivity($createdBy, 'STAFF_CREATED', "Created {$staffData['role']} user: {$staffData['email']}");

        // RETURN WITH EMAIL - THIS IS CRITICAL
        return [
            'success' => true, 
            'message' => 'Staff user created successfully.', 
            'temp_password' => $tempPassword,
            'email' => $staffData['email'], // Make sure this line is present
            'email_sent' => $emailSent,
            'email_error' => $emailError
        ];

    } catch (Exception $e) {
        $this->db->rollBack();
        $this->logActivity($createdBy, 'STAFF_CREATION_FAILED', 'Staff creation failed: ' . $e->getMessage());
        return ['success' => false, 'message' => 'Staff creation failed: ' . $e->getMessage()];
    }
}


    /*public function createStaffUser($staffData, $createdBy) {
        $this->requireRole(['admin']);
        
        try {
            $this->db->beginTransaction();

            // Check if email exists
            $stmt = $this->db->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$staffData['email']]);
            if ($stmt->fetch()) {
                return ['success' => false, 'message' => 'Email already exists'];
            }

            // Generate staff code based on role
            $staffCode = $this->generateUserCode($staffData['role']);

            // Insert staff
            $stmt = $this->db->prepare("
                INSERT INTO users (user_code, email, password_hash, first_name, last_name, role, court_id, specialization, license_number, phone, created_by, is_verified, is_temp_password)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, TRUE, 1)

            ");

            $tempPassword = $this->generateTempPassword();
            $passwordHash = password_hash($tempPassword . PEPPER, PASSWORD_DEFAULT);
            
            $stmt->execute([
                $staffCode,
                $staffData['email'],
                $passwordHash,
                $staffData['first_name'],
                $staffData['last_name'],
                $staffData['role'],
                $staffData['court_id'],
                $staffData['specialization'] ?? null,
                $staffData['license_number'] ?? null,
                $staffData['phone'],
                $createdBy
            ]);

            $userId = $this->db->lastInsertId();
            
            $this->logActivity($createdBy, 'STAFF_CREATED', "Created {$staffData['role']} user: {$staffData['email']}");
            
            $this->db->commit();
            
            return ['success' => true, 'message' => 'Staff user created successfully', 'temp_password' => $tempPassword, 'user_id' => $userId];
            
        } catch (Exception $e) {
            $this->db->rollBack();
            $this->logActivity($createdBy, 'STAFF_CREATION_FAILED', 'Staff creation failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Staff creation failed'];
        }
    }*/

    public function isLoggedIn() {
        return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
    }


    public function logout() {
        if ($this->isLoggedIn()) {
            $this->logActivity($_SESSION['user_id'], 'LOGOUT', 'User logged out');
        }
        session_destroy();
        session_start();
    }

    public function requireAuth() {
        if (!$this->isLoggedIn()) {
            header('Location: /zambia-judiciary/public/login.php');
            exit;
        }
    }

    public function requireRole($allowedRoles) {
        $this->requireAuth();
        if (!in_array($_SESSION['role'], (array)$allowedRoles)) {
            $this->logActivity($_SESSION['user_id'], 'UNAUTHORIZED_ACCESS', 'Attempted to access restricted resource');
            http_response_code(403);
            die('Access denied. Insufficient permissions.');
        }
    }

    public function requireVerified() {
        $this->requireAuth();
        if ($_SESSION['role'] === 'client' && !$_SESSION['is_verified']) {
            http_response_code(403);
            die('Your account is pending verification. Please wait for admin approval.');
        }
    }

    private function updateLastLogin($userId) {
        $stmt = $this->db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?");
        $stmt->execute([$userId]);
    }

    private function generateUserCode($role) {
        $prefixes = [
            'admin' => 'ADM',
            'judge' => 'JUD', 
            'lawyer' => 'LAW',
            'client' => 'CLI'
        ];
        
        $prefix = $prefixes[$role] ?? 'USR';
        
        $stmt = $this->db->prepare("SELECT COUNT(*) as count FROM users WHERE role = ?");
        $stmt->execute([$role]);
        $count = $stmt->fetch()['count'] + 1;
        
        return $prefix . str_pad($count, 3, '0', STR_PAD_LEFT);
    }

    public function generateTempPassword($length = 12) {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()';
        $password = '';
        for ($i = 0; $i < $length; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $password;
    }

    public function logActivity($userId, $action, $description) {
    try {
        $stmt = $this->db->prepare("
            INSERT INTO audit_logs (user_id, action, description, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?)
        ");
        
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        
        $stmt->execute([$userId, $action, $description, $ip, $userAgent]);
        return true;
    } catch (Exception $e) {
        error_log("Failed to log activity: " . $e->getMessage());
        return false;
    }
}

    public function generateCaseNumber($courtCode, $caseType) {
        $prefixes = [
            'civil' => 'CV',
            'criminal' => 'CR',
            'commercial' => 'COM',
            'family' => 'FAM',
            'constitutional' => 'CON'
        ];
        
        $prefix = $prefixes[strtolower($caseType)] ?? 'MSC';
        $year = date('Y');
        
        $stmt = $this->db->prepare("
            SELECT COUNT(*) as count 
            FROM cases 
            WHERE case_number LIKE ? AND YEAR(filing_date) = ?
        ");
        $stmt->execute([$courtCode . '/' . $prefix . '/' . $year . '/%', $year]);
        $count = $stmt->fetch()['count'] + 1;
        
        return $courtCode . '/' . $prefix . '/' . $year . '/' . str_pad($count, 4, '0', STR_PAD_LEFT);
    }

    public function getUserDashboardUrl() {
        $this->requireAuth();
        
        $dashboards = [
            'admin' => '/zambia-judiciary/admin/dashboard.php',
            'judge' => '/zambia-judiciary/judge/dashboard.php',
            'lawyer' => '/zambia-judiciary/lawyer/dashboard.php',
            'client' => '/zambia-judiciary/client/dashboard.php'
        ];
        
        return $dashboards[$_SESSION['role']] ?? '/zambia-judiciary/public/login.php';
    }
}
?>