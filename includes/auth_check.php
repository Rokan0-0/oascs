<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Session & Authorization Verification
 */

require_once __DIR__ . '/../config.php';

/**
 * Ensures the user is logged in and possesses one of the allowed roles.
 * Redirects to the login page or their appropriate dashboard if unauthorized.
 * 
 * @param string|array $allowed_roles The role or list of roles permitted to view the page.
 */
function require_role($allowed_roles) {
    if (is_string($allowed_roles)) {
        $allowed_roles = [$allowed_roles];
    }

    // 1. Not logged in -> Redirect to login
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['role'])) {
        header('Location: /auth/login.php');
        exit();
    }

    // Verify that the user still exists in the database (handles stale sessions if DB is cleared/migrated)
    global $pdo;
    if (!isset($pdo)) {
        require_once __DIR__ . '/db.php';
    }
    try {
        $stmt = $pdo->prepare("SELECT user_id FROM users WHERE user_id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        if (!$stmt->fetch()) {
            session_destroy();
            header('Location: /auth/login.php');
            exit();
        }
    } catch (Exception $e) {
        error_log("Database verification of user session failed: " . $e->getMessage());
    }

    $current_role = $_SESSION['role'];

    // 2. Logged in but doesn't have the required role -> Redirect to their correct dashboard
    if (!in_array($current_role, $allowed_roles)) {
        switch ($current_role) {
            case 'student':
                header('Location: /student/dashboard.php');
                break;
            case 'officer':
                header('Location: /officer/dashboard.php');
                break;
            case 'admin':
                header('Location: /admin/dashboard.php');
                break;
            default:
                // Unknown role -> Destroy session and login
                session_destroy();
                header('Location: /auth/login.php');
                break;
        }
        exit();
    }
}
