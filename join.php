<?php
// join.php
// Student Join validation and Registration

require_once 'includes/db.php';
require_once 'includes/auth.php';
require_once 'includes/functions.php';

$code = trim($_GET['code'] ?? '');

// 1. Sanity check: code must be 8 digits
if (!preg_match('/^\d{8}$/', $code)) {
    header("Location: index.php?error=invalid_code");
    exit;
}

try {
    // 2. Fetch Quiz settings
    $stmt = $pdo->prepare("SELECT * FROM quizzes WHERE join_code = ? LIMIT 1");
    $stmt->execute([$code]);
    $quiz = $stmt->fetch();
    
    if (!$quiz || !$quiz['is_active']) {
        header("Location: index.php?error=invalid_code");
        exit;
    }

    reconcile_attempt_states($pdo, (int) $quiz['id']);
    
    // 3. Enforce scheduling checks
    $now = date('Y-m-d H:i:s');
    
    // Check start time
    if ($quiz['start_time'] && $now < $quiz['start_time']) {
        header("Location: index.php?error=not_started");
        exit;
    }
    
    // Check end time (expiration)
    if ($quiz['end_time'] && $now > $quiz['end_time']) {
        header("Location: index.php?error=expired");
        exit;
    }
    
    // Check late join rules: if allow_late_join is No, student cannot join if current time is past start_time
    // We add a 2-minute buffer for student timezone synchronization
    if (!$quiz['allow_late_join'] && $quiz['start_time']) {
        $startTimeBuffered = date('Y-m-d H:i:s', strtotime($quiz['start_time']) + 120);
        if ($now > $startTimeBuffered) {
            header("Location: index.php?error=late_join_denied");
            exit;
        }
    }
    
    // Calculate dynamic slots
    $countStmt = $pdo->prepare("SELECT COUNT(*) as taken FROM quiz_attempts WHERE quiz_id = ?");
    $countStmt->execute([$quiz['id']]);
    $attemptsCount = $countStmt->fetch()['taken'] ?? 0;
    
    $remainingSlots = 0;
    $hasCapacityLimit = ($quiz['max_students'] > 0);
    if ($hasCapacityLimit) {
        $remainingSlots = $quiz['max_students'] - $attemptsCount;
    }

} catch (PDOException $e) {
    header("Location: index.php?error=no_session");
    exit;
}

$error = '';
$studentName = '';
$section = '';

