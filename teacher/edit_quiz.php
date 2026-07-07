<?php
// teacher/edit_quiz.php
// Edit Quiz Settings

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

require_role('teacher');

$teacherId = $_SESSION['user_id'];
$teacherName = $_SESSION['user_name'];
$quizId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$error = '';
$message = '';

try {
    // 1. Fetch Quiz and verify ownership
    $stmt = $pdo->prepare("SELECT * FROM quizzes WHERE id = ? AND teacher_id = ? LIMIT 1");
    $stmt->execute([$quizId, $teacherId]);
    $quiz = $stmt->fetch();
    
    if (!$quiz) {
        die("Quiz not found or unauthorized access.");
    }
} catch (PDOException $e) {
    die("Database error. Please try again later.");
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();
    
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $startTime = $_POST['start_time'] ?? '';
    $endTime = $_POST['end_time'] ?? '';
    $questionTimer = isset($_POST['question_timer']) ? (int)$_POST['question_timer'] : 30;
    $violationLimit = isset($_POST['violation_limit']) ? (int)$_POST['violation_limit'] : 3;
    $maxStudents = isset($_POST['max_students']) ? (int)$_POST['max_students'] : 0;
    $allowLateJoin = isset($_POST['allow_late_join']) ? (int)$_POST['allow_late_join'] : 1;
    $allowResume = isset($_POST['allow_resume']) ? (int)$_POST['allow_resume'] : 0;
    
    // Formatting DATETIME fields
    $startTimeDb = !empty($startTime) ? date('Y-m-d H:i:s', strtotime($startTime)) : null;
    $endTimeDb = !empty($endTime) ? date('Y-m-d H:i:s', strtotime($endTime)) : null;
    
    if (empty($title)) {
        $error = "Quiz title is required.";
    } elseif ($questionTimer < 5) {
        $error = "Question timer must be at least 5 seconds.";
    } elseif ($violationLimit < 1) {
        $error = "Violation limit must be at least 1.";
    } elseif ($maxStudents < 0) {
        $error = "Maximum students cannot be negative.";
    } elseif ($startTimeDb && $endTimeDb && $startTimeDb >= $endTimeDb) {
        $error = "End time must be after the start time.";
    } else {
        try {
            $upStmt = $pdo->prepare("
                UPDATE quizzes 
                SET title = ?, 
                    description = ?, 
                    start_time = ?, 
                    end_time = ?, 
                    question_timer = ?, 
                    violation_limit = ?, 
                    max_students = ?, 
                    allow_late_join = ?, 
                    allow_resume = ?
                WHERE id = ? AND teacher_id = ?
            ");
            $upStmt->execute([
                $title,
                $description,
                $startTimeDb,
                $endTimeDb,
                $questionTimer,
                $violationLimit,
                $maxStudents,
                $allowLateJoin,
                $allowResume,
                $quizId,
                $teacherId
            ]);
            
            // Reload updated data
            $stmt->execute([$quizId, $teacherId]);
            $quiz = $stmt->fetch();
            
            $message = "Quiz settings updated successfully.";
        } catch (PDOException $e) {
            $error = "Failed to update quiz settings.";
        }
    }
}

// Convert DB dates to datetime-local format for HTML input
$startTimeHtml = $quiz['start_time'] ? date('Y-m-d\TH:i', strtotime($quiz['start_time'])) : '';
$endTimeHtml = $quiz['end_time'] ? date('Y-m-d\TH:i', strtotime($quiz['end_time'])) : '';

$csrfToken = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - Edit Quiz</title>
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
                    <h1 class="dashboard-title">Edit Quiz Settings</h1>
                    <p style="color: var(--text-muted); font-size: 0.9rem;">Code: <strong style="color: var(--color-secondary);"><?php echo escape($quiz['join_code']); ?></strong></p>
                </div>
                <a href="quizzes.php" class="btn btn-secondary" style="width: auto;">Back to Quizzes</a>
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

            <div class="card" style="max-width: 800px;">
                <form action="edit_quiz.php?id=<?php echo $quizId; ?>" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

                    <div class="form-group">
                        <label for="title" class="form-label">Quiz Title</label>
                        <input type="text" id="title" name="title" class="form-input" value="<?php echo escape($quiz['title']); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="description" class="form-label">Description / Instructions</label>
                        <textarea id="description" name="description" class="form-input" rows="4"><?php echo escape($quiz['description']); ?></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="start_time" class="form-label">Start Date & Time</label>
                            <input type="datetime-local" id="start_time" name="start_time" class="form-input" value="<?php echo $startTimeHtml; ?>">
                            <span style="font-size: 0.75rem; color: var(--text-muted);">Leave empty for immediate start.</span>
                        </div>
                        <div class="form-group">
                            <label for="end_time" class="form-label">Expiration Date & Time</label>
                            <input type="datetime-local" id="end_time" name="end_time" class="form-input" value="<?php echo $endTimeHtml; ?>">
                            <span style="font-size: 0.75rem; color: var(--text-muted);">Leave empty for no limit.</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="question_timer" class="form-label">Time Limit per Question (seconds)</label>
                            <input type="number" id="question_timer" name="question_timer" class="form-input" value="<?php echo escape($quiz['question_timer']); ?>" min="5" required>
                        </div>
                        <div class="form-group">
                            <label for="violation_limit" class="form-label">Violation Limit</label>
                            <input type="number" id="violation_limit" name="violation_limit" class="form-input" value="<?php echo escape($quiz['violation_limit']); ?>" min="1" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="max_students" class="form-label">Maximum Students Capacity</label>
                            <input type="number" id="max_students" name="max_students" class="form-input" value="<?php echo escape($quiz['max_students']); ?>" min="0" required>
                            <span style="font-size: 0.75rem; color: var(--text-muted);">Set to 0 for unlimited.</span>
                        </div>
                        <div class="form-group">
                            <label for="allow_late_join" class="form-label">Allow Late Join</label>
                            <select id="allow_late_join" name="allow_late_join" class="form-select">
                                <option value="1" <?php echo $quiz['allow_late_join'] == 1 ? 'selected' : ''; ?>>Yes - Can join after start time</option>
                                <option value="0" <?php echo $quiz['allow_late_join'] == 0 ? 'selected' : ''; ?>>No - Cannot join after start time</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="allow_resume" class="form-label">Allow Attempt Resuming</label>
                        <select id="allow_resume" name="allow_resume" class="form-select">
                            <option value="0" <?php echo $quiz['allow_resume'] == 0 ? 'selected' : ''; ?>>No - strictly One-Time Take</option>
                            <option value="1" <?php echo $quiz['allow_resume'] == 1 ? 'selected' : ''; ?>>Yes - student can reconnect if disconnected</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary" style="margin-top: 1rem;">Update Quiz Settings</button>
                </form>
            </div>
        </main>
    </div>
</body>
</html>
