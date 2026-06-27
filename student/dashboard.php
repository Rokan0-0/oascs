<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Student Dashboard — Redesigned
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

require_role('student');

$student_id = $_SESSION['user_id'];
$request    = null;
$clearance_items = [];
$approved_count  = 0;
$reviewing_count = 0;
$rejected_count  = 0;
$pending_count   = 0;
$total_count     = 8;

// Fetch student details (including academic program)
try {
    $s_stmt = $pdo->prepare("
        SELECT *
        FROM users
        WHERE user_id = ? AND role = 'student' LIMIT 1
    ");
    $s_stmt->execute([$student_id]);
    $student = $s_stmt->fetch();

    // Fetch the student's clearance request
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

        foreach ($clearance_items as $item) {
            if ($item['status'] === 'approved')  { $approved_count++;  }
            elseif ($item['status'] === 'rejected') { $rejected_count++; }
            elseif (!empty($item['file_name']))  { $reviewing_count++; }
            else                                 { $pending_count++;   }
        }

        // Auto-approve full request
        if ($approved_count === $total_count && $request['status'] !== 'approved') {
            $pdo->prepare("UPDATE clearance_requests SET status='approved', updated_at=TIMEZONE('Africa/Lagos',NOW()) WHERE request_id=?")
                ->execute([$request['request_id']]);
            $request['status'] = 'approved';
        }
    }
} catch (PDOException $e) {
    error_log("Dashboard Error: " . $e->getMessage());
}

$csrf_token      = get_csrf_token();
$success_message = $_SESSION['success_message'] ?? '';
$error_message   = $_SESSION['error_message']   ?? '';
unset($_SESSION['success_message'], $_SESSION['error_message']);

