<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Secure Document Viewer (On-demand redirect)
 */

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/functions.php';

// Enforce student role
require_role('student');

$student_id = $_SESSION['user_id'];
$item_id = $_GET['item_id'] ?? '';

if (empty($item_id)) {
    die("Error: No clearance item specified.");
}

try {
    // Verify item and document belong to the logged-in student
    $stmt = $pdo->prepare("
        SELECT cd.* 
        FROM clearance_documents cd
        JOIN clearance_items ci ON cd.item_id = ci.item_id
        JOIN clearance_requests cr ON ci.request_id = cr.request_id
        WHERE cd.item_id = ? AND cr.student_id = ?
    ");
    $stmt->execute([$item_id, $student_id]);
    $doc = $stmt->fetch();

    if (!$doc) {
        die("Access Denied: Document not found or you do not have permission to view it.");
    }

    $supabase_url = SUPABASE_URL;
    $service_key = SUPABASE_SERVICE_KEY;
    $bucket_name = 'clearance-documents';
    $file_path = $doc['file_url'];

    // Generate secure signed URL from Supabase Storage REST API
    $sign_api_url = "{$supabase_url}/storage/v1/object/sign/{$bucket_name}/{$file_path}";
    $payload = json_encode(['expiresIn' => 300]); // Valid for 5 minutes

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
            $signed_document_url = '';
            if (strpos($signed_path, 'http') === 0) {
                $signed_document_url = $signed_path;
            } elseif (strpos($signed_path, '/storage/v1/') === 0) {
                $signed_document_url = rtrim($supabase_url, '/') . $signed_path;
            } else {
                $signed_document_url = rtrim($supabase_url, '/') . '/storage/v1' . $signed_path;
            }
            
            // Redirect securely to the signed URL
            header("Location: " . $signed_document_url);
            exit();
        }
    }

    die("Error: Failed to retrieve secure viewing link from storage service.");

} catch (Exception $e) {
    die("System Error: " . $e->getMessage());
}
