<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Document Upload Processor (AJAX Endpoint)
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

// Verify session and role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    echo json_encode(['success' => false, 'error' => 'Unauthorized access.']);
    exit();
}

$student_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Invalid request method.']);
    exit();
}

// Verify CSRF
$csrf_token = $_POST['csrf_token'] ?? '';
if (!verify_csrf_token($csrf_token)) {
    echo json_encode(['success' => false, 'error' => 'Security validation failed.']);
    exit();
}

$item_id = $_POST['item_id'] ?? '';
if (empty($item_id)) {
    echo json_encode(['success' => false, 'error' => 'No clearance item selected.']);
    exit();
}

// Verify file exists
if (!isset($_FILES['doc_file']) || $_FILES['doc_file']['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'error' => 'No file uploaded or file upload error.']);
    exit();
}

$file = $_FILES['doc_file'];
$file_size = $file['size'];
$file_tmp = $file['tmp_name'];
$original_name = basename($file['name']);

// Validate file type
$allowed_types = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/jpg' => 'jpg'];
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mime_type = finfo_file($finfo, $file_tmp);
finfo_close($finfo);

if (!array_key_exists($mime_type, $allowed_types)) {
    echo json_encode(['success' => false, 'error' => 'Invalid file type. Only PDF, JPG, and PNG are allowed.']);
    exit();
}

// Validate file size (5MB = 5 * 1024 * 1024 bytes)
if ($file_size > 5 * 1024 * 1024) {
    echo json_encode(['success' => false, 'error' => 'File size exceeds the 5MB limit.']);
    exit();
}

// Verify that this clearance item belongs to the student's request
try {
    $stmt = $pdo->prepare("
        SELECT ci.item_id, ci.status 
        FROM clearance_items ci
        JOIN clearance_requests cr ON ci.request_id = cr.request_id
        WHERE ci.item_id = ? AND cr.student_id = ?
    ");
    $stmt->execute([$item_id, $student_id]);
    $clearance_item = $stmt->fetch();

    if (!$clearance_item) {
        echo json_encode(['success' => false, 'error' => 'Access Denied: Clearance item not found.']);
        exit();
    }

    if ($clearance_item['status'] === 'approved') {
        echo json_encode(['success' => false, 'error' => 'Clearance item is already approved. Cannot upload documents.']);
        exit();
    }

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'error' => 'Database error: ' . $e->getMessage()]);
    exit();
}

// Sanitize filename and check for custom document name
$custom_doc_name = trim($_POST['document_name'] ?? '');
$extension = pathinfo($original_name, PATHINFO_EXTENSION);
$display_name = !empty($custom_doc_name) ? $custom_doc_name . '.' . $extension : $original_name;

$safe_filename = preg_replace('/[^a-zA-Z0-9_.-]/', '_', pathinfo($original_name, PATHINFO_FILENAME));
$safe_filename = $safe_filename . '_' . time() . '.' . $extension; // append timestamp to guarantee uniqueness

try {
    // 1. Upload file to Supabase Storage via REST API
    $supabase_url = SUPABASE_URL;
    $service_key = SUPABASE_SERVICE_KEY;
    
    // Path inside the private bucket 'clearance-documents'
    $bucket_name = 'clearance-documents';
    $relative_path = "{$student_id}/{$item_id}/{$safe_filename}";
    
    $file_content = file_get_contents($file_tmp);
    
    // cURL to Supabase Storage API
    $ch = curl_init($upload_url ?? "{$supabase_url}/storage/v1/object/{$bucket_name}/{$relative_path}");
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $file_content);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer {$service_key}",
        "Content-Type: {$mime_type}",
        "x-upsert: true"
    ]);
    
    $result = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code < 200 || $http_code >= 300) {
        throw new Exception("Supabase Storage Upload failed with HTTP Code {$http_code}. Response: {$result}");
    }

    // 2. Insert or update the clearance_documents table and update clearance item status
    $pdo->beginTransaction();

    // Delete existing document link if any
    $delete_stmt = $pdo->prepare("DELETE FROM clearance_documents WHERE item_id = ?");
    $delete_stmt->execute([$item_id]);

    // Insert new document link with display name
    $insert_stmt = $pdo->prepare("
        INSERT INTO clearance_documents (item_id, student_id, file_name, file_url, uploaded_at)
        VALUES (?, ?, ?, ?, TIMEZONE('Africa/Lagos', NOW()))
        RETURNING document_id, uploaded_at
    ");
    $insert_stmt->execute([$item_id, $student_id, $display_name, $relative_path]);
    $doc = $insert_stmt->fetch();

    // Update the clearance item: status back to pending, clear rejection reason
    $update_item_stmt = $pdo->prepare("
        UPDATE clearance_items 
        SET status = 'pending',
            rejection_reason = NULL,
            resubmission_explanation = 'Document uploaded/replaced via student dashboard.'
        WHERE item_id = ?
    ");
    $update_item_stmt->execute([$item_id]);

    // Update overall request status to 'in_progress' if it was rejected or pending
    $update_req_stmt = $pdo->prepare("
        UPDATE clearance_requests 
        SET status = 'in_progress',
            updated_at = TIMEZONE('Africa/Lagos', NOW())
        WHERE request_id = (SELECT request_id FROM clearance_items WHERE item_id = ?)
          AND status IN ('rejected', 'pending')
    ");
    $update_req_stmt->execute([$item_id]);
    
    $pdo->commit();

    echo json_encode([
        'success' => true,
        'file_name' => $original_name,
        'uploaded_at' => date('d M Y, h:i A', strtotime($doc['uploaded_at']))
    ]);
    exit();

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Upload Exception: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    exit();
}
