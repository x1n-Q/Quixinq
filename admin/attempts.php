<?php
// admin/attempts.php
// Global student attempt viewer for Admins

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

require_role('admin');
if ($_SESSION['user_role'] !== 'admin') {
    die("Unauthorized access. Admin privileges required.");
}

$adminName = $_SESSION['user_name'];
$search = trim($_GET['search'] ?? '');
$filterSql = '';
$params = [];

if (!empty($search)) {
    $filterSql = "WHERE a.student_name LIKE ? OR a.section LIKE ? OR a.join_code LIKE ? OR q.title LIKE ?";
    $likeParam = "%{$search}%";
    $params = [$likeParam, $likeParam, $likeParam, $likeParam];
}

// Fetch attempts matching filters
try {
    $sql = "
        SELECT a.*, q.title as quiz_title, 
               (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) as total_questions
        FROM quiz_attempts a
        JOIN quizzes q ON a.quiz_id = q.id
        {$filterSql}
        ORDER BY a.started_at DESC
        LIMIT 100
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $attempts = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Failed to load attempts.";
    $attempts = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - Admin Attempts Viewer</title>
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
                    <h1 class="dashboard-title">System Attempts Directory</h1>
                    <p style="color: var(--text-muted); font-size: 0.9rem;">Monitor, filter, and inspect student sessions across all departments.</p>
                </div>
                <div class="user-badge" style="border-color: var(--color-danger); color: var(--color-danger);">System Admin</div>
            </header>

            <!-- Search Card -->
            <div class="card" style="margin-bottom: 1.5rem; padding: 1.25rem;">
                <form action="attempts.php" method="GET" style="display: flex; gap: 1rem; align-items: center;">
                    <div style="flex-grow: 1;">
                        <input 
                            type="text" 
                            name="search" 
                            class="form-input" 
                            value="<?php echo escape($search); ?>" 
                            placeholder="Filter by Student Name, Section, Join Code, or Quiz Title..."
                            autocomplete="off"
                        >
                    </div>
                    <button type="submit" class="btn btn-primary" style="width: auto; padding: 0.75rem 2rem;">Search</button>
                    <?php if (!empty($search)): ?>
                        <a href="attempts.php" class="btn btn-secondary" style="width: auto; padding: 0.75rem 1.5rem;">Clear</a>
                    <?php endif; ?>
                </form>
            </div>

            <!-- Attempts List Card -->
            <div class="card">
                <h2 class="card-title" style="margin-bottom: 1.25rem;">Student Exam Attempts</h2>
                
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Section</th>
                                <th>Join Code</th>
                                <th>Quiz Title</th>
                                <th>Score</th>
                                <th>Violations</th>
                                <th>Status</th>
                                <th>Date/Time</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($attempts)): ?>
                                <tr>
                                    <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                                        No attempts found matching the search filters.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($attempts as $attempt): ?>
                                    <?php 
                                        $statusClass = 'badge-info';
                                        if ($attempt['status'] === 'submitted') $statusClass = 'badge-success';
                                        if ($attempt['status'] === 'flagged') $statusClass = 'badge-danger';
                                        if ($attempt['status'] === 'expired') $statusClass = 'badge-warning';
                                    ?>
                                    <tr>
                                        <td><strong><?php echo escape($attempt['student_name']); ?></strong></td>
                                        <td><?php echo escape($attempt['section']); ?></td>
                                        <td>
                                            <span style="font-family: monospace; font-weight: 700; color: var(--color-secondary);">
                                                <?php echo escape($attempt['join_code']); ?>
                                            </span>
                                        </td>
                                        <td style="max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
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
                                            <a href="logs.php?attempt_id=<?php echo $attempt['id']; ?>" class="btn btn-secondary btn-sm action-link">Logs</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
