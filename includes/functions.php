<?php
// includes/functions.php
// Utility helper functions for QuiXinq

/**
 * Escapes output to prevent Cross-Site Scripting (XSS)
 */
function escape($string) {
    if ($string === null) {
        return '';
    }
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

/**
 * Retrieves the student's real IP address, checking proxy headers if present
 */
function get_client_ip() {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $ip = $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        // HTTP_X_FORWARDED_FOR can be a comma-separated list of IPs
        $ipList = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = trim($ipList[0]);
    }
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

/**
 * Normalizes typed student names for duplicate-attempt checks.
 */
function normalize_student_identity($value) {
    $normalized = strtolower(trim((string) $value));
    return preg_replace('/[^a-z0-9]+/', '', $normalized);
}

/**
 * Sends a standard JSON API response and exits
 */
function json_response($status, $message, $data = [], $http_code = 200) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code($http_code);
    echo json_encode([
        'status'  => $status,  // 'success' or 'error'
        'message' => $message,
        'data'    => $data
    ]);
    exit;
}

/**
 * Generates a unique 8-digit numeric join code for a quiz
 */
function generate_join_code($pdo) {
    $attempts = 0;
    while ($attempts < 100) {
        // Generate a random 8-digit number
        $code = str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
        
        // Verify it doesn't already exist
        $stmt = $pdo->prepare("SELECT id FROM quizzes WHERE join_code = ?");
        $stmt->execute([$code]);
        if ($stmt->fetch() === false) {
            return $code;
        }
        $attempts++;
    }
    // Fallback if random clashes happen
    return str_pad((string)time(), 8, '0', STR_PAD_LEFT);
}

/**
 * Dynamically tallies and updates the student's score in the quiz_attempts table
 */
function update_attempt_score($pdo, $attempt_id) {
    // Count correct answers for this attempt
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as correct_count 
        FROM quiz_answers 
        WHERE attempt_id = ? AND is_correct = 1
    ");
    $stmt->execute([$attempt_id]);
    $result = $stmt->fetch();
    $score = $result['correct_count'] ?? 0;
    
    // Update score in attempt
    $updateStmt = $pdo->prepare("
        UPDATE quiz_attempts 
        SET score = ? 
        WHERE id = ?
    ");
    $updateStmt->execute([$score, $attempt_id]);
    
    return $score;
}

/**
 * Reconciles stale or already-finished attempts using only persisted database state.
 * This keeps abandoned sessions from remaining "in_progress" indefinitely.
 */
function reconcile_attempt_states($pdo, $quizId = null, $attemptId = null) {
    $filters = '';
    $params = [];

    if ($quizId !== null) {
        $filters .= ' AND a.quiz_id = ?';
        $params[] = (int) $quizId;
    }

    if ($attemptId !== null) {
        $filters .= ' AND a.id = ?';
        $params[] = (int) $attemptId;
    }

    $submittedSql = "
        UPDATE quiz_attempts a
        JOIN quizzes q ON q.id = a.quiz_id
        JOIN (
            SELECT quiz_id, COUNT(*) AS total_questions
            FROM questions
            GROUP BY quiz_id
        ) qc ON qc.quiz_id = a.quiz_id
        LEFT JOIN (
            SELECT
                attempt_id,
                COUNT(*) AS answers_saved,
                SUM(CASE WHEN is_correct = 1 THEN 1 ELSE 0 END) AS correct_answers
            FROM quiz_answers
            GROUP BY attempt_id
        ) qa ON qa.attempt_id = a.id
        SET a.status = 'submitted',
            a.submitted_at = COALESCE(a.submitted_at, NOW()),
            a.score = COALESCE(qa.correct_answers, 0)
        WHERE a.status = 'in_progress'
          AND (
              a.current_question_number > qc.total_questions
              OR COALESCE(qa.answers_saved, 0) >= qc.total_questions
          )" . $filters;

    $submittedStmt = $pdo->prepare($submittedSql);
    $submittedStmt->execute($params);

    $expiredSql = "
        UPDATE quiz_attempts a
        JOIN quizzes q ON q.id = a.quiz_id
        JOIN (
            SELECT quiz_id, COUNT(*) AS total_questions
            FROM questions
            GROUP BY quiz_id
        ) qc ON qc.quiz_id = a.quiz_id
        SET a.status = 'expired',
            a.submitted_at = COALESCE(a.submitted_at, NOW())
        WHERE a.status = 'in_progress'
          AND (
              (q.end_time IS NOT NULL AND NOW() > q.end_time)
              OR TIMESTAMPDIFF(SECOND, a.started_at, NOW()) > GREATEST((qc.total_questions * q.question_timer) + 900, 1800)
          )" . $filters;

    $expiredStmt = $pdo->prepare($expiredSql);
    $expiredStmt->execute($params);

    return [
        'submitted' => (int) $submittedStmt->rowCount(),
        'expired' => (int) $expiredStmt->rowCount()
    ];
}

/**
 * Format timestamp to a standard readable format
 */
function format_datetime($timestamp) {
    if (!$timestamp) return 'N/A';
    return date('Y-m-d h:i A', strtotime($timestamp));
}
