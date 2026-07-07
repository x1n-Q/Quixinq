<?php
// teacher/attempts.php
// View Student Quiz Attempts for a Specific Quiz

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

require_role('teacher');

$teacherId = $_SESSION['user_id'];
$teacherName = $_SESSION['user_name'];
$quizId = isset($_GET['quiz_id']) ? (int)$_GET['quiz_id'] : 0;
$error = '';

try {
    // 1. Fetch Quiz and verify ownership
    $stmt = $pdo->prepare("SELECT * FROM quizzes WHERE id = ? AND teacher_id = ? LIMIT 1");
    $stmt->execute([$quizId, $teacherId]);
    $quiz = $stmt->fetch();
    
    if (!$quiz) {
        die("Quiz not found or unauthorized access.");
    }

    reconcile_attempt_states($pdo, $quizId);
    
    // 2. Fetch all questions count for this quiz
    $qStmt = $pdo->prepare("SELECT COUNT(*) FROM questions WHERE quiz_id = ?");
    $qStmt->execute([$quizId]);
    $totalQuestions = $qStmt->fetchColumn();

    // 3. Fetch attempts count and only the current page
    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = ?");
    $countStmt->execute([$quizId]);
    $attemptsCount = (int) $countStmt->fetchColumn();

    $perPage = 20;
    $currentPage = isset($_GET['page']) ? (int) $_GET['page'] : 1;
    $currentPage = max(1, $currentPage);
    $totalPages = max(1, (int) ceil($attemptsCount / $perPage));

    if ($currentPage > $totalPages) {
        $currentPage = $totalPages;
    }

    $offset = ($currentPage - 1) * $perPage;
    $attemptsStmt = $pdo->prepare("
        SELECT * FROM quiz_attempts 
        WHERE quiz_id = ? 
        ORDER BY started_at DESC
        LIMIT ? OFFSET ?
    ");
    $attemptsStmt->bindValue(1, $quizId, PDO::PARAM_INT);
    $attemptsStmt->bindValue(2, $perPage, PDO::PARAM_INT);
    $attemptsStmt->bindValue(3, $offset, PDO::PARAM_INT);
    $attemptsStmt->execute();
    $attempts = $attemptsStmt->fetchAll();

    $statusListStmt = $pdo->prepare("
        SELECT DISTINCT student_name, status
        FROM quiz_attempts
        WHERE quiz_id = ?
          AND status IN ('submitted', 'flagged', 'expired')
        ORDER BY
            CASE status
                WHEN 'submitted' THEN 1
                WHEN 'flagged' THEN 2
                WHEN 'expired' THEN 3
                ELSE 4
            END,
            student_name ASC
    ");
    $statusListStmt->execute([$quizId]);
    $statusRows = $statusListStmt->fetchAll();

    $statusLists = [
        'submitted' => [
            'label' => 'Completed',
            'badge' => 'badge-success',
            'students' => []
        ],
        'flagged' => [
            'label' => 'Flagged',
            'badge' => 'badge-danger',
            'students' => []
        ],
        'expired' => [
            'label' => 'Expired',
            'badge' => 'badge-warning',
            'students' => []
        ]
    ];

    $seenStatusNames = [];
    foreach ($statusRows as $statusRow) {
        $normalizedStatusName = normalize_student_identity($statusRow['student_name']);
        if ($normalizedStatusName === '' || isset($seenStatusNames[$normalizedStatusName])) {
            continue;
        }

        if (isset($statusLists[$statusRow['status']])) {
            $statusLists[$statusRow['status']]['students'][] = $statusRow['student_name'];
            $seenStatusNames[$normalizedStatusName] = true;
        }
    }

    // Calculate slots
    $hasCapacityLimit = ($quiz['max_students'] > 0);
    $remainingSlots = $hasCapacityLimit ? ($quiz['max_students'] - $attemptsCount) : 'Unlimited';
    $displayStart = $attemptsCount > 0 ? ($offset + 1) : 0;
    $displayEnd = $attemptsCount > 0 ? min($attemptsCount, $offset + count($attempts)) : 0;
    $pageWindowStart = max(1, $currentPage - 2);
    $pageWindowEnd = min($totalPages, $currentPage + 2);
    $paginationBase = 'attempts.php?quiz_id=' . $quizId . '&page=';
    $getStatusClass = static function ($status) {
        if ($status === 'submitted') return 'badge-success';
        if ($status === 'flagged') return 'badge-danger';
        if ($status === 'expired') return 'badge-warning';
        return 'badge-info';
    };

} catch (PDOException $e) {
    die("Database error. Please try again later.");
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - Quiz Attempts</title>
    <link rel="stylesheet" href="../assets/style.css">
    <style>
        .status-summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 1rem;
        }

        .status-summary-card {
            background-color: rgba(255, 255, 255, 0.02);
            border: 1px solid var(--border-color);
            border-radius: 0.75rem;
            padding: 1rem;
        }

        .status-summary-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 0.75rem;
            margin-bottom: 0.9rem;
        }

        .status-summary-title {
            font-size: 1rem;
            font-weight: 600;
            color: var(--text-main);
        }

        .status-name-list {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }

        .status-name-item {
            padding: 0.75rem 0.85rem;
            border-radius: 0.65rem;
            background-color: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.05);
            font-weight: 600;
            color: var(--text-main);
            line-height: 1.35;
        }

        @media (max-width: 768px) {
            .status-summary-grid {
                grid-template-columns: 1fr;
            }

            .status-summary-card {
                padding: 0.9rem;
            }
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar Navigation -->
        <aside class="sidebar">
            <div class="sidebar-brand">QuiXinq</div>
            <nav class="sidebar-nav">
                <a href="dashboard.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <rect x="3" y="3" width="7" height="9"></rect>
                        <rect x="14" y="3" width="7" height="5"></rect>
                        <rect x="14" y="12" width="7" height="9"></rect>
                        <rect x="3" y="16" width="7" height="5"></rect>
                    </svg>
                    Dashboard
                </a>
                <a href="quizzes.php" class="nav-link active">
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

        <!-- Main Content -->
        <main class="main-content">
            <header class="dashboard-header">
                <div>
                    <h1 class="dashboard-title">Quiz Attempts</h1>
                    <p style="color: var(--text-muted); font-size: 0.9rem;">
                        Quiz: <strong><?php echo escape($quiz['title']); ?></strong> | Code: <strong style="color: var(--color-secondary);"><?php echo escape($quiz['join_code']); ?></strong>
                    </p>
                </div>
                <div class="actions">
                    <a href="export_csv.php?quiz_id=<?php echo $quizId; ?>" class="btn btn-primary" style="width: auto;">Export to Excel (CSV)</a>
                    <a href="quizzes.php" class="btn btn-secondary" style="width: auto;">Back to Quizzes</a>
                </div>
            </header>

            <!-- Capacity Info Cards -->
            <section class="stats-grid" style="margin-bottom: 1.5rem;">
                <div class="stat-card" style="padding: 1rem 1.5rem;">
                    <div class="stat-title" style="font-size: 0.75rem;">Capacity Limit</div>
                    <div class="stat-value" style="font-size: 1.5rem;"><?php echo $quiz['max_students'] > 0 ? escape($quiz['max_students']) : 'Unlimited'; ?></div>
                </div>
                <div class="stat-card" style="padding: 1rem 1.5rem;">
                    <div class="stat-title" style="font-size: 0.75rem;">Joined Students</div>
                    <div class="stat-value" style="font-size: 1.5rem; color: var(--color-primary);"><?php echo $attemptsCount; ?></div>
                </div>
                <div class="stat-card" style="padding: 1rem 1.5rem;">
                    <div class="stat-title" style="font-size: 0.75rem;">Remaining Slots</div>
                    <div class="stat-value" style="font-size: 1.5rem; color: var(--color-success);"><?php echo $remainingSlots; ?></div>
                </div>
            </section>

            <section class="card">
                <div class="card-header">
                    <div>
                        <h2 class="card-title">Student Status List</h2>
                        <p style="color: var(--text-muted); font-size: 0.85rem; margin-top: 0.25rem;">
                            Names only, grouped by quiz result status.
                        </p>
                    </div>
                </div>

                <div class="status-summary-grid">
                    <?php foreach ($statusLists as $statusList): ?>
                        <div class="status-summary-card">
                            <div class="status-summary-top">
                                <div class="status-summary-title"><?php echo escape($statusList['label']); ?></div>
                                <span class="badge <?php echo $statusList['badge']; ?>">
                                    <?php echo count($statusList['students']); ?>
                                </span>
                            </div>

                            <div class="status-name-list">
                                <?php if (empty($statusList['students'])): ?>
                                    <div style="color: var(--text-muted); font-size: 0.85rem; padding: 0.75rem 0;">
                                        None yet
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($statusList['students'] as $studentName): ?>
                                        <div class="status-name-item"><?php echo escape($studentName); ?></div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <div class="card">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Student Name</th>
                                <th>Section</th>
                                <th>Score</th>
                                <th>Violations</th>
                                <th>Status</th>
                                <th>IP Address</th>
                                <th>Fingerprint / Agent</th>
                                <th>Timestamps</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($attempts)): ?>
                                <tr>
                                    <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                                        No attempts recorded for this quiz yet.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($attempts as $attempt): ?>
                                    <?php
                                        $statusClass = $getStatusClass($attempt['status']);
                                        $fingerprintShort = substr($attempt['fingerprint'], 0, 10) . '...';
                                    ?>
                                    <tr>
                                        <td><strong><?php echo escape($attempt['student_name']); ?></strong></td>
                                        <td><?php echo escape($attempt['section']); ?></td>
                                        <td>
                                            <strong style="font-size: 1.05rem;"><?php echo escape($attempt['score']); ?></strong> / <?php echo $totalQuestions; ?>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo $attempt['violation_count'] > 0 ? 'badge-danger' : 'badge-success'; ?>">
                                                <?php echo escape($attempt['violation_count']); ?> / <?php echo escape($quiz['violation_limit']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo $statusClass; ?>">
                                                <?php echo escape($attempt['status']); ?>
                                            </span>
                                        </td>
                                        <td style="font-family: monospace; font-size: 0.8rem;">
                                            <?php echo escape($attempt['ip_address']); ?>
                                        </td>
                                        <td style="font-size: 0.75rem; color: var(--text-muted); max-width: 150px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="Fingerprint: <?php echo escape($attempt['fingerprint']); ?>&#10;User Agent: <?php echo escape($attempt['user_agent']); ?>">
                                            FP: <?php echo escape($fingerprintShort); ?><br>
                                            UA: <?php echo escape(substr($attempt['user_agent'], 0, 20)); ?>...
                                        </td>
                                        <td style="font-size: 0.75rem; color: var(--text-muted); line-height: 1.4;">
                                            Start: <?php echo format_datetime($attempt['started_at']); ?><br>
                                            End: <?php echo $attempt['submitted_at'] ? format_datetime($attempt['submitted_at']) : 'In Progress'; ?>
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

                <div class="mobile-cards">
                    <?php if (empty($attempts)): ?>
                        <div class="quiz-mobile-card" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                            No attempts recorded for this quiz yet.
                        </div>
                    <?php else: ?>
                        <?php foreach ($attempts as $attempt): ?>
                            <?php
                                $statusClass = $getStatusClass($attempt['status']);
                                $fingerprintShort = substr($attempt['fingerprint'], 0, 10) . '...';
                            ?>
                            <div class="quiz-mobile-card">
                                <div class="card-top">
                                    <strong><?php echo escape($attempt['student_name']); ?></strong>
                                    <span class="badge <?php echo $statusClass; ?>">
                                        <?php echo escape($attempt['status']); ?>
                                    </span>
                                </div>

                                <div class="card-stats-grid">
                                    <div><strong>Section:</strong> <?php echo escape($attempt['section']); ?></div>
                                    <div><strong>Score:</strong> <?php echo escape($attempt['score']); ?> / <?php echo $totalQuestions; ?></div>
                                    <div><strong>Violations:</strong> <?php echo escape($attempt['violation_count']); ?> / <?php echo escape($quiz['violation_limit']); ?></div>
                                    <div><strong>IP:</strong> <?php echo escape($attempt['ip_address']); ?></div>
                                </div>

                                <div class="card-schedule">
                                    <div><strong>Fingerprint:</strong> <?php echo escape($fingerprintShort); ?></div>
                                    <div><strong>Agent:</strong> <?php echo escape(substr($attempt['user_agent'], 0, 45)); ?>...</div>
                                    <div><strong>Start:</strong> <?php echo format_datetime($attempt['started_at']); ?></div>
                                    <div><strong>End:</strong> <?php echo $attempt['submitted_at'] ? format_datetime($attempt['submitted_at']) : 'In Progress'; ?></div>
                                </div>

                                <div class="card-actions">
                                    <a href="logs.php?attempt_id=<?php echo $attempt['id']; ?>" class="btn btn-secondary btn-sm">View Logs</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0.75rem; margin-top: 1.25rem;">
                    <div style="color: var(--text-muted); font-size: 0.85rem;">
                        Showing <?php echo $displayStart; ?>-<?php echo $displayEnd; ?> of <?php echo $attemptsCount; ?> attempts
                    </div>

                    <?php if ($totalPages > 1): ?>
                        <div style="display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center;">
                            <?php if ($currentPage > 1): ?>
                                <a href="<?php echo $paginationBase . ($currentPage - 1); ?>" class="btn btn-secondary btn-sm">Previous</a>
                            <?php endif; ?>

                            <?php for ($page = $pageWindowStart; $page <= $pageWindowEnd; $page++): ?>
                                <a
                                    href="<?php echo $paginationBase . $page; ?>"
                                    class="btn <?php echo $page === $currentPage ? 'btn-primary' : 'btn-secondary'; ?> btn-sm"
                                >
                                    <?php echo $page; ?>
                                </a>
                            <?php endfor; ?>

                            <?php if ($currentPage < $totalPages): ?>
                                <a href="<?php echo $paginationBase . ($currentPage + 1); ?>" class="btn btn-secondary btn-sm">Next</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
