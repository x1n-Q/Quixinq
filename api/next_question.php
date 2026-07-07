<?php
// api/next_question.php
// Secure API to fetch only the active question for the student

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

// 1. Verify student session
if (!isset($_SESSION['student_attempt_id']) || !isset($_SESSION['student_quiz_id'])) {
    json_response('error', 'No active quiz session found.', [], 401);
}

$attemptId = $_SESSION['student_attempt_id'];
$quizId = $_SESSION['student_quiz_id'];

try {
    reconcile_attempt_states($pdo, $quizId, $attemptId);

    // 2. Fetch Quiz and Attempt data
    $stmt = $pdo->prepare("
        SELECT q.question_timer, q.violation_limit, a.current_question_number, a.violation_count, a.status 
        FROM quizzes q 
        JOIN quiz_attempts a ON q.id = a.quiz_id 
        WHERE a.id = ? AND q.id = ? 
        LIMIT 1
    ");
    $stmt->execute([$attemptId, $quizId]);
    $attempt = $stmt->fetch();
    
    if (!$attempt) {
        json_response('error', 'Quiz attempt details not found.', [], 404);
    }
    
    if ($attempt['status'] !== 'in_progress') {
        json_response('success', 'Quiz is not in progress.', ['quiz_completed' => true]);
    }

    $questions = $_SESSION['student_questions'] ?? [];
    $totalQuestions = $_SESSION['student_total_questions'] ?? 0;
    
    if (empty($questions) || $totalQuestions == 0) {
        json_response('error', 'No questions initialized for this session.', [], 500);
    }

    $action = $_GET['action'] ?? '';
    $currentIndex = (int)$attempt['current_question_number'];

    if ($action === 'advance') {
        $currentIndex++;
        $upProgress = $pdo->prepare("UPDATE quiz_attempts SET current_question_number = ? WHERE id = ?");
        $upProgress->execute([$currentIndex, $attemptId]);
        
        // Reset timer session state for the next question
        unset($_SESSION['question_started_at']);
        unset($_SESSION['current_question_id']);
    }
    
    // 3. Loop to handle elapsed question timers and skip them if they are expired
    $questionData = null;
    $remainingTime = 0;

    while (true) {
        if ($currentIndex > $totalQuestions) {
            // Student finished all questions
            $upStatus = $pdo->prepare("UPDATE quiz_attempts SET status = 'submitted', submitted_at = NOW() WHERE id = ?");
            $upStatus->execute([$attemptId]);
            json_response('success', 'All questions completed.', ['quiz_completed' => true]);
        }
        
        $activeQuestionId = $questions[$currentIndex - 1];
        
        // Initialize timer for this question on the server if not set
        if (!isset($_SESSION['question_started_at']) || !isset($_SESSION['current_question_id']) || $_SESSION['current_question_id'] !== $activeQuestionId) {
            $_SESSION['question_started_at'] = time();
            $_SESSION['current_question_id'] = $activeQuestionId;
        }
        
        $elapsed = time() - $_SESSION['question_started_at'];
        $remainingTime = (int)$attempt['question_timer'] - $elapsed;
        
        if ($remainingTime > 0) {
            // Found a valid, active question with remaining time
            $qStmt = $pdo->prepare("SELECT id, question_text FROM questions WHERE id = ? LIMIT 1");
            $qStmt->execute([$activeQuestionId]);
            $questionData = $qStmt->fetch();
            break;
        } else {
            // Time expired on this question: Save a blank/skipped answer
            $saveBlank = $pdo->prepare("
                INSERT IGNORE INTO quiz_answers (attempt_id, question_id, choice_id, is_correct) 
                VALUES (?, ?, NULL, 0)
            ");
            $saveBlank->execute([$attemptId, $activeQuestionId]);
            
            // Advance question number index
            $currentIndex++;
            $upProgress = $pdo->prepare("UPDATE quiz_attempts SET current_question_number = ? WHERE id = ?");
            $upProgress->execute([$currentIndex, $attemptId]);
            
            // Log timeout violation / auto-skip event
            $logStmt = $pdo->prepare("
                INSERT INTO quiz_logs (attempt_id, question_id, event_type, details) 
                VALUES (?, ?, 'timeout_skip', 'Question skipped: Timer expired server-side.')
            ");
            $logStmt->execute([$attemptId, $activeQuestionId]);
            
            // Clear starting time to trigger initialization for next question
            unset($_SESSION['question_started_at']);
            unset($_SESSION['current_question_id']);
        }
    }

    if (!$questionData) {
        json_response('error', 'Question content could not be retrieved.', [], 404);
    }

    // 4. Fetch choices and randomize them consistently
    $cStmt = $pdo->prepare("SELECT id, choice_text FROM choices WHERE question_id = ?");
    $cStmt->execute([$questionData['id']]);
    $choices = $cStmt->fetchAll();
    
    // Deterministic seed based on student attempt and question ID
    $seed = crc32("choice_questions_" . $attemptId . "_" . $questionData['id']);
    srand($seed);
    shuffle($choices);
    srand(); // reset seed

    // Respond with clean data
    json_response('success', 'Question fetched.', [
        'quiz_completed' => false,
        'current_question_number' => $currentIndex,
        'total_questions' => $totalQuestions,
        'violation_count' => (int)$attempt['violation_count'],
        'timer_seconds' => $remainingTime,
        'question' => [
            'id' => (int)$questionData['id'],
            'question_text' => $questionData['question_text'],
            'choices' => $choices
        ]
    ]);

} catch (PDOException $e) {
    json_response('error', 'A server error occurred while loading the question.', [], 500);
}
