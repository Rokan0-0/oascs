<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Admin Dashboard
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

// Enforce admin role
require_role('admin');

$admin_id = $_SESSION['user_id'];
$admin_name = $_SESSION['full_name'];

// Summary Statistics
$total_requests = 0;
$approved_requests = 0;
$pending_requests = 0;
$rejected_requests = 0;
$all_requests = [];

try {
    // 1. Get counts
    $counts_query = $pdo->query("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
            SUM(CASE WHEN status IN ('pending', 'in_progress') THEN 1 ELSE 0 END) as pending_progress,
            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
        FROM clearance_requests
    ");
    $counts = $counts_query->fetch();
    
    if ($counts) {
        $total_requests = $counts['total'] ?? 0;
        $approved_requests = $counts['approved'] ?? 0;
        $pending_requests = $counts['pending_progress'] ?? 0;
        $rejected_requests = $counts['rejected'] ?? 0;
    }

    // 2. Fetch all requests
    $requests_query = $pdo->query("
        SELECT cr.request_id, cr.status, cr.created_at,
               u.full_name AS student_name, u.matric_no
        FROM clearance_requests cr
        JOIN users u ON cr.student_id = u.user_id
        ORDER BY cr.created_at DESC
    ");
    $all_requests = $requests_query->fetchAll();

    // 3. Fetch recent audit logs (last 5 entries)
    $recent_logs = [];
    try {
        $audit_query = $pdo->query("
            SELECT al.*, u.full_name, u.role
            FROM audit_logs al
            JOIN users u ON al.user_id = u.user_id
            ORDER BY al.timestamp DESC
            LIMIT 5
        ");
        $recent_logs = $audit_query->fetchAll();
    } catch (PDOException $e) {
        error_log("Admin Dashboard Audit Logs Fetch Error: " . $e->getMessage());
    }

} catch (PDOException $e) {
    error_log("Admin Dashboard Fetch Error: " . $e->getMessage());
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
    <title>Admin Dashboard - OASCS</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .stat-card {
            border: 1px solid var(--border-color) !important;
            border-radius: var(--card-border-radius);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            background: #ffffff;
        }
        .stat-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 12px 24px -10px rgba(22, 138, 173, 0.15) !important;
        }
        .stat-card::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: var(--accent-light);
        }
        .stat-total::after { background: var(--primary-color); }
        .stat-approved::after { background: var(--accent-color); }
        .stat-pending::after { background: var(--accent-light); }
        .stat-rejected::after { background: #dc3545; }

        /* Welcome Banner */
        .welcome-banner {
            background: linear-gradient(135deg, var(--primary-dark) 0%, var(--primary-color) 100%);
            border-radius: 20px;
            color: white;
            padding: 35px;
            margin-bottom: 40px;
            box-shadow: 0 10px 25px -5px rgba(22, 138, 173, 0.15);
            position: relative;
            overflow: hidden;
            border: none;
        }
        .welcome-banner::before {
            content: '';
            position: absolute;
            top: -50px;
            right: -50px;
            width: 150px;
            height: 150px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.05);
        }
        
        /* Pulse Animation */
        .pulse-dot {
            width: 8px;
            height: 8px;
            background-color: #10b981;
            border-radius: 50%;
            display: inline-block;
            box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
            animation: pulse-green 2s infinite;
            vertical-align: middle;
            margin-bottom: 2px;
        }
        @keyframes pulse-green {
            0% {
                transform: scale(0.95);
                box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7);
            }
            70% {
                transform: scale(1);
                box-shadow: 0 0 0 6px rgba(16, 185, 129, 0);
            }
            100% {
                transform: scale(0.95);
                box-shadow: 0 0 0 0 rgba(16, 185, 129, 0);
            }
        }

        /* Avatar styling */
        .avatar-circle {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--accent-light) 100%);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 0.85rem;
            margin-right: 12px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }

        /* Status Badge left dot */
        .status-dot-badge {
            font-size: 0.75rem;
            padding: 6px 12px;
            border-radius: 30px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .status-dot-badge::before {
            content: '';
            width: 6px;
            height: 6px;
            border-radius: 50%;
            display: inline-block;
        }
        .badge-pending {
            background-color: #f1f5f9;
            color: #475569;
            border: 1px solid #cbd5e1;
        }
        .badge-pending::before { background-color: #64748b; }
        
        .badge-approved {
            background-color: #f0fdf4;
            color: #166534;
            border: 1px solid #bbf7d0;
        }
        .badge-approved::before { background-color: #22c55e; }

        .badge-rejected {
            background-color: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        .badge-rejected::before { background-color: #ef4444; }

        /* Timeline styling */
        .timeline-widget {
            position: relative;
            padding-left: 24px;
        }
        .timeline-widget::before {
            content: '';
            position: absolute;
            left: 7px;
            top: 5px;
            bottom: 5px;
            width: 2px;
            background: #e2e8f0;
        }
        .timeline-item {
            position: relative;
            margin-bottom: 20px;
        }
        .timeline-item:last-child {
            margin-bottom: 0;
        }
        .timeline-icon {
            position: absolute;
            left: -24px;
            top: 2px;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #ffffff;
            border: 2px solid var(--primary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.55rem;
            color: var(--primary-color);
            z-index: 1;
        }
        .timeline-content {
            font-size: 0.85rem;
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
                    <a class="nav-link active font-weight-semibold text-primary" href="/admin/dashboard.php"><i class="fa-solid fa-chart-line me-1"></i>Dashboard</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-muted" href="/admin/users.php"><i class="fa-solid fa-users-gear me-1"></i>Manage Users</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-muted" href="/admin/import_students.php"><i class="fa-solid fa-file-import me-1"></i>Import Students</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-muted" href="/admin/audit.php"><i class="fa-solid fa-clock-rotate-left me-1"></i>Audit Log</a>
                </li>
            </ul>
            <div class="d-flex align-items-center">
                <span class="navbar-text text-muted me-4 d-none d-lg-inline">
                    Logged in as <strong><?= sanitize_input($admin_name) ?></strong>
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

    <!-- Simple Welcome Header -->
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h3 class="font-weight-bold text-dark mb-0">Welcome, <?= sanitize_input($admin_name) ?></h3>
    </div>

    <!-- Summary Stats -->
    <div class="row g-4 mb-5">
        <div class="col-md-3">
            <div class="card card-custom stat-card stat-total p-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <div>
                        <span class="text-uppercase text-muted small font-weight-bold">Total Requests</span>
                        <h2 class="font-weight-bold mb-0 mt-1"><?= $total_requests ?></h2>
                    </div>
                    <div class="fs-1 text-primary"><i class="fa-solid fa-folder-open"></i></div>
                </div>
                <div class="progress" style="height: 4px;">
                    <div class="progress-bar bg-primary" role="progressbar" style="width: 100%"></div>
                </div>
                <span class="small text-muted mt-2 d-block">Overall submissions received</span>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-custom stat-card stat-approved p-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <div>
                        <span class="text-uppercase text-muted small font-weight-bold">Approved</span>
                        <h2 class="font-weight-bold mb-0 mt-1"><?= $approved_requests ?></h2>
                    </div>
                    <div class="fs-1 text-success"><i class="fa-solid fa-circle-check"></i></div>
                </div>
                <?php 
                $approve_percent = $total_requests > 0 ? ($approved_requests / $total_requests) * 100 : 0; 
                ?>
                <div class="progress" style="height: 4px;">
                    <div class="progress-bar bg-success" role="progressbar" style="width: <?= $approve_percent ?>%"></div>
                </div>
                <span class="small text-muted mt-2 d-block"><?= number_format($approve_percent, 1) ?>% Clearance rate</span>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-custom stat-card stat-pending p-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <div>
                        <span class="text-uppercase text-muted small font-weight-bold">Pending / Progress</span>
                        <h2 class="font-weight-bold mb-0 mt-1"><?= $pending_requests ?></h2>
                    </div>
                    <div class="fs-1 text-info"><i class="fa-solid fa-spinner fa-spin"></i></div>
                </div>
                <?php 
                $pending_percent = $total_requests > 0 ? ($pending_requests / $total_requests) * 100 : 0; 
                ?>
                <div class="progress" style="height: 4px;">
                    <div class="progress-bar bg-info" role="progressbar" style="width: <?= $pending_percent ?>%"></div>
                </div>
                <span class="small text-muted mt-2 d-block"><?= number_format($pending_percent, 1) ?>% Awaiting action</span>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card card-custom stat-card stat-rejected p-4">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <div>
                        <span class="text-uppercase text-muted small font-weight-bold">Rejected</span>
                        <h2 class="font-weight-bold mb-0 mt-1"><?= $rejected_requests ?></h2>
                    </div>
                    <div class="fs-1 text-danger"><i class="fa-solid fa-circle-xmark"></i></div>
                </div>
                <?php 
                $reject_percent = $total_requests > 0 ? ($rejected_requests / $total_requests) * 100 : 0; 
                ?>
                <div class="progress" style="height: 4px;">
                    <div class="progress-bar bg-danger" role="progressbar" style="width: <?= $reject_percent ?>%"></div>
                </div>
                <span class="small text-muted mt-2 d-block"><?= number_format($reject_percent, 1) ?>% Denied applications</span>
            </div>
        </div>
    </div>

    <!-- Clearance Request Logs (Full Width) -->
    <div class="card card-custom p-4 bg-white">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center mb-4 gap-3">
            <h4 class="font-weight-bold text-dark mb-0"><i class="fa-solid fa-receipt me-2 text-primary"></i>Clearance Requests</h4>
            
            <!-- Search and Filter Controls -->
            <div class="d-flex gap-2 flex-grow-1 flex-sm-grow-0 max-width-600">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white border-end-0"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                    <input type="text" id="searchReq" class="form-control border-start-0" placeholder="Search student or matric...">
                </div>
                <select id="statusFilter" class="form-select form-select-sm" style="width: 130px;">
                    <option value="">All Statuses</option>
                    <option value="pending">Pending</option>
                    <option value="approved">Approved</option>
                    <option value="rejected">Rejected</option>
                </select>
            </div>
        </div>
        
        <?php if (empty($all_requests)): ?>
            <div class="text-center py-5 my-4">
                <span class="fa-stack fa-2x text-muted mb-3">
                    <i class="fa-solid fa-circle fa-stack-2x text-light"></i>
                    <i class="fa-solid fa-inbox fa-stack-1x"></i>
                </span>
                <h5>No clearance requests found in the system.</h5>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="requestsTable">
                    <thead>
                        <tr>
                            <th scope="col">Student</th>
                            <th scope="col">Matric Number</th>
                            <th scope="col">Submission Date</th>
                            <th scope="col">Overall Status</th>
                            <th scope="col" class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($all_requests as $req): ?>
                            <?php 
                            // Generate initials for avatar
                            $words = explode(' ', $req['student_name']);
                            $initials = '';
                            if (count($words) >= 2) {
                                $initials = strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
                            } else {
                                $initials = strtoupper(substr($req['student_name'], 0, 2));
                            }
                            
                            // Clean status strings
                            $status = strtolower($req['status']);
                            $status_label = $status;
                            if ($status === 'in_progress') {
                                $status_label = 'pending'; // UI groups in_progress and pending together
                            }
                            ?>
                            <tr data-student="<?= htmlspecialchars(strtolower($req['student_name'])) ?>" data-matric="<?= htmlspecialchars(strtolower($req['matric_no'])) ?>" data-status="<?= $status_label ?>">
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="avatar-circle"><?= $initials ?></div>
                                        <div>
                                            <span class="font-weight-semibold text-dark d-block"><?= sanitize_input($req['student_name']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td><code><?= sanitize_input($req['matric_no']) ?></code></td>
                                <td><?= date('d M Y, h:i A', strtotime($req['created_at'])) ?></td>
                                <td>
                                    <?php 
                                    $badge_class = 'badge-' . $status_label;
                                    $status_text = ucwords(str_replace('_', ' ', $req['status']));
                                    ?>
                                    <span class="status-dot-badge <?= $badge_class ?>"><?= $status_text ?></span>
                                </td>
                                <td class="text-end">
                                    <a href="override.php?request_id=<?= $req['request_id'] ?>" class="btn btn-outline-primary btn-sm px-3 rounded-pill">
                                        <i class="fa-solid fa-sliders"></i> Override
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

<!-- Real-time Filter Script -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('searchReq');
    const statusFilter = document.getElementById('statusFilter');
    const tableRows = document.querySelectorAll('#requestsTable tbody tr');

    function filterTable() {
        const searchTerm = searchInput.value.toLowerCase().trim();
        const selectedStatus = statusFilter.value;

        tableRows.forEach(row => {
            const student = row.getAttribute('data-student') || '';
            const matric = row.getAttribute('data-matric') || '';
            const status = row.getAttribute('data-status') || '';

            const matchesSearch = student.includes(searchTerm) || matric.includes(searchTerm);
            const matchesStatus = !selectedStatus || status === selectedStatus;

            if (matchesSearch && matchesStatus) {
                row.style.display = '';
            } else {
                row.style.display = 'none';
            }
        });
    }

    if (searchInput) searchInput.addEventListener('input', filterTable);
    if (statusFilter) statusFilter.addEventListener('change', filterTable);
});
</script>
</body>
</html>
