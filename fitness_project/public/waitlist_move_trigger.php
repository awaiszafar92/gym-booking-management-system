<?php
require_once '../db/db.php';
require_once '../db/auth_functions.php';
require_once '../db/message_helper.php';

// Only admins or the system should trigger this
$class_id = filter_input(INPUT_GET, 'class_id', FILTER_VALIDATE_INT);

if (!$class_id) {
    set_message('error', 'Invalid request.');
    header('Location: index.php');
    exit;
}

try {
    $pdo->beginTransaction();

    // Get class details and lock for update
    $class_stmt = $pdo->prepare("SELECT capacity, class_type, start_time FROM classes WHERE class_id = ? FOR UPDATE");
    $class_stmt->execute([$class_id]);
    $class_info = $class_stmt->fetch();

    if (!$class_info) {
        throw new Exception("Class not found.");
    }

    // Get current availability
    $availability_stmt = $pdo->prepare("SELECT COUNT(*) as spots_taken FROM bookings WHERE class_id = ? AND status = 'active'");
    $availability_stmt->execute([$class_id]);
    $spots_taken = $availability_stmt->fetchColumn();
    $available_spots = $class_info['capacity'] - $spots_taken;

    // Get first user from waitlist (FIFO ordering)
    $waitlist_stmt = $pdo->prepare("SELECT * FROM waitlists WHERE class_id = ? ORDER BY request_time ASC LIMIT 1 FOR UPDATE");
    $waitlist_stmt->execute([$class_id]);
    $waitlisted_user = $waitlist_stmt->fetch();

    if ($waitlisted_user && $available_spots >= $waitlisted_user['seats_requested']) {
        // Calculate proper fee using the pricing function
        $fee = calculate_class_fee($class_info['class_type'], $class_info['start_time']);
        
        // Generate unique receipt code
        $receipt_code = 'AUTO-' . time() . '-' . $waitlisted_user['user_id'] . '-' . rand(100, 999);

        // Create booking for the waitlisted user
        $booking_stmt = $pdo->prepare("INSERT INTO bookings (class_id, user_id, seats_booked, booking_fee, receipt_code, status) VALUES (?, ?, ?, ?, ?, 'active')");
        $booking_stmt->execute([$class_id, $waitlisted_user['user_id'], $waitlisted_user['seats_requested'], $fee, $receipt_code]);

        // Remove user from waitlist
        $delete_stmt = $pdo->prepare("DELETE FROM waitlists WHERE waitlist_id = ?");
        $delete_stmt->execute([$waitlisted_user['waitlist_id']]);

        // Log the action
        $audit_stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action_type, action_desc) VALUES (?, 'AUTO_MOVE', ?)");
        $audit_stmt->execute([$waitlisted_user['user_id'], "Auto-moved from waitlist to Class ID $class_id with receipt code: $receipt_code"]);

        set_message('success', 'Waitlist processed successfully. 1 user moved to confirmed booking.');
    } else {
        set_message('info', 'No available spots for waitlisted users at this time.');
    }

    $pdo->commit();

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Waitlist Trigger Error: " . $e->getMessage());
    set_message('error', 'An error occurred while processing the waitlist: ' . $e->getMessage());
}

header('Location: my_bookings.php');
exit;
?>