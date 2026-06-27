<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Officer Review Page
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

// Enforce officer role
require_role('officer');

$officer_id = $_SESSION['user_id'];
$department_id = $_SESSION['department_id'] ?? '';
$item_id = $_GET['item_id'] ?? '';

if (empty($item_id)) {
    $_SESSION['error_message'] = 'No clearance item selected.';
    header('Location: dashboard.php');
    exit();
}

$clearance_item = null;

try {
    // Fetch clearance item details and student details
    $stmt = $pdo->prepare("
        SELECT ci.*, d.department_name, 
               cr.created_at AS request_date, cr.request_id,
               u.full_name AS student_name, u.matric_no, u.email AS student_email, u.user_id AS student_user_id
        FROM clearance_items ci
        JOIN departments d ON ci.department_id = d.department_id
        JOIN clearance_requests cr ON ci.request_id = cr.request_id
        JOIN users u ON cr.student_id = u.user_id
        WHERE ci.item_id = ?
    ");
    $stmt->execute([$item_id]);
    $clearance_item = $stmt->fetch();

    if (!$clearance_item) {
        $_SESSION['error_message'] = 'Clearance item not found.';
        header('Location: dashboard.php');
        exit();
    }

    // Security check: ensure officer department matches the item's department
    if ($clearance_item['department_id'] !== $department_id) {
        $_SESSION['error_message'] = 'Access Denied: You cannot review items for another department.';
        header('Location: dashboard.php');
        exit();
    }

    // Verify item is currently pending
    if ($clearance_item['status'] !== 'pending') {
        $_SESSION['error_message'] = 'This clearance item has already been processed.';
        header('Location: dashboard.php');
        exit();
    }

} catch (PDOException $e) {
    $_SESSION['error_message'] = 'Database error: ' . $e->getMessage();
    header('Location: dashboard.php');
    exit();
}

$uploaded_document = null;
$signed_document_url = '';
if ($clearance_item) {
    try {
        $doc_stmt = $pdo->prepare("SELECT * FROM clearance_documents WHERE item_id = ? LIMIT 1");
        $doc_stmt->execute([$item_id]);
        $uploaded_document = $doc_stmt->fetch();
        
        if ($uploaded_document) {
            $supabase_url = SUPABASE_URL;
            $service_key = SUPABASE_SERVICE_KEY;
            $bucket_name = 'clearance-documents';
            $file_path = $uploaded_document['file_url'];
            
            $sign_api_url = "{$supabase_url}/storage/v1/object/sign/{$bucket_name}/{$file_path}";
            $payload = json_encode(['expiresIn' => 3600]);
            
            $ch = curl_init($sign_api_url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                "Authorization: Bearer {$service_key}",
                "Content-Type: application/json"
            ]);
            
            $response = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($http_code >= 200 && $http_code < 300) {
                $resp_data = json_decode($response, true);
                $signed_path = $resp_data['signedURL'] ?? $resp_data['signedUrl'] ?? '';
                if (!empty($signed_path)) {
                    if (strpos($signed_path, 'http') === 0) {
                        $signed_document_url = $signed_path;
                    } elseif (strpos($signed_path, '/storage/v1/') === 0) {
                        $signed_document_url = rtrim($supabase_url, '/') . $signed_path;
                    } else {
                        $signed_document_url = rtrim($supabase_url, '/') . '/storage/v1' . $signed_path;
                    }
                }
            } else {
                error_log("Failed to generate Supabase signed URL. Code: {$http_code}. Response: {$response}");
            }
        }
    } catch (PDOException $e) {
        error_log("Failed to fetch clearance document: " . $e->getMessage());
    }
}

$error_message = '';

