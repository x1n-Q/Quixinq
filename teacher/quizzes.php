<?php
// teacher/quizzes.php
// Quiz Management for Teachers

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

require_role('teacher');

$teacherId = $_SESSION['user_id'];
$teacherName = $_SESSION['user_name'];
$message = '';
$error = '';

// Handle actions (Toggle Active, Activate Now, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();
    
    $action = $_POST['action'] ?? '';
    $quizId = isset($_POST['quiz_id']) ? (int)$_POST['quiz_id'] : 0;
    
    if ($quizId > 0) {
        try {
            // Verify ownership
            $chk = $pdo->prepare("SELECT id FROM quizzes WHERE id = ? AND teacher_id = ?");
            $chk->execute([$quizId, $teacherId]);
            $exists = $chk->fetch();
            
            if ($exists) {
                if ($action === 'toggle_active') {
                    $stmt = $pdo->prepare("UPDATE quizzes SET is_active = NOT is_active WHERE id = ?");
                    $stmt->execute([$quizId]);
                    $message = "Quiz status updated successfully.";
                } elseif ($action === 'activate_now') {
                    // Sets start_time to now, overrides active status, and extends end_time if it's already in the past
                    $now = date('Y-m-d H:i:s');
                    $end = date('Y-m-d H:i:s', strtotime('+3 hours')); // default extension buffer
                    $stmt = $pdo->prepare("
                        UPDATE quizzes 
                        SET start_time = ?, 
                            is_active = 1,
                            end_time = CASE WHEN end_time < ? THEN ? ELSE end_time END
                        WHERE id = ?
                    ");
                    $stmt->execute([$now, $now, $end, $quizId]);
                    $message = "Quiz is now live! Start time set to current time.";
                } elseif ($action === 'delete') {
                    $stmt = $pdo->prepare("DELETE FROM quizzes WHERE id = ?");
                    $stmt->execute([$quizId]);
                    $message = "Quiz deleted successfully.";
                }
            } else {
                $error = "Unauthorized action or quiz not found.";
            }
        } catch (PDOException $e) {
            $error = "Failed to perform the requested quiz action.";
        }
    }
}

// Fetch all quizzes for this teacher
try {
    $stmt = $pdo->prepare("
        SELECT q.*, 
               (SELECT COUNT(*) FROM questions WHERE quiz_id = q.id) as total_questions,
               (SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = q.id) as total_attempts
        FROM quizzes q
        WHERE q.teacher_id = ?
        ORDER BY q.created_at DESC
    ");
    $stmt->execute([$teacherId]);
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
    <title>QuiXinq - My Quizzes</title>
    <link rel="stylesheet" href="../assets/style.css">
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
                    <h1 class="dashboard-title">My Quizzes</h1>
                    <p style="color: var(--text-muted); font-size: 0.9rem;">Configure, manage questions, and monitor attempts.</p>
                </div>
                <a href="create_quiz.php" class="btn btn-primary" style="width: auto;">+ Create New Quiz</a>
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
                                <th>Quiz Code</th>
                                <th>Quiz Info</th>
                                <th>Schedule (Start / End)</th>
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
                                    <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                                        You have not created any quizzes yet. Click "Create New Quiz" to start.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($quizzes as $quiz): ?>
                                    <tr>
                                        <td>
                                            <span style="font-family: monospace; font-size: 1.15rem; font-weight: 700; color: var(--color-secondary); letter-spacing: 0.05em;">
                                                <?php echo escape($quiz['join_code']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <strong><?php echo escape($quiz['title']); ?></strong>
                                            <div style="font-size: 0.8rem; color: var(--text-muted); max-width: 250px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                                <?php echo escape($quiz['description']); ?>
                                            </div>
                                        </td>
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
                                            <div class="actions" style="flex-wrap: wrap; max-width: 220px; gap: 0.25rem;">
                                                <!-- Questions -->
                                                <a href="questions.php?quiz_id=<?php echo $quiz['id']; ?>" class="btn btn-primary btn-sm" style="padding: 0.3rem 0.5rem; font-size: 0.75rem;">Questions</a>
                                                <!-- Attempts -->
                                                <a href="attempts.php?quiz_id=<?php echo $quiz['id']; ?>" class="btn btn-secondary btn-sm" style="padding: 0.3rem 0.5rem; font-size: 0.75rem;">Attempts</a>
                                                <!-- Edit -->
                                                <a href="edit_quiz.php?id=<?php echo $quiz['id']; ?>" class="btn btn-secondary btn-sm" style="padding: 0.3rem 0.5rem; font-size: 0.75rem;">Edit</a>
                                                
                                                <!-- Activate Now (Only if start_time in future or inactive) -->
                                                <form action="quizzes.php" method="POST" style="display:inline;" onsubmit="return confirm('Make this quiz live immediately? This sets start_time to now.');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                                    <input type="hidden" name="quiz_id" value="<?php echo $quiz['id']; ?>">
                                                    <input type="hidden" name="action" value="activate_now">
                                                    <button type="submit" class="btn btn-secondary btn-sm" style="padding: 0.3rem 0.5rem; font-size: 0.75rem; color: var(--color-success); border-color: rgba(16, 185, 129, 0.3);">Go Live</button>
                                                </form>

                                                <!-- Toggle Active -->
                                                <form action="quizzes.php" method="POST" style="display:inline;">
                                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                                    <input type="hidden" name="quiz_id" value="<?php echo $quiz['id']; ?>">
                                                    <input type="hidden" name="action" value="toggle_active">
                                                    <button type="submit" class="btn btn-secondary btn-sm" style="padding: 0.3rem 0.5rem; font-size: 0.75rem;">
                                                        <?php echo $quiz['is_active'] ? 'Disable' : 'Enable'; ?>
                                                    </button>
                                                </form>
                                                
                                                <!-- Delete -->
                                                <form action="quizzes.php" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to permanently delete this quiz and ALL of its questions, attempts, and violation logs? This action is irreversible.');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                                    <input type="hidden" name="quiz_id" value="<?php echo $quiz['id']; ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <button type="submit" class="btn btn-danger btn-sm" style="padding: 0.3rem 0.5rem; font-size: 0.75rem;">Delete</button>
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
                        You have not created any quizzes yet. Click "Create New Quiz" to start.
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
                                <a href="questions.php?quiz_id=<?php echo $quiz['id']; ?>" class="btn btn-primary btn-sm">Questions</a>
                                <a href="attempts.php?quiz_id=<?php echo $quiz['id']; ?>" class="btn btn-secondary btn-sm">Attempts</a>
                                <a href="edit_quiz.php?id=<?php echo $quiz['id']; ?>" class="btn btn-secondary btn-sm">Edit</a>
                                
                                <!-- Go Live -->
                                <form action="quizzes.php" method="POST" style="display:inline;" onsubmit="return confirm('Make this quiz live immediately? This sets start_time to now.');">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                    <input type="hidden" name="quiz_id" value="<?php echo $quiz['id']; ?>">
                                    <input type="hidden" name="action" value="activate_now">
                                    <button type="submit" class="btn btn-secondary btn-sm" style="color: var(--color-success); border-color: rgba(16, 185, 129, 0.3);">Go Live</button>
                                </form>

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
                                <form action="quizzes.php" method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to permanently delete this quiz and ALL of its questions, attempts, and violation logs? This action is irreversible.');">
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
