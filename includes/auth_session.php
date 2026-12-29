<?php
require_once __DIR__ . '/functions.php';

// Access path for redirects
$base_path = (strpos($_SERVER['PHP_SELF'], '/pages/') !== false) ? '../' : '';

// Set session cookie security parameters
session_set_cookie_params([
    'lifetime' => 14400, // 4 hours (reduced from 24h)
    'path' => '/',
    'domain' => '',
    'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    'httponly' => true,  // Prevent JS access to session cookie
    'samesite' => 'Strict' // Prevent CSRF-based session attacks
]);

session_start();

// Regenerate session ID periodically to prevent fixation
if (!isset($_SESSION['last_regeneration'])) {
    session_regenerate_id(true);
    $_SESSION['last_regeneration'] = time();
} elseif (time() - $_SESSION['last_regeneration'] > 1800) { // Every 30 mins
    session_regenerate_id(true);
    $_SESSION['last_regeneration'] = time();
}


// Enforce 1-day timeout
if (isset($_SESSION['login_time'])) {
    if (time() - $_SESSION['login_time'] > 86400) {
        session_unset();
        session_destroy();
        header("Location: {$base_path}login.php?timeout=1");
        exit();
    }
}

// Pages that are accessible without login
$public_pages = ['login.php', 'developer_bio.php'];
$current_page = basename($_SERVER['PHP_SELF']);

$hasValidStaffSession = isset($_SESSION['user'])
    && is_string($_SESSION['user'])
    && (isset($_SESSION['user_type']) || isset($_SESSION['user_role']));

if (!$hasValidStaffSession && !in_array($current_page, $public_pages)) {
    header("Location: {$base_path}login.php");
    exit();
}

// Initialize missing session variables for backward compatibility
/* 
if (!isset($_SESSION['user_type'])) {
    $_SESSION['user_type'] = 'admin';
}
if (!isset($_SESSION['user_role'])) {
    $_SESSION['user_role'] = 'Admin';
}
*/
if (!isset($_SESSION['assigned_classes'])) {
    $_SESSION['assigned_classes'] = [];
}

// Release PHP session lock on read-only background preload requests
// so parallel preloads never block real user navigation clicks.
$isPreloadRequest = (
    (isset($_SERVER['HTTP_X_SMS_PRELOAD']) && $_SERVER['HTTP_X_SMS_PRELOAD'] === '1') ||
    (isset($_GET['sms_embed']) && $_GET['sms_embed'] === '1' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET')
);
if ($isPreloadRequest) {
    session_write_close();
}

?>
