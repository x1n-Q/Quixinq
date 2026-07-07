<?php
// teacher/create_quiz.php
// Create Quiz Form

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

require_role('teacher');

$teacherId = $_SESSION['user_id'];
$teacherName = $_SESSION['user_name'];
$error = '';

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
            // Generate unique 8-digit code
            $joinCode = generate_join_code($pdo);
            
            $stmt = $pdo->prepare("
                INSERT INTO quizzes (teacher_id, title, description, join_code, start_time, end_time, question_timer, violation_limit, max_students, allow_late_join, allow_resume, is_active) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
            ");
            $stmt->execute([
                $teacherId,
                $title,
                $description,
                $joinCode,
                $startTimeDb,
                $endTimeDb,
                $questionTimer,
                $violationLimit,
                $maxStudents,
                $allowLateJoin,
                $allowResume
            ]);
            
            header("Location: quizzes.php");
            exit;
        } catch (PDOException $e) {
            $error = "Failed to create quiz.";
        }
    }
}

$csrfToken = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - Create Quiz</title>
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
                <a href="quizzes.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <path d="M9 11l3 3L22 4"></path>
                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                    </svg>
                    My Quizzes
                </a>
                <a href="create_quiz.php" class="nav-link active">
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
                    <h1 class="dashboard-title">Create Quiz</h1>
                    <p style="color: var(--text-muted); font-size: 0.9rem;">Setup your quiz limits and scheduling rules.</p>
                </div>
                <a href="quizzes.php" class="btn btn-secondary" style="width: auto;">Back to Quizzes</a>
            </header>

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
                <form action="create_quiz.php" method="POST">
                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">

                    <div class="form-group">
                        <label for="title" class="form-label">Quiz Title</label>
                        <input type="text" id="title" name="title" class="form-input" placeholder="e.g. Grade 7 Journalism - Week 1" required>
                    </div>

                    <div class="form-group">
                        <label for="description" class="form-label">Description / Instructions</label>
                        <textarea id="description" name="description" class="form-input" rows="4" placeholder="Briefly explain the topic or details."></textarea>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="start_time" class="form-label">Start Date & Time (Optional)</label>
                            <input type="datetime-local" id="start_time" name="start_time" class="form-input">
                            <span style="font-size: 0.75rem; color: var(--text-muted);">Leave empty for immediate start.</span>
                        </div>
                        <div class="form-group">
                            <label for="end_time" class="form-label">Expiration Date & Time (Optional)</label>
                            <input type="datetime-local" id="end_time" name="end_time" class="form-input">
                            <span style="font-size: 0.75rem; color: var(--text-muted);">Leave empty for no limit.</span>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="question_timer" class="form-label">Time Limit per Question (seconds)</label>
                            <input type="number" id="question_timer" name="question_timer" class="form-input" value="30" min="5" required>
                        </div>
                        <div class="form-group">
                            <label for="violation_limit" class="form-label">Violation Limit</label>
                            <input type="number" id="violation_limit" name="violation_limit" class="form-input" value="3" min="1" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="max_students" class="form-label">Maximum Students Capacity</label>
                            <input type="number" id="max_students" name="max_students" class="form-input" value="0" min="0" required>
                            <span style="font-size: 0.75rem; color: var(--text-muted);">Set to 0 for unlimited.</span>
                        </div>
                        <div class="form-group">
                            <label for="allow_late_join" class="form-label">Allow Late Join</label>
                            <select id="allow_late_join" name="allow_late_join" class="form-select">
                                <option value="1" selected>Yes - Can join after start time</option>
                                <option value="0">No - Cannot join after start time</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="allow_resume" class="form-label">Allow Attempt Resuming</label>
                        <select id="allow_resume" name="allow_resume" class="form-select">
                            <option value="0" selected>No - strictly One-Time Take</option>
                            <option value="1">Yes - student can reconnect if disconnected</option>
                        </select>
                    </div>

                    <button type="submit" class="btn btn-primary" style="margin-top: 1rem;">Create Quiz & Generate Code</button>
                </form>
            </div>
        </main>
    </div>
</body>
</html>
