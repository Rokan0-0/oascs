<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Login Portal
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

// If already logged in, redirect to respective dashboard
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    switch ($_SESSION['role']) {
        case 'student':
            header('Location: /student/dashboard.php');
            exit();
        case 'officer':
            header('Location: /officer/dashboard.php');
            exit();
        case 'admin':
            header('Location: /admin/dashboard.php');
            exit();
    }
}

$error_message = '';
$active_tab = 'student'; // default tab

// Check role GET parameter from index.php landing page
if (isset($_GET['role']) && $_GET['role'] === 'staff') {
    $active_tab = 'staff';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!verify_csrf_token($csrf_token)) {
        $error_message = 'Security token invalid. Please try again.';
    } else {
        $login_type = $_POST['login_type'] ?? 'student';
        $active_tab = $login_type;
        $password = $_POST['password'] ?? '';

        try {
            if ($login_type === 'student') {
                $matric_no = sanitize_input($_POST['matric_no'] ?? '');
                
                if (empty($matric_no) || empty($password)) {
                    $error_message = 'Please enter both Matric Number and Password.';
                } else {
                    $stmt = $pdo->prepare("SELECT * FROM users WHERE matric_no = ? AND role = 'student'");
                    $stmt->execute([$matric_no]);
                    $user = $stmt->fetch();
                    
                    if ($user && password_verify($password, $user['password_hash'])) {
                        // Successful Student Login
                        $_SESSION['user_id'] = $user['user_id'];
                        $_SESSION['role'] = 'student';
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['matric_no'] = $user['matric_no'];
                        $_SESSION['password_changed'] = (bool)$user['password_changed'];
                        
                        // Generate custom JWT for Supabase client-side Realtime
                        $_SESSION['jwt_token'] = generate_jwt($user['user_id'], 'student', $user['full_name']);
                        
                        header('Location: /student/dashboard.php');
                        exit();
                    } else {
                        $error_message = 'Invalid Matric Number or Password.';
                    }
                }
            } else {
                // Staff Login (Officer or Admin)
                $email = sanitize_input($_POST['email'] ?? '');
                
                if (empty($email) || empty($password)) {
                    $error_message = 'Please enter both Email and Password.';
                } else {
                    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role IN ('officer', 'admin')");
                    $stmt->execute([$email]);
                    $user = $stmt->fetch();
                    
                    if ($user && password_verify($password, $user['password_hash'])) {
                        // Successful Staff Login
                        $_SESSION['user_id'] = $user['user_id'];
                        $_SESSION['role'] = $user['role'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['email'] = $user['email'];
                        
                        if ($user['role'] === 'officer') {
                            $_SESSION['department_id'] = $user['department_id'];
                            header('Location: /officer/dashboard.php');
                        } else {
                            header('Location: /admin/dashboard.php');
                        }
                        exit();
                    } else {
                        $error_message = 'Invalid Email or Password.';
                    }
                }
            }
        } catch (PDOException $e) {
            $error_message = 'A system error occurred. Please try again later.';
            error_log('Login PDO Error: ' . $e->getMessage());
        }
    }
}

// Generate new CSRF token
$csrf_token = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | Caleb University Portal</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <!-- Custom CSS -->
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        body {
            background-color: var(--bg-light) !important;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Outfit', sans-serif;
            margin: 0;
            padding: 20px;
        }

        .login-card {
            background-color: #ffffff;
            border: 1px solid var(--border-color);
            border-radius: 16px;
            padding: 40px;
            box-shadow: 0 10px 30px rgba(22, 138, 173, 0.04);
            width: 100%;
            max-width: 440px;
            text-align: center;
            animation: fadeIn 0.4s ease-out forwards;
        }

        .login-logo {
            margin-bottom: 24px;
        }

        .login-logo img {
            height: 110px;
            width: auto;
            transition: transform 0.3s ease;
        }

        .login-logo img:hover {
            transform: scale(1.05);
        }

        .login-title {
            color: var(--primary-dark);
            font-size: 2rem;
            font-weight: 700;
            margin-bottom: 35px;
            letter-spacing: -0.5px;
        }

        .form-control-custom {
            background-color: #ffffff !important;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 14px 20px;
            font-size: 1.05rem;
            color: var(--text-dark) !important;
            width: 100%;
            transition: all 0.2s ease;
        }

        .form-control-custom::placeholder {
            color: #8fa5b3;
            opacity: 1;
        }

        .form-control-custom:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(22, 138, 173, 0.15);
        }

        .extra-options-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            color: var(--text-muted);
            font-size: 0.95rem;
            margin-top: 15px;
            margin-bottom: 35px;
        }

        .checkbox-container {
            display: flex;
            align-items: center;
            cursor: pointer;
            user-select: none;
            font-weight: 600;
        }

        .checkbox-container input {
            margin-right: 8px;
            width: 18px;
            height: 18px;
            accent-color: var(--accent-color);
            cursor: pointer;
        }

        .forgot-link {
            color: var(--accent-color);
            text-decoration: none;
            font-weight: 600;
            transition: opacity 0.2s ease;
        }

        .forgot-link:hover {
            color: #2e8f50;
            text-decoration: underline;
        }

        .btn-signin {
            background-color: var(--accent-color);
            border: none;
            border-radius: 8px;
            color: #ffffff;
            font-size: 1.1rem;
            font-weight: 600;
            padding: 14px;
            width: 50%;
            margin: 0 auto;
            display: block;
            box-shadow: 0 4px 12px rgba(61, 177, 102, 0.2);
            transition: all 0.25s ease;
        }

        .btn-signin:hover {
            background-color: #2e8f50;
            box-shadow: 0 6px 16px rgba(61, 177, 102, 0.3);
            transform: translateY(-1px);
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: var(--text-muted);
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 500;
            margin-top: 40px;
            transition: color 0.2s ease;
        }

        .back-link:hover {
            color: var(--primary-color);
        }

        .alert-custom {
            background-color: rgba(220, 53, 69, 0.9);
            border: none;
            color: #ffffff;
            border-radius: 8px;
            font-size: 0.95rem;
            padding: 12px 16px;
            margin-bottom: 25px;
            text-align: left;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }
    </style>
