<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Student Clearance Document Management Page
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

require_role('student');

$student_id = $_SESSION['user_id'];
$request    = null;
$clearance_items = [];

// Fetch student details
try {
    $s_stmt = $pdo->prepare("
        SELECT *
        FROM users
        WHERE user_id = ? AND role = 'student' LIMIT 1
    ");
    $s_stmt->execute([$student_id]);
    $student = $s_stmt->fetch();

    // Fetch student's clearance request
    $stmt = $pdo->prepare("SELECT * FROM clearance_requests WHERE student_id = ? LIMIT 1");
    $stmt->execute([$student_id]);
    $request = $stmt->fetch();

    if ($request) {
        $items_stmt = $pdo->prepare("
            SELECT ci.*, d.department_name, cd.file_name, cd.uploaded_at AS doc_uploaded_at
            FROM clearance_items ci
            JOIN departments d ON ci.department_id = d.department_id
            LEFT JOIN clearance_documents cd ON ci.item_id = cd.item_id
            WHERE ci.request_id = ?
            ORDER BY d.department_name ASC
        ");
        $items_stmt->execute([$request['request_id']]);
        $clearance_items = $items_stmt->fetchAll();
    }
} catch (PDOException $e) {
    error_log("Documents Page Error: " . $e->getMessage());
}

// Redirect back if request doesn't exist
if (!$request) {
    header('Location: dashboard.php');
    exit();
}

$csrf_token = get_csrf_token();

// Department metadata
$dept_meta = [
    'academic affairs' => ['icon' => 'fa-graduation-cap',  'guide' => 'Upload your admission letter, and any required academic credentials. Your documents will be verified before approval.'],
    'bursary'          => ['icon' => 'fa-receipt',          'guide' => 'Upload your school fees payment receipt. The Bursary Office will verify your payment before granting clearance.'],
    'student affairs'  => ['icon' => 'fa-users',            'guide' => 'Upload proof of hostel allocation.'],
    'college'          => ['icon' => 'fa-building-columns', 'guide' => 'Upload your evidence of payment for departmental and college fee.'],
    'ict'              => ['icon' => 'fa-desktop',          'guide' => 'Complete your course registration, provide evidence of Global IT Certification (if required), and upload the certificate or course registration form.'],
    'counselling'      => ['icon' => 'fa-comments',         'guide' => 'Complete the online counselling form using the provided link and upload a screenshot of the successfully completed form.'],
    'library'          => ['icon' => 'fa-book-open',        'guide' => 'Visit the library for clearance verification.'],
    'medical'          => ['icon' => 'fa-heart-pulse',      'guide' => 'Upload your medical card number.'],
];

// Determine initially active item based on GET query
$active_item_id = $_GET['item_id'] ?? '';
$active_dept_name = $_GET['dept'] ?? '';

$active_item = null;
if (!empty($active_item_id)) {
    foreach ($clearance_items as $item) {
        if ($item['item_id'] === $active_item_id) {
            $active_item = $item;
            break;
        }
    }
} elseif (!empty($active_dept_name)) {
    foreach ($clearance_items as $item) {
        if (strcasecmp($item['department_name'], $active_dept_name) === 0) {
            $active_item = $item;
            break;
        }
    }
}

if (!$active_item && !empty($clearance_items)) {
    $active_item = $clearance_items[0]; // Default to first
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Clearance Documents — OASCS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        :root {
            --font-head: 'Plus Jakarta Sans', sans-serif;
            --font-body: 'Inter', sans-serif;
            --col-approved:  #22c55e;
            --col-reviewing: #f59e0b;
            --col-rejected:  #ef4444;
            --col-pending:   #cbd5e1;
            --col-surface:   #ffffff;
            --col-bg:        #f4f7f9;
            --col-border:    #e2e8f0;
            --col-text:      #1e293b;
            --col-muted:     #64748b;
            --col-brand:     #3db166;
            --col-brand-dk:  #2e8f50;
            --col-green:     #3db166;
            --radius-card:   10px;
        }

        body {
            font-family: var(--font-body);
            background: var(--col-bg);
            color: var(--col-text);
            -webkit-font-smoothing: antialiased;
        }

        .navbar-custom { background: #fff !important; border-bottom: 1px solid var(--col-border) !important; }
        .nav-welcome   { font-family: var(--font-body); font-size: .82rem; color: var(--col-muted); }
        .nav-welcome strong { color: var(--col-text); font-weight: 600; }

        .page-wrap { max-width: 1040px; margin: 0 auto; padding: 28px 16px 60px; }

        .page-heading { margin-bottom: 24px; }
        .page-heading h1 {
            font-family: var(--font-head);
            font-size: 1.55rem;
            font-weight: 800;
            color: var(--col-text);
            margin: 0 0 3px;
        }
        .page-heading .sub { font-size: .82rem; color: var(--col-muted); }

        .card-upload {
            border: 1px solid var(--col-border) !important;
            border-radius: var(--radius-card);
            background: var(--col-surface);
            padding: 24px;
            margin-bottom: 24px;
        }

        .card-upload h4 {
            font-family: var(--font-head);
            font-weight: 800;
            font-size: 1.05rem;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--col-brand-dk);
            margin-bottom: 20px;
            border-bottom: 2px solid var(--col-border);
            padding-bottom: 10px;
        }

        /* Tabs list styling */
        .dept-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 20px;
            border-bottom: 1px solid var(--col-border);
            padding-bottom: 12px;
        }

        .dept-tab-btn {
            font-family: var(--font-head);
            font-weight: 700;
            font-size: .8rem;
            background: var(--col-surface);
            color: var(--col-text);
            border: 1px solid var(--col-border);
            border-radius: 8px;
            padding: 8px 14px;
            cursor: pointer;
            transition: all .15s ease-in-out;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none !important;
        }

        .dept-tab-btn:hover {
            border-color: var(--col-brand);
            background: rgba(22, 138, 173, 0.03);
            color: var(--col-brand-dk);
        }

        .dept-tab-btn.active {
            background: var(--col-brand) !important;
            color: #fff !important;
            border-color: var(--col-brand) !important;
        }

        .tab-badge {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            display: inline-block;
        }
        .tab-badge.approved  { background: var(--col-approved); }
        .tab-badge.reviewing { background: var(--col-reviewing); }
        .tab-badge.rejected  { background: var(--col-rejected); }
        .tab-badge.pending   { background: #cbd5e1; }

        /* Document Manager Panel */
        .manager-panel {
            background: var(--col-surface);
            border: 1px solid var(--col-border);
            border-radius: var(--radius-card);
            padding: 24px;
            min-height: 280px;
            display: flex;
            flex-direction: column;
        }

        .manager-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 18px;
            border-bottom: 1px solid var(--col-border);
            padding-bottom: 12px;
            flex-wrap: wrap;
            gap: 10px;
        }

        .manager-header h3 {
            font-family: var(--font-head);
            font-weight: 800;
            font-size: 1.15rem;
            color: var(--col-text);
            margin: 0;
        }

        .status-pill {
            font-size: .68rem; font-weight: 700; text-transform: uppercase;
            letter-spacing: .06em; padding: 4px 12px; border-radius: 99px;
            display: inline-flex; align-items: center; gap: 4px;
        }
        .status-pill.approved  { background: #dcfce7; color: #15803d; }
        .status-pill.reviewing { background: #fef3c7; color: #d97706; }
        .status-pill.rejected  { background: #fee2e2; color: #b91c1c; }
        .status-pill.pending   { background: #f1f5f9; color: #64748b; }

        .rejection-box {
            background: #fee2e2; border: 1px solid #fecaca;
            border-radius: 8px; padding: 14px 16px;
            font-size: .82rem; color: #991b1b; margin-bottom: 20px;
        }

        .approved-notice {
            background: #dcfce7; border: 1px solid #bbf7d0;
            border-radius: 8px; padding: 14px 16px;
            font-size: .82rem; color: #15803d; margin-bottom: 20px;
            display: flex; align-items: center; gap: 8px;
        }

        .placeholder-box {
            background: #f8fafc;
            border: 1px dashed var(--col-border);
            border-radius: 8px;
            padding: 44px 20px;
            text-align: center;
            color: var(--col-muted);
            font-size: .82rem;
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            margin-bottom: 18px;
        }

        .placeholder-box i {
            font-size: 1.8rem;
            color: #cbd5e1;
            margin-bottom: 8px;
        }

        .doc-info-card {
            background: #f8fafc;
            border: 1px solid var(--col-border);
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 18px;
        }

        .btn-action {
            font-family: var(--font-head);
            font-weight: 700;
            font-size: .78rem;
            border-radius: 6px;
            padding: 6px 14px;
        }

        .guidelines-box {
            background: rgba(22, 138, 173, 0.03);
            border: 1px solid rgba(22, 138, 173, 0.1);
            border-radius: 8px;
            padding: 14px 16px;
            margin-top: auto;
        }
        .guidelines-box h6 {
            font-family: var(--font-head);
            font-weight: 700;
            font-size: .78rem;
            text-transform: uppercase;
            letter-spacing: .02em;
            color: var(--col-brand-dk);
            margin-bottom: 5px;
        }
        .guidelines-box p { font-size: .76rem; color: var(--col-muted); margin: 0; }

        .disabled-overlay-msg {
            background: #f8fafc;
            border: 1px solid var(--col-border);
            border-radius: 8px;
            padding: 12px 14px;
            font-size: .78rem;
            color: var(--col-muted);
            text-align: center;
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-custom py-2">
    <div class="container-fluid px-3 px-md-4" style="max-width: 1040px; margin: 0 auto;">
        <a class="navbar-brand d-flex align-items-center" href="/student/dashboard.php">
            <img src="/assets/img/caleb_header_logo.jpg" alt="Caleb University" style="height: 42px; width: auto;">
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse justify-content-end" id="navbarNav">
            <div class="nav-welcome me-3 d-none d-lg-block">
                <strong><?= sanitize_input($_SESSION['full_name']) ?></strong>
                &nbsp;·&nbsp;<?= sanitize_input($_SESSION['matric_no']) ?>
            </div>
            <a href="dashboard.php" class="btn btn-sm rounded-pill me-2" style="font-size:.78rem;font-family:var(--font-body);font-weight:600;border:1px solid var(--col-border);color:var(--col-text);padding:5px 14px;">
                <i class="fa-solid fa-house me-1"></i>Dashboard
            </a>
            <a href="profile.php" class="btn btn-sm rounded-pill me-2" style="font-size:.78rem;font-family:var(--font-body);font-weight:600;border:1px solid var(--col-border);color:var(--col-text);padding:5px 14px;">
                <i class="fa-regular fa-user me-1"></i>Profile
            </a>
            <a href="/auth/logout.php" class="btn btn-sm rounded-pill" style="font-size:.78rem;font-family:var(--font-body);font-weight:600;border:1px solid var(--col-border);color:var(--col-muted);padding:5px 14px;">
                <i class="fa-solid fa-right-from-bracket me-1"></i>Logout
            </a>
        </div>
    </div>
</nav>

<div class="page-wrap">
    <!-- Breadcrumb / Back button -->
    <a href="dashboard.php" class="btn btn-link text-decoration-none text-muted mb-3 p-0" style="font-size:.82rem;">
        <i class="fa-solid fa-arrow-left me-1"></i>Back to Clearance Summary
    </a>

    <!-- Page Heading -->
    <div class="page-heading">
        <h1>Clearance Workspaces</h1>
        <div class="sub">
            Upload files and manage requirements for all 8 clearance offices.
        </div>
    </div>

    <!-- Main Layout -->
    <div class="row g-4">
        
        <!-- Left Column: Upload Form -->
        <div class="col-lg-4 col-md-5">
            <div class="card-upload">
                <h4>Upload Document</h4>
                
                <!-- Upload form element -->
                <form id="uploadForm" enctype="multipart/form-data" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                    
                    <!-- Department selection (synchronized with tabs) -->
                    <div class="mb-3 d-md-none">
                        <label for="dept_selector" class="form-label">Department Office</label>
                        <select class="form-select form-select-sm" id="dept_selector" name="item_id">
                            <?php foreach ($clearance_items as $item): ?>
                                <option value="<?= $item['item_id'] ?>" <?= $item['item_id'] === $active_item['item_id'] ? 'selected' : '' ?>>
                                    <?= sanitize_input($item['department_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Custom Document Name -->
                    <div class="mb-3" id="doc-name-group">
                        <label for="document_name" class="form-label">Document Name</label>
                        <input type="text" class="form-control form-control-sm" id="document_name" name="document_name" placeholder="e.g. Bursary Clearance Receipt 2026">
                    </div>

                    <!-- File input -->
                    <div class="mb-3" id="file-input-group">
                        <label for="doc_file" class="form-label">Choose File</label>
                        <input class="form-control form-control-sm" type="file" id="doc_file" name="doc_file" accept=".pdf,.jpg,.jpeg,.png" required>
                        <div class="form-text mt-1" style="font-size:.68rem;">PDF, JPG, PNG &middot; Max 5MB</div>
                    </div>

                    <!-- Actions -->
                    <div id="upload-actions-wrap">
                        <button type="submit" class="btn btn-sm w-100 btn-primary" id="upload-btn" style="padding:10px;">
                            <i class="fa-solid fa-cloud-arrow-up me-2"></i>Upload File
                        </button>
                    </div>
                </form>

                <!-- Message if approved -->
                <div id="approved-upload-msg" class="disabled-overlay-msg mt-3" style="display:none;">
                    <i class="fa-solid fa-circle-check text-success me-1"></i>This office is already approved. No uploads needed.
                </div>
            </div>
        </div>

        <!-- Right Column: Tabs & Document display -->
        <div class="col-lg-8 col-md-7">
            <!-- Dynamic Tab Navigation Bar -->
            <div class="dept-tabs d-none d-md-flex">
                <?php foreach ($clearance_items as $item):
                    $name_lower  = strtolower(trim($item['department_name']));
                    $meta        = $dept_meta[$name_lower] ?? ['icon' => 'fa-building', 'guide' => ''];
                    $has_doc     = !empty($item['file_name']);

                    $badge_class = 'pending';
                    if ($item['status'] === 'approved')       $badge_class = 'approved';
                    elseif ($item['status'] === 'rejected')   $badge_class = 'rejected';
                    elseif ($has_doc)                         $badge_class = 'reviewing';
                ?>
                    <a href="?item_id=<?= $item['item_id'] ?>" 
                       class="dept-tab-btn <?= $item['item_id'] === $active_item['item_id'] ? 'active' : '' ?>"
                       id="tab-<?= $item['item_id'] ?>"
                       data-item-id="<?= $item['item_id'] ?>"
                       onclick="switchActiveTab(event, '<?= $item['item_id'] ?>')">
                        <i class="fa-solid <?= $meta['icon'] ?>"></i>
                        <span><?= sanitize_input($item['department_name']) ?></span>
                        <span class="tab-badge <?= $badge_class ?>" id="badge-<?= $item['item_id'] ?>"></span>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Tab Content / Manager Panel -->
            <div class="manager-panel" id="managerPanel">
                <!-- Header details -->
                <div class="manager-header">
                    <h3>
                        <i id="mgr-dept-icon" class="fa-solid fa-building-columns me-2" style="color:var(--col-brand);"></i>
                        <span id="mgr-dept-name"></span>
                    </h3>
                    <span id="mgr-status-pill" class="status-pill pending">Pending</span>
                </div>

                <!-- Rejection Alert -->
                <div id="mgr-rejection-box" class="rejection-box" style="display:none;">
                    <i class="fa-solid fa-triangle-exclamation me-1"></i>
                    <strong>Officer remark:</strong> <span id="mgr-rejection-reason"></span>
                </div>

                <!-- Approved Notice -->
                <div id="mgr-approved-notice" class="approved-notice" style="display:none;">
                    <i class="fa-solid fa-circle-check me-1"></i>This office has approved your clearance.
                </div>

                <!-- Document Details Box -->
                <div id="mgr-doc-details" class="doc-info-card" style="display:none;">
                    <div class="d-flex align-items-center mb-3">
                        <i class="fa-solid fa-file-shield text-success me-3" style="font-size:1.4rem;"></i>
                        <div style="min-width:0; flex:1;">
                            <strong class="text-dark d-block text-truncate" id="mgr-doc-name" style="font-size:.85rem;"></strong>
                            <span class="text-muted small d-block" id="mgr-doc-date" style="font-size:.72rem; margin-top:2px;"></span>
                        </div>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <a id="mgr-view-btn" href="#" target="_blank" class="btn btn-sm btn-outline-primary btn-action">
                            <i class="fa-solid fa-up-right-from-square me-1"></i>View File
                        </a>
                        <button id="mgr-delete-btn" class="btn btn-sm btn-outline-danger btn-action" onclick="deleteDocument()">
                            <i class="fa-solid fa-trash me-1"></i>Delete File
                        </button>
                    </div>
                </div>

                <!-- Empty State (No Document Uploaded) -->
                <div id="mgr-empty-state" class="placeholder-box" style="display:none;">
                    <i class="fa-solid fa-folder-open mb-2"></i>
                    <strong class="text-dark d-block mb-1">No documents uploaded yet</strong>
                    <span>Use the upload form on the left to submit a supporting file.</span>
                </div>

                <!-- Guidelines Card -->
                <div class="guidelines-box">
                    <h6 id="mgr-guide-title">Guidelines</h6>
                    <p id="mgr-guide-text"></p>
                </div>
            </div>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Load workspace data into JS
const clearanceItems = <?= json_encode($clearance_items) ?>;
const deptMeta = <?= json_encode($dept_meta) ?>;
let activeItemId = '<?= $active_item['item_id'] ?>';

document.addEventListener('DOMContentLoaded', () => {
    // Render the initial active item details
    renderManagerPanel(activeItemId);
    
    // Attach listener to dropdown to sync with tabs
    document.getElementById('dept_selector').addEventListener('change', function() {
        const itemId = this.value;
        switchActiveTab(null, itemId);
    });

    // Upload form submit handler
    document.getElementById('uploadForm').addEventListener('submit', function(e) {
        e.preventDefault();
        
        const fileInput = document.getElementById('doc_file');
        if (!fileInput.files.length) {
            alert('Please select a file to upload.');
            return;
        }

        const btn = document.getElementById('upload-btn');
        const orig = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-2"></i>Uploading…';

        fetch('upload_document.php', {
            method: 'POST',
            body: new FormData(this)
        })
        .then(r => r.json())
        .then(data => {
            btn.disabled = false;
            btn.innerHTML = orig;
            
            if (data.success) {
                // Reload page to reflect successful upload and new status state
                window.location.href = '?item_id=' + document.getElementById('dept_selector').value;
            } else {
                alert('Upload failed: ' + data.error);
            }
        })
        .catch(() => {
            btn.disabled = false;
            btn.innerHTML = orig;
            alert('Network error. Please try again.');
        });
    });
});

// Switches tabs and dropdown
function switchActiveTab(e, itemId) {
    if (e) {
        e.preventDefault();
    }
    
    activeItemId = itemId;
    
    // Update active class on tab buttons
    document.querySelectorAll('.dept-tab-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    
    const activeBtn = document.getElementById('tab-' + itemId);
    if (activeBtn) {
        activeBtn.classList.add('active');
    }
    
    // Sync the dropdown selector
    const selector = document.getElementById('dept_selector');
    if (selector) {
        selector.value = itemId;
    }
    
    // Re-render the manager panel details
    renderManagerPanel(itemId);

    // Update query params without reloading the page (helps with back button)
    const newUrl = window.location.protocol + "//" + window.location.host + window.location.pathname + '?item_id=' + itemId;
    window.history.pushState({ path: newUrl }, '', newUrl);
}

// Renders panel and locks form if approved
function renderManagerPanel(itemId) {
    const item = clearanceItems.find(i => i.item_id === itemId);
    if (!item) return;

    const nameLower = item.department_name.toLowerCase().trim();
    const meta = deptMeta[nameLower] || { icon: 'fa-building', guide: 'Upload the required document.' };
    const hasDoc = item.file_name && item.file_name !== '';

    // Header
    document.getElementById('mgr-dept-name').textContent = item.department_name;
    document.getElementById('mgr-dept-icon').className = `fa-solid ${meta.icon} me-2`;

    // Guidelines text
    document.getElementById('mgr-guide-text').textContent = meta.guide;
    document.getElementById('mgr-guide-title').textContent = item.department_name + ' Guidelines';

    // Status pill
    let dispStatus = item.status;
    if (item.status === 'pending' && hasDoc) dispStatus = 'reviewing';

    const pill = document.getElementById('mgr-status-pill');
    const labels = { approved: 'Approved', reviewing: 'Reviewing', rejected: 'Rejected', pending: 'Not Started' };
    pill.className = `status-pill ${dispStatus}`;
    pill.textContent = labels[dispStatus] || 'Pending';

    // Rejection Box
    const rejBox = document.getElementById('mgr-rejection-box');
    if (item.status === 'rejected' && item.rejection_reason) {
        document.getElementById('mgr-rejection-reason').textContent = item.rejection_reason;
        rejBox.style.display = 'block';
    } else {
        rejBox.style.display = 'none';
    }

    // Approved Notice & File Card & Form lock logic
    const appNotice = document.getElementById('mgr-approved-notice');
    const docCard = document.getElementById('mgr-doc-details');
    const emptyState = document.getElementById('mgr-empty-state');
    
    const formFieldsGroup = document.getElementById('file-input-group');
    const docNameGroup = document.getElementById('doc-name-group');
    const uploadActionsWrap = document.getElementById('upload-actions-wrap');
    const approvedUploadMsg = document.getElementById('approved-upload-msg');

    if (item.status === 'approved') {
        appNotice.style.display = 'block';
        
        // Lock the upload form
        formFieldsGroup.style.display = 'none';
        docNameGroup.style.display = 'none';
        uploadActionsWrap.style.display = 'none';
        approvedUploadMsg.style.display = 'block';

        if (hasDoc) {
            document.getElementById('mgr-doc-name').textContent = item.file_name;
            document.getElementById('mgr-doc-date').textContent = 'Uploaded on ' + formatDate(item.doc_uploaded_at);
            document.getElementById('mgr-view-btn').href = `view_document.php?item_id=${item.item_id}`;
            document.getElementById('mgr-delete-btn').style.display = 'none'; // hide delete if approved
            docCard.style.display = 'block';
            emptyState.style.display = 'none';
        } else {
            docCard.style.display = 'none';
            emptyState.style.display = 'none'; // Approved but no doc needed, hides empty state
        }
    } else {
        appNotice.style.display = 'none';
        
        // Unlock upload form
        formFieldsGroup.style.display = 'block';
        docNameGroup.style.display = 'block';
        uploadActionsWrap.style.display = 'block';
        approvedUploadMsg.style.display = 'none';

        if (hasDoc) {
            document.getElementById('mgr-doc-name').textContent = item.file_name;
            document.getElementById('mgr-doc-date').textContent = 'Uploaded on ' + formatDate(item.doc_uploaded_at);
            document.getElementById('mgr-view-btn').href = `view_document.php?item_id=${item.item_id}`;
            document.getElementById('mgr-delete-btn').style.display = 'inline-flex';
            docCard.style.display = 'block';
            emptyState.style.display = 'none';
        } else {
            docCard.style.display = 'none';
            emptyState.style.display = 'flex';
        }
    }
}

// Format date securely
function formatDate(dateStr) {
    if (!dateStr) return '';
    try {
        const d = new Date(dateStr);
        const options = { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: true };
        return d.toLocaleDateString('en-US', options).replace(',', '');
    } catch(e) {
        return dateStr;
    }
}

// Delete document AJAX function
function deleteDocument() {
    if (!confirm('Are you sure you want to delete this document? This will remove the file from storage and reset your status.')) {
        return;
    }
    
    const deleteBtn = document.getElementById('mgr-delete-btn');
    const origText = deleteBtn.innerHTML;
    deleteBtn.disabled = true;
    deleteBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i>Deleting...';
    
    const csrfToken = document.querySelector('#uploadForm input[name="csrf_token"]').value;
    const formData = new FormData();
    formData.append('item_id', activeItemId);
    formData.append('csrf_token', csrfToken);
    
    fetch('delete_document.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        deleteBtn.disabled = false;
        deleteBtn.innerHTML = origText;
        
        if (data.success) {
            window.location.href = '?item_id=' + activeItemId;
        } else {
            alert('Delete failed: ' + data.error);
        }
    })
    .catch(() => {
        deleteBtn.disabled = false;
        deleteBtn.innerHTML = origText;
        alert('Network error. Please try again.');
    });
}
</script>
</body>
</html>
