<?php
// Centralize DB and session initialization by requiring the DB bootstrap here.
// `db/db.php` will ensure the session is started and CSRF token is available.
require_once(dirname(__DIR__) . '/db/db.php');

// --- Automatic System Tasks (Centralized Location) ---
// This logic now runs on every page load for logged-in users, ensuring consistency.
if (isset($_SESSION['user_id'])) { // Only run if a user is logged in
    if (!isset($_SESSION['last_status_update']) || (time() - $_SESSION['last_status_update'] > 300)) { // Update every 5 minutes

        // This query finds all 'scheduled' classes whose end time (start_time + 1 hour) is in the past.
        $pdo->exec("UPDATE classes SET status = 'completed' WHERE status = 'scheduled' AND CONCAT(class_date, ' ', start_time) < NOW() - INTERVAL 1 HOUR");

        // Update booking statuses for classes that have completed: mark active bookings as 'ended'
        try {
            $pdo->exec("UPDATE bookings b JOIN classes c ON b.class_id = c.class_id SET b.status = 'ended' WHERE c.status = 'completed' AND b.status = 'active'");
        } catch (Exception $e) {
            // Log but do not interrupt page load if DB user lacks ALTER/UPDATE privileges
            error_log('Failed to update booking statuses to ended: ' . $e->getMessage());
        }

        // --- Daily Automatic Class Generation (Poor Man's Cron) ---
        if (!isset($_SESSION['daily_cron_run']) || $_SESSION['daily_cron_run'] !== date('Y-m-d')) {
            // --- CRITICAL FIX: Implement "catch-up" logic ---
            // This new logic ensures that if the cron job hasn't run for multiple days,
            // it will generate classes for all the missing days to fill the booking window.
            
            // 1. Find the last date for which classes are currently scheduled.
            $last_scheduled_date_stmt = $pdo->query("SELECT MAX(class_date) FROM classes");
            $last_scheduled_date = $last_scheduled_date_stmt->fetchColumn();
            $start_date = $last_scheduled_date ? new DateTime($last_scheduled_date . ' +1 day') : new DateTime();

            // 2. Generate classes for all days up to the end of the booking window.
            $end_date = new DateTime('+' . (BOOKING_WINDOW_DAYS) . ' days');
            require_once(dirname(__DIR__) . '/db/cron_job.php');
            
            while ($start_date->format('Y-m-d') <= $end_date->format('Y-m-d')) {
                generate_classes_for_day($pdo, $start_date->format('Y-m-d'));
                $start_date->modify('+1 day');
            }
            $_SESSION['daily_cron_run'] = date('Y-m-d');
        }
        $_SESSION['last_status_update'] = time();
    }
}
?><!DOCTYPE html><html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>PUCIT Gymnasium</title> 
<!-- High-performance Font Loading -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
<?php
    // Cache-busting: Appends the file's last modification time to the URL to force browsers to reload it on change.
    $css_file_path = '/fitness_project/css/style.css';
    echo '<link rel="stylesheet" href="' . $css_file_path . '?v=' . filemtime($_SERVER['DOCUMENT_ROOT'] . $css_file_path) . '">';
?>
</head><body>
<div class="navbar"><div class="container" style="display:flex;justify-content:space-between;margin:0 auto;" >
<span class="site-heading">PUCIT GYMNASIUM</span><div>
<?php if (isset($_SESSION['user_id'])): ?>
<?php if ($_SESSION['role'] !== 'trainer'): // Hide "Class Schedule" for trainers as their dashboard is their schedule ?>
    <a href="index.php" class="btn btn-small">Class Schedule</a>
<?php endif; ?>
<?php
    // Correctly link to my_bookings.php for members, and [role]_dashboard.php for others.
    $dashboard_url = ($_SESSION['role'] == 'member') ? 'my_bookings.php' : (($_SESSION['role'] == 'admin') ? 'admin_panel.php' : 'trainer_dashboard.php');
?>
<a href="<?php echo $dashboard_url; ?>" class="btn btn-small">Dashboard</a> 
<?php if ($_SESSION['role'] === 'member'): ?>
<a href="profile.php" class="btn btn-small">Edit Profile</a>
<?php endif; ?>
<?php if ($_SESSION['role'] === 'admin'): ?>
<a href="admin_billing.php" class="btn btn-small">Billing</a>
<a href="admin_sync.php" class="btn btn-small btn-secondary" style="margin-left: 10px;">Synchronize Config</a>
<a href="admin_file_manager.php" class="btn btn-small" style="margin-left: 10px;">File Manager</a>
<?php endif; ?>
<a href="/fitness_project/index.php?logout=1" class="btn btn-small btn-danger">Logout</a>
<?php else: ?>
<a href="member_login.php">Login</a> <a href="register.php">Join</a>
<?php endif; ?>
</div></div></div><div class="container">