// 4. Handle POST: Form Submission (Name, Section, Fingerprint)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $studentName = trim($_POST['student_name'] ?? '');
    $section = trim($_POST['section'] ?? '');
    $fingerprint = trim($_POST['fingerprint'] ?? '');
    $ip = get_client_ip();
    $ua = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';

    if (empty($studentName) || empty($section)) {
        $error = "Please fill in all fields.";
    } else {
        try {
            // Check for duplicate attempt using normalized names, even if section text changes.
            $normalizedStudentName = normalize_student_identity($studentName);
            $dupStmt = $pdo->prepare("
                SELECT *
                FROM quiz_attempts
                WHERE quiz_id = ?
                ORDER BY
                    CASE status
                        WHEN 'submitted' THEN 1
                        WHEN 'flagged' THEN 2
                        WHEN 'in_progress' THEN 3
                        WHEN 'expired' THEN 4
                        ELSE 5
                    END,
                    started_at ASC
            ");
            $dupStmt->execute([$quiz['id']]);
            $existingAttempt = null;

            while ($candidateAttempt = $dupStmt->fetch()) {
                if (normalize_student_identity($candidateAttempt['student_name']) === $normalizedStudentName) {
                    $existingAttempt = $candidateAttempt;
                    break;
                }
            }
            
            if ($existingAttempt) {
                // Duplicate found. Can we resume?
                if ($quiz['allow_resume'] && $existingAttempt['status'] === 'in_progress') {
                    $sameLiveSession = isset($_SESSION['student_attempt_id']) && (int)$_SESSION['student_attempt_id'] === (int)$existingAttempt['id'];
                    $sameFingerprint = !empty($fingerprint) && hash_equals((string)$existingAttempt['fingerprint'], $fingerprint);
                    $sameIp = hash_equals((string)$existingAttempt['ip_address'], $ip);
                    $sameUserAgent = hash_equals((string)$existingAttempt['user_agent'], $ua);

                    // Resume only the original in-progress browser session so the per-question timer cannot be reset.
                    if (!$sameLiveSession || !$sameFingerprint || !$sameIp || !$sameUserAgent) {
                        header("Location: index.php?error=duplicate");
                        exit;
                    }

                    // Start student session and redirect to take
                    $_SESSION['student_attempt_id'] = $existingAttempt['id'];
                    $_SESSION['student_quiz_id'] = $quiz['id'];
                    $_SESSION['student_name'] = $existingAttempt['student_name'];
                    $_SESSION['student_section'] = $existingAttempt['section'];
                    
                    header("Location: start_quiz.php");
                    exit;
                } else {
                    // Attempt not in progress or resume disabled
                    header("Location: index.php?error=duplicate");
                    exit;
                }
            } else {
                // New attempt, check capacity first
                if ($hasCapacityLimit && $remainingSlots <= 0) {
                    header("Location: index.php?error=no_slots");
                    exit;
                }
                
                $pdo->beginTransaction();

                $lockStmt = $pdo->prepare("SELECT max_students FROM quizzes WHERE id = ? FOR UPDATE");
                $lockStmt->execute([$quiz['id']]);
                $lockedQuiz = $lockStmt->fetch();

                if (!$lockedQuiz) {
                    throw new PDOException('Quiz not found while locking capacity.');
                }

                if ((int)$lockedQuiz['max_students'] > 0) {
                    $slotStmt = $pdo->prepare("SELECT COUNT(*) FROM quiz_attempts WHERE quiz_id = ?");
                    $slotStmt->execute([$quiz['id']]);
                    $liveAttemptsCount = (int)$slotStmt->fetchColumn();

                    if ($liveAttemptsCount >= (int)$lockedQuiz['max_students']) {
                        $pdo->rollBack();
                        header("Location: index.php?error=no_slots");
                        exit;
                    }
                }

                // Create attempt
                $insertStmt = $pdo->prepare("
                    INSERT INTO quiz_attempts (quiz_id, student_name, section, join_code, fingerprint, ip_address, user_agent, score, violation_count, current_question_number, status, started_at) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 1, 'in_progress', NOW())
                ");
                $insertStmt->execute([
                    $quiz['id'],
                    $studentName,
                    $section,
                    $quiz['join_code'],
                    $fingerprint,
                    $ip,
                    $ua
                ]);
                $attemptId = $pdo->lastInsertId();
                $pdo->commit();
                
                // Start student session
                $_SESSION['student_attempt_id'] = $attemptId;
                $_SESSION['student_quiz_id'] = $quiz['id'];
                $_SESSION['student_name'] = $studentName;
                $_SESSION['student_section'] = $section;
                
                header("Location: start_quiz.php");
                exit;
            }
            
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Failed to start quiz session. Please contact your teacher.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - Register Attempt</title>
    <link rel="stylesheet" href="assets/style.css">
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Compute simple browser fingerprint
            function generateFingerprint() {
                var parts = [
                    navigator.userAgent,
                    screen.width + 'x' + screen.height,
                    screen.colorDepth,
                    new Date().getTimezoneOffset(),
                    navigator.language || navigator.userLanguage,
                    navigator.cookieEnabled
                ];
                return btoa(parts.join('||'));
            }
            var fingerprintInput = document.getElementById('fingerprint-input');
            if (fingerprintInput) {
                fingerprintInput.value = generateFingerprint();
            }
        });
    </script>
</head>
<body>
    <div class="auth-wrapper">
        <div class="auth-card">
            <div class="auth-header">
                <h1 class="brand-title">QuiXinq</h1>
                <p class="brand-subtitle">Registration: <?php echo escape($quiz['title']); ?></p>
            </div>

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

            <div class="alert alert-success" style="flex-direction: column; align-items: flex-start; gap: 0.25rem;">
                <div style="font-weight: 600; font-size: 0.85rem; text-transform: uppercase; letter-spacing: 0.05em; color: var(--color-success);">Quiz Details</div>
                <div style="font-size: 0.9rem; margin-top: 0.25rem;">
                    <strong>Timer:</strong> <?php echo escape($quiz['question_timer']); ?> seconds per question<br>
                    <strong>Violation Limit:</strong> Max <?php echo escape($quiz['violation_limit']); ?> events<br>
                    <?php if ($hasCapacityLimit): ?>
                        <strong>Remaining Slots:</strong> <?php echo escape($remainingSlots); ?> of <?php echo escape($quiz['max_students']); ?>
                    <?php else: ?>
                        <strong>Remaining Slots:</strong> Unlimited
                    <?php endif; ?>
                </div>
            </div>

            <!-- Student Form -->
            <form action="join.php?code=<?php echo urlencode($code); ?>" method="POST">
                <input type="hidden" id="fingerprint-input" name="fingerprint" value="">
                
                <div class="form-group">
                    <label for="student_name" class="form-label">Full Name</label>
                    <input 
                        type="text" 
                        id="student_name" 
                        name="student_name" 
                        class="form-input" 
                        value="<?php echo escape($studentName); ?>" 
                        placeholder="Enter your first and last name" 
                        required 
                        autocomplete="off"
                        autofocus
                    >
                </div>
                
                <div class="form-group">
                    <label for="section" class="form-label">Section / Class</label>
                    <input 
                        type="text" 
                        id="section" 
                        name="section" 
                        class="form-input" 
                        value="<?php echo escape($section); ?>" 
                        placeholder="e.g. 7-Emerald, Grade 7-B" 
                        required 
                        autocomplete="off"
                    >
                </div>
                
                <button type="submit" class="btn btn-primary">Start Exam Session</button>
            </form>

            <div style="margin-top: 1.5rem; text-align: center;">
                <a href="index.php" style="font-size: 0.85rem; color: var(--text-muted); display: inline-flex; align-items: center; gap: 0.25rem;">
                    <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <line x1="19" y1="12" x2="5" y2="12"></line>
                        <polyline points="12 19 5 12 12 5"></polyline>
                    </svg>
                    Cancel and Return
                </a>
            </div>
        </div>
    </div>
</body>
</html>