// Handle review decisions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf_token = $_POST['csrf_token'] ?? '';
    
    if (!verify_csrf_token($csrf_token)) {
        $error_message = 'Security validation failed. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'approve') {
            try {
                $pdo->beginTransaction();

                // 1. Update status
                $update_stmt = $pdo->prepare("
                    UPDATE clearance_items 
                    SET status = 'approved', 
                        reviewed_by = ?, 
                        reviewed_at = TIMEZONE('Africa/Lagos', NOW())
                    WHERE item_id = ?
                ");
                $update_stmt->execute([$officer_id, $item_id]);

                // 2. Log audit
                log_audit($pdo, $officer_id, 'APPROVE_ITEM', 'clearance_items', $item_id);

                // 3. Send email to student
                $student_name = $clearance_item['student_name'];
                $dept_name = $clearance_item['department_name'];
                $student_email = $clearance_item['student_email'];
                
                $subject = "Clearance Approved — " . $dept_name;
                $body = "
                    <h3>Clearance Status Update</h3>
                    <p>Dear {$student_name},</p>
                    <p>Your clearance request for the <strong>{$dept_name}</strong> department has been <strong>APPROVED</strong>.</p>
                    <p>Please log in to your dashboard to monitor outstanding departments.</p>
                    <br>
                    <p>Caleb University Clearance System</p>
                ";
                
                $sys_message = "Your clearance request has been approved by the $dept_name.";
                
                create_notification($pdo, $clearance_item['student_user_id'], $sys_message, $student_email, $subject, $body);

                // 4. Check if all items in request are now approved
                $check_stmt = $pdo->prepare("SELECT status FROM clearance_items WHERE request_id = ?");
                $check_stmt->execute([$clearance_item['request_id']]);
                $all_items = $check_stmt->fetchAll();
                
                $all_approved = true;
                foreach ($all_items as $item) {
                    if ($item['status'] !== 'approved') {
                        $all_approved = false;
                        break;
                    }
                }
                
                if ($all_approved) {
                    $req_update = $pdo->prepare("
                        UPDATE clearance_requests 
                        SET status = 'approved', 
                            updated_at = TIMEZONE('Africa/Lagos', NOW()) 
                        WHERE request_id = ?
                    ");
                    $req_update->execute([$clearance_item['request_id']]);
                } else {
                    // Update overall status to 'in_progress' if not already
                    $req_update = $pdo->prepare("
                        UPDATE clearance_requests 
                        SET status = 'in_progress', 
                            updated_at = TIMEZONE('Africa/Lagos', NOW()) 
                        WHERE request_id = ?
                    ");
                    $req_update->execute([$clearance_item['request_id']]);
                }

                $pdo->commit();
                
                $_SESSION['success_message'] = "Clearance request for student {$clearance_item['student_name']} approved successfully.";
                header('Location: dashboard.php');
                exit();

            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error_message = 'Failed to approve clearance item: ' . $e->getMessage();
            }
        } elseif ($action === 'reject') {
            $reason = sanitize_input($_POST['rejection_reason'] ?? '');
            
            if (empty($reason)) {
                $error_message = 'Rejection reason is required.';
            } else {
                try {
                    $pdo->beginTransaction();

                    // 1. Update status
                    $update_stmt = $pdo->prepare("
                        UPDATE clearance_items 
                        SET status = 'rejected', 
                            rejection_reason = ?, 
                            reviewed_by = ?, 
                            reviewed_at = TIMEZONE('Africa/Lagos', NOW())
                        WHERE item_id = ?
                    ");
                    $update_stmt->execute([$reason, $officer_id, $item_id]);

                    // 2. Update overall request status to 'rejected'
                    $req_update = $pdo->prepare("
                        UPDATE clearance_requests 
                        SET status = 'rejected', 
                            updated_at = TIMEZONE('Africa/Lagos', NOW()) 
                        WHERE request_id = ?
                    ");
                    $req_update->execute([$clearance_item['request_id']]);

                    // 3. Log audit
                    log_audit($pdo, $officer_id, 'REJECT_ITEM', 'clearance_items', $item_id);

                    // 4. Send email to student
                    $student_name = $clearance_item['student_name'];
                    $dept_name = $clearance_item['department_name'];
                    $student_email = $clearance_item['student_email'];
                    
                    $subject = "Clearance Rejected — " . $dept_name;
                    $body = "
                        <h3>Clearance Status Update - REJECTED</h3>
                        <p>Dear {$student_name},</p>
                        <p>Your clearance request for the <strong>{$dept_name}</strong> department has been <strong>REJECTED</strong>.</p>
                        <p><strong>Reason:</strong> {$reason}</p>
                        <p>Please log in to your dashboard to resolve this objection and resubmit.</p>
                        <br>
                        <p>Caleb University Clearance System</p>
                    ";
                    
                    $sys_message = "Your clearance request was rejected by the $dept_name. Reason: $reason";
                    
                    create_notification($pdo, $clearance_item['student_user_id'], $sys_message, $student_email, $subject, $body);

                    $pdo->commit();
                    
                    $_SESSION['success_message'] = "Clearance request for student {$clearance_item['student_name']} has been rejected.";
                    header('Location: dashboard.php');
                    exit();

                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error_message = 'Failed to reject clearance item: ' . $e->getMessage();
                }
            }
        }
    }
}

// Generate CSRF token
$csrf_token = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Request - OASCS</title>
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .student-details {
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

<div class="container my-5" style="max-width: 800px;">
    <a href="dashboard.php" class="btn btn-link text-decoration-none text-muted mb-4 p-0">
        <i class="fa-solid fa-arrow-left me-2"></i>Back to Clearance Queue
    </a>

    <div class="card card-custom p-4 p-md-5 bg-white">
        <h2 class="font-weight-bold text-dark mb-4">Clearance Application Review</h2>
        <h5 class="text-muted mb-4"><i class="fa-solid fa-building-columns text-primary me-2"></i>Reviewing for: <strong><?= sanitize_input($clearance_item['department_name']) ?></strong></h5>

        <!-- Error Panel -->
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
                <i class="fa-solid fa-triangle-exclamation me-2"></i><?= $error_message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Student Profile Box -->
        <div class="p-4 rounded-3 student-details mb-4">
            <h5 class="font-weight-bold mb-3 text-dark"><i class="fa-solid fa-user me-2 text-primary"></i>Student Profile</h5>
            <div class="row g-3 text-muted">
                <div class="col-sm-6">
                    <span class="small d-block text-uppercase font-weight-bold text-black-50">Full Name</span>
                    <strong class="text-dark fs-5"><?= sanitize_input($clearance_item['student_name']) ?></strong>
                </div>
                <div class="col-sm-6">
                    <span class="small d-block text-uppercase font-weight-bold text-black-50">Matriculation Number</span>
                    <strong class="text-dark fs-5"><code><?= sanitize_input($clearance_item['matric_no']) ?></code></strong>
                </div>
                <div class="col-sm-6">
                    <span class="small d-block text-uppercase font-weight-bold text-black-50">Submission Date</span>
                    <strong class="text-dark"><?= date('F d, Y, h:i A', strtotime($clearance_item['request_date'])) ?></strong>
                </div>
            </div>
        </div>

        <!-- Resubmission Explanation Panel -->
        <?php if (!empty($clearance_item['resubmission_explanation'])): ?>
            <div class="card border-warning mb-4 bg-warning bg-opacity-10">
                <div class="card-header bg-warning text-dark font-weight-bold py-2">
                    <i class="fa-solid fa-arrows-rotate me-2"></i>Resubmission Explanatory Note
                </div>
                <div class="card-body py-3">
                    <p class="mb-0 text-dark">
                        <?= nl2br(sanitize_input($clearance_item['resubmission_explanation'])) ?>
                    </p>
                </div>
            </div>
        <?php endif; ?>

        <!-- Supporting Documents Panel -->
        <div class="card card-custom p-4 bg-light mb-4 border border-secondary border-opacity-10">
            <h5 class="font-weight-bold text-dark mb-3"><i class="fa-solid fa-file-shield text-primary me-2"></i>Supporting Documents</h5>
            <?php if ($uploaded_document): ?>
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                    <div>
                        <strong class="text-dark d-block"><?= sanitize_input($uploaded_document['file_name']) ?></strong>
                        <span class="text-muted small">Uploaded on <?= date('d M Y, h:i A', strtotime($uploaded_document['uploaded_at'])) ?></span>
                    </div>
                    <div>
                        <?php if (!empty($signed_document_url)): ?>
                            <a href="<?= $signed_document_url ?>" target="_blank" class="btn btn-outline-primary btn-sm rounded-pill px-4">
                                <i class="fa-solid fa-up-right-from-square me-2"></i>View Document
                            </a>
                        <?php else: ?>
                            <span class="text-danger small"><i class="fa-solid fa-triangle-exclamation me-1"></i>Unable to load secure preview URL</span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <?php 
                $ext = strtolower(pathinfo($uploaded_document['file_name'], PATHINFO_EXTENSION));
                $image_exts = ['jpg', 'jpeg', 'png', 'gif'];
                if (in_array($ext, $image_exts) && !empty($signed_document_url)):
                ?>
                    <div class="mt-3 text-center border rounded p-2 bg-white">
                        <span class="small d-block text-muted mb-2 text-start"><i class="fa-solid fa-image me-1"></i>Image Preview:</span>
                        <img src="<?= $signed_document_url ?>" alt="Supporting Document Preview" class="img-thumbnail" style="max-height: 250px; object-fit: contain;">
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <p class="text-muted mb-0 small"><i class="fa-solid fa-info-circle me-1"></i>No document uploaded by student.</p>
            <?php endif; ?>
        </div>

        <!-- Forms -->
        <div class="d-flex gap-3 justify-content-end mb-4">
            <!-- Approve Button Form -->
            <form action="review.php?item_id=<?= $item_id ?>" method="POST" class="d-inline">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="action" value="approve">
                <button type="submit" class="btn btn-success btn-lg px-4 rounded-pill shadow-sm" onclick="return confirm('Are you sure you want to APPROVE this student\'s clearance?');">
                    <i class="fa-solid fa-circle-check me-2"></i>Approve Clearance
                </button>
            </form>

            <!-- Toggle Reject Section -->
            <button type="button" class="btn btn-danger btn-lg px-4 rounded-pill shadow-sm" onclick="toggleRejectionForm()">
                <i class="fa-solid fa-circle-xmark me-2"></i>Reject Application
            </button>
        </div>

        <!-- Reject Form Panel -->
        <div id="reject-form-panel" style="display: none;" class="card border-danger mt-4 bg-danger bg-opacity-10 p-4 rounded-3">
            <h5 class="font-weight-bold text-danger mb-3"><i class="fa-solid fa-keyboard me-2"></i>Rejection Objections</h5>
            <form action="review.php?item_id=<?= $item_id ?>" method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <input type="hidden" name="action" value="reject">

                <div class="mb-3">
                    <label for="rejection_reason" class="form-label font-weight-semibold text-dark">Reason for rejection (required)</label>
                    <textarea class="form-control" id="rejection_reason" name="rejection_reason" rows="4" placeholder="Explain what the student needs to resolve..." required></textarea>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3" onclick="toggleRejectionForm()">Cancel</button>
                    <button type="submit" class="btn btn-danger btn-sm rounded-pill px-4">Submit Rejection</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function toggleRejectionForm() {
        const panel = document.getElementById('reject-form-panel');
        if (panel.style.display === 'none') {
            panel.style.display = 'block';
            document.getElementById('rejection_reason').focus();
            // Scroll to the reject panel
            panel.scrollIntoView({ behavior: 'smooth' });
        } else {
            panel.style.display = 'none';
        }
    }
</script>
</body>
</html>
