<?php
// teacher/export_csv.php
// Export Quiz Results to CSV for Teachers

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

require_role('teacher');

$teacherId = $_SESSION['user_id'];
$quizId = isset($_GET['quiz_id']) ? (int)$_GET['quiz_id'] : 0;

try {
    // 1. Fetch Quiz and verify ownership
    $stmt = $pdo->prepare("SELECT * FROM quizzes WHERE id = ? AND teacher_id = ? LIMIT 1");
    $stmt->execute([$quizId, $teacherId]);
    $quiz = $stmt->fetch();
    
    if (!$quiz) {
        die("Quiz not found or unauthorized access.");
    }
    
    // 2. Fetch total questions count
    $qStmt = $pdo->prepare("SELECT COUNT(*) FROM questions WHERE quiz_id = ?");
    $qStmt->execute([$quizId]);
    $totalQuestions = $qStmt->fetchColumn();

    // 3. Fetch all attempts
    $attemptsStmt = $pdo->prepare("
        SELECT student_name, section, score, violation_count, status, ip_address, started_at, submitted_at 
        FROM quiz_attempts 
        WHERE quiz_id = ? 
        ORDER BY started_at ASC
    ");
    $attemptsStmt->execute([$quizId]);
    $attempts = $attemptsStmt->fetchAll();

    // 4. Set Headers for CSV Download
    $filename = "results_" . preg_replace('/[^A-Za-z0-9]/', '_', $quiz['title']) . "_" . $quiz['join_code'] . ".csv";
    
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    // Open standard output stream
    $output = fopen('php://output', 'w');
    
    // Write UTF-8 BOM for Excel compatibility
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    // Write CSV Headers
    fputcsv($output, [
        'Student Name',
        'Section',
        'Score',
        'Total Questions',
        'Violations',
        'Status',
        'IP Address',
        'Started At',
        'Submitted At'
    ]);
    
    // Write CSV Rows
    foreach ($attempts as $attempt) {
        fputcsv($output, [
            $attempt['student_name'],
            $attempt['section'],
            $attempt['score'],
            $totalQuestions,
            $attempt['violation_count'],
            $attempt['status'],
            $attempt['ip_address'],
            $attempt['started_at'],
            $attempt['submitted_at'] ? $attempt['submitted_at'] : 'In Progress'
        ]);
    }
    
    fclose($output);
    exit;

} catch (PDOException $e) {
    die("Database error during export. Please try again later.");
}
