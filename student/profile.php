<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Student Profile Page
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

// Enforce student role
require_role('student');

$student_id = $_SESSION['user_id'];
$student = null;
$academic_programs = [
    'Computer Science',
    'Accounting',
    'International Relations',
    'Mass Communication',
    'Business Administration',
    'Economics',
    'Microbiology',
    'Industrial Chemistry',
    'Law',
    'Architecture'
];

try {
    // 1. Fetch student information
    $stmt = $pdo->prepare("
        SELECT * 
        FROM users 
        WHERE user_id = ? AND role = 'student'
        LIMIT 1
    ");
    $stmt->execute([$student_id]);
    $student = $stmt->fetch();

    if (!$student) {
        // Fallback or session error
        session_destroy();
        header('Location: /auth/login.php');
        exit();
    }

} catch (PDOException $e) {
    error_log("Profile Fetch Error: " . $e->getMessage());
}

$error_message = '';
$success_message = '';

// Handle Profile Updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_profile') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!verify_csrf_token($csrf_token)) {
        $error_message = 'Security validation failed. Please try again.';
    } else {
        $academic_program = $_POST['academic_program'] ?? '';
        $level = $_POST['level'] ?? '';
        
        if (empty($academic_program) || empty($level)) {
            $error_message = 'Please select both Academic Program and Level.';
        } else {
            try {
                $update_stmt = $pdo->prepare("UPDATE users SET academic_program = ?, level = ? WHERE user_id = ?");
                $update_stmt->execute([$academic_program, $level, $student_id]);
                
                // Update session details if needed
                $_SESSION['success_message'] = 'Profile details updated successfully!';
                
                // Log action in audit logs
                log_audit($pdo, $student_id, 'PROFILE_UPDATED', 'users', $student_id);
                
                header('Location: profile.php');
                exit();
            } catch (PDOException $e) {
                $error_message = 'Failed to update profile details: ' . $e->getMessage();
            }
        }
    }
}

