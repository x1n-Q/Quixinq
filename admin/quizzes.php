<?php
// admin/quizzes.php
// Global Quiz visibility for Admins

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

require_role('admin');
if ($_SESSION['user_role'] !== 'admin') {
    die("Unauthorized access. Admin privileges required.");
}

$adminName = $_SESSION['user_name'];
$message = '';
$error = '';

// Handle actions (Toggle Active, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();
    
    $action = $_POST['action'] ?? '';
    $quizId = isset($_POST['quiz_id']) ? (int)$_POST['quiz_id'] : 0;
    
    if ($quizId > 0) {
        try {
            if ($action === 'toggle_active') {
                $stmt = $pdo->prepare("UPDATE quizzes SET is_active = NOT is_active WHERE id = ?");
                $stmt->execute([$quizId]);
                $message = "Quiz status updated successfully.";
            } elseif ($action === 'delete') {
                $stmt = $pdo->prepare("DELETE FROM quizzes WHERE id = ?");
                $stmt->execute([$quizId]);
                $message = "Quiz deleted successfully.";
            }
        } catch (PDOException $e) {
            $error = "Action failed.";
        }
    }
}

// Fetch all quizzes across all teachers
try {
    $stmt = $pdo->prepare("
        SELECT q.*, u.name as teacher_name,
               (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) as total_questions,
               (SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = q.id) as total_attempts
        FROM quizzes q
        JOIN users u ON q.teacher_id = u.id
        ORDER BY q.created_at DESC
    ");
    $stmt->execute();
    $quizzes = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Failed to load quizzes.";
    $quizzes = [];
}

$csrfToken = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - Admin Quizzes manager</title>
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
                <a href="quizzes.php" class="nav-link active">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <path d="M9 11l3 3L22 4"></path>
                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                    </svg>
                    All Quizzes
                </a>
                <a href="attempts.php" class="nav-link">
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
                    <h1 class="dashboard-title">All Quizzes Overview</h1>
                    <p style="color: var(--text-muted); font-size: 0.9rem;">Global directory of created quizzes across all departments.</p>
                </div>
                <div class="user-badge" style="border-color: var(--color-danger); color: var(--color-danger);">System Admin</div>
            </header>

            <?php if (!empty($message)): ?>
                <div class="alert alert-success">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                    <span><?php echo escape($message); ?></span>
                </div>
            <?php endif; ?>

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

            <div class="card">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Code</th>
                                <th>Quiz Details</th>
                                <th>Instructor</th>
                                <th>Schedule</th>
                                <th>Settings</th>
                                <th>Questions</th>
                                <th>Attempts</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($quizzes)): ?>
                                <tr>
                                    <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                                        No quizzes exist in the system database.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($quizzes as $quiz): ?>
                                    <tr>
                                        <td>
                                            <span style="font-family: monospace; font-size: 1.1rem; font-weight: 700; color: var(--color-secondary); letter-spacing: 0.05em;">
                                                <?php echo escape($quiz['join_code']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong><?php echo escape($quiz['title']); ?></strong>
                                            <div style="font-size: 0.8rem; color: var(--text-muted); max-width: 200px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                                <?php echo escape($quiz['description']); ?>
                                            </div>
                                        </td>
                                        <td><strong><?php echo escape($quiz['teacher_name']); ?></strong></td>
                                        <td style="font-size: 0.8rem; line-height: 1.4;">
                                            <div><strong>S:</strong> <?php echo $quiz['start_time'] ? format_datetime($quiz['start_time']) : 'Immediate'; ?></div>
                                            <div><strong>E:</strong> <?php echo $quiz['end_time'] ? format_datetime($quiz['end_time']) : 'No Limit'; ?></div>
                                        </td>
                                        <td style="font-size: 0.8rem; line-height: 1.4; color: var(--text-muted);">
                                            Timer: <?php echo escape($quiz['question_timer']); ?>s<br>
                                            Limit: <?php echo escape($quiz['violation_limit']); ?> violations<br>
                                            Capacity: <?php echo $quiz['max_students'] > 0 ? escape($quiz['max_students']) : 'Unlimited'; ?>
                                        </td>
                                        <td>
                                            <span class="badge badge-info"><?php echo $quiz['total_questions']; ?> Questions</span>
                                        </td>
                                        <td>
                                            <span class="badge badge-success"><?php echo $quiz['total_attempts']; ?> Taken</span>
                                        </td>
                                        <td>
                                            <span class="badge <?php echo $quiz['is_active'] ? 'badge-success' : 'badge-danger'; ?>">
                                                <?php echo $quiz['is_active'] ? 'Active' : 'Disabled'; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="actions">
                                                <!-- Toggle Active -->
                                                <form action="quizzes.php" method="POST" style="display:inline;">
                                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                                    <input type="hidden" name="quiz_id" value="<?php echo $quiz['id']; ?>">
                                                    <input type="hidden" name="action" value="toggle_active">
                                                    <button type="submit" class="btn btn-secondary btn-sm" style="font-size: 0.75rem; padding: 0.25rem 0.5rem;">
                                                        <?php echo $quiz['is_active'] ? 'Disable' : 'Enable'; ?>
                                                    </button>
                                                </form>
                                                
                                                <!-- Delete -->
                                                <form action="quizzes.php" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to permanently delete this quiz and ALL of its questions, attempts, and violation logs?');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                                    <input type="hidden" name="quiz_id" value="<?php echo $quiz['id']; ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <button type="submit" class="btn btn-danger btn-sm" style="font-size: 0.75rem; padding: 0.25rem 0.5rem;">Delete</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Mobile Quiz Cards -->
            <div class="mobile-cards">
                <?php if (empty($quizzes)): ?>
                    <div class="quiz-mobile-card" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                        No quizzes exist in the system database.
                    </div>
                <?php else: ?>
                    <?php foreach ($quizzes as $quiz): ?>
                        <div class="quiz-mobile-card">
                            <div class="card-top">
                                <span class="quiz-code-badge"><?php echo escape($quiz['join_code']); ?></span>
                                <span class="badge <?php echo $quiz['is_active'] ? 'badge-success' : 'badge-danger'; ?>">
                                    <?php echo $quiz['is_active'] ? 'Active' : 'Disabled'; ?>
                                </span>
                            </div>
                            <h3 class="card-quiz-title"><?php echo escape($quiz['title']); ?></h3>
                            <p class="card-quiz-desc"><?php echo escape($quiz['description']); ?></p>
                            
                            <div class="card-schedule" style="margin-bottom: 0.5rem; font-size: 0.85rem;">
                                <strong>Instructor:</strong> <?php echo escape($quiz['teacher_name']); ?>
                            </div>

                            <div class="card-stats-grid">
                                <div><strong>Timer:</strong> <?php echo escape($quiz['question_timer']); ?>s</div>
                                <div><strong>Violations:</strong> Max <?php echo escape($quiz['violation_limit']); ?></div>
                                <div><strong>Capacity:</strong> <?php echo $quiz['max_students'] > 0 ? escape($quiz['max_students']) : 'Unlimited'; ?></div>
                                <div><strong>Questions:</strong> <?php echo $quiz['total_questions']; ?></div>
                                <div><strong>Attempts:</strong> <?php echo $quiz['total_attempts']; ?></div>
                            </div>
                            
                            <div class="card-schedule">
                                <div><strong>Start:</strong> <?php echo $quiz['start_time'] ? format_datetime($quiz['start_time']) : 'Immediate'; ?></div>
                                <div><strong>End:</strong> <?php echo $quiz['end_time'] ? format_datetime($quiz['end_time']) : 'No Limit'; ?></div>
                            </div>
                            
                            <div class="card-actions">
                                <!-- Toggle Active -->
                                <form action="quizzes.php" method="POST" style="display:inline;">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="quiz_id" value="<?php echo $quiz['id']; ?>">
                                    <input type="hidden" name="action" value="toggle_active">
                                    <button type="submit" class="btn btn-secondary btn-sm">
                                        <?php echo $quiz['is_active'] ? 'Disable' : 'Enable'; ?>
                                    </button>
                                </form>
                                
                                <!-- Delete -->
                                <form action="quizzes.php" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to permanently delete this quiz and ALL of its questions, attempts, and violation logs?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="quiz_id" value="<?php echo $quiz['id']; ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </main>
    </div>
</body>
</html>
