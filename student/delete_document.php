<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Document Deletion Processor (AJAX Endpoint)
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

try {
    // 1. Verify that this clearance item belongs to the student's request
    $stmt = $pdo->prepare("
        SELECT ci.item_id, ci.status, ci.request_id 
        FROM clearance_items ci
        JOIN clearance_requests cr ON ci.request_id = cr.request_id
        WHERE ci.item_id = ? AND cr.student_id = ?
    ");
    $stmt->execute([$item_id, $student_id]);
    $clearance_item = $stmt->fetch();

    if (!$clearance_item) {
        echo json_encode(['success' => false, 'error' => 'Clearance item not found.']);
        exit();
    }

    if ($clearance_item['status'] === 'approved') {
        echo json_encode(['success' => false, 'error' => 'Cannot delete document. This office has already approved your clearance.']);
        exit();
    }

    // 2. Fetch the document details
    $doc_stmt = $pdo->prepare("SELECT * FROM clearance_documents WHERE item_id = ? AND student_id = ? LIMIT 1");
    $doc_stmt->execute([$item_id, $student_id]);
    $doc = $doc_stmt->fetch();

    if (!$doc) {
        echo json_encode(['success' => false, 'error' => 'No document found for this item.']);
        exit();
    }

    $supabase_url = SUPABASE_URL;
    $service_key = SUPABASE_SERVICE_KEY;
    $bucket_name = 'clearance-documents';
    $file_path = $doc['file_url'];

    // 3. Delete file from Supabase Storage via REST API
    $delete_url = "{$supabase_url}/storage/v1/object/{$bucket_name}/{$file_path}";
    
    $ch = curl_init($delete_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer {$service_key}"
    ]);
    
    $result = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // We proceed even if storage deletion HTTP code is 404 (file might already be gone)
    if ($http_code < 200 || $http_code >= 300) {
        if ($http_code !== 404) {
            error_log("Supabase Storage Delete failed with HTTP Code {$http_code}. Response: {$result}");
        }
    }

    // 4. Update Database
    $pdo->beginTransaction();

    // Delete record from clearance_documents
    $delete_doc_stmt = $pdo->prepare("DELETE FROM clearance_documents WHERE item_id = ? AND student_id = ?");
    $delete_doc_stmt->execute([$item_id, $student_id]);

    // Reset status to pending, clear comments and resubmissions
    $reset_item_stmt = $pdo->prepare("
        UPDATE clearance_items 
        SET status = 'pending',
            rejection_reason = NULL,
            resubmission_explanation = NULL
        WHERE item_id = ?
    ");
    $reset_item_stmt->execute([$item_id]);

    // Update overall request status back to 'in_progress' if it was 'rejected'
    $update_req_stmt = $pdo->prepare("
        UPDATE clearance_requests 
        SET status = 'in_progress',
            updated_at = TIMEZONE('Africa/Lagos', NOW())
        WHERE request_id = ? AND status = 'rejected'
    ");
    $update_req_stmt->execute([$clearance_item['request_id']]);

    $pdo->commit();

    echo json_encode(['success' => true]);
    exit();

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Delete Exception: " . $e->getMessage());
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    exit();
}
