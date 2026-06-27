<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Landing Page / Module Selector
 */

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

// If already logged in, redirect to respective dashboard
if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    switch ($_SESSION['role']) {
        case 'student':
            header('Location: /student/dashboard.php');
            exit();
        case 'officer':
            header('Location: /officer/dashboard.php');
            exit();
        case 'admin':
            header('Location: /admin/dashboard.php');
            exit();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Caleb Clearance Hub</title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,400;0,500;0,600;0,700;1,400&family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Bootstrap 5 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome Icons -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS variables matching the clean light theme reference -->
    <style>
        :root {
            --bg: #f7fbfc;
            --surface: #ffffff;
            --border: #d3e4ed;
            --border-hi: #3db166;
            --text: #111418;
            --text-muted: #4a5568;
            --text-subtle: #8fa5b3;
            --primary: #2e8f50;      /* Dark Caleb Green */
            --primary-mid: #24733f;  /* Medium Caleb Green */
            --accent: #3db166;       /* Caleb University Green */
            --teal: #3db166;         /* Caleb University Green */
            --lime: #99d98c;
            --pale: #d9ed92;
        }

        body {
            background-color: var(--bg);
            color: var(--text);
            font-family: 'Outfit', sans-serif;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            margin: 0;
            padding: 0;
        }



        /* Brand Headers styling */
        .font-display {
            font-family: 'Cormorant Garamond', Georgia, serif;
        }

        .header-section {
            padding: 60px 20px 40px 20px;
            text-align: center;
        }

        .logo-img {
            height: 80px;
            margin-bottom: 20px;
            transition: transform 0.3s ease;
        }

        .logo-img:hover {
            transform: scale(1.05);
        }

        .main-title {
            font-size: 3rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 10px;
            letter-spacing: -0.5px;
        }

        .sub-title {
            font-size: 1.15rem;
            color: var(--text-muted);
            max-width: 600px;
            margin: 0 auto;
            font-weight: 400;
        }

        /* Module Selector Grid */
        .selector-container {
            max-width: 900px;
            width: 100%;
            margin: 0 auto;
            padding: 0 20px 60px 20px;
            flex-grow: 1;
            display: flex;
            align-items: center;
        }

        .card-custom {
            background-color: var(--surface);
            border: 1px solid var(--border);
            border-radius: 16px;
            padding: 40px;
            height: 100%;
            display: flex;
            flex-direction: column;
            box-shadow: 0 10px 30px rgba(24, 78, 119, 0.03);
            transition: all 0.35s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
        }

        .card-custom:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px rgba(24, 78, 119, 0.08);
            border-color: var(--border-hi);
        }

        /* Global Loading Screen Overlay */
        .global-loader-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: var(--bg);
            z-index: 99999;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            transition: opacity 0.4s ease, visibility 0.4s ease;
        }

        .global-loader-overlay.fade-out {
            opacity: 0;
            visibility: hidden;
        }

        .loader-spinner {
            width: 48px;
            height: 48px;
            border: 4px solid rgba(61, 177, 102, 0.15);
            border-top: 4px solid var(--teal);
            border-radius: 50%;
            animation: loader-spin 1s linear infinite;
            margin-top: 20px;
        }

        @keyframes loader-spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        .icon-wrapper {
            width: 64px;
            height: 64px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
            margin-bottom: 24px;
            transition: all 0.3s ease;
        }

        .icon-student {
            background-color: rgba(22, 138, 173, 0.1);
            color: var(--accent);
        }

        .icon-staff {
            background-color: rgba(24, 78, 121, 0.1);
            color: var(--primary);
        }

        .card-custom:hover .icon-wrapper {
            transform: scale(1.1);
        }

        .portal-name {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--text);
            margin-bottom: 12px;
        }

        .portal-desc {
            font-size: 0.95rem;
            color: var(--text-muted);
            line-height: 1.6;
            margin-bottom: 30px;
            flex-grow: 1;
        }

        .btn-custom {
            border-radius: 30px;
            padding: 12px 24px;
            font-weight: 600;
            font-size: 0.95rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: all 0.25s ease;
            width: 100%;
        }

        .btn-student {
            background-color: var(--accent);
            border: 1px solid var(--accent);
            color: #ffffff;
        }

        .btn-student:hover {
            background-color: var(--primary);
            border-color: var(--primary);
            color: #ffffff;
            transform: translateY(-1px);
        }

        .btn-staff {
            background-color: var(--accent);
            border: 1px solid var(--accent);
            color: #ffffff;
        }

        .btn-staff:hover {
            background-color: var(--primary);
            border-color: var(--primary);
            color: #ffffff;
            transform: translateY(-1px);
        }

        /* Footer styling */
        footer {
            background-color: #ffffff;
            border-top: 1px solid var(--border);
            padding: 24px 20px;
            text-align: center;
            font-size: 0.85rem;
            color: var(--text-muted);
        }
</head>
<body>
    <?php include_once __DIR__ . '/includes/loader.php'; ?>

    <!-- Header section -->
    <div class="header-section d-flex align-items-center justify-content-center flex-wrap gap-4 py-5">
        <img src="https://cdn.ums.caleb.university/assets/media/logos/logo-mini-md.png" alt="Caleb University Logo" style="height: 110px; width: auto;">
        <div class="text-start">
            <h1 class="main-title font-display mb-0" style="font-size: 3.6rem; color: var(--primary); font-weight: 700; line-height: 1.1;">Caleb University</h1>
            <p class="sub-title font-weight-bold text-uppercase" style="font-size: 1.2rem; color: var(--teal); letter-spacing: 2px; margin-top: 4px; margin-bottom: 0;">Student Clearance System</p>
        </div>
    </div>

    <!-- Module Selector Grid -->
    <div class="selector-container">
        <div class="container p-0">
            <div class="row g-4 justify-content-center">
                <!-- Student Card -->
                <div class="col-md-6 col-lg-5">
                    <div class="card-custom card-student">
                        <div class="icon-wrapper icon-student">
                            <i class="fa-solid fa-graduation-cap"></i>
                        </div>
                        <h2 class="portal-name font-display">Student Portal</h2>
                        <p class="portal-desc">
                            Initiate requests, upload supporting documents, track departmental approvals, and print your clearance certificate.
                        </p>
                        <a href="auth/login.php?role=student" class="btn btn-custom btn-student">
                            <span>Access Student Hub</span>
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>
                </div>

                <!-- Staff Card -->
                <div class="col-md-6 col-lg-5">
                    <div class="card-custom card-staff">
                        <div class="icon-wrapper icon-staff">
                            <i class="fa-solid fa-user-shield"></i>
                        </div>
                        <h2 class="portal-name font-display">Staff Portal</h2>
                        <p class="portal-desc">
                            For officers and administrators. Manage the clearance queue, review uploaded files, reset passwords, and audit actions.
                        </p>
                        <a href="auth/login.php?role=staff" class="btn btn-custom btn-staff">
                            <span>Access Staff Hub</span>
                            <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer>
        <div class="container">
            <p class="mb-0">Caleb University, Imota, Lagos, Nigeria. &copy; <?= date('Y') ?> Online Automated Student Clearance System. All rights reserved.</p>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
