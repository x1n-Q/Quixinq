<?php
// student/result.php
// Confirmation page shown to students after submitting a quiz

require_once '../includes/functions.php';

$status = $_GET['status'] ?? 'submitted';
$name = $_GET['name'] ?? 'Student';
$title = $_GET['title'] ?? 'Quiz';
$score = $_GET['score'] ?? '';
$total = $_GET['total'] ?? '';

$isFlagged = ($status === 'flagged');
$isExpired = ($status === 'expired');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - Submission Complete</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <div class="auth-wrapper">
        <div class="auth-card" style="text-align: center; max-width: 500px;">
            
            <?php if ($isFlagged): ?>
                <!-- Warning Shield -->
                <div style="color: var(--color-warning); margin-bottom: 1.5rem;">
                    <svg width="64" height="64" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                        <line x1="12" y1="9" x2="12" y2="13"></line>
                        <line x1="12" y1="17" x2="12.01" y2="17"></line>
                    </svg>
                </div>
                <h1 class="brand-title" style="font-size: 1.8rem; margin-bottom: 0.5rem; background: linear-gradient(to right, var(--color-warning), var(--color-danger)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Quiz Flagged for Review</h1>
                <p style="color: var(--text-main); font-weight: 500; font-size: 1.05rem; margin-bottom: 1rem;">
                    Thank you, <?php echo escape($name); ?>.
                </p>
                <p style="color: var(--text-muted); font-size: 0.95rem; line-height: 1.6; margin-bottom: 2rem;">
                    Your answers for <strong><?php echo escape($title); ?></strong> have been saved. However, due to multiple anti-cheat system triggers, your attempt has been flagged. Your teacher will manually review the activity logs before finalizing your score.
                </p>
            <?php elseif ($isExpired): ?>
                <div style="color: var(--color-warning); margin-bottom: 1.5rem;">
                    <svg width="64" height="64" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10"></circle>
                        <path d="M12 6v6l4 2"></path>
                    </svg>
                </div>
                <h1 class="brand-title" style="font-size: 1.8rem; margin-bottom: 0.5rem; background: linear-gradient(to right, var(--color-warning), var(--color-primary)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Session Expired</h1>
                <p style="color: var(--text-main); font-weight: 500; font-size: 1.05rem; margin-bottom: 1rem;">
                    Thank you, <?php echo escape($name); ?>.
                </p>
                <p style="color: var(--text-muted); font-size: 0.95rem; line-height: 1.6; margin-bottom: 2rem;">
                    Your quiz session for <strong><?php echo escape($title); ?></strong> expired after extended inactivity. Any answers that were already saved have been recorded, and your teacher can review the attempt history.
                </p>
            <?php else: ?>
                <!-- Success Checkmark -->
                <div style="color: var(--color-success); margin-bottom: 1.5rem;">
                    <svg width="64" height="64" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                        <polyline points="22 4 12 14.01 9 11.01"></polyline>
                    </svg>
                </div>
                <h1 class="brand-title" style="font-size: 1.8rem; margin-bottom: 0.5rem;">Submission Received</h1>
                <p style="color: var(--text-main); font-weight: 500; font-size: 1.05rem; margin-bottom: 1rem;">
                    Excellent work, <?php echo escape($name); ?>!
                </p>
                <p style="color: var(--text-muted); font-size: 0.95rem; line-height: 1.6; margin-bottom: 2rem;">
                    Your attempt for <strong><?php echo escape($title); ?></strong> has been completed and saved securely. Your teacher will publish scores once the exam window closes.
                </p>
            <?php endif; ?>

            <?php if ($score !== '' && $total !== ''): ?>
                <div style="margin-top: 1.5rem; margin-bottom: 2rem; padding: 1.25rem; background-color: rgba(255, 255, 255, 0.03); border: 1px solid var(--border-color); border-radius: 0.75rem;">
                    <p style="font-size: 0.85rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 0.5rem;">Your Final Grade Score</p>
                    <p style="font-size: 2.75rem; font-weight: 700; color: var(--color-primary); line-height: 1; margin: 0.5rem 0;">
                        <?php echo escape($score); ?> <span style="font-size: 1.25rem; color: var(--text-muted); font-weight: 500;">/ <?php echo escape($total); ?></span>
                    </p>
                </div>
            <?php endif; ?>

            <a href="../index.php" class="btn btn-secondary">
                Return to Portal Home
            </a>
        </div>

        <!-- Footer Attribution -->
        <footer style="margin-top: 1.5rem; text-align: center; font-size: 0.8rem; color: var(--text-muted);">
            Developed by <a href="https://danieldepaor.com" target="_blank" rel="noopener noreferrer" style="color: var(--color-primary); text-decoration: none; font-weight: 600; transition: color 0.2s ease;">x1n-Q</a>
        </footer>
    </div>
</body>
</html>
