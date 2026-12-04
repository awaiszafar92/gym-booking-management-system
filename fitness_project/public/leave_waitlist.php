<?php
require_once '../db/db.php';
require_once '../db/auth_functions.php';
require_once '../db/message_helper.php';

enforce_secure_page();

if (check_login('member') !== true) {
    set_message('error', 'You must be logged in to manage your waitlist.');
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
    header('Location: my_bookings.php');
    exit;
}

// --- Check if the waitlist is still active ---
// Fetch the class details to check if the cancellation window has passed.
$class_stmt = $pdo->prepare("SELECT class_date, start_time FROM classes WHERE class_id = ?");
$class_stmt->execute([$class_id]);
$class = $class_stmt->fetch();

if ($class) {
    $class_timestamp = strtotime($class['class_date'] . ' ' . $class['start_time']);
    $hours_until_class = ($class_timestamp - time()) / 3600;

    if ($hours_until_class < NO_CANCELLATION_CUTOFF_HOURS) {
        set_message('error', 'This waitlist is closed as the class is starting soon.');
        header('Location: my_bookings.php');
        exit;
    }
}

try {
    $pdo->beginTransaction();

    // Step 1: Delete the user from the waitlist.
    $delete_stmt = $pdo->prepare("DELETE FROM waitlists WHERE user_id = ? AND class_id = ?");
    $delete_stmt->execute([$user_id, $class_id]);

    // Note: We no longer update positions since we use request_time for FIFO ordering.
    // The position field (if it exists in your schema) is deprecated and request_time is the source of truth.

    $pdo->commit();
    set_message('success', 'You have been removed from the waitlist.');

} catch (Exception $e) {
    $pdo->rollBack();
    set_message('error', 'An error occurred while leaving the waitlist. Please try again.');
}

header('Location: my_bookings.php');
exit;