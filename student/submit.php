<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Student Clearance Request Submission Handler
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

// Enforce student role
require_role('student');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!verify_csrf_token($csrf_token)) {
        $_SESSION['error_message'] = 'Security validation failed. Please try again.';
        header('Location: dashboard.php');
        exit();
    }

    $student_id = $_SESSION['user_id'];

    try {
        // Start database transaction
        $pdo->beginTransaction();

        // 1. Verify if the student already has an active clearance request
        // (i.e. status is pending, in_progress, rejected, or even approved - typically one active request overall)
        $stmt = $pdo->prepare("SELECT request_id FROM clearance_requests WHERE student_id = ? LIMIT 1");
        $stmt->execute([$student_id]);
        $existing_request = $stmt->fetch();

        if ($existing_request) {
            $_SESSION['error_message'] = 'You already have an active clearance request.';
            $pdo->rollBack();
            header('Location: dashboard.php');
            exit();
        }

        // 2. Insert new clearance request
        $insert_request_stmt = $pdo->prepare("
            INSERT INTO clearance_requests (student_id, status, created_at, updated_at) 
            VALUES (?, 'pending', TIMEZONE('Africa/Lagos', NOW()), TIMEZONE('Africa/Lagos', NOW()))
            RETURNING request_id
        ");
        $insert_request_stmt->execute([$student_id]);
        $request_id = $insert_request_stmt->fetchColumn();

        // 3. Fetch all departments to create clearance items
        $dept_stmt = $pdo->query("SELECT department_id, department_name FROM departments");
        $departments = $dept_stmt->fetchAll();

        if (empty($departments)) {
            throw new Exception("No departments found in the system database.");
        }

        // 4. Insert clearance items for each department
        $insert_item_stmt = $pdo->prepare("
            INSERT INTO clearance_items (request_id, department_id, status) 
            VALUES (?, ?, 'pending')
        ");
        
        foreach ($departments as $dept) {
            $insert_item_stmt->execute([$request_id, $dept['department_id']]);
        }

        // 5. Log action in audit logs
        log_audit($pdo, $student_id, 'SUBMIT_REQUEST', 'clearance_requests', $request_id);

        // Commit transaction
        $pdo->commit();

        $_SESSION['success_message'] = 'Your clearance request has been successfully submitted!';
        header('Location: dashboard.php');
        exit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['error_message'] = 'Failed to submit clearance request. Error: ' . $e->getMessage();
        error_log('Submission Error: ' . $e->getMessage());
        header('Location: dashboard.php');
        exit();
    }
} else {
    // Direct access not allowed
    header('Location: dashboard.php');
    exit();
}