// Department metadata (icon + upload guideline)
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Clearance — OASCS</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="/assets/css/style.css">
    <script src="https://cdn.jsdelivr.net/npm/@supabase/supabase-js@2"></script>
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

        /* Clearance card status left-border indicator */
        .dept-card-approved { border-left: 4px solid var(--col-approved) !important; padding-left: 11px !important; }
        .dept-card-rejected { border-left: 4px solid var(--col-rejected) !important; padding-left: 11px !important; background: #fffafb !important; }
        .dept-card-reviewing { border-left: 4px solid var(--col-reviewing) !important; padding-left: 11px !important; }
        .dept-card-pending { border-left: 4px solid #94a3b8 !important; padding-left: 11px !important; }

        /* ── Navbar override ── */
        .navbar-custom { background: #fff !important; border-bottom: 1px solid var(--col-border) !important; }
        .nav-welcome   { font-family: var(--font-body); font-size: .82rem; color: var(--col-muted); }
        .nav-welcome strong { color: var(--col-text); font-weight: 600; }

        /* ── Page wrapper ── */
        .page-wrap { max-width: 980px; margin: 0 auto; padding: 28px 16px 60px; }

        /* ── Page heading ── */
        .page-heading { margin-bottom: 20px; }
        .page-heading h1 {
            font-family: var(--font-head);
            font-size: 1.55rem;
            font-weight: 800;
            color: var(--col-text);
            margin: 0 0 3px;
        }
        .page-heading .sub {
            font-size: .82rem;
            color: var(--col-muted);
            font-family: var(--font-body);
        }

        /* ── Progress card ── */
        .progress-card {
            background: var(--col-surface);
            border: 1px solid var(--col-border);
            border-radius: var(--radius-card);
            padding: 20px 24px 18px;
            margin-bottom: 24px;
        }
        .progress-card .eyebrow {
            font-family: var(--font-head);
            font-size: .65rem;
            font-weight: 700;
            letter-spacing: .1em;
            text-transform: uppercase;
            color: var(--col-muted);
            margin-bottom: 12px;
        }
        .stats-row {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            align-items: flex-start;
        }
        .stat-block { text-align: center; min-width: 44px; }
        .stat-block .stat-num {
            font-family: var(--font-head);
            font-size: 1.5rem;
            font-weight: 800;
            line-height: 1;
            display: block;
        }
        .stat-block .stat-lbl {
            font-size: .62rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--col-muted);
            display: block;
            margin-top: 3px;
        }
        .stat-approved  { color: var(--col-approved);  }
        .stat-reviewing { color: var(--col-reviewing); }
        .stat-rejected  { color: var(--col-rejected);  }
        .stat-pending   { color: #94a3b8; }

        .pct-text {
            font-family: var(--font-head);
            font-size: 1.9rem;
            font-weight: 800;
            color: var(--col-text);
            margin: 14px 0 2px;
        }
        .year-text {
            font-size: .78rem;
            color: var(--col-muted);
            margin-bottom: 14px;
        }

        /* Segmented bar */
        .seg-bar {
            display: flex;
            height: 6px;
            border-radius: 99px;
            overflow: hidden;
            gap: 2px;
            background: transparent;
        }
        .seg-bar .seg {
            flex: 1;
            border-radius: 99px;
            position: relative;
            cursor: default;
            transition: opacity .2s;
        }
        .seg-bar .seg:hover { opacity: .75; }
        .seg-bar .seg[data-status="approved"]  { background: var(--col-approved);  }
        .seg-bar .seg[data-status="reviewing"] { background: var(--col-reviewing); }
        .seg-bar .seg[data-status="rejected"]  { background: var(--col-rejected);  }
        .seg-bar .seg[data-status="pending"]   { background: var(--col-pending);   }
        .seg-hint { font-size: .68rem; color: #94a3b8; margin-top: 7px; }

        /* ── Dept grid label ── */
        .section-label {
            font-family: var(--font-head);
            font-size: .62rem;
            font-weight: 700;
            letter-spacing: .1em;
            text-transform: uppercase;
            color: var(--col-muted);
            margin-bottom: 10px;
        }
        .section-label span {
            font-weight: 400;
            font-family: var(--font-body);
            font-size: .72rem;
            text-transform: none;
            letter-spacing: 0;
            color: var(--col-brand);
        }

        /* ── Department card grid ── */
        .dept-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 1px;
            border: 1px solid var(--col-border);
            border-radius: var(--radius-card);
            overflow: hidden;
            background: var(--col-border);
        }
        @media (max-width: 600px) {
            .dept-grid { grid-template-columns: repeat(2, 1fr); }
        }

        .dept-card {
            background: var(--col-surface);
            padding: 14px 14px 13px;
            cursor: pointer;
            transition: background .15s;
            position: relative;
            user-select: none;
        }
        .dept-card:hover { background: #f8fafc; }
        .dept-card:active { background: #f1f5f9; }

        .dept-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 8px;
        }
        .dept-card-name {
            display: flex;
            align-items: center;
            gap: 7px;
            font-family: var(--font-head);
            font-size: .82rem;
            font-weight: 700;
            color: var(--col-text);
        }
        .dept-card-name i {
            font-size: .78rem;
            color: var(--col-brand);
            width: 14px;
            text-align: center;
        }
        .dept-add-btn {
            font-size: .65rem;
            font-weight: 600;
            color: var(--col-brand);
            font-family: var(--font-body);
            white-space: nowrap;
            padding: 2px 6px;
            border-radius: 4px;
            border: 1px solid transparent;
            transition: all .15s;
            cursor: pointer;
        }
        .dept-add-btn:hover {
            border-color: var(--col-brand);
            background: rgba(22,138,173,.06);
        }

        .dept-status-row {
            display: flex;
            align-items: center;
            gap: 5px;
            margin-bottom: 3px;
        }
        .status-dot {
            width: 6px;
            height: 6px;
            border-radius: 50%;
            flex-shrink: 0;
        }
        .status-dot.approved  { background: var(--col-approved);  }
        .status-dot.reviewing { background: var(--col-reviewing);
            animation: pulse-dot 1.8s ease-in-out infinite; }
        .status-dot.rejected  { background: var(--col-rejected);  }
        .status-dot.pending   { background: #94a3b8; }

        @keyframes pulse-dot {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: .5; transform: scale(1.4); }
        }

        .dept-status-text {
            font-family: var(--font-body);
            font-size: .72rem;
            font-weight: 600;
        }
        .dept-status-text.approved  { color: var(--col-approved);  }
        .dept-status-text.reviewing { color: var(--col-reviewing); }
        .dept-status-text.rejected  { color: var(--col-rejected);  }
        .dept-status-text.pending   { color: #94a3b8; }

        .dept-doc-text {
            font-size: .68rem;
            color: #94a3b8;
            font-family: var(--font-body);
            margin-left: 11px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 140px;
        }
        .dept-doc-text.has-doc { color: var(--col-brand); }

        /* Tooltip via title (native) is enough, but for styled: */
        .seg-tooltip-wrap { position: relative; }

        /* ── Empty state ── */
        .empty-state {
            background: var(--col-surface);
            border: 1px solid var(--col-border);
            border-radius: var(--radius-card);
            padding: 52px 32px;
            text-align: center;
        }
        .empty-state .icon-circle {
            width: 64px; height: 64px;
            border-radius: 50%;
            background: rgba(22,138,173,.08);
            display: flex; align-items: center; justify-content: center;
            font-size: 1.4rem; color: var(--col-brand);
            margin: 0 auto 18px;
        }
        .empty-state h3 {
            font-family: var(--font-head);
            font-weight: 700;
            font-size: 1.1rem;
            color: var(--col-text);
            margin-bottom: 8px;
        }
        .empty-state p {
            font-size: .85rem;
            color: var(--col-muted);
            max-width: 380px;
            margin: 0 auto 24px;
            line-height: 1.6;
        }
        .btn-submit-clearance {
            font-family: var(--font-head);
            font-weight: 700;
            font-size: .88rem;
            background: var(--col-green);
            color: #fff;
            border: none;
            padding: 10px 28px;
            border-radius: 8px;
            cursor: pointer;
            transition: background .2s, transform .1s;
        }
        .btn-submit-clearance:hover { background: #2e8f50; transform: translateY(-1px); }

        /* ── Completion banner ── */
        .complete-banner {
            background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
            border-radius: var(--radius-card);
            padding: 18px 22px;
            display: flex;
            align-items: center;
            gap: 14px;
            margin-bottom: 20px;
        }
        .complete-banner i { font-size: 1.6rem; color: #fff; flex-shrink: 0; }
        .complete-banner .cb-text { flex: 1; }
        .complete-banner .cb-text strong {
            font-family: var(--font-head); font-weight: 700; font-size: .95rem;
            color: #fff; display: block; margin-bottom: 2px;
        }
        .complete-banner .cb-text span { font-size: .78rem; color: rgba(255,255,255,.8); }
        .btn-dl-cert {
            font-family: var(--font-head); font-weight: 700; font-size: .78rem;
            background: rgba(255,255,255,.2); color: #fff;
            border: 1px solid rgba(255,255,255,.4);
            padding: 8px 16px; border-radius: 7px;
            text-decoration: none; white-space: nowrap;
            transition: background .15s;
        }
        .btn-dl-cert:hover { background: rgba(255,255,255,.35); color: #fff; }

        /* ── Modal overrides ── */
        .modal-content { border-radius: 12px; border: 1px solid var(--col-border); }
        .modal-header  { border-bottom: 1px solid var(--col-border); padding: 16px 20px 12px; }
        .modal-body    { padding: 18px 20px 20px; }
        .modal-title   { font-family: var(--font-head); font-weight: 700; font-size: .95rem; }
        .modal-status-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
        .modal-status-label { font-size: .75rem; color: var(--col-muted); font-weight: 500; }
        .status-pill {
            font-size: .68rem; font-weight: 700; text-transform: uppercase;
            letter-spacing: .06em; padding: 3px 10px; border-radius: 99px;
        }
        .status-pill.approved  { background: #dcfce7; color: #15803d; }
        .status-pill.reviewing { background: #fef3c7; color: #d97706; }
        .status-pill.rejected  { background: #fee2e2; color: #b91c1c; }
        .status-pill.pending   { background: #f1f5f9; color: #64748b; }

        .modal-divider { border-color: var(--col-border); margin: 14px 0; }
        .modal-doc-section h6 {
            font-family: var(--font-head); font-weight: 700; font-size: .82rem;
            color: var(--col-text); margin-bottom: 3px;
        }
        .modal-doc-section p {
            font-size: .73rem; color: var(--col-muted); margin-bottom: 12px;
        }
        .doc-info-box {
            background: #f8fafc; border: 1px solid var(--col-border);
            border-radius: 8px; padding: 12px 14px;
            margin-bottom: 12px;
        }
        .btn-upload-submit {
            font-family: var(--font-head); font-weight: 700; font-size: .85rem;
            width: 100%; background: var(--col-green); color: #fff;
            border: none; border-radius: 8px; padding: 11px;
            cursor: pointer; transition: background .2s;
        }
        .btn-upload-submit:hover { background: #2e8f50; }

        .rejection-box {
            background: #fee2e2; border: 1px solid #fecaca;
            border-radius: 7px; padding: 10px 12px;
            font-size: .75rem; color: #991b1b; margin-bottom: 12px;
        }
        .approved-notice {
            background: #dcfce7; border: 1px solid #bbf7d0;
            border-radius: 7px; padding: 10px 12px;
            font-size: .78rem; color: #15803d; text-align: center;
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar navbar-expand-lg navbar-custom py-2">
    <div class="container-fluid px-3 px-md-4" style="max-width: 980px; margin: 0 auto;">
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

    <?php if (!empty($success_message)): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-3 mb-4 py-2" role="alert" style="font-size:.82rem;">
            <i class="fa-solid fa-circle-check me-2"></i><?= $success_message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if (!empty($error_message)): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-3 mb-4 py-2" role="alert" style="font-size:.82rem;">
            <i class="fa-solid fa-circle-exclamation me-2"></i><?= $error_message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Page Heading -->
    <div class="page-heading">
        <h1>My Clearance</h1>
        <div class="sub">
            <?= sanitize_input($_SESSION['full_name']) ?>
            &nbsp;·&nbsp;<?= sanitize_input($_SESSION['matric_no']) ?>
            <?php if (!empty($student['academic_program'])): ?>
                &nbsp;·&nbsp;<?= sanitize_input($student['academic_program']) ?>
            <?php endif; ?>
            <?php if (!empty($student['level'])): ?>
                &nbsp;·&nbsp;<?= sanitize_input($student['level']) ?>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$request): ?>
        <!-- ── EMPTY STATE ── -->
        <div class="empty-state">
            <div class="icon-circle"><i class="fa-regular fa-file-lines"></i></div>
            <h3>Start Your Clearance</h3>
            <p>You have not initiated a clearance request. Click below to register your profile across all 8 university clearance offices.</p>
            <form action="submit.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= $csrf_token ?>">
                <button type="submit" class="btn-submit-clearance">
                    <i class="fa-solid fa-paper-plane me-2"></i>Submit Clearance Request
                </button>
            </form>
        </div>

    <?php else: ?>

        <?php if ($request['status'] === 'approved'): ?>
        <!-- Completion Banner -->
        <div class="complete-banner">
            <i class="fa-solid fa-circle-check"></i>
            <div class="cb-text">
                <strong>Clearance Complete!</strong>
                <span>All 8 departments have approved your clearance · <?= date('d M Y', strtotime($request['updated_at'])) ?></span>
            </div>
            <a href="certificate.php" target="_blank" class="btn-dl-cert">
                <i class="fa-solid fa-print me-1"></i>Print Clearance Form
            </a>
        </div>
        <?php endif; ?>

        <!-- ── PROGRESS CARD ── -->
        <div class="progress-card">
            <div class="eyebrow">Clearance Progress</div>
            <div class="stats-row justify-content-end mb-1">
                <div class="stat-block">
                    <span class="stat-num stat-approved"><?= $approved_count ?></span>
                    <span class="stat-lbl">Approved</span>
                </div>
                <div class="stat-block">
                    <span class="stat-num stat-reviewing"><?= $reviewing_count ?></span>
                    <span class="stat-lbl">Reviewing</span>
                </div>
                <div class="stat-block">
                    <span class="stat-num stat-rejected"><?= $rejected_count ?></span>
                    <span class="stat-lbl">Rejected</span>
                </div>
                <div class="stat-block">
                    <span class="stat-num stat-pending"><?= $pending_count ?></span>
                    <span class="stat-lbl">Pending</span>
                </div>
            </div>

            <div class="pct-text"><?= round(($approved_count / $total_count) * 100) ?>% Complete</div>
            <div class="year-text">Academic Year <?= date('Y') ?>/<?= date('Y') + 1 ?></div>

            <!-- Segmented Bar -->
            <div class="seg-bar" id="segBar">
                <?php foreach ($clearance_items as $item):
                    $seg_status = 'pending';
                    if ($item['status'] === 'approved')       $seg_status = 'approved';
                    elseif ($item['status'] === 'rejected')   $seg_status = 'rejected';
                    elseif (!empty($item['file_name']))        $seg_status = 'reviewing';
                ?>
                <div class="seg" data-status="<?= $seg_status ?>" title="<?= sanitize_input($item['department_name']) ?>"></div>
                <?php endforeach; ?>
                <?php for ($i = count($clearance_items); $i < $total_count; $i++): ?>
                <div class="seg" data-status="pending"></div>
                <?php endfor; ?>
            </div>
            <div class="seg-hint">Each segment = one department &middot; hover to see name</div>
        </div>

        <!-- ── DEPARTMENT GRID ── -->
        <div class="d-flex align-items-center gap-2 mb-2 flex-wrap">
            <div class="section-label mb-0">Department Status</div>
            <span style="font-size:.68rem;color:var(--col-brand);font-family:var(--font-body);">— tap any card to manage documents</span>
        </div>

        <div class="dept-grid">
            <?php foreach ($clearance_items as $item):
                $name_lower  = strtolower(trim($item['department_name']));
                $meta        = $dept_meta[$name_lower] ?? ['icon' => 'fa-building', 'guide' => 'Upload the required document.'];
                $has_doc     = !empty($item['file_name']);

                if ($item['status'] === 'approved')      { $seg = 'approved';  $lbl = 'Approved'; }
                elseif ($item['status'] === 'rejected')  { $seg = 'rejected';  $lbl = 'Rejected'; }
                elseif ($has_doc)                         { $seg = 'reviewing'; $lbl = 'Reviewing'; }
                else                                      { $seg = 'pending';   $lbl = 'Not Started'; }
            ?>
            <div class="dept-card dept-card-<?= $seg ?>"
                 id="card-<?= $item['item_id'] ?>"
                 onclick="window.location.href='documents.php?item_id=<?= $item['item_id'] ?>'">

                <div class="dept-card-top">
                    <div class="dept-card-name">
                        <i class="fa-solid <?= $meta['icon'] ?>"></i>
                        <?= sanitize_input($item['department_name']) ?>
                    </div>
                    <span class="dept-add-btn" onclick="event.stopPropagation(); window.location.href='documents.php?item_id=<?= $item['item_id'] ?>'">
                        <?= $item['status'] === 'approved' ? '✓' : '+ add' ?>
                    </span>
                </div>

                <div class="dept-status-row">
                    <span class="status-dot <?= $seg ?>"></span>
                    <span class="dept-status-text <?= $seg ?>"><?= $lbl ?></span>
                </div>
                <div class="dept-doc-text <?= $has_doc ? 'has-doc' : '' ?>">
                    <?php if ($has_doc): ?>
                        <i class="fa-solid fa-paperclip" style="font-size:.6rem;"></i>
                        <?= sanitize_input(substr($item['file_name'], 0, 22)) ?><?= strlen($item['file_name']) > 22 ? '…' : '' ?>
                    <?php else: ?>
                        No docs yet
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>

<?php if ($request): ?>
// Supabase Realtime
const SUPABASE_URL = '<?= SUPABASE_URL ?>';
const SUPABASE_ANON_KEY = '<?= SUPABASE_ANON_KEY ?>';
const USER_JWT = '<?= $_SESSION['jwt_token'] ?>';
const REQUEST_ID = '<?= $request['request_id'] ?>';

const sb = supabase.createClient(SUPABASE_URL, SUPABASE_ANON_KEY, {
    auth: { persistSession: false, autoRefreshToken: false }
});
sb.auth.setSession({ access_token: USER_JWT, refresh_token: '' }).then(({ error }) => {
    if (error) return;
    sb.channel('ci-channel')
      .on('postgres_changes', { event: 'UPDATE', schema: 'public', table: 'clearance_items', filter: `request_id=eq.${REQUEST_ID}` },
          () => window.location.reload())
      .subscribe();
});
<?php endif; ?>
</script>
</body>
</html>
