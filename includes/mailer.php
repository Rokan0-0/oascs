<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * PHPMailer SMTP Configuration & Sending Wrapper
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../vendor/phpmailer/src/Exception.php';
require_once __DIR__ . '/../vendor/phpmailer/src/PHPMailer.php';
require_once __DIR__ . '/../vendor/phpmailer/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

/**
 * Sends an email using SMTP.
 * If sending fails, it throws an exception.
 *
 * @param string $to Email address of the recipient
 * @param string $subject Email subject
 * @param string $body HTML body of the email
 * @return bool True on success
 * @throws Exception on mailer failure
 */
function send_email($to, $subject, $body) {
    $mail = new PHPMailer(true);

    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = SMTP_PORT;

        // Recipients
        $mail->setFrom(SMTP_FROM, 'Caleb University Clearance System');
        $mail->addAddress($to);

        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;
        $mail->AltBody = strip_tags($body);

        $mail->send();
        return true;
    } catch (Exception $e) {
        throw new Exception("PHPMailer Error: " . $mail->ErrorInfo);
    }
}
