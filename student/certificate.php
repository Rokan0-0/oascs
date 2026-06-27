<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Certificate Generator - Re-created Portrait Form
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

// Enforce student role
require_role('student');

$student_id = $_SESSION['user_id'];

try {
    // 1. Fetch clearance request for the student
    $stmt = $pdo->prepare("SELECT * FROM clearance_requests WHERE student_id = ? LIMIT 1");
    $stmt->execute([$student_id]);
    $request = $stmt->fetch();

    if (!$request) {
        $_SESSION['error_message'] = 'No clearance request found.';
        header('Location: dashboard.php');
        exit();
    }

    // 2. Fetch student profile details
    $student_stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ? LIMIT 1");
    $student_stmt->execute([$student_id]);
    $student = $student_stmt->fetch();

    // 3. Fetch clearance items to verify if all 8 are approved
    $items_stmt = $pdo->prepare("
        SELECT ci.*, d.department_name 
        FROM clearance_items ci
        JOIN departments d ON ci.department_id = d.department_id
        WHERE ci.request_id = ?
    ");
    $items_stmt->execute([$request['request_id']]);
    $items = $items_stmt->fetchAll();

    $approved_count = 0;
    $last_approved_date = null;
    $approved_items_by_dept = [];

    foreach ($items as $item) {
        $dept_key = strtolower(trim($item['department_name']));
        if ($item['status'] === 'approved') {
            $approved_count++;
            $approved_items_by_dept[$dept_key] = $item;
            if ($item['reviewed_at']) {
                $rev_time = strtotime($item['reviewed_at']);
                if ($last_approved_date === null || $rev_time > $last_approved_date) {
                    $last_approved_date = $rev_time;
                }
            }
        }
    }

    // Must be cleared by all 8 offices
    if ($approved_count < 8) {
        $_SESSION['error_message'] = 'Your clearance is incomplete. All 8 departments must approve before you can view your clearance form.';
        header('Location: dashboard.php');
        exit();
    }

    // Determine session text dynamically based on clearance date
    $clearance_time = $last_approved_date !== null ? $last_approved_date : strtotime($request['updated_at']);
    $clearance_year = date('Y', $clearance_time);
    $session_text = ($clearance_year - 1) . "/" . $clearance_year;

    // Log action in audit log
    log_audit($pdo, $student_id, 'GENERATE_CERTIFICATE', 'clearance_requests', $request['request_id']);

} catch (Exception $e) {
    $_SESSION['error_message'] = 'Error generating clearance certificate: ' . $e->getMessage();
    header('Location: dashboard.php');
    exit();
}

// Helper to format date for stamps
function get_stamp_date($item_reviewed_at) {
    if (!$item_reviewed_at) return date('d/m/Y');
    return date('d/m/Y', strtotime($item_reviewed_at));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clearance Form - <?= htmlspecialchars($student['matric_no']) ?></title>
    <!-- Google Fonts for authentic signatures and layout -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Alex+Brush&family=Caveat:wght@600;700&family=Dancing+Script:wght@600;700&family=Reenie+Beanie&family=Just+Another+Hand&family=Playfair+Display:ital,wght@0,600;0,700;1,600&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --paper-width: 210mm;
            --paper-height: 297mm;
            --font-serif: 'Playfair Display', Georgia, serif;
            --font-sans: 'Inter', Arial, sans-serif;
        }

        * {
            box-sizing: border-box;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        body {
            margin: 0;
            padding: 0;
            background-color: #525659;
            font-family: var(--font-sans);
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        /* Screen only action toolbar */
        .toolbar {
            width: 100%;
            background: #323639;
            padding: 12px 24px;
            display: flex;
            justify-content: center;
            gap: 16px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        .btn-tool {
            font-family: var(--font-sans);
            font-weight: 600;
            font-size: 13px;
            padding: 8px 18px;
            border-radius: 6px;
            border: none;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: background 0.15s;
        }

        .btn-primary {
            background: #3db166;
            color: white;
        }

        .btn-primary:hover {
            background: #2e8f50;
        }

        .btn-secondary {
            background: #4e5255;
            color: #e8eaed;
            border: 1px solid #5f6368;
        }

        .btn-secondary:hover {
            background: #5f6368;
        }

        /* Certificate Paper Layout */
        .paper-container {
            margin: 30px auto;
            width: var(--paper-width);
            min-height: var(--paper-height);
            background: white;
            padding: 20mm 16mm;
            box-shadow: 0 4px 15px rgba(0,0,0,0.3);
            position: relative;
        }

        /* Print Media Styles */
        @media print {
            body {
                background: white !important;
            }
            .toolbar {
                display: none !important;
            }
            .paper-container {
                margin: 0 !important;
                box-shadow: none !important;
                padding: 10mm 10mm !important;
                width: 100% !important;
                height: 100% !important;
            }
        }

        /* Document typography & structures matching template */
        .header-wrap {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            margin-bottom: 20px;
        }

        .crest-logo {
            height: 85px;
            width: auto;
            margin-bottom: 10px;
        }

        .title-main {
            font-family: var(--font-serif);
            font-size: 16px;
            font-weight: 700;
            color: #000;
            letter-spacing: 0.5px;
            margin: 0 0 6px 0;
            text-transform: uppercase;
        }

        .title-session {
            font-family: var(--font-serif);
            font-size: 14px;
            font-weight: 500;
            color: #000;
            margin: 0 0 10px 0;
        }

        .title-record {
            font-family: var(--font-serif);
            font-size: 19px;
            font-weight: 700;
            letter-spacing: 0.5px;
            color: #000;
            margin: 0;
            text-transform: uppercase;
        }

        /* Details Lines Layout */
        .details-grid {
            margin: 20px 0;
        }

        .details-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 20px;
        }

        .detail-item {
            display: flex;
            font-family: var(--font-serif);
            font-size: 14px;
            font-weight: 700;
            color: #000;
            align-items: flex-end;
        }

        .detail-item.w-large {
            width: 63%;
        }

        .detail-item.w-small {
            width: 34%;
        }

        .label-text {
            white-space: nowrap;
            margin-right: 4px;
        }

        .line-fill {
            flex-grow: 1;
            border-bottom: 1.5px dotted #000;
            position: relative;
            height: 18px;
            margin-bottom: 2px;
        }

        .line-val {
            position: absolute;
            left: 12px;
            bottom: -3px;
            font-family: 'Caveat', cursive;
            font-size: 22px;
            color: #1e3d59; /* Blue ink style */
            font-weight: 700;
            white-space: nowrap;
        }

        /* Table design */
        .clearance-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #000;
            margin-bottom: 15px;
        }

        .clearance-table th, .clearance-table td {
            border: 1px solid #000;
            font-family: var(--font-sans);
            padding: 6px 8px;
            vertical-align: middle;
        }

        /* Table Headers */
        .stage-header {
            background-color: #f8fafc;
            font-family: var(--font-serif);
            font-size: 11px;
            font-weight: 700;
            text-align: center;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .col-header {
            font-size: 10px;
            font-weight: 700;
            text-align: center;
            text-transform: uppercase;
        }

        .cell-dept {
            width: 30%;
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
        }

        .cell-activity {
            width: 40%;
            font-size: 10.5px;
            color: #000;
        }

        .cell-officer {
            width: 30%;
            position: relative;
            height: 65px;
            padding: 0;
        }

        /* Signature and Stamp Positioning */
        .officer-container {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
        }

        .sig-text {
            position: relative;
            z-index: 2;
            font-size: 19px;
            user-select: none;
            pointer-events: none;
        }

        /* Specific Fonts for Signatures */
        .sig-academic { font-family: 'Dancing Script', cursive; color: #1e3d59; }
        .sig-bursary { font-family: 'Caveat', cursive; color: #1c1c1c; }
        .sig-student_affairs { font-family: 'Alex Brush', cursive; color: #1b263b; font-size: 24px; }
        .sig-college { font-family: 'Reenie Beanie', cursive; color: #000080; font-size: 26px; }
        .sig-library { font-family: 'Just Another Hand', cursive; color: #1e3d59; font-size: 26px; }
        .sig-ict { font-family: 'Caveat', cursive; color: #1c1c1c; }
        .sig-medical { font-family: 'Dancing Script', cursive; color: #0000ff; }
        .sig-counselling { font-family: 'Alex Brush', cursive; color: #1b263b; font-size: 24px; }

        .stamp-box {
            position: absolute;
            z-index: 1;
            border: 2px dashed rgba(0, 0, 128, 0.65);
            border-radius: 4px;
            padding: 2px 6px;
            font-family: 'Courier New', Courier, monospace;
            font-size: 7.5px;
            font-weight: 900;
            line-height: 1.1;
            text-align: center;
            text-transform: uppercase;
            pointer-events: none;
            user-select: none;
            max-width: 130px;
            background-color: rgba(255, 255, 255, 0.4);
        }

        /* Different colored ink and rotations for realism */
        .stamp-academic {
            color: rgba(139, 0, 0, 0.7);
            border-color: rgba(139, 0, 0, 0.7);
            transform: rotate(-3deg) translate(-2px, 1px);
        }
        .stamp-bursary {
            color: rgba(75, 0, 130, 0.75);
            border-color: rgba(75, 0, 130, 0.75);
            transform: rotate(2deg) translate(4px, -3px);
        }
        .stamp-student_affairs {
            color: rgba(0, 100, 80, 0.7);
            border-color: rgba(0, 100, 80, 0.7);
            transform: rotate(-2deg) translate(-3px, -2px);
        }
        .stamp-college {
            color: rgba(0, 0, 128, 0.7);
            border-color: rgba(0, 0, 128, 0.7);
            transform: rotate(4deg) translate(2px, 2px);
        }
        .stamp-library {
            color: rgba(165, 42, 42, 0.75);
            border-color: rgba(165, 42, 42, 0.75);
            transform: rotate(-5deg) translate(-5px, 0px);
        }
        .stamp-ict {
            color: rgba(30, 144, 255, 0.7);
            border-color: rgba(30, 144, 255, 0.7);
            transform: rotate(1deg) translate(0px, 2px);
        }
        .stamp-medical {
            color: rgba(220, 20, 60, 0.7);
            border-color: rgba(220, 20, 60, 0.7);
            transform: rotate(-3deg) translate(3px, -1px);
        }
        .stamp-counselling {
            color: rgba(128, 0, 128, 0.7);
            border-color: rgba(128, 0, 128, 0.7);
            transform: rotate(3deg) translate(-2px, -3px);
        }

        /* Late Registration note */
        .late-reg-box {
            font-family: var(--font-sans);
            font-size: 11px;
            color: #000;
            line-height: 1.4;
            margin-top: 12px;
        }

        .late-reg-title {
            font-weight: 700;
            text-transform: uppercase;
        }

        .late-reg-list {
            margin: 4px 0;
            padding-left: 20px;
        }

        .late-reg-item {
            margin-bottom: 2px;
        }
    </style>
</head>
<body>

    <!-- Navigation / Toolbar (Screen Only) -->
    <div class="toolbar">
        <a href="dashboard.php" class="btn-tool btn-secondary">
            <i class="fa-solid fa-arrow-left"></i> Back to Dashboard
        </a>
        <button onclick="window.print()" class="btn-tool btn-primary">
            <i class="fa-solid fa-print"></i> Print / Save as PDF
        </button>
    </div>

    <!-- Paper Page Container -->
    <div class="paper-container">
        <!-- Header -->
        <div class="header-wrap">
            <img src="/assets/img/caleb_header_logo.jpg" alt="Caleb Logo" class="crest-logo">
            <h2 class="title-main">Registration for Fresh/Returning Students</h2>
            <h3 class="title-session">SESSION <span style="font-family: 'Caveat', cursive; font-size: 21px; color: #1e3d59; margin-left: 8px; font-weight: 700; border-bottom: 1.5px dotted #000; padding: 0 20px 2px 20px;"><?= htmlspecialchars($session_text) ?></span></h3>
            <h2 class="title-record">Record of Clearance</h2>
        </div>

        <!-- Student Details lines -->
        <div class="details-grid">
            <div class="details-row">
                <div class="detail-item w-large">
                    <span class="label-text">NAME</span>
                    <div class="line-fill">
                        <span class="line-val"><?= htmlspecialchars($student['full_name']) ?></span>
                    </div>
                </div>
                <div class="detail-item w-small">
                    <span class="label-text">MATRIC NO</span>
                    <div class="line-fill">
                        <span class="line-val"><?= htmlspecialchars($student['matric_no']) ?></span>
                    </div>
                </div>
            </div>
            <div class="details-row">
                <div class="detail-item w-large">
                    <span class="label-text">DEPARTMENT</span>
                    <div class="line-fill">
                        <span class="line-val"><?= htmlspecialchars($student['academic_program'] ?: 'Computer Science') ?></span>
                    </div>
                </div>
                <div class="detail-item w-small">
                    <span class="label-text">LEVEL</span>
                    <div class="line-fill">
                        <span class="line-val"><?= htmlspecialchars($student['level'] ?: '400L') ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Clearance Table -->
        <table class="clearance-table">
            <thead>
                <tr class="stage-header">
                    <th colspan="3">Stage One (On resumption)</th>
                </tr>
                <tr>
                    <th class="col-header" style="width: 30%;">Point of Registration</th>
                    <th class="col-header" style="width: 40%;">Registration Activities</th>
                    <th class="col-header" style="width: 30%;">Name/Signature of Clearance Officer</th>
                </tr>
            </thead>
            <tbody>
                <!-- Academic Affairs -->
                <tr>
                    <td class="cell-dept">Academic Affairs</td>
                    <td class="cell-activity">Verification of Credentials</td>
                    <td class="cell-officer">
                        <?php if (isset($approved_items_by_dept['academic affairs'])): 
                            $item = $approved_items_by_dept['academic affairs']; ?>
                            <div class="officer-container">
                                <span class="sig-text sig-academic">Dr. Ngozi Okafor</span>
                                <div class="stamp-box stamp-academic">
                                    Caleb University<br>
                                    Cleared<br>
                                    <?= get_stamp_date($item['reviewed_at']) ?><br>
                                    Academic Affairs
                                </div>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <!-- Bursary -->
                <tr>
                    <td class="cell-dept">Bursary</td>
                    <td class="cell-activity">Verification of payment status</td>
                    <td class="cell-officer">
                        <?php if (isset($approved_items_by_dept['bursary'])): 
                            $item = $approved_items_by_dept['bursary']; ?>
                            <div class="officer-container">
                                <span class="sig-text sig-bursary">Mrs. A. Adebayo</span>
                                <div class="stamp-box stamp-bursary">
                                    Caleb University<br>
                                    Bursary Office<br>
                                    Paid & Cleared<br>
                                    <?= get_stamp_date($item['reviewed_at']) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <!-- Student Affairs -->
                <tr>
                    <td class="cell-dept">Student Affairs</td>
                    <td class="cell-activity">Registration / Allocation into the Hall of Residence</td>
                    <td class="cell-officer">
                        <?php if (isset($approved_items_by_dept['student affairs'])): 
                            $item = $approved_items_by_dept['student affairs']; ?>
                            <div class="officer-container">
                                <span class="sig-text sig-student_affairs">Mr. J. Okon</span>
                                <div class="stamp-box stamp-student_affairs">
                                    Caleb University<br>
                                    Student Affairs<br>
                                    Cleared<br>
                                    <?= get_stamp_date($item['reviewed_at']) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>

                <tr class="stage-header">
                    <th colspan="3">Stage Two (This section can be completed within a week after resumption)</th>
                </tr>

                <!-- College -->
                <tr>
                    <td class="cell-dept">College Office</td>
                    <td class="cell-activity">Course Registration</td>
                    <td class="cell-officer">
                        <?php if (isset($approved_items_by_dept['college'])): 
                            $item = $approved_items_by_dept['college']; ?>
                            <div class="officer-container">
                                <span class="sig-text sig-college">Dr. A. A. Bello</span>
                                <div class="stamp-box stamp-college">
                                    Caleb University<br>
                                    College Office<br>
                                    Cleared<br>
                                    <?= get_stamp_date($item['reviewed_at']) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <!-- Library -->
                <tr>
                    <td class="cell-dept">Library</td>
                    <td class="cell-activity">Registration/Collection of Library Card</td>
                    <td class="cell-officer">
                        <?php if (isset($approved_items_by_dept['library'])): 
                            $item = $approved_items_by_dept['library']; ?>
                            <div class="officer-container">
                                <span class="sig-text sig-library">Mrs. C. Obi</span>
                                <div class="stamp-box stamp-library">
                                    Caleb University<br>
                                    Library Office<br>
                                    Cleared<br>
                                    <?= get_stamp_date($item['reviewed_at']) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <!-- ICT -->
                <tr>
                    <td class="cell-dept">ICT Centre</td>
                    <td class="cell-activity">ICT Registration/Data Capturing/Evidence of Global IT Certification</td>
                    <td class="cell-officer">
                        <?php if (isset($approved_items_by_dept['ict'])): 
                            $item = $approved_items_by_dept['ict']; ?>
                            <div class="officer-container">
                                <span class="sig-text sig-ict">Mr. E. K. Johnson</span>
                                <div class="stamp-box stamp-ict">
                                    Caleb University<br>
                                    ICT Centre<br>
                                    Cleared<br>
                                    <?= get_stamp_date($item['reviewed_at']) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <!-- Medical -->
                <tr>
                    <td class="cell-dept">Health Centre</td>
                    <td class="cell-activity">Submission of Medical Report/Registration</td>
                    <td class="cell-officer">
                        <?php if (isset($approved_items_by_dept['medical'])): 
                            $item = $approved_items_by_dept['medical']; ?>
                            <div class="officer-container">
                                <span class="sig-text sig-medical">Dr. S. O. Thomas</span>
                                <div class="stamp-box stamp-medical">
                                    Health Centre<br>
                                    Approved & Cleared<br>
                                    <?= get_stamp_date($item['reviewed_at']) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
                <!-- Counselling -->
                <tr>
                    <td class="cell-dept">Counselling</td>
                    <td class="cell-activity">Collection/Filling of Counselling Form</td>
                    <td class="cell-officer">
                        <?php if (isset($approved_items_by_dept['counselling'])): 
                            $item = $approved_items_by_dept['counselling']; ?>
                            <div class="officer-container">
                                <span class="sig-text sig-counselling">Mrs. F. A. Davies</span>
                                <div class="stamp-box stamp-counselling">
                                    Caleb University<br>
                                    Counselling<br>
                                    Cleared<br>
                                    <?= get_stamp_date($item['reviewed_at']) ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    </td>
                </tr>
            </tbody>
        </table>

        <!-- Late Registration Box -->
        <div class="late-reg-box">
            <span class="late-reg-title">Late Registration:</span> A student who fails to complete registration shall be subjected to the provisions of late registration as follows:
            <ul class="late-reg-list">
                <li class="late-reg-item">&gt; At the end of the 3<sup>rd</sup> Week - Payment of N80,000</li>
                <li class="late-reg-item">&gt; From 7<sup>th</sup> Week - Payment of N100,000</li>
            </ul>
            On presentation of evidence of payment, the registration portal will be open to the student to register.
        </div>
    </div>

    <!-- FontAwesome JS for icons -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>
    <script>
        // Auto trigger browser print preview when page loads
        window.addEventListener('DOMContentLoaded', () => {
            // Slight delay to ensure fonts and layout finish rendering before print dialog
            setTimeout(() => {
                window.print();
            }, 600);
        });
    </script>
</body>
</html>
