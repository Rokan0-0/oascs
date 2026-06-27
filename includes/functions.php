<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Shared Helper Functions
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';

/**
 * Sanitizes input data to prevent XSS.
 * 
 * @param string $data The raw input string
 * @return string The sanitized string
 */
function sanitize_input($data) {
    if (is_null($data)) return '';
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Logs an action to the audit_logs table.
 * 
 * @param PDO $pdo PDO connection instance
 * @param string $user_id UUID of the user performing the action
 * @param string $action Action string (SUBMIT_REQUEST, APPROVE_ITEM, etc.)
 * @param string|null $affected_table Name of the table affected
 * @param string|null $affected_record_id UUID of the record affected
 * @return bool Success status
 */
function log_audit($pdo, $user_id, $action, $affected_table = null, $affected_record_id = null) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO audit_logs (user_id, action, affected_table, affected_record_id, timestamp)
            VALUES (?, ?, ?, ?, TIMEZONE('Africa/Lagos', NOW()))
        ");
        return $stmt->execute([$user_id, $action, $affected_table, $affected_record_id]);
    } catch (PDOException $e) {
        // Fail silently in audit logging to prevent interrupting major transactions, but log to error log
        error_log("Audit Log Failure: " . $e->getMessage());
        return false;
    }
}

/**
 * Inserts a notification record and sends an email via PHPMailer.
 * If the email fails, the notification is still saved with email_sent = FALSE.
 * 
 * @param PDO $pdo PDO connection instance
 * @param string $user_id Recipient user ID (UUID)
 * @param string $message The notification message body for internal system
 * @param string|null $email Recipient email address
 * @param string|null $subject Email subject
 * @param string|null $body Email body (HTML)
 * @return bool True if notification created
 */
function create_notification($pdo, $user_id, $message, $email = null, $subject = null, $body = null) {
    try {
        // Insert notification record with default email_sent = FALSE
        $stmt = $pdo->prepare("
            INSERT INTO notifications (user_id, message, email_sent, created_at)
            VALUES (?, ?, FALSE, TIMEZONE('Africa/Lagos', NOW()))
            RETURNING notification_id
        ");
        $stmt->execute([$user_id, $message]);
        $notification_id = $stmt->fetchColumn();

        // If email information is provided, attempt to send the email
        if (!empty($email) && !empty($subject) && !empty($body)) {
            try {
                send_email($email, $subject, $body);
                
                // Update notification on success
                $update_stmt = $pdo->prepare("
                    UPDATE notifications 
                    SET email_sent = TRUE, sent_at = TIMEZONE('Africa/Lagos', NOW()) 
                    WHERE notification_id = ?
                ");
                $update_stmt->execute([$notification_id]);
            } catch (Exception $e) {
                // Log email sending error but keep notification saved as unsent
                error_log("Notification Email Failed for user $user_id: " . $e->getMessage());
            }
        }
        return true;
    } catch (PDOException $e) {
        error_log("Notification Log Failure: " . $e->getMessage());
        return false;
    }
}

/**
 * Generates a custom HS256 JWT for the frontend Supabase Realtime client.
 * 
 * @param string $user_id The database user's UUID (becomes the JWT 'sub' claim)
 * @param string $role The user's role (student, officer, admin)
 * @param string $name The user's full name
 * @return string The signed JWT token
 */
function generate_jwt($user_id, $role, $name) {
    $header = json_encode([
        'alg' => 'HS256',
        'typ' => 'JWT'
    ]);
    
    $issued_at = time();
    $expire = $issued_at + (24 * 60 * 60); // 24 hours expiry
    
    $payload = json_encode([
        'aud' => 'authenticated',
        'iss' => 'supabase',
        'sub' => $user_id,
        'role' => 'authenticated', // Must be 'authenticated' to bypass default Supabase public limits
        'exp' => $expire,
        'user_metadata' => [
            'role' => $role,
            'name' => $name
        ]
    ]);
    
    // Helper function for base64url encoding
    $base64Url = function($data) {
        return str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($data));
    };
    
    $base64_header = $base64Url($header);
    $base64_payload = $base64Url($payload);
    
    // Signature using HMAC SHA256 with the Supabase JWT secret
    $signature = hash_hmac('sha256', $base64_header . "." . $base64_payload, SUPABASE_JWT_SECRET, true);
    $base64_signature = $base64Url($signature);
    
    return $base64_header . "." . $base64_payload . "." . $base64_signature;
}

/**
 * Generates a CSRF token and saves it in the session if not already set.
 * 
 * @return string CSRF token
 */
function get_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validates a submitted CSRF token.
 * 
 * @param string $token Token from request
 * @return bool True if valid
 */
function verify_csrf_token($token) {
    if (!isset($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}
