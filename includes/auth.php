<?php
// includes/auth.php
// Authentication, Session Security, and CSRF Protection for QuiXinq

if (session_status() === PHP_SESSION_NONE) {
    // Set secure cookie flags if supported
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    // If running on HTTPS, uncomment the next line
    // ini_set('session.cookie_secure', 1);
    session_start();
}

/**
 * Generate a CSRF token if one does not exist
 */
function get_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify if the provided CSRF token is valid
 */
function verify_csrf_token($token) {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Validate CSRF token from request parameters (POST/GET)
 */
function validate_csrf_request() {
    $token = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';
    } else {
        $token = $_GET['csrf_token'] ?? '';
    }
    if (!verify_csrf_token($token)) {
        http_response_code(403);
        die("CSRF Token validation failed. Request blocked.");
    }
}

/**
 * Check if a user is logged in
 */
function is_logged_in() {
    return isset($_SESSION['user_id']) && isset($_SESSION['user_role']);
}

/**
 * Require a user to be logged in with a specific role
 */
function require_role($role) {
    if (!is_logged_in()) {
        header("Location: ../login.php");
        exit;
    }

    check_session_fingerprint('../login.php?error=session_expired');
    
    // Check if role matches
    if ($_SESSION['user_role'] !== $role && $_SESSION['user_role'] !== 'admin') {
        // Admins can access teacher pages, but teachers cannot access admin pages
        http_response_code(403);
        die("Unauthorized access. You do not have permission to view this page.");
    }
}

/**
 * Prevent session hijacking by pinning IP and User-Agent
 */
function check_session_fingerprint($redirect = 'login.php?error=session_expired') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
    if (!isset($_SESSION['fingerprint_ip']) || !isset($_SESSION['fingerprint_ua'])) {
        $_SESSION['fingerprint_ip'] = $ip;
        $_SESSION['fingerprint_ua'] = $ua;
    } else {
        if ($_SESSION['fingerprint_ip'] !== $ip || $_SESSION['fingerprint_ua'] !== $ua) {
            // Fingerprint mismatch, clear session
            session_unset();
            session_destroy();
            header("Location: " . $redirect);
            exit;
        }
    }
}
