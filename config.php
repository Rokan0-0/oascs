<?php
/**
 * Online Automated Student Clearance System (OASCS)
 * Configuration File
 */

// Timezone Setting
date_default_timezone_set('Africa/Lagos');

// Supabase Database Connection Details (PostgreSQL)
// You can find these in your Supabase Project Settings -> Database
define('DB_HOST', getenv('DB_HOST') ?: '34.241.16.247'); // E.g., db.xyz.supabase.co
define('DB_PORT', getenv('DB_PORT') ?: '5432');
define('DB_NAME', getenv('DB_NAME') ?: 'postgres');
define('DB_USER', getenv('DB_USER') ?: 'postgres.vehbepsdsojslpnhokbs');
define('DB_PASS', getenv('DB_PASS') ?: 'jbU2oycKDvJ2Qedg');

// Supabase API Credentials
// You can find these in your Supabase Project Settings -> API
define('SUPABASE_URL', getenv('SUPABASE_URL') ?: 'https://vehbepsdsojslpnhokbs.supabase.co');
define('SUPABASE_ANON_KEY', getenv('SUPABASE_ANON_KEY') ?: 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJzdXBhYmFzZSIsInJlZiI6InZlaGJlcHNkc29qc2xwbmhva2JzIiwicm9sZSI6ImFub24iLCJpYXQiOjE3ODIyNTAzNDEsImV4cCI6MjA5NzgyNjM0MX0.AkI1cgw7fPm88Vv-owCtpHR-auXSbPzB_EgV2ajb2xQ');
define('SUPABASE_SERVICE_KEY', getenv('SUPABASE_SERVICE_KEY') ?: 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJzdXBhYmFzZSIsInJlZiI6InZlaGJlcHNkc29qc2xwbmhva2JzIiwicm9sZSI6InNlcnZpY2Vfcm9sZSIsImlhdCI6MTc4MjI1MDM0MSwiZXhwIjoyMDk3ODI2MzQxfQ.swATj3TvZHUdTt3_az3c5-SfJINHaygxqSueLxRsB38');
define('SUPABASE_JWT_SECRET', getenv('SUPABASE_JWT_SECRET') ?: 'km5SRnjBpe3GhO9yxv2UkBLkWP3cqpgro09mW1o/c2XILMZj2ETW3ZtHTfNFIuDd257N5f/NjSWprc8YFCXOCA==');

// SMTP Credentials for PHPMailer
define('SMTP_HOST', getenv('SMTP_HOST') ?: 'live.smtp.mailtrap.io');
define('SMTP_PORT', getenv('SMTP_PORT') ?: 587);
define('SMTP_USER', getenv('SMTP_USER') ?: 'smtp@mailtrap.io');
define('SMTP_PASS', getenv('SMTP_PASS') ?: 'e22232dda7bd68b4f89186aade9d3937');
define('SMTP_FROM', getenv('SMTP_FROM') ?: 'clearance@calebuniversity.edu.ng');

// Session config
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
