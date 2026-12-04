<?php
require_once '../db/db.php';

function process_waitlist_for_class($class_id) {
    global $pdo;

    if (!$class_id) {
        return;
    }

    try {
        $pdo->beginTransaction();

        // Lock the tables to prevent race conditions during the check and booking process
        $stmt_availability = $pdo->prepare("
            SELECT c.capacity, c.class_type, c.start_time, (SELECT COUNT(*) FROM bookings WHERE class_id = c.class_id AND status = 'active') as spots_taken
            FROM classes c
            WHERE c.class_id = ? FOR UPDATE
        ");
        $stmt_availability->execute([$class_id]);
        $class_info = $stmt_availability->fetch();

        // Check if there is an open spot
        if ($class_info && $class_info['spots_taken'] < $class_info['capacity']) {
            // Get the next user from the waitlist (FIFO)
            $stmt_next_user = $pdo->prepare("SELECT * FROM waitlists WHERE class_id = ? ORDER BY request_time ASC LIMIT 1 FOR UPDATE");
            $stmt_next_user->execute([$class_id]);
            $waitlisted_user = $stmt_next_user->fetch();

            if ($waitlisted_user) {
                // Calculate fee and create a new booking for the user
                $fee = calculate_class_fee($class_info['class_type'], $class_info['start_time']);
                $booking_stmt = $pdo->prepare("INSERT INTO bookings (user_id, class_id, booking_fee, status) VALUES (?, ?, ?, 'active')");
                $booking_stmt->execute([$waitlisted_user['user_id'], $class_id, $fee]);

                // Remove the user from the waitlist
                $pdo->prepare("DELETE FROM waitlists WHERE waitlist_id = ?")->execute([$waitlisted_user['waitlist_id']]);
            }
        }

        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // Log the error for debugging, but don't halt execution for the user
        error_log("Waitlist Handler Error for Class ID $class_id: " . $e->getMessage());
    }
}