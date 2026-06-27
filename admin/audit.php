<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Admin Audit Log Viewer
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

// Enforce admin role
require_role('admin');

$limit = 25;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

// Filter Parameters
$filter_action = sanitize_input($_GET['action'] ?? '');
$filter_start_date = sanitize_input($_GET['start_date'] ?? '');
$filter_end_date = sanitize_input($_GET['end_date'] ?? '');

$where_clauses = [];
$params = [];

if (!empty($filter_action)) {
    $where_clauses[] = "al.action = ?";
    $params[] = $filter_action;
}

if (!empty($filter_start_date)) {
    $where_clauses[] = "al.timestamp >= ?";
    $params[] = $filter_start_date . " 00:00:00";
}

if (!empty($filter_end_date)) {
    $where_clauses[] = "al.timestamp <= ?";
    $params[] = $filter_end_date . " 23:59:59";
}

$where_sql = "";
if (count($where_clauses) > 0) {
    $where_sql = "WHERE " . implode(" AND ", $where_clauses);
}

// Action Types List for Filter Dropdown
$action_types = [
    'SUBMIT_REQUEST', 
    'APPROVE_ITEM', 
    'REJECT_ITEM', 
    'RESUBMIT_ITEM', 
    'ADMIN_OVERRIDE', 
    'GENERATE_CERTIFICATE',
    'ADMIN_ADD_USER',
    'ADMIN_EDIT_USER',
    'ADMIN_DELETE_USER'
];

$audit_logs = [];
$total_rows = 0;
$total_pages = 1;

try {
    // 1. Get total count for pagination
    $count_sql = "
        SELECT COUNT(*) 
        FROM audit_logs al
        JOIN users u ON al.user_id = u.user_id
        $where_sql
    ";
    $count_stmt = $pdo->prepare($count_sql);
    $count_stmt->execute($params);
    $total_rows = (int)$count_stmt->fetchColumn();
    $total_pages = ceil($total_rows / $limit);
    if ($total_pages < 1) $total_pages = 1;

    // 2. Fetch log rows
    $logs_sql = "
        SELECT al.*, u.full_name, u.role
        FROM audit_logs al
        JOIN users u ON al.user_id = u.user_id
        $where_sql
        ORDER BY al.timestamp DESC
        LIMIT $limit OFFSET $offset
    ";
    
    $logs_stmt = $pdo->prepare($logs_sql);
    $logs_stmt->execute($params);
    $audit_logs = $logs_stmt->fetchAll();

} catch (PDOException $e) {
    error_log("Audit Logs Error: " . $e->getMessage());
}

