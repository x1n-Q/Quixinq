<?php
// admin/logs.php
// Admin Timeline Auditor for Student Violations

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

require_role('admin');
if ($_SESSION['user_role'] !== 'admin') {
    die("Unauthorized access. Admin privileges required.");
}

$adminName = $_SESSION['user_name'];
$attemptId = isset($_GET['attempt_id']) ? (int)$_GET['attempt_id'] : 0;

try {
    // 1. Fetch Attempt & Quiz details
    $stmt = $pdo->prepare("
        SELECT a.*, q.title as quiz_title, q.violation_limit, q.id as quiz_id, u.name as teacher_name,
               (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) as total_questions
        FROM quiz_attempts a
        JOIN quizzes q ON a.quiz_id = q.id
        JOIN users u ON q.teacher_id = u.id
        WHERE a.id = ?
        LIMIT 1
    ");
    $stmt->execute([$attemptId]);
    $attempt = $stmt->fetch();
    
    if (!$attempt) {
        die("Quiz attempt logs not found.");
    }
    
    // 2. Fetch all violation logs
    $logStmt = $pdo->prepare("
        SELECT l.*, q.question_text
        FROM quiz_logs l
        LEFT JOIN questions q ON l.question_id = q.id
        WHERE l.attempt_id = ?
        ORDER BY l.created_at ASC
    ");
    $logStmt->execute([$attemptId]);
    $logs = $logStmt->fetchAll();

} catch (PDOException $e) {
    die("Database error. Please try again later.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - Admin Violation Auditor</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <div class="dashboard-container">
        <!-- Admin Sidebar Navigation -->
        <aside class="sidebar">
            <div class="sidebar-brand" style="background: linear-gradient(to right, var(--color-danger), var(--color-warning)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">QuiXinq Admin</div>
            <nav class="sidebar-nav">
                <a href="users.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                        <circle cx="9" cy="7" r="4"></circle>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                    </svg>
                    Manage Teachers
                </a>
                <a href="quizzes.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <path d="M9 11l3 3L22 4"></path>
                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                    </svg>
                    All Quizzes
                </a>
                <a href="attempts.php" class="nav-link active">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                        <line x1="16" y1="2" x2="16" y2="6"></line>
                        <line x1="8" y1="2" x2="8" y2="6"></line>
                        <line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                    All Attempts
                </a>
            </nav>
            <div class="sidebar-footer">
                <div style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.75rem;">
                    Logged in as <strong><?php echo escape($adminName); ?></strong>
                </div>
                <a href="../logout.php" class="btn btn-secondary btn-sm" style="width: 100%;">Logout</a>
            </div>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <header class="dashboard-header">
                <div>
                    <h1 class="dashboard-title">Admin System Audit</h1>
                    <p style="color: var(--text-muted); font-size: 0.9rem;">
                        Student: <strong style="color: var(--text-main);"><?php echo escape($attempt['student_name']); ?></strong> (<?php echo escape($attempt['section']); ?>)
                    </p>
                </div>
                <div class="actions">
                    <a href="attempts.php" class="btn btn-secondary" style="width: auto;">Back to Attempts</a>
                </div>
            </header>

            <div class="grid-2" style="margin-bottom: 2rem;">
                <!-- Student Meta Info Card -->
                <div class="card" style="margin-bottom: 0;">
                    <h2 class="card-title" style="margin-bottom: 1rem;">Candidate Audit Profile</h2>
                    <div style="font-size: 0.9rem; line-height: 1.8;">
                        <div><strong>Quiz Title:</strong> <?php echo escape($attempt['quiz_title']); ?></div>
                        <div><strong>Instructor:</strong> <?php echo escape($attempt['teacher_name']); ?></div>
                        <div><strong>Score:</strong> <span style="font-size: 1.1rem; font-weight: 700; color: var(--color-secondary);"><?php echo escape($attempt['score']); ?></span> / <?php echo $attempt['total_questions']; ?></div>
                        <div><strong>Violations:</strong> <span class="badge <?php echo $attempt['violation_count'] > 0 ? 'badge-danger' : 'badge-success'; ?>" style="font-size: 0.9rem; font-weight:700;"><?php echo escape($attempt['violation_count']); ?></span> (Limit: <?php echo escape($attempt['violation_limit']); ?>)</div>
                        <div><strong>Current Status:</strong> <span class="badge <?php echo ($attempt['status'] === 'flagged') ? 'badge-danger' : 'badge-success'; ?>"><?php echo escape($attempt['status']); ?></span></div>
                        <div><strong>IP Address:</strong> <?php echo escape($attempt['ip_address']); ?></div>
                        <div><strong>Exam Timing:</strong></div>
                        <div style="padding-left: 1rem; color: var(--text-muted); font-size: 0.85rem;">
                            Started: <?php echo format_datetime($attempt['started_at']); ?><br>
                            Ended/Last Active: <?php echo $attempt['submitted_at'] ? format_datetime($attempt['submitted_at']) : 'In Progress'; ?>
                        </div>
                    </div>
                </div>

                <!-- System Fingerprints -->
                <div class="card" style="margin-bottom: 0;">
                    <h2 class="card-title" style="margin-bottom: 1rem;">System Fingerprints</h2>
                    <div style="font-size: 0.85rem; line-height: 1.6;">
                        <div style="margin-bottom: 0.75rem;">
                            <strong>Browser Fingerprint (Vanilla JS Hash):</strong>
                            <textarea class="form-input" style="font-family: monospace; font-size: 0.75rem; background-color: rgba(0,0,0,0.2); color: var(--color-primary); cursor: text;" rows="2" readonly><?php echo escape($attempt['fingerprint']); ?></textarea>
                        </div>
                        <div>
                            <strong>Student User Agent:</strong>
                            <textarea class="form-input" style="font-family: monospace; font-size: 0.75rem; background-color: rgba(0,0,0,0.2); cursor: text;" rows="3" readonly><?php echo escape($attempt['user_agent']); ?></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Timeline Audit logs Card -->
            <div class="card">
                <h2 class="card-title">Activity Timeline logs</h2>
                
                <?php if (empty($logs)): ?>
                    <p style="color: var(--text-muted); text-align: center; padding: 3rem;">
                        No anti-cheat violation events registered for this candidate.
                    </p>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($logs as $log): ?>
                            <?php 
                                $isTimeout = ($log['event_type'] === 'timeout_skip');
                                $itemClass = $isTimeout ? 'info' : '';
                            ?>
                            <div class="timeline-item <?php echo $itemClass; ?>">
                                <div class="timeline-time">
                                    <?php echo format_datetime($log['created_at']); ?>
                                </div>
                                <div class="timeline-title">
                                    Event: <span style="text-transform: uppercase; color: <?php echo $isTimeout ? 'var(--color-accent)' : 'var(--color-danger)'; ?>;"><?php echo escape($log['event_type']); ?></span>
                                    <?php if ($log['question_id']): ?>
                                        | <span style="color: var(--text-muted); font-size: 0.85rem;">Question logged for review</span>
                                    <?php endif; ?>
                                </div>
                                <div class="timeline-desc">
                                    <?php echo escape($log['details']); ?>
                                </div>
                                <?php if ($log['question_id']): ?>
                                    <div style="font-size: 0.8rem; color: var(--text-dark); margin-top: 0.25rem; font-style: italic;">
                                        Question context: "<?php echo escape($log['question_text']); ?>"
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>
</html>