$success_message = $_SESSION['success_message'] ?? '';
unset($_SESSION['success_message']);
$csrf_token = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - OASCS</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .profile-avatar {
            width: 80px;
            height: 80px;
            background-color: #e9ecef;
            color: var(--primary-dark);
            font-size: 2rem;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            margin-right: 20px;
            font-weight: 700;
        }
        .info-label {
            font-weight: 600;
            color: var(--text-muted);
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .info-value {
            color: var(--text-dark);
            font-size: 1.1rem;
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-custom py-3">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center font-weight-bold" href="/student/dashboard.php">
            <img src="/assets/img/caleb_header_logo.jpg" alt="Caleb Logo" style="height: 45px; width: auto; margin-right: 12px;">
            <div class="d-flex flex-column text-start lh-1">
                <span style="font-size: 1.15rem; font-weight: 700; color: var(--primary-dark); letter-spacing: -0.5px;">Caleb University</span>
                <span style="font-size: 0.65rem; font-weight: 700; color: var(--accent-color); letter-spacing: 0.5px; text-transform: uppercase; margin-top: 2px;">Student Clearance System</span>
            </div>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse justify-content-end" id="navbarNav">
            <span class="navbar-text text-muted me-4 d-none d-lg-inline">
                Welcome, <strong><?= sanitize_input($student['full_name']) ?></strong> (<?= sanitize_input($student['matric_no']) ?>)
            </span>
            <a href="dashboard.php" class="btn btn-outline-primary btn-sm px-4 rounded-pill me-2">
                <i class="fa-solid fa-chart-line me-2"></i>Dashboard
            </a>
            <a href="/auth/logout.php" class="btn btn-outline-primary btn-sm px-4 rounded-pill">
                <i class="fa-solid fa-right-from-bracket me-2"></i>Logout
            </a>
        </div>
    </div>
</nav>

<div class="container my-5" style="max-width: 800px;">
    <a href="dashboard.php" class="btn btn-link text-decoration-none text-muted mb-4 p-0">
        <i class="fa-solid fa-arrow-left me-2"></i>Back to Dashboard
    </a>

    <!-- Alerts -->
    <?php if (empty($student['academic_program'])): ?>
        <div class="alert alert-warning mb-4 rounded-3 shadow-sm d-flex align-items-center" role="alert">
            <i class="fa-solid fa-triangle-exclamation me-2 fs-5 text-warning"></i>
            <div>
                <strong>Action Required:</strong> Please set your academic program and level below to enable your clearance track dashboard.
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success alert-dismissible fade show mb-4 rounded-3 shadow-sm" role="alert">
            <i class="fa-solid fa-circle-check me-2 text-success"></i><?= $success_message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error_message)): ?>
        <div class="alert alert-danger alert-dismissible fade show mb-4 rounded-3 shadow-sm" role="alert">
            <i class="fa-solid fa-triangle-exclamation me-2 text-danger"></i><?= $error_message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Profile details card -->
    <div class="card card-custom p-4 p-md-5 bg-white mb-4">
        <div class="d-flex align-items-center justify-content-between mb-4 pb-3 border-bottom flex-wrap gap-2">
            <div class="d-flex align-items-center">
                <div class="profile-avatar">
                    <?php
                    // Get initials
                    $words = explode(' ', $student['full_name']);
                    $initials = '';
                    foreach ($words as $w) {
                        if (!empty($w)) {
                            $initials .= strtoupper($w[0]);
                        }
                    }
                    echo sanitize_input(substr($initials, 0, 2));
                    ?>
                </div>
                <div>
                    <h3 class="font-weight-bold text-dark mb-1"><?= sanitize_input($student['full_name']) ?></h3>
                    <span class="badge bg-secondary rounded-pill px-3 py-2">Student Account</span>
                </div>
            </div>
            <div>
                <?php if (isset($_GET['edit']) || empty($student['academic_program'])): ?>
                    <a href="profile.php" class="btn btn-outline-secondary rounded-pill px-4 btn-sm">
                        <i class="fa-solid fa-xmark me-1"></i>Cancel
                    </a>
                <?php else: ?>
                    <a href="profile.php?edit=1" class="btn btn-outline-primary rounded-pill px-4 btn-sm">
                        <i class="fa-solid fa-user-pen me-1"></i>Edit Profile
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if (isset($_GET['edit']) || empty($student['academic_program'])): ?>
            <!-- Edit Mode Form -->
            <form action="profile.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="action" value="update_profile">

                <div class="row g-4">
                    <div class="col-md-6">
                        <div class="info-label">Full Name</div>
                        <div class="info-value font-weight-medium text-muted"><?= sanitize_input($student['full_name']) ?></div>
                    </div>

                    <div class="col-md-6">
                        <div class="info-label">Matric Number</div>
                        <div class="info-value font-monospace text-muted"><?= sanitize_input($student['matric_no']) ?></div>
                    </div>

                    <div class="col-md-6">
                        <label for="academic_program" class="form-label font-weight-semibold">Academic Program</label>
                        <select name="academic_program" id="academic_program" class="form-select" required>
                            <option value="">-- Select Academic Program --</option>
                            <?php foreach ($academic_programs as $prog): ?>
                                <option value="<?= htmlspecialchars($prog) ?>" <?= ($student['academic_program'] === $prog) ? 'selected' : '' ?>>
                                    <?= sanitize_input($prog) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="level" class="form-label font-weight-semibold">Level</label>
                        <select name="level" id="level" class="form-select" required>
                            <option value="">-- Select Level --</option>
                            <?php 
                            $levels = ['100L', '200L', '300L', '400L', '500L'];
                            foreach ($levels as $l) {
                                $selected = ($student['level'] === $l) ? 'selected' : '';
                                echo "<option value=\"$l\" $selected>$l</option>";
                            }
                            ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <div class="info-label">Email Address</div>
                        <div class="info-value text-muted"><?= !empty($student['email']) ? sanitize_input($student['email']) : 'N/A' ?></div>
                    </div>

                    <div class="col-md-6">
                        <div class="info-label">Account Created</div>
                        <div class="info-value text-muted"><?= date('d F Y, h:i A', strtotime($student['created_at'])) ?></div>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                    <a href="profile.php" class="btn btn-outline-secondary rounded-pill px-4">Cancel</a>
                    <button type="submit" class="btn btn-primary rounded-pill px-4">
                        <i class="fa-solid fa-circle-check me-1"></i>Save Changes
                    </button>
                </div>
            </form>
        <?php else: ?>
            <!-- Read-only Mode -->
            <div class="row g-4">
                <div class="col-md-6">
                    <div class="info-label">Full Name</div>
                    <div class="info-value font-weight-medium"><?= sanitize_input($student['full_name']) ?></div>
                </div>

                <div class="col-md-6">
                    <div class="info-label">Matric Number</div>
                    <div class="info-value font-monospace"><?= sanitize_input($student['matric_no']) ?></div>
                </div>

                <div class="col-md-6">
                    <div class="info-label">Academic Program</div>
                    <div class="info-value"><?= !empty($student['academic_program']) ? sanitize_input($student['academic_program']) : 'Not Selected' ?></div>
                </div>

                <div class="col-md-6">
                    <div class="info-label">Level</div>
                    <div class="info-value"><?= !empty($student['level']) ? sanitize_input($student['level']) : 'N/A' ?></div>
                </div>

                <div class="col-md-6">
                    <div class="info-label">Email Address</div>
                    <div class="info-value"><?= !empty($student['email']) ? sanitize_input($student['email']) : 'N/A' ?></div>
                </div>

                <div class="col-md-6">
                    <div class="info-label">Account Created</div>
                    <div class="info-value"><?= date('d F Y, h:i A', strtotime($student['created_at'])) ?></div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Security Settings Card -->
    <div class="card card-custom p-4 bg-white">
        <h5 class="font-weight-bold text-dark mb-3"><i class="fa-solid fa-shield-halved text-primary me-2"></i>Security</h5>
        <p class="text-muted small">Manage your account credentials and password settings.</p>
        <div class="d-flex align-items-center justify-content-between border-top pt-3 mt-2">
            <div>
                <strong class="text-dark d-block mb-1">Account Password</strong>
                <span class="text-muted small">Update your password to keep your account secure.</span>
            </div>
            <a href="change_password.php" class="btn btn-primary rounded-pill px-4">
                <i class="fa-solid fa-key me-2"></i>Change Password
            </a>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
