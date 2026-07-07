<?php
// start_quiz.php
// Initializes the randomized quiz order and forwards the student to the quiz page

require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

// 1. Verify student session exists
if (!isset($_SESSION['student_attempt_id']) || !isset($_SESSION['student_quiz_id'])) {
    header("Location: index.php?error=no_session");
    exit;
}

$attemptId = $_SESSION['student_attempt_id'];
$quizId = $_SESSION['student_quiz_id'];

try {
    reconcile_attempt_states($pdo, $quizId, $attemptId);

    // 2. Fetch attempt status
    $stmt = $pdo->prepare("SELECT * FROM quiz_attempts WHERE id = ? AND quiz_id = ? LIMIT 1");
    $stmt->execute([$attemptId, $quizId]);
    $attempt = $stmt->fetch();
    
    if (!$attempt) {
        header("Location: index.php?error=no_session");
        exit;
    }
    
    if ($attempt['status'] !== 'in_progress') {
        // Let submit.php build the correct result status and score details.
        header("Location: student/submit.php");
        exit;
    }

    // 3. Fetch and randomize questions deterministically
    // We use crc32("quiz_questions_" . $attemptId) as seed
    $qStmt = $pdo->prepare("SELECT id FROM questions WHERE quiz_id = ? ORDER BY id ASC");
    $qStmt->execute([$quizId]);
    $questions = $qStmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (empty($questions)) {
        die("This quiz has no questions. Please notify your teacher.");
    }
    
    $seed = crc32("quiz_questions_" . $attemptId);
    srand($seed);
    shuffle($questions);
    srand(); // reset seed for normal operations
    
    // Store in session
    $_SESSION['student_questions'] = $questions; // Array of randomized question IDs
    $_SESSION['student_total_questions'] = count($questions);
    
    // Redirect to take quiz page
    header("Location: student/take.php");
    exit;

} catch (PDOException $e) {
    header("Location: index.php?error=no_session");
    exit;
}
