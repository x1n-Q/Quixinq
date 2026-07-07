<?php
// teacher/questions.php
// Question Manager for Teachers

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

require_role('teacher');

$teacherId = $_SESSION['user_id'];
$teacherName = $_SESSION['user_name'];
$quizId = isset($_GET['quiz_id']) ? (int)$_GET['quiz_id'] : 0;
$error = '';
$message = '';

try {
    // 1. Fetch Quiz and verify ownership
    $stmt = $pdo->prepare("SELECT * FROM quizzes WHERE id = ? AND teacher_id = ? LIMIT 1");
    $stmt->execute([$quizId, $teacherId]);
    $quiz = $stmt->fetch();
    
    if (!$quiz) {
        die("Quiz not found or unauthorized access.");
    }
} catch (PDOException $e) {
    die("Database error. Please try again later.");
}

// 2. Handle Actions (Add, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();
    
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        $questionText = trim($_POST['question_text'] ?? '');
        $choicesInput = [
            trim($_POST['choice_1'] ?? ''),
            trim($_POST['choice_2'] ?? ''),
            trim($_POST['choice_3'] ?? ''),
            trim($_POST['choice_4'] ?? '')
        ];
        $correctIndex = isset($_POST['correct_index']) ? (int)$_POST['correct_index'] : 0; // 0-based
        
        // Validate inputs
        $choicesEmpty = false;
        foreach ($choicesInput as $c) {
            if (empty($c)) {
                $choicesEmpty = true;
                break;
            }
        }
        
        if (empty($questionText)) {
            $error = "Question text is required.";
        } elseif ($choicesEmpty) {
            $error = "All 4 choices must be filled.";
        } elseif ($correctIndex < 0 || $correctIndex > 3) {
            $error = "Please select the correct answer option.";
        } else {
            try {
                // Begin Transaction to ensure integrity
                $pdo->beginTransaction();
                
                // Insert Question
                $qStmt = $pdo->prepare("INSERT INTO questions (quiz_id, question_text) VALUES (?, ?)");
                $qStmt->execute([$quizId, $questionText]);
                $questionId = $pdo->lastInsertId();
                
                // Insert Choices
                $cStmt = $pdo->prepare("INSERT INTO choices (question_id, choice_text, is_correct) VALUES (?, ?, ?)");
                foreach ($choicesInput as $idx => $choiceText) {
                    $isCorrect = ($idx === $correctIndex) ? 1 : 0;
                    $cStmt->execute([$questionId, $choiceText, $isCorrect]);
                }
                
                $pdo->commit();
                $message = "Question added successfully.";
            } catch (PDOException $e) {
                $pdo->rollBack();
                $error = "Failed to add question.";
            }
        }
    } elseif ($action === 'delete') {
        $questionId = isset($_POST['question_id']) ? (int)$_POST['question_id'] : 0;
        if ($questionId > 0) {
            try {
                // Double check if question belongs to this quiz
                $chk = $pdo->prepare("SELECT id FROM questions WHERE id = ? AND quiz_id = ?");
                $chk->execute([$questionId, $quizId]);
                if ($chk->fetch()) {
                    $del = $pdo->prepare("DELETE FROM questions WHERE id = ?");
                    $del->execute([$questionId]);
                    $message = "Question deleted successfully.";
                } else {
                    $error = "Question not found or unauthorized delete.";
                }
            } catch (PDOException $e) {
                $error = "Failed to delete question.";
            }
        }
    }
}

// 3. Fetch all current questions for this quiz
try {
    $qListStmt = $pdo->prepare("SELECT * FROM questions WHERE quiz_id = ? ORDER BY id ASC");
    $qListStmt->execute([$quizId]);
    $questions = $qListStmt->fetchAll();
    
    // Fetch choices for all these questions
    $questionsWithChoices = [];
    foreach ($questions as $q) {
        $cListStmt = $pdo->prepare("SELECT * FROM choices WHERE question_id = ? ORDER BY id ASC");
        $cListStmt->execute([$q['id']]);
        $q['choices'] = $cListStmt->fetchAll();
        $questionsWithChoices[] = $q;
    }
} catch (PDOException $e) {
    $error = "Failed to load questions.";
    $questionsWithChoices = [];
}

