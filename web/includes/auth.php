<?php
/**
 * iPark Authentication & Authorization System
 * Supports User, Admin, and Staff roles with session management
 */

session_start();

// Check for session timeout
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > SESSION_TIMEOUT)) {
    session_destroy();
    $_SESSION = [];
}
$_SESSION['last_activity'] = time();

/**
 * Generate CSRF Token
 * @return string
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF Token
 * @param string $token
 * @return bool
 */
function verifyCSRFToken($token) {
    return hash_equals($_SESSION['csrf_token'] ?? '', $token);
}

/**
 * Hash Password
 * @param string $password
 * @return string
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_HASH_ALGO, PASSWORD_HASH_OPTIONS);
}

/**
 * Verify Password
 * @param string $password
 * @param string $hash
 * @return bool
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Check if User is Logged In
 * @return bool
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) || isset($_SESSION['admin_id']);
}

/**
 * Check if Current User is Admin
 * @return bool
 */
function isAdmin() {
    return isset($_SESSION['admin_id']);
}

/**
 * Check if Current User is Regular User
 * @return bool
 */
function isUser() {
    return isset($_SESSION['user_id']);
}

/**
 * Get Current User ID
 * @return int|null
 */
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get Current Admin ID
 * @return int|null
 */
function getCurrentAdminId() {
    return $_SESSION['admin_id'] ?? null;
}

/**
 * Get Current User Role
 * @return string
 */
function getCurrentUserRole() {
    if (isset($_SESSION['admin_id'])) {
        return $_SESSION['admin_role'] ?? 'admin';
    }
    return isset($_SESSION['user_id']) ? 'user' : 'guest';
}

/**
 * Require User Authentication
 * Redirects to login if not authenticated as user
 */
function requireUser() {
    if (!isUser()) {
        header('Location: ' . SITE_URL . '/login.php');
        exit();
    }
}

/**
 * Require Admin Authentication
 * Redirects to admin login if not authenticated as admin
 */
function requireAdmin() {
    if (!isAdmin()) {
        header('Location: ' . SITE_URL . '/admin/login.php');
        exit();
    }
}

/**
 * Require Specific Admin Role
 * @param string $role
 */
function requireAdminRole($role) {
    requireAdmin();
    if ($_SESSION['admin_role'] !== $role && $_SESSION['admin_role'] !== 'super_admin') {
        http_response_code(403);
        die('Access Denied: Insufficient permissions');
    }
}

/**
 * Log User Activity (Audit Log)
 * @param string $action
 * @param string $table_name
 * @param int $record_id
 * @param array $old_value
 * @param array $new_value
 */
function logActivity($action, $table_name, $record_id, $old_value = null, $new_value = null) {
    global $conn;
    
    $user_id = getCurrentUserId();
    $admin_id = getCurrentAdminId();
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? '';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    $stmt = $conn->prepare("
        INSERT INTO ipark_audit_logs 
        (user_id, admin_id, action, table_name, record_id, old_value, new_value, ip_address, user_agent)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    $old_json = $old_value ? json_encode($old_value) : null;
    $new_json = $new_value ? json_encode($new_value) : null;
    
    $stmt->bind_param("iissiisss", 
        $user_id, $admin_id, $action, $table_name, $record_id,
        $old_json, $new_json, $ip_address, $user_agent
    );
    
    $stmt->execute();
    $stmt->close();
}

/**
 * Login User with Advanced Security
 * @param string $email
 * @param string $password
 * @return array
 */
function loginUser($email, $password) {
    global $conn;
    
    if (empty($email) || empty($password)) {
        return ['success' => false, 'message' => 'Email and password are required'];
    }
    
    // Validate email format
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'Invalid email format'];
    }
    
    // Check if email exists and is verified
    $stmt = $conn->prepare("SELECT id, password_hash, full_name, email_verified_at, is_active FROM ipark_users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        // Prevent email enumeration - log as failed login attempt
        logActivity('failed_login_attempt', 'ipark_users', 0);
        return ['success' => false, 'message' => 'Invalid email or password'];
    }
    
    $user = $result->fetch_assoc();
    $stmt->close();
    
    // Check if account is active
    if (!$user['is_active']) {
        return ['success' => false, 'message' => 'Account is inactive'];
    }
    
    // Check if email is verified
    if (is_null($user['email_verified_at'])) {
        return ['success' => false, 'message' => 'Please verify your email to login'];
    }
    
    // Verify password
    if (!verifyPassword($password, $user['password_hash'])) {
        logActivity('failed_login_attempt', 'ipark_users', $user['id']);
        return ['success' => false, 'message' => 'Invalid email or password'];
    }
    
    // Create session
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['user_email'] = $email;
    $_SESSION['user_name'] = $user['full_name'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    
    logActivity('user_login', 'ipark_users', $user['id']);
    
    return ['success' => true, 'message' => 'Login successful'];
}

/**
 * Register New User
 * @param string $email
 * @param string $password
 * @param string $full_name
 * @param string $phone
 * @return array
 */
function registerUser($email, $password, $full_name, $phone = null) {
    global $conn;
    
    // Validation
    if (empty($email) || empty($password) || empty($full_name)) {
        return ['success' => false, 'message' => 'All fields are required'];
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'Invalid email format'];
    }
    
    if (strlen($password) < PASSWORD_MIN_LENGTH) {
        return ['success' => false, 'message' => 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters'];
    }
    
    // Check if email already exists
    $stmt = $conn->prepare("SELECT id FROM ipark_users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    
    if ($stmt->get_result()->num_rows > 0) {
        $stmt->close();
        return ['success' => false, 'message' => 'Email already registered'];
    }
    $stmt->close();
    
    // Generate username from email
    $username = explode('@', $email)[0] . '_' . substr(bin2hex(random_bytes(4)), 0, 8);
    
    // Hash password
    $password_hash = hashPassword($password);
    
    // Generate verification token
    $verification_token = bin2hex(random_bytes(32));
    
    // Insert user
    $stmt = $conn->prepare("
        INSERT INTO ipark_users (username, email, password_hash, full_name, phone, verification_token, is_active)
        VALUES (?, ?, ?, ?, ?, ?, FALSE)
    ");
    
    $is_active = false;
    $stmt->bind_param("ssssss", $username, $email, $password_hash, $full_name, $phone, $verification_token);
    
    if ($stmt->execute()) {
        $user_id = $conn->insert_id;
        $stmt->close();
        
        logActivity('user_registration', 'ipark_users', $user_id);
        
        // TODO: Send verification email with $verification_token
        return [
            'success' => true,
            'message' => 'Registration successful! Please check your email to verify your account.',
            'verification_token' => $verification_token
        ];
    } else {
        return ['success' => false, 'message' => 'Registration failed. Please try again.'];
    }
}

/**
 * Logout User/Admin
 */
function logout() {
    if (isUser()) {
        logActivity('user_logout', 'ipark_users', getCurrentUserId());
    } elseif (isAdmin()) {
        logActivity('admin_logout', 'ipark_admins', getCurrentAdminId());
    }
    
    session_destroy();
    $_SESSION = [];
    setcookie(session_name(), '', time() - 3600, '/');
}

?>
