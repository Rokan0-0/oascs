<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Officer Dashboard
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

// Enforce officer role
require_role('officer');

$officer_id = $_SESSION['user_id'];
$department_id = $_SESSION['department_id'] ?? '';
$department_name = 'Unknown Department';
$pending_items = [];

try {
    // 1. Fetch Officer's Department Name
    if (!empty($department_id)) {
        $dept_stmt = $pdo->prepare("SELECT department_name FROM departments WHERE department_id = ?");
        $dept_stmt->execute([$department_id]);
        $dept = $dept_stmt->fetch();
        if ($dept) {
            $department_name = $dept['department_name'];
        }
    }

    // 2. Fetch pending clearance items for this department
    if (!empty($department_id)) {
        $stmt = $pdo->prepare("
            SELECT ci.item_id, ci.status, ci.resubmission_explanation,
                   cr.created_at AS request_date, 
                   u.full_name AS student_name, u.matric_no
            FROM clearance_items ci
            JOIN clearance_requests cr ON ci.request_id = cr.request_id
            JOIN users u ON cr.student_id = u.user_id
            WHERE ci.department_id = ? AND ci.status = 'pending'
            ORDER BY cr.created_at ASC
        ");
        $stmt->execute([$department_id]);
        $pending_items = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    error_log("Officer Dashboard Error: " . $e->getMessage());
}

$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Officer Dashboard - OASCS</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .dept-banner {
            background: linear-gradient(135deg, var(--accent-color) 0%, var(--primary-color) 100%) !important;
            color: #ffffff !important;
            padding: 30px;
            border-radius: 15px;
            margin-bottom: 30px;
            box-shadow: 0 8px 25px rgba(22, 138, 173, 0.05);
        }
        .dept-banner p, .dept-banner h2 {
            color: #ffffff !important;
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
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse justify-content-end" id="navbarNav">
            <span class="navbar-text text-muted me-4 d-none d-lg-inline">
                Welcome, <strong><?= sanitize_input($_SESSION['full_name']) ?></strong>
            </span>
            <a href="/auth/logout.php" class="btn btn-outline-primary btn-sm px-4 rounded-pill">
                <i class="fa-solid fa-right-from-bracket me-2"></i>Logout
            </a>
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

    <!-- Banner -->
    <div class="dept-banner d-flex justify-content-between align-items-center flex-wrap">
        <div>
            <h2 class="font-weight-bold mb-1"><?= sanitize_input($department_name) ?> Clearance Queue</h2>
            <p class="mb-0 text-white-50">Manage student clearance applications submitted to your department.</p>
        </div>
        <div class="mt-3 mt-md-0">
            <span class="badge bg-white text-dark p-2 fs-6 rounded-pill px-3 shadow-sm">
                <i class="fa-solid fa-inbox me-2 text-primary"></i><?= count($pending_items) ?> Pending
            </span>
        </div>
    </div>

    <!-- Requests Table -->
    <div class="card card-custom p-4 bg-white">
        <h4 class="font-weight-bold text-dark mb-4"><i class="fa-solid fa-list-check me-2 text-primary"></i>Pending Clearance Requests</h4>
        
        <?php if (empty($pending_items)): ?>
            <div class="text-center py-5">
                <span class="fa-stack fa-2x text-muted mb-3">
                    <i class="fa-solid fa-circle fa-stack-2x text-light"></i>
                    <i class="fa-solid fa-circle-check fa-stack-1x text-success"></i>
                </span>
                <h5>No pending requests at this time.</h5>
                <p class="text-muted small">All clearance applications have been processed.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle">
                    <thead>
                        <tr>
                            <th scope="col">Student Name</th>
                            <th scope="col">Matric Number</th>
                            <th scope="col">Date Submitted</th>
                            <th scope="col">Status Detail</th>
                            <th scope="col" class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pending_items as $item): ?>
                            <tr>
                                <td>
                                    <span class="font-weight-semibold text-dark"><?= sanitize_input($item['student_name']) ?></span>
                                </td>
                                <td><code><?= sanitize_input($item['matric_no']) ?></code></td>
                                <td><?= date('d M Y, h:i A', strtotime($item['request_date'])) ?></td>
                                <td>
                                    <?php if (!empty($item['resubmission_explanation'])): ?>
                                        <span class="badge bg-warning text-dark rounded-pill">
                                            <i class="fa-solid fa-arrows-rotate me-1"></i>Resubmission
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-info text-white rounded-pill">First Submission</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <a href="review.php?item_id=<?= $item['item_id'] ?>" class="btn btn-primary btn-sm px-4 rounded-pill shadow-sm">
                                        <i class="fa-solid fa-eye me-1"></i>Review
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
