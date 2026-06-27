<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Admin - CSV Student Bulk Importer
 */

set_time_limit(120);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

// Enforce admin role
require_role('admin');

$admin_id = $_SESSION['user_id'];
$admin_name = $_SESSION['full_name'];

// 1. Handle template download request
if (isset($_GET['download_template'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="student_import_template.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['full_name', 'matric_no', 'department_name', 'level']);
    fclose($output);
    exit();
}

$error_message = '';
$success_message = '';
$results = [
    'processed' => 0,
    'success' => 0,
    'failed' => 0,
    'details' => []
];

// Helper array to cache department UUIDs to avoid querying the DB repeatedly
$departments_cache = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!verify_csrf_token($csrf_token)) {
        $error_message = 'Security validation failed. Please try again.';
    } else {
        if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            $error_message = 'Please select a valid CSV file to upload.';
        } else {
            $file_tmp = $_FILES['csv_file']['tmp_name'];
            $file_name = $_FILES['csv_file']['name'];
            $extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

            if ($extension !== 'csv') {
                $error_message = 'Invalid file format. Only CSV files (.csv) are accepted.';
            } else {
                if (($handle = fopen($file_tmp, 'r')) !== false) {
                    // Read header row
                    $headers = fgetcsv($handle, 1000, ',');
                    
                    // Simple check on headers structure (allow trim and case-insensitivity)
                    $header_check = array_map(function($h) {
                        return strtolower(trim($h));
                    }, $headers);
                    
                    $required_headers = ['full_name', 'matric_no', 'department_name', 'level'];
                    $headers_valid = true;
                    
                    foreach ($required_headers as $req) {
                        if (!in_array($req, $header_check)) {
                            $headers_valid = false;
                            break;
                        }
                    }

                    if (!$headers_valid) {
                        $error_message = 'Invalid CSV structure. Make sure headers are: full_name, matric_no, department_name, level';
                        fclose($handle);
                    } else {
                        // Map headers to indices
                        $header_map = array_flip($header_check);
                        
                        $row_num = 1;
                        $default_password_hash = password_hash('12345', PASSWORD_BCRYPT, ['cost' => 12]);

                        // 1. Read all rows into memory first
                        $rows_data = [];
                        while (($row = fgetcsv($handle, 1000, ',')) !== false) {
                            if (count($row) < 4 || empty(trim(implode('', $row)))) {
                                continue;
                            }
                            $rows_data[] = $row;
                        }
                        fclose($handle);

                        // 2. Pre-fetch all existing matric numbers in bulk
                        $all_csv_matrics = [];
                        foreach ($rows_data as $row) {
                            $matric_no = trim($row[$header_map['matric_no']] ?? '');
                            if (!empty($matric_no)) {
                                $all_csv_matrics[] = $matric_no;
                            }
                        }

                        $existing_matrics = [];
                        if (!empty($all_csv_matrics)) {
                            $placeholders = implode(',', array_fill(0, count($all_csv_matrics), '?'));
                            $check_stmt = $pdo->prepare("SELECT LOWER(matric_no) FROM users WHERE LOWER(matric_no) IN ($placeholders)");
                            $check_stmt->execute($all_csv_matrics);
                            $existing_matrics = $check_stmt->fetchAll(PDO::FETCH_COLUMN);
                        }

                        // 3. Process each row inside a SINGLE transaction
                        $pdo->beginTransaction();
                        try {
                            $insert_stmt = $pdo->prepare("
                                INSERT INTO users (full_name, matric_no, role, department_id, academic_program, level, password_hash, password_changed, created_at)
                                VALUES (?, ?, 'student', NULL, ?, ?, ?, FALSE, TIMEZONE('Africa/Lagos', NOW()))
                                RETURNING user_id
                            ");

                            $audit_stmt = $pdo->prepare("
                                INSERT INTO audit_logs (user_id, action, affected_table, affected_record_id, timestamp)
                                VALUES (?, 'STUDENT_IMPORTED', 'users', ?, TIMEZONE('Africa/Lagos', NOW()))
                            ");

                            foreach ($rows_data as $row) {
                                $row_num++;
                                $results['processed']++;

                                $full_name = trim($row[$header_map['full_name']] ?? '');
                                $matric_no = trim($row[$header_map['matric_no']] ?? '');
                                $dept_name = trim($row[$header_map['department_name']] ?? '');
                                $level = trim($row[$header_map['level']] ?? '');

                                // Basic validation
                                if (empty($full_name) || empty($matric_no)) {
                                    $results['failed']++;
                                    $results['details'][] = [
                                        'row' => $row_num,
                                        'status' => 'failed',
                                        'name' => $full_name ?: 'N/A',
                                        'matric' => $matric_no ?: 'N/A',
                                        'reason' => 'Full Name and Matric Number are required.'
                                    ];
                                    continue;
                                }

                                // Check existence in memory
                                if (in_array(strtolower($matric_no), $existing_matrics)) {
                                    $results['failed']++;
                                    $results['details'][] = [
                                        'row' => $row_num,
                                        'status' => 'failed',
                                        'name' => $full_name,
                                        'matric' => $matric_no,
                                        'reason' => "Matric number '{$matric_no}' already exists in database."
                                    ];
                                    continue;
                                }

                                // Insert user
                                $insert_stmt->execute([
                                    $full_name,
                                    $matric_no,
                                    $dept_name ?: 'Computer Science',
                                    $level ?: '100L',
                                    $default_password_hash
                                ]);
                                $new_user_id = $insert_stmt->fetchColumn();

                                // Audit log
                                $audit_stmt->execute([$admin_id, $new_user_id]);

                                $results['success']++;
                                $results['details'][] = [
                                    'row' => $row_num,
                                    'status' => 'success',
                                    'name' => $full_name,
                                    'matric' => $matric_no,
                                    'dept' => $dept_name,
                                    'level' => $level ?: '100L'
                                ];
                            }

                            $pdo->commit();
                            $success_message = "Successfully processed import. {$results['success']} students successfully imported out of {$results['processed']} records.";
                        } catch (Exception $e) {
                            if ($pdo->inTransaction()) {
                                $pdo->rollBack();
                            }
                            $error_message = "Failed to run transaction: " . $e->getMessage();
                        }
                    }
                } else {
                    $error_message = 'Failed to open the uploaded file.';
                }
            }
        }
    }
}

$csrf_token = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import Students - OASCS</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .results-table {
            max-height: 500px;
            overflow-y: auto;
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
                    <a class="nav-link active font-weight-semibold text-primary" href="/admin/import_students.php"><i class="fa-solid fa-file-import me-1"></i>Import Students</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link text-muted" href="/admin/audit.php"><i class="fa-solid fa-clock-rotate-left me-1"></i>Audit Log</a>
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

<div class="container my-5" style="max-width: 900px;">
    <h3 class="font-weight-bold text-dark mb-4"><i class="fa-solid fa-file-import text-primary me-2"></i>Bulk Student CSV Import</h3>
    <p class="text-muted mt-n3 mb-4">Quickly register multiple student accounts in the system. Imported student profiles are configured with default passwords `12345` and prompted to change it on their first login.</p>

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

    <div class="row g-4">
        <!-- Import Form Card -->
        <div class="col-md-5">
            <div class="card card-custom p-4 bg-white mb-4">
                <h5 class="font-weight-bold text-dark mb-3"><i class="fa-solid fa-upload text-primary me-2"></i>Upload File</h5>
                
                <form action="import_students.php" method="POST" enctype="multipart/form-data" class="mb-4">
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    
                    <div class="mb-4">
                        <label for="csv_file" class="form-label small text-muted">Select CSV Document Only</label>
                        <input class="form-control" type="file" id="csv_file" name="csv_file" accept=".csv" required>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-primary rounded-pill shadow-sm py-2">
                            <i class="fa-solid fa-file-excel me-2"></i>Process Import
                        </button>
                    </div>
                </form>

                <hr>

                <h6 class="font-weight-bold text-dark mb-2">Instructions & Templates</h6>
                <p class="text-muted small">Your CSV file must include columns precisely matching the template headers.</p>
                
                <div class="d-grid gap-2">
                    <a href="?download_template=1" class="btn btn-outline-secondary btn-sm rounded-pill text-start px-3">
                        <i class="fa-solid fa-download me-2 text-primary"></i>Download CSV Template
                    </a>
                    <a href="/seed_students.csv" download class="btn btn-outline-secondary btn-sm rounded-pill text-start px-3">
                        <i class="fa-solid fa-seedling me-2 text-success"></i>Download Demo Seed File (25 Records)
                    </a>
                </div>
            </div>
            
            <div class="card card-custom p-4 bg-white">
                <h6 class="font-weight-bold text-dark mb-2"><i class="fa-solid fa-triangle-exclamation text-warning me-2"></i>Demo Notice</h6>
                <p class="small text-muted mb-0">For demonstrating student workflows: once student listings are imported, you can log in as any imported student using their <strong>matric number</strong> and default password <strong>12345</strong>.</p>
            </div>
        </div>

        <!-- Import Summary and Results -->
        <div class="col-md-7">
            <div class="card card-custom p-4 bg-white h-100">
                <h5 class="font-weight-bold text-dark mb-4"><i class="fa-solid fa-chart-simple text-primary me-2"></i>Import Summary</h5>
                
                <?php if ($results['processed'] === 0): ?>
                    <div class="text-center py-5">
                        <span class="fa-stack fa-2x text-muted mb-3">
                            <i class="fa-solid fa-circle fa-stack-2x text-light"></i>
                            <i class="fa-solid fa-inbox fa-stack-1x"></i>
                        </span>
                        <h6 class="text-muted">No files processed yet. Upload a CSV to view the summary.</h6>
                    </div>
                <?php else: ?>
                    <div class="row text-center mb-4 g-2">
                        <div class="col-4">
                            <div class="border rounded p-2 bg-light">
                                <span class="d-block small text-muted font-weight-semibold">Processed</span>
                                <h3 class="font-weight-bold mb-0 text-dark"><?= $results['processed'] ?></h3>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="border rounded p-2 bg-success bg-opacity-10 border-success">
                                <span class="d-block small text-success font-weight-semibold">Successful</span>
                                <h3 class="font-weight-bold mb-0 text-success"><?= $results['success'] ?></h3>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="border rounded p-2 bg-danger bg-opacity-10 border-danger">
                                <span class="d-block small text-danger font-weight-semibold">Skipped / Failed</span>
                                <h3 class="font-weight-bold mb-0 text-danger"><?= $results['failed'] ?></h3>
                            </div>
                        </div>
                    </div>

                    <h6 class="font-weight-bold text-dark mb-3">Log Details</h6>
                    <div class="results-table table-responsive border rounded">
                        <table class="table table-striped table-hover align-middle mb-0 small">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th scope="col" class="text-center" style="width: 10%;">Row</th>
                                    <th scope="col" style="width: 30%;">Matric No</th>
                                    <th scope="col" style="width: 25%;">Status</th>
                                    <th scope="col" style="width: 35%;">Detail / Reason</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($results['details'] as $detail): ?>
                                    <tr>
                                        <td class="text-center font-weight-bold"><?= $detail['row'] ?></td>
                                        <td><code><?= sanitize_input($detail['matric']) ?></code></td>
                                        <td>
                                            <?php if ($detail['status'] === 'success'): ?>
                                                <span class="badge bg-success bg-opacity-10 text-success border border-success px-2 py-1"><i class="fa-solid fa-circle-check me-1"></i>Imported</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger bg-opacity-10 text-danger border border-danger px-2 py-1"><i class="fa-solid fa-circle-xmark me-1"></i>Skipped</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($detail['status'] === 'success'): ?>
                                                <span class="text-muted"><?= sanitize_input($detail['name']) ?> (<?= sanitize_input($detail['dept']) ?> - <?= sanitize_input($detail['level']) ?>)</span>
                                            <?php else: ?>
                                                <span class="text-danger"><?= sanitize_input($detail['reason']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
