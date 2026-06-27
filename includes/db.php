<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Database Connection Handler
 */

// Set execution time limit to 60 seconds to prevent timeouts during database slow responses
set_time_limit(60);

require_once __DIR__ . '/../config.php';

try {
    // Enforce sslmode=require to speed up TLS negotiation with Supabase and ensure security
    $dsn = "pgsql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";sslmode=require";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => true,  // Emulate prepared statements to prevent issues with connection poolers
        PDO::ATTR_PERSISTENT         => false, // Disable persistent connections to prevent connection exhaustion
        PDO::ATTR_TIMEOUT            => 15,   // Set a connection timeout of 15 seconds
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
} catch (PDOException $e) {
    // In production, log error and show a generic message. In development, show details.
    die("Database Connection Failed: " . $e->getMessage());
}