</head>
<body>
<?php include_once __DIR__ . '/../includes/loader.php'; ?>

<div class="login-card">
    <!-- Centered Seal Logo -->
    <div class="login-logo">
        <a href="/index.php">
            <img src="https://cdn.ums.caleb.university/assets/media/logos/logo-mini-md.png" alt="Caleb University Logo">
        </a>
    </div>

    <!-- Title styled exactly like screen -->
    <h3 class="login-title">
        <?= $active_tab === 'student' ? 'Student Login' : 'Staff Login' ?>
    </h3>

    <?php if (!empty($error_message)): ?>
        <div class="alert-custom d-flex align-items-center" role="alert">
            <i class="fa-solid fa-circle-exclamation me-2 fs-5"></i>
            <div><?= $error_message ?></div>
        </div>
    <?php endif; ?>

    <form action="login.php?role=<?= $active_tab ?>" method="POST" id="loginForm" novalidate>
        <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
        <input type="hidden" name="login_type" value="<?= $active_tab ?>">

        <!-- Username / Matric / Email Input -->
        <div class="mb-4">
            <?php if ($active_tab === 'student'): ?>
                <input class="form-control-custom" type="text" placeholder="Matric Number" name="matric_no" id="username" required autocomplete="off" value="<?= isset($_POST['matric_no']) ? sanitize_input($_POST['matric_no']) : '' ?>">
            <?php else: ?>
                <input class="form-control-custom" type="email" placeholder="Email Address" name="email" id="username" required autocomplete="off" value="<?= isset($_POST['email']) ? sanitize_input($_POST['email']) : '' ?>">
            <?php endif; ?>
        </div>

        <!-- Password Input -->
        <div class="mb-3">
            <input class="form-control-custom" type="password" placeholder="Password" name="password" id="password" required>
        </div>

        <!-- Extra details Row -->
        <div class="extra-options-row">
            <label class="checkbox-container">
                <input type="checkbox" name="remember" id="remember">
                <span>Remember me</span>
            </label>
            <a href="javascript:alert('Please contact the ICT Center / Administrator to reset your password.');" class="forgot-link">Forgot Password?</a>
        </div>

        <!-- Sign In Button -->
        <button type="submit" class="btn-signin">Sign In</button>
    </form>

    <!-- Navigation Back Link -->
    <a href="/index.php" class="back-link">
        <i class="fa-solid fa-arrow-left-long"></i>
        <span>Back to Portal Selector</span>
    </a>
</div>

<!-- Form Client Validations -->
<script>
    document.getElementById('loginForm').addEventListener('submit', function (event) {
        const loginType = "<?= $active_tab ?>";
        const val = document.getElementById('username').value.trim();
        const pwd = document.getElementById('password').value;
        let valid = true;

        if (loginType === 'student') {
            if (!val) {
                alert('Please enter your Matric Number.');
                valid = false;
            }
        } else {
            if (!val || !val.includes('@')) {
                alert('Please enter a valid Email Address.');
                valid = false;
            }
        }

        if (valid && !pwd) {
            alert('Please enter your password.');
            valid = false;
        }

        if (!valid) {
            event.preventDefault();
        }
    });
</script>
</body>
</html>
