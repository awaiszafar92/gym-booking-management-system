<?php
// public/waitlist_join.php - FINAL LOGIC
require_once '../db/auth_functions.php';
require_once '../db/db.php';
require_once '../db/message_helper.php';

// 1. Strict Access Control
if (check_login('member') !== true) {
    header("Location: member_login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$class_id = intval($_GET['class_id'] ?? 0);

if ($class_id <= 0) {
    header("Location: index.php");
    exit;
}

try {
    global $pdo;

    // 2. Duplicate Check (Don't let them join twice)
    $stmt_check = $pdo->prepare("SELECT waitlist_id FROM waitlists WHERE class_id = ? AND user_id = ?");
    $stmt_check->execute([$class_id, $user_id]);

    if ($stmt_check->fetch()) {
        set_message('error', "You are already on the waitlist for this class.");
    } else {
        // 3. Insert into Queue
        // We default seats_requested to 1 for simplicity in this flow
        $stmt_insert = $pdo->prepare("INSERT INTO waitlists (class_id, user_id, seats_requested) VALUES (?, ?, 1)");
        
        if ($stmt_insert->execute([$class_id, $user_id])) {
            // 4. Success Feedback
            set_message('success', "✅ Joined Waitlist! If a seat opens, you will be AUTO-BOOKED and CHARGED.");
        } else {
            set_message('error', "Database Error: Could not join waitlist.");
        }
    }

} catch (Exception $e) {
    set_message('error', "System Error: " . $e->getMessage());
}

// 5. Redirect back to Schedule
header("Location: index.php");
exit;
?>