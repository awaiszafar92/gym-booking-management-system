<?php 
if(session_status()===PHP_SESSION_NONE) session_start();
function check_login($role) { return (isset($_SESSION['user_id']) && $_SESSION['role'] === $role); }

/**
 * Enforces security on a protected page.
 * 1. Prevents browser caching to fix the "back button" vulnerability after logout.
 * 2. Implements an inactivity timeout to automatically log out idle users.
 */
function enforce_secure_page() {
    // Part 1: Prevent Browser Caching
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Pragma: no-cache");
    header("Expires: 0");

    // Part 2: Session Inactivity Timeout
    $timeout_duration = 1800; // 30 minutes (1800 seconds)

    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $timeout_duration) {
        // Last activity was too long ago.
        session_unset();
        session_destroy();
        // Use relative path that works from both root and subdirectories
        header("Location: ./public/member_login.php?message=session_expired");
        exit;
    }

    // Update last activity time stamp
    $_SESSION['last_activity'] = time();
}
?>