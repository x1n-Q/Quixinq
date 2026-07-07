<?php
// api/heartbeat.php
// Monitored check to align client state with server status

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

// 1. Verify student session
if (!isset($_SESSION['student_attempt_id']) || !isset($_SESSION['student_quiz_id'])) {
    json_response('error', 'No active session.', [], 401);
}

$attemptId = $_SESSION['student_attempt_id'];
$quizId = $_SESSION['student_quiz_id'];

try {
    reconcile_attempt_states($pdo, $quizId, $attemptId);

    // 2. Query attempt status
    $stmt = $pdo->prepare("
        SELECT a.status, a.current_question_number, q.question_timer 
        FROM quiz_attempts a 
        JOIN quizzes q ON a.quiz_id = q.id 
        WHERE a.id = ? AND a.quiz_id = ? 
        LIMIT 1
    ");
    $stmt->execute([$attemptId, $quizId]);
    $attempt = $stmt->fetch();
    
    if (!$attempt) {
        json_response('error', 'Attempt details not found.', [], 404);
    }
    
    if ($attempt['status'] !== 'in_progress') {
        json_response('error', 'This attempt session is no longer active.', [], 403);
    }
    
    // 3. Check for timer expiration
    $questions = $_SESSION['student_questions'] ?? [];
    $currentIndex = (int)$attempt['current_question_number'];
    
    $timeExpired = false;
    
    if (isset($questions[$currentIndex - 1])) {
        $activeQuestionId = $questions[$currentIndex - 1];
        
        if (isset($_SESSION['question_started_at']) && isset($_SESSION['current_question_id']) && $_SESSION['current_question_id'] === $activeQuestionId) {
            $elapsed = time() - $_SESSION['question_started_at'];
            if ($elapsed >= (int)$attempt['question_timer']) {
                $timeExpired = true;
            }
        }
    }
    
    json_response('success', 'Heartbeat active.', [
        'time_expired' => $timeExpired
    ]);

} catch (PDOException $e) {
    json_response('error', 'A server error occurred while checking the session.', [], 500);
}
