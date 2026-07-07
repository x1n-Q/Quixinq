<?php
// index.php
// Main Portal Gateway for QuiXinq

require_once 'includes/auth.php';
require_once 'includes/functions.php';

$error = $_GET['error'] ?? '';
$errorMsg = '';

if ($error === 'invalid_code') {
    $errorMsg = 'Invalid quiz code.';
} elseif ($error === 'expired') {
    $errorMsg = 'This quiz code has expired.';
} elseif ($error === 'not_started') {
    $errorMsg = 'This quiz has not started yet.';
} elseif ($error === 'late_join_denied') {
    $errorMsg = 'Late joining is not allowed for this quiz.';
} elseif ($error === 'no_slots') {
    $errorMsg = 'This quiz has reached its maximum student capacity.';
} elseif ($error === 'duplicate') {
    $errorMsg = 'You have already taken this quiz. Multiple attempts are not allowed.';
} elseif ($error === 'no_session') {
    $errorMsg = 'Session expired or invalid attempt. Please enter the quiz code again.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - Anti-Cheat Quiz Portal</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <div class="auth-wrapper">
        <div class="auth-card">
            <div class="auth-header">
                <h1 class="brand-title">QuiXinq</h1>
                <p class="brand-subtitle">Secure Anti-Cheat Quiz Platform</p>
            </div>

            <?php if (!empty($errorMsg)): ?>
                <div class="alert alert-danger">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <span><?php echo escape($errorMsg); ?></span>
                </div>
            <?php endif; ?>

            <!-- Student Join Form -->
            <form action="join.php" method="GET">
                <div class="form-group">
                    <label for="code-input" class="form-label">Join Quiz by Code</label>
                    <input 
                        type="text" 
                        id="code-input" 
                        name="code" 
                        class="form-input" 
                        placeholder="Enter 8-digit code (e.g. 48291376)" 
                        pattern="\d{8}" 
                        maxlength="8" 
                        required 
                        autocomplete="off"
                        autofocus
                    >
                </div>
                <button type="submit" class="btn btn-primary">Proceed to Quiz</button>
            </form>

            <div style="margin-top: 2rem; border-top: 1px solid var(--border-color); padding-top: 1.5rem; text-align: center;">
                <p style="color: var(--text-muted); font-size: 0.85rem; margin-bottom: 1rem;">Dashboard Portals</p>
                <div class="form-row">
                    <a href="login.php?role=teacher" class="btn btn-secondary btn-sm" style="width: 100%;">Teacher Login</a>
                    <a href="login.php?role=admin" class="btn btn-secondary btn-sm" style="width: 100%;">Admin Login</a>
                </div>
            </div>
        </div>

        <!-- Footer Attribution -->
        <footer style="margin-top: 1.5rem; text-align: center; font-size: 0.8rem; color: var(--text-muted);">
            Developed by <a href="https://danieldepaor.com" target="_blank" rel="noopener noreferrer" style="color: var(--color-primary); text-decoration: none; font-weight: 600; transition: color 0.2s ease;">x1n-Q</a>
        </footer>
    </div>
</body>
</html>
