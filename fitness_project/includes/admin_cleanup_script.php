<?php
require_once '../db/auth_functions.php';
require_once '../db/db.php';
require_once '../db/message_helper.php';

// --- SECURITY ENFORCEMENT ---
// Ensure only logged-in admins can access this script.
if (check_login('admin') !== true) {
    set_message('error', 'Access Denied.');
    header("Location: index.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: admin_panel.php");
    exit;
}

try {
    $pdo->beginTransaction();

    // This mapping defines how to correct old data.
    // 'Old Title' => ['new_title' => 'New Title', 'new_time' => 'HH:MM:SS']
    $correction_map = [
        // --- Day Classes ---
        'Yoga Flow' => ['new_title' => 'Morning Yoga', 'new_time' => '08:00:00'],
        'HIIT Blast' => ['new_title' => 'Pro Body Building', 'new_time' => '10:00:00'],
        'Calisthenics' => ['new_title' => 'Advanced Calisthenics', 'new_time' => '12:00:00'],
        
        // --- Night Classes ---
        'Power Lifting' => ['new_title' => 'Night Yoga', 'new_time' => '18:00:00'],
        'Zumba Party' => ['new_title' => 'Evening Body Building', 'new_time' => '20:00:00'],
        'Cool-down & Stretch' => ['new_title' => 'Night Calisthenics', 'new_time' => '22:00:00'],
    ];

    $updated_count = 0;
    foreach ($correction_map as $old_title => $corrections) {
        $stmt = $pdo->prepare("UPDATE classes SET title = ?, start_time = ? WHERE title = ?");
        $stmt->execute([$corrections['new_title'], $corrections['new_time'], $old_title]);
        $updated_count += $stmt->rowCount();
    }

    $pdo->commit();

    set_message('success', "Database cleanup complete. Updated $updated_count old class records to match the new schedule. Your filters are now clean.");
    header("Location: admin_panel.php");
    exit;

} catch (Exception $e) {
    $pdo->rollBack();
    set_message('error', 'A database error occurred during cleanup: ' . $e->getMessage());
    header("Location: admin_panel.php");
    exit;
}
?>