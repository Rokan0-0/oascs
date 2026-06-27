<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Student Change Password Page
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

// Verify session is active
if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
    header('Location: /auth/login.php');
    exit();
}

$user_id = $_SESSION['user_id'];
$role = $_SESSION['role'];

// Only students are forced to change password via this portal
if ($role !== 'student') {
    header('Location: /index.php');
    exit();
}

$error_message = '';
$success_message = '';
$show_force_message = false;

// Password change is voluntary; no force check required

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!verify_csrf_token($csrf_token)) {
        $error_message = 'Security validation failed. Please try again.';
    } else {
        $current_password = $_POST['current_password'] ?? '';
        $new_password = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
            $error_message = 'All fields are required.';
        } elseif (strlen($new_password) < 8) {
            $error_message = 'New password must be at least 8 characters long.';
        } elseif ($new_password !== $confirm_password) {
            $error_message = 'New password and confirm password do not match.';
        } else {
            try {
                // Fetch the current password hash from DB
                $user_stmt = $pdo->prepare("SELECT password_hash FROM users WHERE user_id = ?");
                $user_stmt->execute([$user_id]);
                $user = $user_stmt->fetch();

                if ($user && password_verify($current_password, $user['password_hash'])) {
                    // Verify the new password is not the same as the old one (optional, but good practice)
                    if ($current_password === $new_password) {
                        $error_message = 'Your new password cannot be the same as your current password.';
                    } else {
                        $pdo->beginTransaction();

                        // Hash new password
                        $new_hash = password_hash($new_password, PASSWORD_BCRYPT, ['cost' => 12]);

                        // Update password and flag
                        $update_stmt = $pdo->prepare("
                            UPDATE users 
                            SET password_hash = ?, password_changed = TRUE 
                            WHERE user_id = ?
                        ");
                        $update_stmt->execute([$new_hash, $user_id]);

                        // Log to audit log
                        log_audit($pdo, $user_id, 'PASSWORD_CHANGED', 'users', $user_id);

                        $pdo->commit();

                        // Update session variable
                        $_SESSION['password_changed'] = true;

                        $_SESSION['success_message'] = 'Your password has been changed successfully!';
                        header('Location: dashboard.php');
                        exit();
                    }
                } else {
                    $error_message = 'Current password is incorrect.';
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error_message = 'Failed to update password: ' . $e->getMessage();
            }
        }
    }
}

$csrf_token = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - OASCS</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-custom py-3">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center font-weight-bold" href="dashboard.php">
            <img src="/assets/img/caleb_header_logo.jpg" alt="Caleb Logo" style="height: 45px; width: auto; margin-right: 12px;">
            <div class="d-flex flex-column text-start lh-1">
                <span style="font-size: 1.15rem; font-weight: 700; color: var(--primary-dark); letter-spacing: -0.5px;">Caleb University</span>
                <span style="font-size: 0.65rem; font-weight: 700; color: var(--accent-color); letter-spacing: 0.5px; text-transform: uppercase; margin-top: 2px;">Student Clearance System</span>
            </div>
        </a>
    </div>
</nav>

<div class="container my-5" style="max-width: 600px;">
    <a href="dashboard.php" class="btn btn-link text-decoration-none text-muted mb-4 p-0">
        <i class="fa-solid fa-arrow-left me-2"></i>Back to Dashboard
    </a>

    <div class="card card-custom p-4 p-md-5 bg-white">
        <h2 class="font-weight-bold text-dark mb-4"><i class="fa-solid fa-key text-primary me-2"></i>Update Password</h2>


        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
                <i class="fa-solid fa-circle-exclamation me-2"></i><?= $error_message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <form action="change_password.php" method="POST" id="passwordForm" novalidate>
            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">

            <div class="mb-3">
                <label for="current_password" class="form-label">Current Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fa-solid fa-lock"></i></span>
                    <input type="password" class="form-control" id="current_password" name="current_password" required>
                </div>
            </div>

            <div class="mb-3">
                <label for="new_password" class="form-label">New Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fa-solid fa-key"></i></span>
                    <input type="password" class="form-control" id="new_password" name="new_password" placeholder="Min. 8 characters" required>
                </div>
                <div class="form-text">Must be at least 8 characters long.</div>
            </div>

            <div class="mb-4">
                <label for="confirm_password" class="form-label">Confirm New Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fa-solid fa-check-double"></i></span>
                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                </div>
            </div>

            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-primary btn-lg rounded-pill shadow-sm">
                    <i class="fa-solid fa-floppy-disk me-2"></i>Change Password
                </button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    document.getElementById('passwordForm').addEventListener('submit', function (event) {
        const cur = document.getElementById('current_password').value;
        const n1 = document.getElementById('new_password').value;
        const n2 = document.getElementById('confirm_password').value;
        
        let valid = true;
        if (!cur || !n1 || !n2) {
            alert('All fields are required.');
            valid = false;
        } else if (n1.length < 8) {
            alert('New password must be at least 8 characters.');
            valid = false;
        } else if (n1 !== n2) {
            alert('New password and confirmation do not match.');
            valid = false;
        }
        
        if (!valid) {
            event.preventDefault();
        }
    });
</script>
</body>
</html>
