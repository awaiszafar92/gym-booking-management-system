<?php
require_once '../db/db.php';
require_once '../db/auth_functions.php';
require_once '../db/message_helper.php';
require_once 'waitlist_handler.php'; // Include the waitlist handler

// 1. Ensure user is a logged-in member
if (check_login('member') !== true) {
    set_message('error', 'You must be logged in to manage bookings.');
    header("Location: member_login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$booking_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$booking_id) {
    header("Location: my_bookings.php");
    exit;
}

try {
    $pdo->beginTransaction();

    // 2. Fetch the booking and ensure the user owns it
    $stmt = $pdo->prepare("SELECT b.*, c.class_date, c.start_time FROM bookings b JOIN classes c ON b.class_id = c.class_id WHERE b.booking_id = ? AND b.user_id = ? AND b.status = 'active'");
    $stmt->execute([$booking_id, $user_id]);
    $booking = $stmt->fetch();

    if (!$booking) {
        throw new Exception("Booking not found or already cancelled.");
    }

    // 3. Calculate hours until the class starts
    $class_timestamp = strtotime($booking['class_date'] . ' ' . $booking['start_time']);
    $hours_until_class = ($class_timestamp - time()) / 3600;

    // 4. Apply cancellation policy
    if ($hours_until_class < NO_CANCELLATION_CUTOFF_HOURS) {
        // Rule: Less than 4 hours, no cancellation allowed
        throw new Exception("Cancellation failed. It is too close to the class start time.");

    } elseif ($hours_until_class < FULL_REFUND_CUTOFF_HOURS) {
        // Rule: Between 4 and 8 hours, 50% penalty
        $penalty = $booking['booking_fee'] * 0.50;
        $refund = $booking['booking_fee'] - $penalty;
        
        $update_stmt = $pdo->prepare("UPDATE bookings SET status = 'cancelled', penalty_fine = ?, refund_amount = ? WHERE booking_id = ?");
        $update_stmt->execute([$penalty, $refund, $booking_id]);
        
        set_message('success', "Class cancelled. A 50% penalty fine of Rs. " . number_format($penalty) . " has been applied.");

    } else {
        // Rule: 8 or more hours, full refund
        $refund = $booking['booking_fee'];

        $update_stmt = $pdo->prepare("UPDATE bookings SET status = 'refunded', refund_amount = ? WHERE booking_id = ?");
        $update_stmt->execute([$refund, $booking_id]);

        set_message('success', "Class cancelled successfully with a full refund.");
    }

    $pdo->commit();

    // After successful cancellation, process the waitlist ONLY if the class is still outside the no-cancellation window.
    // This prevents moving someone from the waitlist into a class that is about to start.
    if ($hours_until_class >= NO_CANCELLATION_CUTOFF_HOURS) {
        process_waitlist_for_class($booking['class_id']);
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_message('error', $e->getMessage());
}

header("Location: my_bookings.php");
exit;
?>