<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Admin Override Page
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

// Enforce admin role
require_role('admin');

$admin_id = $_SESSION['user_id'];
$request_id = $_GET['request_id'] ?? '';

if (empty($request_id)) {
    $_SESSION['error_message'] = 'No clearance request specified.';
    header('Location: dashboard.php');
    exit();
}

$request = null;
$clearance_items = [];

try {
    // 1. Fetch clearance request details
    $stmt = $pdo->prepare("
        SELECT cr.*, u.full_name AS student_name, u.matric_no
        FROM clearance_requests cr
        JOIN users u ON cr.student_id = u.user_id
        WHERE cr.request_id = ?
    ");
    $stmt->execute([$request_id]);
    $request = $stmt->fetch();

    if (!$request) {
        $_SESSION['error_message'] = 'Clearance request not found.';
        header('Location: dashboard.php');
        exit();
    }

    // 2. Fetch all clearance items for this request
    $items_stmt = $pdo->prepare("
        SELECT ci.*, d.department_name, u.full_name AS reviewer_name
        FROM clearance_items ci
        JOIN departments d ON ci.department_id = d.department_id
        LEFT JOIN users u ON ci.reviewed_by = u.user_id
        WHERE ci.request_id = ?
        ORDER BY d.department_name ASC
    ");
    $items_stmt->execute([$request_id]);
    $clearance_items = $items_stmt->fetchAll();

} catch (PDOException $e) {
    $_SESSION['error_message'] = 'Database error: ' . $e->getMessage();
    header('Location: dashboard.php');
    exit();
}

$error_message = '';
$success_message = '';

// Handle Override Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!verify_csrf_token($csrf_token)) {
        $error_message = 'Security validation failed. Please try again.';
    } else {
        $item_id = $_POST['item_id'] ?? '';
        $override_status = $_POST['override_status'] ?? '';
        $override_reason = sanitize_input($_POST['override_reason'] ?? '');

        if (empty($item_id) || empty($override_status)) {
            $error_message = 'Missing override parameters.';
        } elseif ($override_status === 'rejected' && empty($override_reason)) {
            $error_message = 'Rejection reason is required when overriding status to Rejected.';
        } else {
            try {
                $pdo->beginTransaction();

                // 1. Apply status update on the clearance item
                $final_reason = ($override_status === 'rejected') ? $override_reason : null;
                $update_stmt = $pdo->prepare("
                    UPDATE clearance_items 
                    SET status = ?, 
                        rejection_reason = ?,
                        resubmission_explanation = NULL,
                        reviewed_by = ?,
                        reviewed_at = TIMEZONE('Africa/Lagos', NOW())
                    WHERE item_id = ? AND request_id = ?
                ");
                $update_stmt->execute([$override_status, $final_reason, $admin_id, $item_id, $request_id]);

                // 2. Log override action in audit log
                log_audit($pdo, $admin_id, 'ADMIN_OVERRIDE', 'clearance_items', $item_id);

                // 3. Re-calculate overall request status
                $check_stmt = $pdo->prepare("SELECT status FROM clearance_items WHERE request_id = ?");
                $check_stmt->execute([$request_id]);
                $all_items = $check_stmt->fetchAll();

                $approved_count = 0;
                $rejected_count = 0;
                $total_items = count($all_items);

                foreach ($all_items as $item) {
                    if ($item['status'] === 'approved') {
                        $approved_count++;
                    } elseif ($item['status'] === 'rejected') {
                        $rejected_count++;
                    }
                }

                $new_request_status = 'in_progress';
                if ($approved_count === $total_items) {
                    $new_request_status = 'approved';
                } elseif ($rejected_count > 0) {
                    $new_request_status = 'rejected';
                } elseif ($approved_count === 0 && $rejected_count === 0) {
                    $new_request_status = 'pending';
                }

                $req_update_stmt = $pdo->prepare("
                    UPDATE clearance_requests 
                    SET status = ?, updated_at = TIMEZONE('Africa/Lagos', NOW()) 
                    WHERE request_id = ?
                ");
                $req_update_stmt->execute([$new_request_status, $request_id]);

                $pdo->commit();
                $_SESSION['success_message'] = 'Override applied successfully!';
                header("Location: override.php?request_id=" . $request_id);
                exit();

            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error_message = 'Failed to execute override: ' . $e->getMessage();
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
    <title>Admin Override - OASCS</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .student-box {
            border-left: 5px solid var(--primary-color);
            background-color: #f8fafc;
        }
    </style>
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

<div class="container my-5">
    <a href="dashboard.php" class="btn btn-link text-decoration-none text-muted mb-4 p-0">
        <i class="fa-solid fa-arrow-left me-2"></i>Back to Admin Dashboard
    </a>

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

    <!-- Student Detail Box -->
    <div class="card card-custom p-4 bg-white mb-4">
        <div class="p-3 rounded-3 student-box">
            <h5 class="font-weight-bold text-dark mb-3"><i class="fa-solid fa-graduation-cap text-primary me-2"></i>Student Clearance Record</h5>
            <div class="row g-3 text-muted">
                <div class="col-md-4">
                    <span class="small d-block text-uppercase font-weight-bold text-black-50">Student Name</span>
                    <strong class="text-dark fs-5"><?= sanitize_input($request['student_name']) ?></strong>
                </div>
                <div class="col-md-4">
                    <span class="small d-block text-uppercase font-weight-bold text-black-50">Matriculation Number</span>
                    <strong class="text-dark fs-5"><code><?= sanitize_input($request['matric_no']) ?></code></strong>
                </div>
                <div class="col-md-4">
                    <span class="small d-block text-uppercase font-weight-bold text-black-50">Overall Status</span>
                    <?php 
                    $overall_badge = 'status-' . $request['status'];
                    $overall_text = ucwords(str_replace('_', ' ', $request['status']));
                    ?>
                    <strong class="d-block"><span class="status-badge <?= $overall_badge ?>"><?= $overall_text ?></span></strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Override Items Table -->
    <div class="card card-custom p-4 bg-white">
        <h4 class="font-weight-bold text-dark mb-4"><i class="fa-solid fa-shield-halved text-primary me-2"></i>Override Department Items</h4>
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle">
                <thead>
                    <tr>
                        <th scope="col" style="width: 20%;">Department</th>
                        <th scope="col" style="width: 15%;">Status</th>
                        <th scope="col" style="width: 25%;">Feedback/Reason</th>
                        <th scope="col" style="width: 15%;">Reviewed By</th>
                        <th scope="col" style="width: 25%;" class="text-center">Override Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($clearance_items as $item): ?>
                        <tr>
                            <td><strong><?= sanitize_input($item['department_name']) ?></strong></td>
                            <td>
                                <span class="status-badge status-<?= $item['status'] ?>">
                                    <?= ucfirst($item['status']) ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($item['status'] === 'rejected'): ?>
                                    <span class="text-danger small"><strong>Reason:</strong> <?= sanitize_input($item['rejection_reason']) ?></span>
                                <?php elseif (!empty($item['resubmission_explanation'])): ?>
                                    <span class="text-warning small"><strong>Resubmission:</strong> <?= sanitize_input($item['resubmission_explanation']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted small">No rejection notes.</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="small text-muted">
                                    <?= !empty($item['reviewer_name']) ? sanitize_input($item['reviewer_name']) : 'N/A' ?>
                                </span>
                            </td>
                            <td>
                                <form action="override.php?request_id=<?= $request_id ?>" method="POST" class="row g-2 align-items-center justify-content-center">
                                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                                    <input type="hidden" name="item_id" value="<?= $item['item_id'] ?>">
                                    
                                    <div class="col-8">
                                        <select class="form-select form-select-sm mb-1" name="override_status" id="status-select-<?= $item['item_id'] ?>" onchange="toggleReasonInput('<?= $item['item_id'] ?>')" required>
                                            <option value="pending" <?= $item['status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                                            <option value="approved" <?= $item['status'] === 'approved' ? 'selected' : '' ?>>Approved</option>
                                            <option value="rejected" <?= $item['status'] === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                                        </select>
                                        
                                        <!-- Rejection Reason input (visible dynamically) -->
                                        <input type="text" class="form-control form-control-sm mt-1" 
                                               name="override_reason" 
                                               id="reason-input-<?= $item['item_id'] ?>" 
                                               placeholder="Rejection reason..." 
                                               style="display: <?= $item['status'] === 'rejected' ? 'block' : 'none' ?>;"
                                               value="<?= sanitize_input($item['rejection_reason']) ?>">
                                    </div>
                                    <div class="col-4">
                                        <button type="submit" class="btn btn-sm btn-primary w-100 rounded-pill">Apply</button>
                                    </div>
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
    function toggleReasonInput(itemId) {
        const select = document.getElementById('status-select-' + itemId);
        const reasonInput = document.getElementById('reason-input-' + itemId);
        if (select.value === 'rejected') {
            reasonInput.style.display = 'block';
            reasonInput.setAttribute('required', 'required');
            reasonInput.focus();
        } else {
            reasonInput.style.display = 'none';
            reasonInput.removeAttribute('required');
        }
    }
</script>
</body>
</html>
