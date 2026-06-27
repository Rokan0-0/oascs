<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Serverless PHP Request Router for Vercel
 */

// Retrieve requested path
$uri = $_SERVER['REQUEST_URI'] ?? '/';
$path = parse_url($uri, PHP_URL_PATH);

// Determine the targeted file in project root
if ($path === '/' || $path === '') {
    $file = __DIR__ . '/../index.php';
} else {
    $file = __DIR__ . '/..' . $path;
    if (is_dir($file)) {
        $file = rtrim($file, '/') . '/index.php';
    }
}

$real_file = realpath($file);
$project_root = realpath(__DIR__ . '/..');

// Securely check that target file is within project boundaries
if ($real_file && strpos($real_file, $project_root) === 0 && is_file($real_file)) {
    $ext = strtolower(pathinfo($real_file, PATHINFO_EXTENSION));
    
    // Mime types mapping for non-PHP requests routed through API
    $mimes = [
        'css'  => 'text/css',
        'js'   => 'application/javascript',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'svg'  => 'image/svg+xml',
        'pdf'  => 'application/pdf',
        'csv'  => 'text/csv',
        'txt'  => 'text/plain',
        'ico'  => 'image/x-icon',
        'json' => 'application/json'
    ];

    if ($ext !== 'php') {
        if (isset($mimes[$ext])) {
            header('Content-Type: ' . $mimes[$ext]);
        }
        readfile($real_file);
        exit();
    }
    
    // Execute the PHP script
    require_once $real_file;
} else {
    http_response_code(404);
    echo "404 - Page Not Found";
}
