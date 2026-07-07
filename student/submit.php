<?php
// student/submit.php
// Marks the student's quiz attempt as submitted or flagged, calculates score, and clears session

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

// 1. Verify student session exists
if (!isset($_SESSION['student_attempt_id']) || !isset($_SESSION['student_quiz_id'])) {
    header("Location: ../index.php?error=no_session");
    exit;
}

$attemptId = $_SESSION['student_attempt_id'];
$quizId = $_SESSION['student_quiz_id'];
$reason = $_GET['reason'] ?? '';

try {
    reconcile_attempt_states($pdo, $quizId, $attemptId);

    // 2. Fetch attempt and quiz details
    $stmt = $pdo->prepare("
        SELECT a.*, q.title, q.violation_limit 
        FROM quiz_attempts a 
        JOIN quizzes q ON a.quiz_id = q.id 
        WHERE a.id = ? AND a.quiz_id = ?
        LIMIT 1
    ");
    $stmt->execute([$attemptId, $quizId]);
    $attempt = $stmt->fetch();
    
    $status = 'submitted';
    $studentName = 'Student';
    $quizTitle = 'Quiz';
    $score = 0;
    $totalQuestions = 0;
    
    if ($attempt) {
        $studentName = $attempt['student_name'];
        $quizTitle = $attempt['title'];
        
        // Count correct answers and update score server-side
        $score = update_attempt_score($pdo, $attemptId);
        
        // Fetch total questions
        $qStmt = $pdo->prepare("SELECT COUNT(*) FROM questions WHERE quiz_id = ?");
        $qStmt->execute([$quizId]);
        $totalQuestions = $qStmt->fetchColumn();

        if ($attempt['status'] !== 'in_progress') {
            $status = $attempt['status'];
        } else {
            // Determine status: if lockout requested, or limit reached, mark as flagged
            if ($reason === 'lockout' || $attempt['violation_count'] >= $attempt['violation_limit']) {
                $status = 'flagged';
            } else {
                // Check current violation_count in DB just in case
                if ($attempt['violation_count'] >= $attempt['violation_limit']) {
                    $status = 'flagged';
                } else {
                    $status = 'submitted';
                }
            }

            // Update status and submitted time
            $updateStmt = $pdo->prepare("
                UPDATE quiz_attempts 
                SET status = ?, submitted_at = NOW() 
                WHERE id = ?
            ");
            $updateStmt->execute([$status, $attemptId]);
        }
    }
    
    // 3. Securely destroy student session variables
    unset($_SESSION['student_attempt_id']);
    unset($_SESSION['student_quiz_id']);
    unset($_SESSION['student_questions']);
    unset($_SESSION['student_total_questions']);
    unset($_SESSION['question_started_at']);
    unset($_SESSION['current_question_id']);
    
    // 4. Redirect to result landing page
    header("Location: result.php?status=" . urlencode($status) . "&name=" . urlencode($studentName) . "&title=" . urlencode($quizTitle) . "&score=" . $score . "&total=" . $totalQuestions);
    exit;

} catch (PDOException $e) {
    // Fail-safe cleanup
    unset($_SESSION['student_attempt_id']);
    unset($_SESSION['student_quiz_id']);
    unset($_SESSION['current_question_id']);
    header("Location: ../index.php");
    exit;
}
