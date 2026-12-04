<?php
require_once '../db/db.php';
require_once '../db/auth_functions.php';
require_once '../db/message_helper.php';

// 1. Ensure user is a logged-in trainer
if (check_login('trainer') !== true) {
    header("Location: member_login.php");
    exit;
}

$booking_id = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
$status = in_array($_POST['status'], ['present', 'absent']) ? $_POST['status'] : 'unmarked';
$csrf_token = $_POST['csrf_token'] ?? '';

if (!$booking_id || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
    set_message('error', 'Invalid request.');
    header("Location: trainer_dashboard.php");
    exit;
}

try {
    $stmt = $pdo->prepare("UPDATE bookings SET attendance_status = ? WHERE booking_id = ?");
    $stmt->execute([$status, $booking_id]);
    set_message('success', 'Attendance marked successfully.');
} catch (Exception $e) {
    set_message('error', 'Failed to mark attendance.');
}

header("Location: trainer_dashboard.php");
exit;
?>