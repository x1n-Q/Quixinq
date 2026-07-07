<?php
// teacher/dashboard.php
// Teacher Dashboard Home

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

// Require teacher role
require_role('teacher');

$teacherId = $_SESSION['user_id'];
$teacherName = $_SESSION['user_name'];

try {
    reconcile_attempt_states($pdo);

    // 1. Fetch Stats
    // Total Quizzes
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM quizzes WHERE teacher_id = ?");
    $stmt->execute([$teacherId]);
    $totalQuizzes = $stmt->fetchColumn();

    // Active Quizzes
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM quizzes WHERE teacher_id = ? AND is_active = 1");
    $stmt->execute([$teacherId]);
    $activeQuizzes = $stmt->fetchColumn();

    // Total Attempts
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM quiz_attempts a 
        JOIN quizzes q ON a.quiz_id = q.id 
        WHERE q.teacher_id = ?
    ");
    $stmt->execute([$teacherId]);
    $totalAttempts = $stmt->fetchColumn();

    // 2. Fetch Recent Attempts (Limit 10)
    $stmt = $pdo->prepare("
        SELECT a.*, q.title as quiz_title, 
               (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) as total_questions
        FROM quiz_attempts a
        JOIN quizzes q ON a.quiz_id = q.id
        WHERE q.teacher_id = ?
        ORDER BY a.started_at DESC
        LIMIT 10
    ");
    $stmt->execute([$teacherId]);
    $recentAttempts = $stmt->fetchAll();

} catch (PDOException $e) {
    $error = "Error loading statistics.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - Teacher Dashboard</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar Navigation -->
        <aside class="sidebar">
            <div class="sidebar-brand">QuiXinq</div>
            <nav class="sidebar-nav">
                <a href="dashboard.php" class="nav-link active">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <rect x="3" y="3" width="7" height="9"></rect>
                        <rect x="14" y="3" width="7" height="5"></rect>
                        <rect x="14" y="12" width="7" height="9"></rect>
                        <rect x="3" y="16" width="7" height="5"></rect>
                    </svg>
                    Dashboard
                </a>
                <a href="quizzes.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <path d="M9 11l3 3L22 4"></path>
                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                    </svg>
                    My Quizzes
                </a>
                <a href="create_quiz.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    Create Quiz
                </a>
            </nav>
            <div class="sidebar-footer">
                <div style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.75rem;">
                    Logged in as <strong><?php echo escape($teacherName); ?></strong>
                </div>
                <a href="../logout.php" class="btn btn-secondary btn-sm" style="width: 100%;">Logout</a>
            </div>
        </aside>

        <!-- Main Dashboard content -->
        <main class="main-content">
            <header class="dashboard-header">
                <div>
                    <h1 class="dashboard-title">Dashboard Overview</h1>
                    <p style="color: var(--text-muted); font-size: 0.9rem;">Welcome back to your control center.</p>
                </div>
                <div class="user-badge">Teacher Portal</div>
            </header>

            <!-- Statistics Grid -->
            <section class="stats-grid">
                <div class="stat-card">
                    <div class="stat-title">Total Quizzes</div>
                    <div class="stat-value"><?php echo $totalQuizzes; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-title">Active Quizzes</div>
                    <div class="stat-value" style="color: var(--color-success);"><?php echo $activeQuizzes; ?></div>
                </div>
                <div class="stat-card">
                    <div class="stat-title">Total Attempts Logs</div>
                    <div class="stat-value" style="color: var(--color-primary);"><?php echo $totalAttempts; ?></div>
                </div>
            </section>

            <!-- Recent Attempts Card -->
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">Recent Quiz Attempts</h2>
                    <a href="quizzes.php" class="btn btn-secondary btn-sm">Manage Quizzes</a>
                </div>

                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Student Name</th>
                                <th>Section</th>
                                <th>Quiz Title</th>
                                <th>Score</th>
                                <th>Violations</th>
                                <th>Status</th>
                                <th>Date/Time</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($recentAttempts)): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                                        No quiz attempts recorded yet. Share your quiz join code to get started!
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($recentAttempts as $attempt): ?>
                                    <?php 
                                        $statusClass = 'badge-info';
                                        if ($attempt['status'] === 'submitted') $statusClass = 'badge-success';
                                        if ($attempt['status'] === 'flagged') $statusClass = 'badge-danger';
                                        if ($attempt['status'] === 'expired') $statusClass = 'badge-warning';
                                    ?>
                                    <tr>
                                        <td><strong><?php echo escape($attempt['student_name']); ?></strong></td>
                                        <td><?php echo escape($attempt['section']); ?></td>
                                        <td style="max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                            <?php echo escape($attempt['quiz_title']); ?>
                                        </td>
                                        <td>
                                            <strong><?php echo escape($attempt['score']); ?></strong> / <?php echo escape($attempt['total_questions']); ?>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo $attempt['violation_count'] > 0 ? 'badge-danger' : 'badge-success'; ?>">
                                                <?php echo escape($attempt['violation_count']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo $statusClass; ?>">
                                                <?php echo escape($attempt['status']); ?>
                                            </span>
                                        </td>
                                        <td style="font-size: 0.8rem; color: var(--text-muted);">
                                            <?php echo format_datetime($attempt['started_at']); ?>
                                        </td>
                                        <td>
                                            <div class="actions">
                                                <a href="logs.php?attempt_id=<?php echo $attempt['id']; ?>" class="btn btn-secondary btn-sm action-link">View Logs</a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
