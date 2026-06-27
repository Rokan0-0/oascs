<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Admin User Management Portal
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

// Enforce admin role
require_role('admin');

$admin_id = $_SESSION['user_id'];
$departments = [];
$users = [];

try {
    // 1. Fetch departments for dropdown
    $dept_stmt = $pdo->query("SELECT * FROM departments ORDER BY department_name ASC");
    $departments = $dept_stmt->fetchAll();

    // 2. Fetch all users
    $users_stmt = $pdo->query("
        SELECT u.*, d.department_name 
        FROM users u
        LEFT JOIN departments d ON u.department_id = d.department_id
        ORDER BY u.role DESC, u.full_name ASC
    ");
    $users = $users_stmt->fetchAll();

} catch (PDOException $e) {
    error_log("Users Fetch Error: " . $e->getMessage());
}

$error_message = '';
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!verify_csrf_token($csrf_token)) {
        $error_message = 'Security validation failed. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'add' || $action === 'edit') {
            $user_id = $_POST['user_id'] ?? '';
            $full_name = sanitize_input($_POST['full_name'] ?? '');
            $role = $_POST['role'] ?? 'student';
            $password = $_POST['password'] ?? '';
            
            // Set default password to 12345 for students if empty during addition
            if ($action === 'add' && empty($password) && $role === 'student') {
                $password = '12345';
            }
            
            $matric_no = null;
            $email = null;
            $department_id = null;
            $academic_program = null;
            $level = null;
            
            if ($role === 'student') {
                $matric_no = sanitize_input($_POST['matric_no'] ?? '');
                $academic_program = sanitize_input($_POST['academic_program'] ?? '');
                $level = sanitize_input($_POST['level'] ?? '');
            } else {
                $email = sanitize_input($_POST['email'] ?? '');
                if ($role === 'officer') {
                    $department_id = $_POST['department_id'] ?? null;
                    if (empty($department_id)) {
                        $department_id = null;
                    }
                }
            }

            // Validations
            if (empty($full_name)) {
                $error_message = 'Full Name is required.';
            } elseif ($role === 'student' && empty($matric_no)) {
                $error_message = 'Matric Number is required for students.';
            } elseif ($role !== 'student' && empty($email)) {
                $error_message = 'Email is required for staff.';
            } elseif ($action === 'add' && empty($password)) {
                $error_message = 'Password is required for new users.';
            } else {
                try {
                    $pdo->beginTransaction();

                    if ($action === 'add') {
                        // Check uniqueness
                        if ($role === 'student') {
                            $check_stmt = $pdo->prepare("SELECT user_id FROM users WHERE matric_no = ?");
                            $check_stmt->execute([$matric_no]);
                        } else {
                            $check_stmt = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
                            $check_stmt->execute([$email]);
                        }
                        
                        if ($check_stmt->fetch()) {
                            throw new Exception("A user with this Matric Number/Email already exists.");
                        }

                        // Hash password
                        $password_hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

                        // Insert User
                        $insert_stmt = $pdo->prepare("
                            INSERT INTO users (full_name, email, matric_no, password_hash, role, department_id, academic_program, level, created_at)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, TIMEZONE('Africa/Lagos', NOW()))
                            RETURNING user_id
                        ");
                        $insert_stmt->execute([$full_name, $email, $matric_no, $password_hash, $role, $department_id, $academic_program, $level]);
                        $new_user_id = $insert_stmt->fetchColumn();

                        // If Officer, update department mapping
                        if ($role === 'officer' && !empty($department_id)) {
                            // Unassign any existing officer from this department
                            $unassign_stmt = $pdo->prepare("UPDATE users SET department_id = NULL WHERE department_id = ?");
                            $unassign_stmt->execute([$department_id]);
                            
                            $unassign_dept_stmt = $pdo->prepare("UPDATE departments SET officer_id = NULL WHERE department_id = ?");
                            $unassign_dept_stmt->execute([$department_id]);

                            // Set department's officer_id to this new user
                            $update_dept_stmt = $pdo->prepare("UPDATE departments SET officer_id = ? WHERE department_id = ?");
                            $update_dept_stmt->execute([$new_user_id, $department_id]);
                        }

                        log_audit($pdo, $admin_id, 'ADMIN_ADD_USER', 'users', $new_user_id);
                        $_SESSION['success_message'] = "User '{$full_name}' added successfully.";
                    } else {
                        // Edit user
                        $update_sql = "
                            UPDATE users 
                            SET full_name = ?, email = ?, matric_no = ?, role = ?, department_id = ?, academic_program = ?, level = ?
                        ";
                        $params = [$full_name, $email, $matric_no, $role, $department_id, $academic_program, $level];

                        // Update password if provided
                        if (!empty($password)) {
                            $password_hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
                            $update_sql .= ", password_hash = ?";
                            $params[] = $password_hash;
                        }

                        $update_sql .= " WHERE user_id = ?";
                        $params[] = $user_id;

                        $update_stmt = $pdo->prepare($update_sql);
                        $update_stmt->execute($params);

                        // Sync officer assignment if role is officer
                        if ($role === 'officer') {
                            // Unassign any other users from this department
                            if (!empty($department_id)) {
                                $unassign_stmt = $pdo->prepare("UPDATE users SET department_id = NULL WHERE department_id = ? AND user_id != ?");
                                $unassign_stmt->execute([$department_id, $user_id]);

                                $update_dept_stmt = $pdo->prepare("UPDATE departments SET officer_id = ? WHERE department_id = ?");
                                $update_dept_stmt->execute([$user_id, $department_id]);
                            }
                        } else {
                            // Remove officer_id from departments if they were previously an officer
                            $clean_dept_stmt = $pdo->prepare("UPDATE departments SET officer_id = NULL WHERE officer_id = ?");
                            $clean_dept_stmt->execute([$user_id]);
                        }

                        log_audit($pdo, $admin_id, 'ADMIN_EDIT_USER', 'users', $user_id);
                        $_SESSION['success_message'] = "User '{$full_name}' updated successfully.";
                    }

                    $pdo->commit();
                    header('Location: users.php');
                    exit();

                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error_message = $e->getMessage();
                }
            }
        } elseif ($action === 'delete') {
            $user_id = $_POST['user_id'] ?? '';
            
            if (empty($user_id)) {
                $error_message = 'No user selected for deletion.';
            } elseif ($user_id === $admin_id) {
                $error_message = 'You cannot delete your own admin account.';
            } else {
                try {
                    $pdo->beginTransaction();

                    // Get user details for name reference
                    $get_user = $pdo->prepare("SELECT full_name FROM users WHERE user_id = ?");
                    $get_user->execute([$user_id]);
                    $user_to_delete = $get_user->fetch();

                    if ($user_to_delete) {
                        // Unassign officer from department first to prevent FK violation
                        $clean_dept_stmt = $pdo->prepare("UPDATE departments SET officer_id = NULL WHERE officer_id = ?");
                        $clean_dept_stmt->execute([$user_id]);

                        $delete_stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ?");
                        $delete_stmt->execute([$user_id]);

                        log_audit($pdo, $admin_id, 'ADMIN_DELETE_USER', 'users', $user_id);
                        $_SESSION['success_message'] = "User '{$user_to_delete['full_name']}' has been deleted.";
                    }

                    $pdo->commit();
                    header('Location: users.php');
                    exit();

                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error_message = 'Failed to delete user: ' . $e->getMessage();
                }
            }
        } elseif ($action === 'reset_password') {
            $user_id = $_POST['user_id'] ?? '';
            if (empty($user_id)) {
                $error_message = 'No student selected for password reset.';
            } else {
                try {
                    $pdo->beginTransaction();
                    
                    // Verify user exists and is a student
                    $get_user = $pdo->prepare("SELECT full_name, role FROM users WHERE user_id = ?");
                    $get_user->execute([$user_id]);
                    $user_to_reset = $get_user->fetch();
                    
                    if ($user_to_reset && $user_to_reset['role'] === 'student') {
                        // Hash '12345'
                        $default_hash = password_hash('12345', PASSWORD_BCRYPT, ['cost' => 12]);
                        
                        $update_stmt = $pdo->prepare("
                            UPDATE users 
                            SET password_hash = ?, password_changed = FALSE 
                            WHERE user_id = ?
                        ");
                        $update_stmt->execute([$default_hash, $user_id]);
                        
                        log_audit($pdo, $admin_id, 'PASSWORD_RESET', 'users', $user_id);
                        $_SESSION['success_message'] = "Password for student '{$user_to_reset['full_name']}' has been reset to default '12345'.";
                    } else {
                        $error_message = 'User is not a student or does not exist.';
                    }
                    
                    $pdo->commit();
                    header('Location: users.php');
                    exit();
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error_message = 'Failed to reset password: ' . $e->getMessage();
                }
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
    <title>Manage Users - OASCS</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .form-panel {
            background: #ffffff;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
            display: none;
            border: 1px solid #e9ecef;
        }
        .badge-student { background-color: #e2e3e5; color: #383d41; }
        .badge-officer { background-color: #cff4fc; color: #055160; }
        .badge-admin { background-color: #f8d7da; color: #842029; }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom py-3">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center font-weight-bold" href="/admin/dashboard.php">
            <img src="/assets/img/caleb_header_logo.jpg" alt="Caleb Logo" style="height: 45px; width: auto; margin-right: 12px;">
            <div class="d-flex flex-column text-start lh-1">
                <span style="font-size: 1.15rem; font-weight: 700; color: var(--primary-dark); letter-spacing: -0.5px;">Caleb University</span>
                <span style="font-size: 0.65rem; font-weight: 700; color: var(--accent-color); letter-spacing: 0.5px; text-transform: uppercase; margin-top: 2px;">Student Clearance System</span>
            </div>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-4">
                <li class="nav-item">
                    <a class="nav-link text-muted" href="/admin/dashboard.php"><i class="fa-solid fa-chart-line me-1"></i>Dashboard</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active font-weight-semibold text-primary" href="/admin/users.php"><i class="fa-solid fa-users-gear me-1"></i>Manage Users</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-muted" href="/admin/import_students.php"><i class="fa-solid fa-file-import me-1"></i>Import Students</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-muted" href="/admin/audit.php"><i class="fa-solid fa-clock-rotate-left me-1"></i>Audit Log</a>
                </li>
            </ul>
            <div class="d-flex align-items-center">
                <span class="navbar-text text-muted me-3 d-none d-xl-inline">
                    Logged in as <strong><?= sanitize_input($_SESSION['full_name']) ?></strong>
                </span>
                <a href="/auth/logout.php" class="btn btn-outline-primary btn-sm px-4 rounded-pill">
                    <i class="fa-solid fa-right-from-bracket me-1"></i>Logout
                </a>
            </div>
        </div>
    </div>
</nav>

<div class="container my-5">
    <!-- Alerts -->
    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3 shadow-sm mb-4" role="alert">
            <i class="fa-solid fa-circle-check me-2"></i><?= $success_message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($error_message)): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-3 shadow-sm mb-4" role="alert">
            <i class="fa-solid fa-circle-exclamation me-2"></i><?= $error_message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h3 class="font-weight-bold text-dark"><i class="fa-solid fa-users text-primary me-2"></i>User Directory</h3>
        <button type="button" class="btn btn-primary rounded-pill px-4 shadow-sm" onclick="showAddForm()">
            <i class="fa-solid fa-plus me-1"></i>Add New User
        </button>
    </div>

    <!-- User Addition/Editing Form Panel -->
    <div id="user-form-panel" class="form-panel p-4 p-md-5 mb-4">
        <h4 id="form-title" class="font-weight-bold mb-4 text-dark">Add New User Account</h4>
        <form id="userForm" action="users.php" method="POST" novalidate>
            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
            <input type="hidden" name="action" id="form-action" value="add">
            <input type="hidden" name="user_id" id="form-user-id" value="">

            <div class="row g-3">
                <div class="col-md-6">
                    <label for="full_name" class="form-label font-weight-semibold">Full Name</label>
                    <input type="text" class="form-control" id="full_name" name="full_name" placeholder="John Doe" required>
                </div>
                
                <div class="col-md-6">
                    <label for="role" class="form-label font-weight-semibold">User Role</label>
                    <select class="form-select" id="role" name="role" onchange="toggleRoleFields()" required>
                        <option value="student" selected>Student</option>
                        <option value="officer">Departmental Officer</option>
                        <option value="admin">System Administrator</option>
                    </select>
                </div>

                <!-- Student specific -->
                <div class="col-md-6 student-only-field" id="student-only">
                    <label for="matric_no" class="form-label font-weight-semibold">Matric Number</label>
                    <input type="text" class="form-control" id="matric_no" name="matric_no" placeholder="e.g. 19/0123">
                </div>

                <div class="col-md-6 student-only-field" id="academic-program-group">
                    <label for="academic_program" class="form-label font-weight-semibold">Academic Program</label>
                    <select class="form-select" id="academic_program" name="academic_program">
                        <option value="">-- Select Academic Program --</option>
                        <option value="Computer Science">Computer Science</option>
                        <option value="Accounting">Accounting</option>
                        <option value="International Relations">International Relations</option>
                        <option value="Mass Communication">Mass Communication</option>
                        <option value="Business Administration">Business Administration</option>
                        <option value="Economics">Economics</option>
                        <option value="Microbiology">Microbiology</option>
                        <option value="Industrial Chemistry">Industrial Chemistry</option>
                        <option value="Law">Law</option>
                        <option value="Architecture">Architecture</option>
                    </select>
                </div>

                <div class="col-md-6 student-only-field" id="level-group">
                    <label for="level" class="form-label font-weight-semibold">Level</label>
                    <select class="form-select" id="level" name="level">
                        <option value="">-- Select Level --</option>
                        <option value="100L">100L</option>
                        <option value="200L">200L</option>
                        <option value="300L">300L</option>
                        <option value="400L">400L</option>
                        <option value="500L">500L</option>
                    </select>
                </div>

                <!-- Staff specific -->
                <div class="col-md-6" id="staff-only" style="display: none;">
                    <label for="email" class="form-label font-weight-semibold">Email Address</label>
                    <input type="email" class="form-control" id="email" name="email" placeholder="name@calebuniversity.edu.ng">
                </div>

                <!-- Officer specific -->
                <div class="col-md-6" id="officer-only" style="display: none;">
                    <label for="department_id" class="form-label font-weight-semibold">Assigned Department</label>
                    <select class="form-select" id="department_id" name="department_id">
                        <option value="">-- Select Department --</option>
                        <?php foreach ($departments as $dept): ?>
                            <option value="<?= $dept['department_id'] ?>"><?= sanitize_input($dept['department_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label for="password" class="form-label font-weight-semibold" id="pwd-label">Password</label>
                    <input type="password" class="form-control" id="password" name="password" placeholder="••••••••">
                    <div class="form-text" id="pwd-help">Required for new accounts.</div>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-4">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" onclick="hideForm()">Cancel</button>
                <button type="submit" class="btn btn-primary rounded-pill px-4">Save Account</button>
            </div>
        </form>
    </div>

    <!-- Users Table -->
    <div class="card card-custom p-4 bg-white">
        <!-- Live Search Bar -->
        <div class="mb-4">
            <div class="input-group">
                <span class="input-group-text bg-white border-end-0" style="border: 1px solid var(--border-color);"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                <input type="text" id="userSearchInput" class="form-control border-start-0 ps-1" placeholder="Search by name, matric number, email, department, or role..." onkeyup="filterUserTable()" style="border: 1px solid var(--border-color);">
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th scope="col">Full Name</th>
                        <th scope="col">Role</th>
                        <th scope="col">Identifier (Matric / Email)</th>
                        <th scope="col">Department Mapping</th>
                        <th scope="col" class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td><strong class="text-dark"><?= sanitize_input($user['full_name']) ?></strong></td>
                            <td>
                                <span class="status-badge badge-<?= $user['role'] ?>">
                                    <?= strtoupper($user['role']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($user['role'] === 'student'): ?>
                                    <code><?= sanitize_input($user['matric_no']) ?></code>
                                <?php else: ?>
                                    <span><?= sanitize_input($user['email']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="text-muted small">
                                    <?php if ($user['role'] === 'student'): ?>
                                        <?= !empty($user['academic_program']) ? sanitize_input($user['academic_program']) : 'N/A' ?>
                                        <?= !empty($user['level']) ? ' (' . sanitize_input($user['level']) . ')' : '' ?>
                                    <?php else: ?>
                                        <?= !empty($user['department_name']) ? sanitize_input($user['department_name']) : 'N/A' ?>
                                    <?php endif; ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 me-1" 
                                        onclick="showEditForm(
                                            '<?= $user['user_id'] ?>', 
                                            '<?= addslashes($user['full_name']) ?>', 
                                            '<?= $user['role'] ?>', 
                                            '<?= $user['matric_no'] ?>', 
                                            '<?= $user['email'] ?>', 
                                            '<?= $user['department_id'] ?>',
                                            '<?= addslashes($user['academic_program'] ?? '') ?>',
                                            '<?= $user['level'] ?? '' ?>'
                                        )">
                                    <i class="fa-solid fa-pen me-1"></i>Edit
                                </button>
                                <?php if ($user['role'] === 'student'): ?>
                                    <form action="users.php" method="POST" class="d-inline" onsubmit="return confirm('Reset <?= addslashes($user['full_name']) ?>\'s password to the default (12345)? They will be required to change it on next login.');">
                                        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                        <input type="hidden" name="action" value="reset_password">
                                        <input type="hidden" name="user_id" value="<?= $user['user_id'] ?>">
                                        <button type="submit" class="btn btn-outline-warning btn-sm rounded-pill px-3 me-1">
                                            <i class="fa-solid fa-key me-1"></i>Reset
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <form action="users.php" method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this user? This cannot be undone.');">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="user_id" value="<?= $user['user_id'] ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3" <?= $user['user_id'] === $admin_id ? 'disabled' : '' ?>>
                                        <i class="fa-solid fa-trash me-1"></i>Delete
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    function showAddForm() {
        document.getElementById('form-title').innerText = 'Add New User Account';
        document.getElementById('form-action').value = 'add';
        document.getElementById('form-user-id').value = '';
        
        document.getElementById('full_name').value = '';
        document.getElementById('role').value = 'student';
        document.getElementById('matric_no').value = '';
        document.getElementById('email').value = '';
        document.getElementById('department_id').value = '';
        document.getElementById('academic_program').value = '';
        document.getElementById('level').value = '';
        document.getElementById('password').value = '12345';
        
        document.getElementById('pwd-label').innerText = 'Password';
        document.getElementById('pwd-help').innerText = "Default password is '12345' for students.";
        document.getElementById('password').removeAttribute('required');
        
        toggleRoleFields();
        
        const panel = document.getElementById('user-form-panel');
        panel.style.display = 'block';
        panel.scrollIntoView({ behavior: 'smooth' });
    }

    function showEditForm(id, name, role, matric, email, deptId, academicProgram, level) {
        document.getElementById('form-title').innerText = 'Edit User Account';
        document.getElementById('form-action').value = 'edit';
        document.getElementById('form-user-id').value = id;
        
        document.getElementById('full_name').value = name;
        document.getElementById('role').value = role;
        document.getElementById('matric_no').value = matric || '';
        document.getElementById('email').value = email || '';
        document.getElementById('department_id').value = deptId || '';
        document.getElementById('academic_program').value = academicProgram || '';
        document.getElementById('level').value = level || '';
        document.getElementById('password').value = '';
        
        document.getElementById('pwd-label').innerText = 'New Password (Optional)';
        document.getElementById('pwd-help').innerText = 'Leave blank to keep current password.';
        document.getElementById('password').removeAttribute('required');
        
        toggleRoleFields();
        
        const panel = document.getElementById('user-form-panel');
        panel.style.display = 'block';
        panel.scrollIntoView({ behavior: 'smooth' });
    }

    function hideForm() {
        document.getElementById('user-form-panel').style.display = 'none';
    }

    function toggleRoleFields() {
        const role = document.getElementById('role').value;
        const studentFields = document.querySelectorAll('.student-only-field');
        const staffFields = document.getElementById('staff-only');
        const officerFields = document.getElementById('officer-only');
        
        if (role === 'student') {
            studentFields.forEach(el => el.style.display = 'block');
            staffFields.style.display = 'none';
            officerFields.style.display = 'none';
            
            document.getElementById('matric_no').setAttribute('required', 'required');
            document.getElementById('email').removeAttribute('required');
            document.getElementById('department_id').removeAttribute('required');
            
            if (document.getElementById('form-action').value === 'add') {
                document.getElementById('password').value = '12345';
                document.getElementById('pwd-help').innerText = "Default password is '12345' for students.";
                document.getElementById('password').removeAttribute('required');
            }
        } else {
            studentFields.forEach(el => el.style.display = 'none');
            staffFields.style.display = 'block';
            
            document.getElementById('matric_no').removeAttribute('required');
            document.getElementById('email').setAttribute('required', 'required');
            
            if (role === 'officer') {
                officerFields.style.display = 'block';
                document.getElementById('department_id').setAttribute('required', 'required');
            } else {
                officerFields.style.display = 'none';
                document.getElementById('department_id').removeAttribute('required');
            }
            
            if (document.getElementById('form-action').value === 'add') {
                document.getElementById('password').value = '';
                document.getElementById('pwd-help').innerText = 'Required for new accounts.';
                document.getElementById('password').setAttribute('required', 'required');
            }
        }
    }
    
    // Client-side validations
    document.getElementById('userForm').addEventListener('submit', function (event) {
        const role = document.getElementById('role').value;
        const name = document.getElementById('full_name').value.trim();
        const action = document.getElementById('form-action').value;
        const password = document.getElementById('password').value;
        let valid = true;
        
        if (!name) {
            alert('Full Name is required.');
            valid = false;
        }
        
        if (role === 'student') {
            const matric = document.getElementById('matric_no').value.trim();
            if (!matric) {
                alert('Matric Number is required.');
                valid = false;
            }
        } else {
            const email = document.getElementById('email').value.trim();
            if (!email || !email.includes('@')) {
                alert('Please enter a valid email address.');
                valid = false;
            }
            if (role === 'officer' && !document.getElementById('department_id').value) {
                alert('Please select an assigned department.');
                valid = false;
            }
        }
        
        if (action === 'add' && !password && role !== 'student') {
            alert('Password is required for new staff/admin accounts.');
            valid = false;
        }
        
        if (!valid) {
            event.preventDefault();
        }
    });

    // Real-time table filter search
    function filterUserTable() {
        const input = document.getElementById('userSearchInput');
        const filter = input.value.toLowerCase();
        const tbody = document.querySelector('.table tbody');
        if (!tbody) return;
        const rows = tbody.getElementsByTagName('tr');

        for (let i = 0; i < rows.length; i++) {
            const cells = rows[i].getElementsByTagName('td');
            if (cells.length >= 4) {
                const name = cells[0].textContent || cells[0].innerText;
                const role = cells[1].textContent || cells[1].innerText;
                const identifier = cells[2].textContent || cells[2].innerText;
                const department = cells[3].textContent || cells[3].innerText;
                
                const textContent = (name + " " + role + " " + identifier + " " + department).toLowerCase();
                
                if (textContent.indexOf(filter) > -1) {
                    rows[i].style.display = "";
                } else {
                    rows[i].style.display = "none";
                }
            }
        }
    }
</script>
</body>
</html>
