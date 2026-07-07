<?php
// api/save_answer.php
// Saves the student's selected answer, enforcing timer and uniqueness constraints

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

// 1. Verify student session
if (!isset($_SESSION['student_attempt_id']) || !isset($_SESSION['student_quiz_id'])) {
    json_response('error', 'No active quiz session found.', [], 401);
}

$attemptId = $_SESSION['student_attempt_id'];
$quizId = $_SESSION['student_quiz_id'];
$choiceId = isset($_POST['choice_id']) ? (int)$_POST['choice_id'] : null;

if (!$choiceId) {
    json_response('error', 'Invalid parameters. choice_id is required.', [], 400);
}

try {
    reconcile_attempt_states($pdo, $quizId, $attemptId);

    // 2. Fetch Attempt and Quiz rules
    $stmt = $pdo->prepare("
        SELECT a.current_question_number, a.status, q.question_timer 
        FROM quiz_attempts a 
        JOIN quizzes q ON a.quiz_id = q.id 
        WHERE a.id = ? AND a.quiz_id = ? 
        LIMIT 1
    ");
    $stmt->execute([$attemptId, $quizId]);
    $attempt = $stmt->fetch();
    
    if (!$attempt || $attempt['status'] !== 'in_progress') {
        json_response('error', 'Quiz session is not active or has already been submitted.', [], 403);
    }
    
    // 3. Verify server-side timer
    $questions = $_SESSION['student_questions'] ?? [];
    $currentIndex = (int)$attempt['current_question_number'];
    
    if (!isset($questions[$currentIndex - 1])) {
        json_response('error', 'Invalid question index.', [], 400);
    }
    
    $activeQuestionId = $questions[$currentIndex - 1];
    
    if (!isset($_SESSION['question_started_at'], $_SESSION['current_question_id']) || $_SESSION['current_question_id'] !== $activeQuestionId) {
        json_response('error', 'Timer not initialized for this question.', [], 400);
    }
    
    $elapsed = time() - $_SESSION['question_started_at'];
    // Allow a 2-second buffer for network transmission latency
    if ($elapsed > ($attempt['question_timer'] + 2)) {
        json_response('error', 'Time has expired for this question.', [], 400);
    }
    
    // 4. Validate that the choice belongs to this question and check if it is correct
    $cStmt = $pdo->prepare("SELECT is_correct FROM choices WHERE id = ? AND question_id = ? LIMIT 1");
    $cStmt->execute([$choiceId, $activeQuestionId]);
    $choice = $cStmt->fetch();
    
    if (!$choice) {
        json_response('error', 'The selected choice is invalid for the active question.', [], 400);
    }
    
    $isCorrect = (int)$choice['is_correct'];
    
    // 5. Save/Update answer in database
    $saveStmt = $pdo->prepare("
        INSERT INTO quiz_answers (attempt_id, question_id, choice_id, is_correct) 
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE choice_id = VALUES(choice_id), is_correct = VALUES(is_correct)
    ");
    $saveStmt->execute([
        $attemptId,
        $activeQuestionId,
        $choiceId,
        $isCorrect
    ]);
    
    json_response('success', 'Answer saved successfully.');

} catch (PDOException $e) {
    json_response('error', 'A server error occurred while saving the answer.', [], 500);
}