$csrfToken = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - Manage Questions</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar Navigation -->
        <aside class="sidebar">
            <div class="sidebar-brand">QuiXinq</div>
            <nav class="sidebar-nav">
                <a href="dashboard.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <rect x="3" y="3" width="7" height="9"></rect>
                        <rect x="14" y="3" width="7" height="5"></rect>
                        <rect x="14" y="12" width="7" height="9"></rect>
                        <rect x="3" y="16" width="7" height="5"></rect>
                    </svg>
                    Dashboard
                </a>
                <a href="quizzes.php" class="nav-link active">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <path d="M9 11l3 3L22 4"></path>
                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                    </svg>
                    My Quizzes
                </a>
                <a href="create_quiz.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    Create Quiz
                </a>
            </nav>
            <div class="sidebar-footer">
                <div style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.75rem;">
                    Logged in as <strong><?php echo escape($teacherName); ?></strong>
                </div>
                <a href="../logout.php" class="btn btn-secondary btn-sm" style="width: 100%;">Logout</a>
            </div>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <header class="dashboard-header">
                <div>
                    <h1 class="dashboard-title">Manage Questions</h1>
                    <p style="color: var(--text-muted); font-size: 0.9rem;">
                        Quiz: <strong><?php echo escape($quiz['title']); ?></strong> | Code: <strong style="color: var(--color-secondary);"><?php echo escape($quiz['join_code']); ?></strong>
                    </p>
                </div>
                <a href="quizzes.php" class="btn btn-secondary" style="width: auto;">Back to Quizzes</a>
            </header>

            <?php if (!empty($message)): ?>
                <div class="alert alert-success">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <polyline points="20 6 9 17 4 12"></polyline>
                    </svg>
                    <span><?php echo escape($message); ?></span>
                </div>
            <?php endif; ?>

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

            <div class="grid-2">
                <!-- Add Question Form Card -->
                <div class="card">
                    <h2 class="card-title" style="margin-bottom: 1.5rem;">Add Question</h2>
                    <form action="questions.php?quiz_id=<?php echo $quizId; ?>" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                        <input type="hidden" name="action" value="add">

                        <div class="form-group">
                            <label for="question_text" class="form-label">Question Text</label>
                            <textarea id="question_text" name="question_text" class="form-input" rows="3" placeholder="Enter question..." required></textarea>
                        </div>

                        <div style="margin-top: 1rem; border-top: 1px solid var(--border-color); padding-top: 1rem;">
                            <label class="form-label" style="font-weight: 600;">Answer Choices & Correct Option</label>
                            
                            <div class="form-group" style="display: flex; gap: 1rem; align-items: center;">
                                <input type="radio" name="correct_index" value="0" style="width: 1.1rem; height: 1.1rem; accent-color: var(--color-success);" required>
                                <input type="text" name="choice_1" class="form-input" placeholder="Option A" required>
                            </div>
                            
                            <div class="form-group" style="display: flex; gap: 1rem; align-items: center;">
                                <input type="radio" name="correct_index" value="1" style="width: 1.1rem; height: 1.1rem; accent-color: var(--color-success);">
                                <input type="text" name="choice_2" class="form-input" placeholder="Option B" required>
                            </div>

                            <div class="form-group" style="display: flex; gap: 1rem; align-items: center;">
                                <input type="radio" name="correct_index" value="2" style="width: 1.1rem; height: 1.1rem; accent-color: var(--color-success);">
                                <input type="text" name="choice_3" class="form-input" placeholder="Option C" required>
                            </div>

                            <div class="form-group" style="display: flex; gap: 1rem; align-items: center;">
                                <input type="radio" name="correct_index" value="3" style="width: 1.1rem; height: 1.1rem; accent-color: var(--color-success);">
                                <input type="text" name="choice_4" class="form-input" placeholder="Option D" required>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary" style="margin-top: 1rem;">Save Question</button>
                    </form>
                </div>

                <!-- Questions List Card -->
                <div class="card" style="display: flex; flex-direction: column;">
                    <h2 class="card-title" style="margin-bottom: 1rem;">Questions List (<?php echo count($questionsWithChoices); ?>)</h2>
                    
                    <div style="flex-grow: 1; overflow-y: auto; max-height: 550px; padding-right: 0.5rem;">
                        <?php if (empty($questionsWithChoices)): ?>
                            <p style="color: var(--text-muted); text-align: center; margin-top: 3rem;">No questions added yet. Use the form to add some!</p>
                        <?php else: ?>
                            <?php foreach ($questionsWithChoices as $idx => $q): ?>
                                <div style="background-color: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 0.5rem; padding: 1.25rem; margin-bottom: 1rem; position: relative;">
                                    <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 0.75rem; padding-right: 2rem;">
                                        <h4 style="font-size: 1rem; font-weight: 600; line-height: 1.4; color: var(--text-main);">
                                            <?php echo ($idx + 1) . ". " . escape($q['question_text']); ?>
                                        </h4>
                                        <form action="questions.php?quiz_id=<?php echo $quizId; ?>" method="POST" style="position: absolute; top: 1.25rem; right: 1.25rem;" onsubmit="return confirm('Are you sure you want to delete this question?');">
                                            <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="question_id" value="<?php echo $q['id']; ?>">
                                            <button type="submit" style="background: none; border: none; color: var(--color-danger); cursor: pointer; padding: 0.25rem;">
                                                <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <polyline points="3 6 5 6 21 6"></polyline>
                                                    <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                                </svg>
                                            </button>
                                        </form>
                                    </div>
                                    
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem; font-size: 0.85rem; color: var(--text-muted);">
                                        <?php 
                                            $letters = ['A', 'B', 'C', 'D'];
                                            foreach ($q['choices'] as $cIdx => $choice): 
                                                $isCorrect = (bool)$choice['is_correct'];
                                                $style = $isCorrect ? 'color: var(--color-success); font-weight:600;' : '';
                                        ?>
                                            <div style="<?php echo $style; ?>">
                                                <strong><?php echo $letters[$cIdx]; ?>.</strong> <?php echo escape($choice['choice_text']); ?> 
                                                <?php if ($isCorrect): ?>✓<?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
