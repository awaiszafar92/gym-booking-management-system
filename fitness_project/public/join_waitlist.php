<?php
require_once '../db/db.php';
require_once '../db/auth_functions.php';
require_once '../db/message_helper.php';

enforce_secure_page();

// Secure the page: Ensure only logged-in members can access it.
if (check_login('member') !== true) {
    header("Location: member_login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$class_id = filter_input(INPUT_POST, 'class_id', FILTER_VALIDATE_INT);
$user_id = $_SESSION['user_id'];
$csrf_token = $_POST['csrf_token'] ?? '';

if (!$class_id || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
    set_message('error', 'Invalid request. Please try again.');
    header('Location: index.php');
    exit;
}

// --- Check if user is already booked for this class ---
$booking_check_stmt = $pdo->prepare("SELECT booking_id FROM bookings WHERE user_id = ? AND class_id = ? AND status = 'active'");
$booking_check_stmt->execute([$user_id, $class_id]);
if ($booking_check_stmt->fetch()) {
    set_message('info', 'You are already booked for this class.');
    header('Location: index.php');
    exit;
}

// --- Check if user is already on the waitlist ---
$waitlist_check_stmt = $pdo->prepare("SELECT waitlist_id FROM waitlists WHERE user_id = ? AND class_id = ?");
$waitlist_check_stmt->execute([$user_id, $class_id]);
if ($waitlist_check_stmt->fetch()) {
    set_message('info', 'You are already on the waitlist for this class.');
    header('Location: index.php');
    exit;
}

// Add user to the waitlist
$insert_stmt = $pdo->prepare("INSERT INTO waitlists (user_id, class_id, seats_requested) VALUES (?, ?, 1)");
$insert_stmt->execute([$user_id, $class_id]);

set_message('success', 'You have been added to the waitlist. You will be automatically booked and charged if a spot becomes available.');
header('Location: index.php');
exit;
?>