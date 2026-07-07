<?php
// admin/users.php
// Admin Teacher Account Manager

require_once '../includes/db.php';
require_once '../includes/auth.php';
require_once '../includes/functions.php';

// Require Admin Role
require_role('admin');
if ($_SESSION['user_role'] !== 'admin') {
    die("Unauthorized access. Admin privileges required.");
}

$adminName = $_SESSION['user_name'];
$message = '';
$error = '';

// Handle actions (Add Teacher, Delete Teacher)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_request();
    
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        
        if (empty($name) || empty($email) || empty($password)) {
            $error = "Please fill in all fields.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Please enter a valid email address.";
        } else {
            try {
                // Check if email already exists
                $chk = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                $chk->execute([$email]);
                if ($chk->fetch()) {
                    $error = "Email address already registered.";
                } else {
                    // Insert new teacher
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $ins = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'teacher')");
                    $ins->execute([$name, $email, $hash]);
                    $message = "Teacher account created successfully.";
                }
            } catch (PDOException $e) {
                $error = "Failed to create account.";
            }
        }
    } elseif ($action === 'delete') {
        $teacherId = isset($_POST['user_id']) ? (int)$_POST['user_id'] : 0;
        
        // Cannot delete yourself
        if ($teacherId === (int)$_SESSION['user_id']) {
            $error = "You cannot delete your own admin account.";
        } elseif ($teacherId > 0) {
            try {
                $del = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'teacher'");
                $del->execute([$teacherId]);
                $message = "Teacher account deleted successfully.";
            } catch (PDOException $e) {
                $error = "Failed to delete teacher account.";
            }
        }
    }
}

// Fetch all teachers
try {
    $stmt = $pdo->prepare("
        SELECT u.*, 
               (SELECT COUNT(*) FROM quizzes WHERE teacher_id = u.id) as total_quizzes
        FROM users u 
        WHERE u.role = 'teacher' 
        ORDER BY u.created_at DESC
    ");
    $stmt->execute();
    $teachers = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Failed to load teachers.";
    $teachers = [];
}

$csrfToken = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QuiXinq - Admin Teacher Manager</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
    <div class="dashboard-container">
        <!-- Admin Sidebar Navigation -->
        <aside class="sidebar">
            <div class="sidebar-brand" style="background: linear-gradient(to right, var(--color-danger), var(--color-warning)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">QuiXinq Admin</div>
            <nav class="sidebar-nav">
                <a href="users.php" class="nav-link active">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                        <circle cx="9" cy="7" r="4"></circle>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                    </svg>
                    Manage Teachers
                </a>
                <a href="quizzes.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <path d="M9 11l3 3L22 4"></path>
                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                    </svg>
                    All Quizzes
                </a>
                <a href="attempts.php" class="nav-link">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="margin-right: 0.5rem; vertical-align: middle;">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                        <line x1="16" y1="2" x2="16" y2="6"></line>
                        <line x1="8" y1="2" x2="8" y2="6"></line>
                        <line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                    All Attempts
                </a>
            </nav>
            <div class="sidebar-footer">
                <div style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.75rem;">
                    Logged in as <strong><?php echo escape($adminName); ?></strong>
                </div>
                <a href="../logout.php" class="btn btn-secondary btn-sm" style="width: 100%;">Logout</a>
            </div>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <header class="dashboard-header">
                <div>
                    <h1 class="dashboard-title">Teacher Accounts Manager</h1>
                    <p style="color: var(--text-muted); font-size: 0.9rem;">Provision and manage access privileges for faculty.</p>
                </div>
                <div class="user-badge" style="border-color: var(--color-danger); color: var(--color-danger);">System Admin</div>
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
                <!-- Add Teacher Form Card -->
                <div class="card">
                    <h2 class="card-title" style="margin-bottom: 1.5rem;">Create Faculty Account</h2>
                    <form action="users.php" method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                        <input type="hidden" name="action" value="add">

                        <div class="form-group">
                            <label for="name" class="form-label">Full Name</label>
                            <input type="text" id="name" name="name" class="form-input" placeholder="e.g. Dr. John Doe" required autocomplete="name">
                        </div>

                        <div class="form-group">
                            <label for="email" class="form-label">Email Address</label>
                            <input type="email" id="email" name="email" class="form-input" placeholder="e.g. john.doe@school.edu" required autocomplete="email">
                        </div>

                        <div class="form-group">
                            <label for="password" class="form-label">Access Password</label>
                            <input type="password" id="password" name="password" class="form-input" placeholder="••••••••" required autocomplete="new-password">
                        </div>

                        <button type="submit" class="btn btn-primary" style="margin-top: 1rem;">Register Teacher</button>
                    </form>
                </div>

                <!-- Teacher Account Listing -->
                <div class="card">
                    <h2 class="card-title" style="margin-bottom: 1.25rem;">Active Teacher Accounts (<?php echo count($teachers); ?>)</h2>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Quizzes</th>
                                    <th>Created At</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($teachers)): ?>
                                    <tr>
                                        <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                                            No teacher accounts registered.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($teachers as $teacher): ?>
                                        <tr>
                                            <td><strong><?php echo escape($teacher['name']); ?></strong></td>
                                            <td style="font-size: 0.85rem;"><?php echo escape($teacher['email']); ?></td>
                                            <td>
                                                <span class="badge badge-info"><?php echo $teacher['total_quizzes']; ?> Quizzes</span>
                                            </td>
                                            <td style="font-size: 0.8rem; color: var(--text-muted);">
                                                <?php echo date('Y-m-d', strtotime($teacher['created_at'])); ?>
                                            </td>
                                            <td>
                                                <form action="users.php" method="POST" onsubmit="return confirm('Are you sure you want to delete this teacher account? All associated quizzes and scores will be permanently deleted.');">
                                                    <input type="hidden" name="csrf_token" value="<?php echo $csrfToken; ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="user_id" value="<?php echo $teacher['id']; ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm" style="padding: 0.25rem 0.5rem; font-size: 0.75rem;">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
