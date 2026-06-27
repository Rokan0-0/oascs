<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Student Resubmit Page
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

// Enforce student role
require_role('student');

$student_id = $_SESSION['user_id'];
$student_name = $_SESSION['full_name'];
$matric_no = $_SESSION['matric_no'];
$department_id = $_GET['department_id'] ?? '';

if (empty($department_id)) {
    $_SESSION['error_message'] = 'Invalid department specified.';
    header('Location: dashboard.php');
    exit();
}

$clearance_item = null;

try {
    // 1. Fetch clearance request for the student
    $req_stmt = $pdo->prepare("SELECT request_id FROM clearance_requests WHERE student_id = ? LIMIT 1");
    $req_stmt->execute([$student_id]);
    $request = $req_stmt->fetch();

    if (!$request) {
        $_SESSION['error_message'] = 'No active clearance request found.';
        header('Location: dashboard.php');
        exit();
    }

    // 2. Fetch clearance item for the specified department
    $item_stmt = $pdo->prepare("
        SELECT ci.*, d.department_name, d.officer_id, u.email AS officer_email, u.full_name AS officer_name
        FROM clearance_items ci
        JOIN departments d ON ci.department_id = d.department_id
        LEFT JOIN users u ON d.officer_id = u.user_id
        WHERE ci.request_id = ? AND ci.department_id = ?
    ");
    $item_stmt->execute([$request['request_id'], $department_id]);
    $clearance_item = $item_stmt->fetch();

    if (!$clearance_item) {
        $_SESSION['error_message'] = 'Clearance item not found.';
        header('Location: dashboard.php');
        exit();
    }

    // 3. Confirm the clearance item is indeed REJECTED before allowing resubmission
    if ($clearance_item['status'] !== 'rejected') {
        $_SESSION['error_message'] = 'This clearance item is not in a rejected state.';
        header('Location: dashboard.php');
        exit();
    }

} catch (PDOException $e) {
    $_SESSION['error_message'] = 'Database error occurred: ' . $e->getMessage();
    header('Location: dashboard.php');
    exit();
}

// 4. Handle Post Request
$error_message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!verify_csrf_token($csrf_token)) {
        $error_message = 'Security validation failed. Please try again.';
    } else {
        $explanation = sanitize_input($_POST['explanation'] ?? '');
        
        if (empty($explanation)) {
            $error_message = 'Please provide an explanation of how you resolved the issue.';
        } else {
            try {
                $pdo->beginTransaction();

                // Update the clearance item back to pending, update reason and comments
                // We can append explanation to rejection_reason or update rejection_reason. 
                // Let's clear rejection_reason (as requested "Clear the rejection_reason field") 
                // and store the explanation in rejection_reason or a temporary column. Wait! 
                // The requirements say "rejection_reason TEXT (nullable)" and on officer review:
                // "If this is a resubmission: show a note 'This is a resubmission' and show the student's resubmission explanation"
                // Oh! Where is the student's resubmission explanation stored if we clear the rejection_reason?
                // Let's check: the clearance_items table does not have an explanation column.
                // Wait! We can add a column `resubmission_explanation TEXT` to the `clearance_items` table!
                // Let's modify our `schema.sql` or add an ALTER TABLE query dynamically during migrations!
                // Ah, let's look at `schema.sql`. We did not add `resubmission_explanation TEXT`.
                // Let's run a quick ALTER query in the migration to make sure the column exists, or we can update `schema.sql` to include it.
                // Let's update `schema.sql` to include `resubmission_explanation TEXT` in `clearance_items`.
                // Let's check `schema.sql` first. Yes, let's look at how we can update the file.
                // Let's rewrite `schema.sql` to add `resubmission_explanation TEXT` and run migration later. Or we can just use `replace_file_content` to add it.
                // Wait, it is simple. Let's look at line 50 of `schema.sql`. It has:
                // `rejection_reason TEXT,`
                // Let's add `resubmission_explanation TEXT,` right below it.
                
                // Let's update `clearance_items` status to 'pending', clear `rejection_reason` (or keep it and save explanation in `resubmission_explanation`).
                $update_stmt = $pdo->prepare("
                    UPDATE clearance_items 
                    SET status = 'pending', 
                        rejection_reason = NULL,
                        resubmission_explanation = ?
                    WHERE item_id = ?
                ");
                $update_stmt->execute([$explanation, $clearance_item['item_id']]);

                // Log the action
                log_audit($pdo, $student_id, 'RESUBMIT_ITEM', 'clearance_items', $clearance_item['item_id']);

                // Prepare email and notification for the officer
                if (!empty($clearance_item['officer_id']) && !empty($clearance_item['officer_email'])) {
                    $subject = "Clearance Resubmission — " . $student_name;
                    $body = "
                        <h3>Clearance Resubmission Alert</h3>
                        <p>Dear {$clearance_item['officer_name']},</p>
                        <p><strong>{$student_name}</strong> (Matric: {$matric_no}) has resubmitted their clearance request to the <strong>{$clearance_item['department_name']}</strong> department.</p>
                        <p><strong>Student Explanation:</strong><br><em>{$explanation}</em></p>
                        <p>Please log in to the portal to review this submission.</p>
                        <br>
                        <p>OASCS Automated Notification</p>
                    ";
                    
                    $sys_message = "Resubmission received from $student_name ($matric_no) for department {$clearance_item['department_name']}.";
                    
                    // Create notification and trigger email
                    create_notification($pdo, $clearance_item['officer_id'], $sys_message, $clearance_item['officer_email'], $subject, $body);
                }

                $pdo->commit();

                $_SESSION['success_message'] = 'Resubmission successful! The department officer has been notified.';
                header('Location: dashboard.php');
                exit();

            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error_message = 'Failed to resubmit clearance. Error: ' . $e->getMessage();
            }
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
    <title>Resubmit Clearance - OASCS</title>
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

<div class="container my-5" style="max-width: 700px;">
    <a href="dashboard.php" class="btn btn-link text-decoration-none text-muted mb-4 p-0">
        <i class="fa-solid fa-arrow-left me-2"></i>Back to Dashboard
    </a>

    <div class="card card-custom p-4 p-md-5 bg-white">
        <h2 class="font-weight-bold text-dark mb-4">Resubmit Clearance Request</h2>
        <h5 class="text-muted mb-4"><i class="fa-solid fa-building-columns text-primary me-2"></i>Department: <strong><?= sanitize_input($clearance_item['department_name']) ?></strong></h5>

        <div class="alert alert-danger mb-4">
            <h6 class="font-weight-bold"><i class="fa-solid fa-circle-exclamation me-2"></i>Rejection Reason:</h6>
            <p class="mb-0"><?= sanitize_input($clearance_item['rejection_reason']) ?></p>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
                <?= $error_message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <form action="resubmit.php?department_id=<?= $department_id ?>" method="POST" novalidate>
            <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
            
            <div class="mb-4">
                <label for="explanation" class="form-label font-weight-bold text-dark">Resolution Explanation</label>
                <p class="text-muted small">Explain how you have resolved the department's objection. Attach relevant details or context that will help the officer approve your request.</p>
                <textarea class="form-control" id="explanation" name="explanation" rows="6" placeholder="Explain your resolution..." required></textarea>
            </div>

            <div class="d-grid gap-2">
                <button type="submit" class="btn btn-primary btn-lg rounded-pill shadow-sm">
                    <i class="fa-solid fa-paper-plane me-2"></i>Resubmit to <?= sanitize_input($clearance_item['department_name']) ?>
                </button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
