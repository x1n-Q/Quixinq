<?php
// login.php
// Secure Unified Login Page for Admins and Teachers

require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

// Check if user is already logged in
if (is_logged_in()) {
    header("Location: dashboard.php");
    exit;
}

$roleRequested = $_GET['role'] ?? 'teacher';
if ($roleRequested !== 'admin' && $roleRequested !== 'teacher') {
    $roleRequested = 'teacher';
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Verify CSRF Token
    validate_csrf_request();
    
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($email) || empty($password)) {
        $error = "Please fill in all fields.";
    } else {
        try {
            // 2. Fetch User by Email
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            // 3. Verify User Exist and Password Match
            if ($user && password_verify($password, $user['password'])) {
                // Pin session fingerprint
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role'] = $user['role'];
                
                // Regenerate session ID for security against fixation
                session_regenerate_id(true);
                
                // Pin IP/UA fingerprint
                check_session_fingerprint();
                
                // Redirect based on role
                if ($user['role'] === 'admin') {
                    header("Location: admin/users.php");
                } else {
                    header("Location: teacher/dashboard.php");
                }
                exit;
            } else {
                $error = "Invalid email or password.";
            }
        } catch (PDOException $e) {
            $error = "An error occurred. Please try again later.";
        }
    }
}

// Generate fresh CSRF token
$csrfToken = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - <?php echo ucfirst($roleRequested); ?> Login</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <div class="auth-wrapper">
        <div class="auth-card">
            <div class="auth-header">
                <h1 class="brand-title">QuiXinq</h1>
                <p class="brand-subtitle"><?php echo ucfirst($roleRequested); ?> Authentication Portal</p>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <span><?php echo escape($error); ?></span>
                </div>
            <?php endif; ?>

            <form action="login.php?role=<?php echo urlencode($roleRequested); ?>" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                
                <div class="form-group">
                    <label for="email" class="form-label">Email Address</label>
                    <input 
                        type="email" 
                        id="email" 
                        name="email" 
                        class="form-input" 
                        value="<?php echo escape($email); ?>" 
                        placeholder="yourname@quixinq.local" 
                        required 
                        autocomplete="email"
                        autofocus
                    >
                </div>
                
                <div class="form-group">
                    <label for="password" class="form-label">Password</label>
                    <input 
                        type="password" 
                        id="password" 
                        name="password" 
                        class="form-input" 
                        placeholder="••••••••" 
                        required 
                        autocomplete="current-password"
                    >
                </div>
                
                <button type="submit" class="btn btn-primary">Sign In</button>
            </form>

            <div style="margin-top: 1.5rem; text-align: center;">
                <a href="index.php" style="font-size: 0.85rem; color: var(--text-muted); display: inline-flex; align-items: center; gap: 0.25rem;">
                    <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <line x1="19" y1="12" x2="5" y2="12"></line>
                        <polyline points="12 19 5 12 12 5"></polyline>
                    </svg>
                    Back to Student Portal
                </a>
            </div>
        </div>

        <!-- Footer Attribution -->
        <footer style="margin-top: 1.5rem; text-align: center; font-size: 0.8rem; color: var(--text-muted);">
            Developed by <a href="https://danieldepaor.com" target="_blank" rel="noopener noreferrer" style="color: var(--color-primary); text-decoration: none; font-weight: 600; transition: color 0.2s ease;">x1n-Q</a>
        </footer>
    </div>
</body>
</html>
