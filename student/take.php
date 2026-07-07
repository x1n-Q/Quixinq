<?php
// student/take.php
// The Student Exam Player Interface

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

// 1. Verify student session
if (!isset($_SESSION['student_attempt_id']) || !isset($_SESSION['student_quiz_id'])) {
    header("Location: ../index.php?error=no_session");
    exit;
}

$attemptId = $_SESSION['student_attempt_id'];
$quizId = $_SESSION['student_quiz_id'];

try {
    reconcile_attempt_states($pdo, $quizId, $attemptId);

    // 2. Fetch Quiz and Attempt details
    $stmt = $pdo->prepare("
        SELECT q.*, a.student_name, a.section, a.violation_count, a.current_question_number, a.status 
        FROM quizzes q 
        JOIN quiz_attempts a ON q.id = a.quiz_id 
        WHERE a.id = ? AND q.id = ? 
        LIMIT 1
    ");
    $stmt->execute([$attemptId, $quizId]);
    $quiz = $stmt->fetch();
    
    if (!$quiz) {
        header("Location: ../index.php?error=no_session");
        exit;
    }
    
    // Check if already submitted or flagged
    if ($quiz['status'] !== 'in_progress') {
        header("Location: submit.php");
        exit;
    }

} catch (PDOException $e) {
    header("Location: ../index.php?error=no_session");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - Taking <?php echo escape($quiz['title']); ?></title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    
    <!-- Start Fullscreen Prompter Overlay -->
    <div id="start-overlay" class="quiz-fullscreen" style="justify-content: center; align-items: center;">
        <div class="fullscreen-prompter">
            <!-- Security Shield Icon -->
            <svg width="64" height="64" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
            </svg>
            <h1 class="brand-title" style="margin-bottom: 1rem;">QuiXinq Security Portal</h1>
            <p style="color: var(--text-main); font-weight: 500; font-size: 1.1rem; margin-bottom: 0.5rem;">
                Student: <span style="color: var(--color-primary);"><?php echo escape($quiz['student_name']); ?></span> (<?php echo escape($quiz['section']); ?>)
            </p>
            <p style="color: var(--text-muted); font-size: 0.95rem; margin-bottom: 2rem; line-height: 1.6;">
                You are about to start <strong style="color: var(--text-main);"><?php echo escape($quiz['title']); ?></strong>.<br>
                This quiz is monitored by anti-cheat systems. Fullscreen will be used when your device supports it. Switching tabs, clicking outside the window, or using blocked shortcuts will log a violation and automatically move to the next question.
            </p>
            <div class="alert alert-warning" style="margin-bottom: 2rem; text-align: left; display: block;">
                <strong>Security Rules:</strong><br>
                1. Fullscreen mode is used when supported by your browser.<br>
                2. Do not press Escape or exit fullscreen if it is active.<br>
                3. Do not open developer tools (F12).<br>
                4. Max violations allowed: <strong><?php echo escape($quiz['violation_limit']); ?></strong>.
            </div>
            <button id="start-btn" class="btn btn-primary" style="max-width: 300px;">Begin Secure Quiz</button>
        </div>
    </div>

    <!-- Active Quiz Player Container (Initially Hidden) -->
    <div id="quiz-area" class="quiz-fullscreen" style="display: none;">
        <!-- Top Navigation Status Bar -->
        <div class="quiz-top-bar">
            <div>
                <h3 style="font-weight: 600; font-size: 1.15rem; color: var(--text-main);"><?php echo escape($quiz['title']); ?></h3>
                <p style="font-size: 0.8rem; color: var(--text-muted);">
                    Student: <?php echo escape($quiz['student_name']); ?> | Section: <?php echo escape($quiz['section']); ?>
                </p>
            </div>
            
            <div style="display: flex; align-items: center; gap: 1.5rem;">
                <!-- Violations Tracker -->
                <div style="font-size: 0.9rem; font-weight: 500; color: var(--text-muted);">
                    Violations: <span id="violation-count" class="badge badge-danger" style="font-size: 0.9rem; padding: 0.2rem 0.5rem;">0</span> / <?php echo escape($quiz['violation_limit']); ?>
                </div>
                
                <!-- Pulsing countdown timer -->
                <div class="quiz-timer-container">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="10"></circle>
                        <polyline points="12 6 12 12 16 14"></polyline>
                    </svg>
                    <span id="timer-display">--</span>s
                </div>
            </div>
        </div>

        <!-- Question Player Body -->
        <div class="quiz-main">
            <div class="quiz-question-card">
                <div id="progress-text" class="question-meta">Question -- of --</div>
                <div id="question-text" class="question-text">Loading question text...</div>
                
                <div id="choices-container" class="choices-grid">
                    <!-- Choices rendered dynamically by quiz.js -->
                </div>
            </div>
        </div>

        <!-- Bottom Action Bar -->
        <div style="display: flex; justify-content: flex-end; border-top: 1px solid var(--border-color); padding-top: 1rem;">
            <button id="next-btn" class="btn btn-primary" style="max-width: 200px;" disabled>
                Next Question
                <svg width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <line x1="5" y1="12" x2="19" y2="12"></line>
                    <polyline points="12 5 19 12 12 19"></polyline>
                </svg>
            </button>
        </div>
    </div>

    <script src="../assets/quiz.js"></script>
</body>
</html>
