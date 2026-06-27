<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Registration Page (Admin-Only Redirector)
 */

require_once __DIR__ . '/../includes/auth_check.php';

// Enforce admin role
require_role('admin');

// Redirect to user management dashboard where additions are handled
header('Location: /admin/users.php');
exit();