$csrf_token = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Audit Log - OASCS</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .role-badge {
            font-size: 0.7rem;
            padding: 3px 6px;
            border-radius: 10px;
            font-weight: 600;
        }
        .badge-student { background-color: #e2e3e5; color: #383d41; }
        .badge-officer { background-color: #cff4fc; color: #055160; }
        .badge-admin { background-color: #f8d7da; color: #842029; }
        
        .action-badge {
            font-size: 0.8rem;
            font-weight: bold;
        }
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
                    <a class="nav-link text-muted" href="/admin/users.php"><i class="fa-solid fa-users-gear me-1"></i>Manage Users</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-muted" href="/admin/import_students.php"><i class="fa-solid fa-file-import me-1"></i>Import Students</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link active font-weight-semibold text-primary" href="/admin/audit.php"><i class="fa-solid fa-clock-rotate-left me-1"></i>Audit Log</a>
                </li>
            </ul>
            <div class="d-flex align-items-center">
                <a href="/auth/logout.php" class="btn btn-outline-primary btn-sm px-4 rounded-pill">
                    <i class="fa-solid fa-right-from-bracket me-1"></i>Logout
                </a>
            </div>
        </div>
    </div>
</nav>

<div class="container my-5">
    <h3 class="font-weight-bold text-dark mb-4"><i class="fa-solid fa-clock-rotate-left text-primary me-2"></i>System Audit Log</h3>

    <!-- Filter Bar Card -->
    <div class="card card-custom p-4 bg-white mb-4">
        <form action="audit.php" method="GET" class="row g-3">
            <div class="col-md-4">
                <label for="action" class="form-label font-weight-semibold">Filter by Action</label>
                <select class="form-select" id="action" name="action">
                    <option value="">-- All Actions --</option>
                    <?php foreach ($action_types as $act): ?>
                        <option value="<?= $act ?>" <?= $filter_action === $act ? 'selected' : '' ?>><?= $act ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="col-md-3">
                <label for="start_date" class="form-label font-weight-semibold">Start Date</label>
                <input type="date" class="form-control" id="start_date" name="start_date" value="<?= $filter_start_date ?>">
            </div>

            <div class="col-md-3">
                <label for="end_date" class="form-label font-weight-semibold">End Date</label>
                <input type="date" class="form-control" id="end_date" name="end_date" value="<?= $filter_end_date ?>">
            </div>

            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" class="btn btn-primary w-100 rounded-pill shadow-sm">
                    <i class="fa-solid fa-filter me-1"></i>Filter
                </button>
            </div>
        </form>
    </div>

    <!-- Audit Log Table -->
    <div class="card card-custom p-4 bg-white">
        <?php if (empty($audit_logs)): ?>
            <div class="text-center py-5">
                <span class="fa-stack fa-2x text-muted mb-3">
                    <i class="fa-solid fa-circle fa-stack-2x text-light"></i>
                    <i class="fa-solid fa-magnifying-glass fa-stack-1x"></i>
                </span>
                <h5>No audit logs found matching filters.</h5>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle">
                    <thead>
                        <tr>
                            <th scope="col" style="width: 20%;">Timestamp</th>
                            <th scope="col" style="width: 25%;">User Name</th>
                            <th scope="col" style="width: 15%;">Role</th>
                            <th scope="col" style="width: 20%;">Action Logged</th>
                            <th scope="col" style="width: 20%;">Affected Record</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($audit_logs as $log): ?>
                            <tr>
                                <td><?= date('d M Y, h:i A', strtotime($log['timestamp'])) ?></td>
                                <td><strong class="text-dark"><?= sanitize_input($log['full_name']) ?></strong></td>
                                <td>
                                    <span class="role-badge badge-<?= $log['role'] ?>">
                                        <?= strtoupper($log['role']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php 
                                    $action_class = 'text-primary';
                                    if (strpos($log['action'], 'REJECT') !== false) $action_class = 'text-danger';
                                    elseif (strpos($log['action'], 'APPROVE') !== false) $action_class = 'text-success';
                                    elseif (strpos($log['action'], 'OVERRIDE') !== false) $action_class = 'text-warning';
                                    ?>
                                    <span class="action-badge <?= $action_class ?>"><?= sanitize_input($log['action']) ?></span>
                                </td>
                                <td>
                                    <?php if (!empty($log['affected_record_id'])): ?>
                                        <small class="text-muted font-monospace"><?= substr($log['affected_record_id'], 0, 8) ?>...</small>
                                        <span class="small text-black-50">(<?= sanitize_input($log['affected_table']) ?>)</span>
                                    <?php else: ?>
                                        <span class="text-black-50 small">N/A</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Controls -->
            <?php if ($total_pages > 1): ?>
                <nav class="d-flex justify-content-between align-items-center mt-4 flex-wrap gap-2">
                    <span class="small text-muted">Showing page <?= $page ?> of <?= $total_pages ?> (Total: <?= $total_rows ?> entries)</span>
                    <ul class="pagination pagination-sm mb-0">
                        <!-- Previous Page -->
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $page - 1 ?>&action=<?= urlencode($filter_action) ?>&start_date=<?= urlencode($filter_start_date) ?>&end_date=<?= urlencode($filter_end_date) ?>">Previous</a>
                        </li>
                        
                        <!-- Page Numbers -->
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <li class="page-item <?= $page === $i ? 'active' : '' ?>">
                                <a class="page-link" href="?page=<?= $i ?>&action=<?= urlencode($filter_action) ?>&start_date=<?= urlencode($filter_start_date) ?>&end_date=<?= urlencode($filter_end_date) ?>"><?= $i ?></a>
                            </li>
                        <?php endfor; ?>

                        <!-- Next Page -->
                        <li class="page-item <?= $page >= $total_pages ? 'disabled' : '' ?>">
                            <a class="page-link" href="?page=<?= $page + 1 ?>&action=<?= urlencode($filter_action) ?>&start_date=<?= urlencode($filter_start_date) ?>&end_date=<?= urlencode($filter_end_date) ?>">Next</a>
                        </li>
                    </ul>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
