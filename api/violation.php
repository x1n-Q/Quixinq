<?php
// api/violation.php
// Receives, audits, and handles anti-cheat violations server-side

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

// 1. Verify student session
if (!isset($_SESSION['student_attempt_id']) || !isset($_SESSION['student_quiz_id'])) {
    json_response('error', 'No active quiz session found.', [], 401);
}

$attemptId = $_SESSION['student_attempt_id'];
$quizId = $_SESSION['student_quiz_id'];

$eventType = trim($_POST['event_type'] ?? '');
$details = trim($_POST['details'] ?? '');
$choiceId = isset($_POST['choice_id']) ? (int)$_POST['choice_id'] : null;

if (empty($eventType)) {
    json_response('error', 'Invalid parameters. event_type is required.', [], 400);
}

try {
    reconcile_attempt_states($pdo, $quizId, $attemptId);

    // 2. Fetch Attempt and Quiz rules
    $stmt = $pdo->prepare("
        SELECT a.current_question_number, a.violation_count, a.status, q.violation_limit 
        FROM quiz_attempts a 
        JOIN quizzes q ON a.quiz_id = q.id 
        WHERE a.id = ? AND a.quiz_id = ? 
        LIMIT 1
    ");
    $stmt->execute([$attemptId, $quizId]);
    $attempt = $stmt->fetch();
    
    if (!$attempt || $attempt['status'] !== 'in_progress') {
        json_response('error', 'Quiz session is not active.', [], 403);
    }
    
    $questions = $_SESSION['student_questions'] ?? [];
    $currentIndex = (int)$attempt['current_question_number'];
    $activeQuestionId = isset($questions[$currentIndex - 1]) ? $questions[$currentIndex - 1] : null;

    // 3. Process choice submission (if present) to save student progress
    if ($choiceId && $activeQuestionId) {
        $cStmt = $pdo->prepare("SELECT is_correct FROM choices WHERE id = ? AND question_id = ? LIMIT 1");
        $cStmt->execute([$choiceId, $activeQuestionId]);
        $choice = $cStmt->fetch();
        if ($choice) {
            $isCorrect = (int)$choice['is_correct'];
            $saveStmt = $pdo->prepare("
                INSERT INTO quiz_answers (attempt_id, question_id, choice_id, is_correct) 
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE choice_id = VALUES(choice_id), is_correct = VALUES(is_correct)
            ");
            $saveStmt->execute([$attemptId, $activeQuestionId, $choiceId, $isCorrect]);
        }
    } else if ($activeQuestionId) {
        // If no choice was submitted, record a blank skip for this question to prevent duplicate submissions later
        $saveBlank = $pdo->prepare("
            INSERT IGNORE INTO quiz_answers (attempt_id, question_id, choice_id, is_correct) 
            VALUES (?, ?, NULL, 0)
        ");
        $saveBlank->execute([$attemptId, $activeQuestionId]);
    }

    // 4. Increment violation count
    $newViolationCount = (int)$attempt['violation_count'] + 1;
    $upViolation = $pdo->prepare("UPDATE quiz_attempts SET violation_count = ? WHERE id = ?");
    $upViolation->execute([$newViolationCount, $attemptId]);
    
    // 5. Log violation event
    $logStmt = $pdo->prepare("
        INSERT INTO quiz_logs (attempt_id, question_id, event_type, details) 
        VALUES (?, ?, ?, ?)
    ");
    $logStmt->execute([
        $attemptId,
        $activeQuestionId,
        $eventType,
        $details
    ]);

    // 6. Check limit and return next action
    if ($newViolationCount >= (int)$attempt['violation_limit']) {
        // Limit reached: Submit and flag attempt
        update_attempt_score($pdo, $attemptId);
        
        $lockoutStmt = $pdo->prepare("
            UPDATE quiz_attempts 
            SET status = 'flagged', submitted_at = NOW() 
            WHERE id = ?
        ");
        $lockoutStmt->execute([$attemptId]);
        
        json_response('success', 'Violation logged. Limit reached. Lockout triggered.', [
            'violation_count' => $newViolationCount,
            'action' => 'lockout'
        ]);
    } else {
        // Below limit: Move to next question and reset timer
        $nextIndex = $currentIndex + 1;
        $upProgress = $pdo->prepare("UPDATE quiz_attempts SET current_question_number = ? WHERE id = ?");
        $upProgress->execute([$nextIndex, $attemptId]);
        
        // Reset timer session state for the next question
        unset($_SESSION['question_started_at']);
        unset($_SESSION['current_question_id']);
        
        json_response('success', 'Violation logged. Auto-advancing question.', [
            'violation_count' => $newViolationCount,
            'action' => 'next_question'
        ]);
    }

} catch (PDOException $e) {
    json_response('error', 'A server error occurred while logging the violation.', [], 500);
}
