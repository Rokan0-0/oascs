<?php
require_once __DIR__ . '/includes/db.php';
try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM users");
    echo "Total users in database: " . $stmt->fetchColumn() . "\n";
    
    $stmt = $pdo->query("SELECT user_id, full_name, matric_no, email, role FROM users ORDER BY created_at DESC LIMIT 10");
    while ($row = $stmt->fetch()) {
        echo "ID: {$row['user_id']} | Name: {$row['full_name']} | Role: {$row['role']} | Matric: {$row['matric_no']} | Email: {$row['email']}\n";
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
