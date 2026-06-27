<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Database Migration Script
 */

require_once __DIR__ . '/config.php';

$is_cli = (php_sapi_name() === 'cli');

if (!$is_cli) {
    echo "<!DOCTYPE html><html><head><title>OASCS Database Migration</title>";
    echo "<link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>";
    echo "</head><body class='bg-light'><div class='container my-5'><div class='card shadow'><div class='card-header bg-primary text-white'><h4 class='mb-0'>OASCS Database Migration</h4></div><div class='card-body'>";
}

try {
    // Connect to PostgreSQL database using PDO
    $dsn = "pgsql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME;
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    
    $message = "Connecting to database at " . DB_HOST . "...<br>";
    if ($is_cli) {
        echo strip_tags($message) . "\n";
    } else {
        echo "<p class='text-muted'>$message</p>";
    }

    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);

    $message = "Connection successful! Reading schema.sql...<br>";
    if ($is_cli) {
        echo strip_tags($message) . "\n";
    } else {
        echo "<p class='text-muted'>$message</p>";
    }

    $schema_file = __DIR__ . '/schema.sql';
    if (!file_exists($schema_file)) {
        throw new Exception("schema.sql file not found at " . $schema_file);
    }

    $sql = file_get_contents($schema_file);

    $message = "Executing database schema... (This may take a moment)<br>";
    if ($is_cli) {
        echo strip_tags($message) . "\n";
    } else {
        echo "<p class='text-warning'>$message</p>";
    }

    // Execute the SQL schema
    $pdo->exec($sql);

    // All seed users are now embedded in schema.sql (admin, officer, sample student).
    // They are recreated automatically on every migration with fixed UUIDs and hashed passwords.

    $creds = "<strong>Admin:</strong> admin@oascs.edu.ng / AdminPass123!<br>"
           . "<strong>Officer:</strong> officer@oascs.edu.ng / OfficerPass123!<br>"
           . "<strong>Sample Student:</strong> Matric 22/10001 / 12345";

    $success_message = "Migration completed successfully! All tables, departments, and default users have been initialized.";
    if ($is_cli) {
        echo "\033[32m" . $success_message . "\033[0m\n";
        echo "Default Credentials:\n";
        echo strip_tags(str_replace('<br>', "\n", $creds)) . "\n";
    } else {
        echo "<div class='alert alert-success'>$success_message</div>";
        echo "<div class='alert alert-info'><strong>Default Login Credentials:</strong><br>$creds</div>";
        echo "<a href='auth/login.php' class='btn btn-primary'>Proceed to Login</a>";
    }

} catch (PDOException $e) {
    $err_message = "Database Error: " . $e->getMessage();
    if ($is_cli) {
        echo "\033[31m" . $err_message . "\033[0m\n";
    } else {
        echo "<div class='alert alert-danger'><h4>Database Migration Failed</h4><p>$err_message</p><p>Please make sure your Supabase project IP is allowed to connect, credentials in <code>config.php</code> are correct, and PostgreSQL service is running.</p></div>";
    }
} catch (Exception $e) {
    $err_message = "Error: " . $e->getMessage();
    if ($is_cli) {
        echo "\033[31m" . $err_message . "\033[0m\n";
    } else {
        echo "<div class='alert alert-danger'><h4>Error</h4><p>$err_message</p></div>";
    }
}

if (!$is_cli) {
    echo "</div></div></div></body></html>";
}
