<?php
require_once '../db/db.php';
require_once '../db/auth_functions.php';
require_once '../db/message_helper.php';

// 1. Ensure user is a logged-in admin
if (check_login('admin') !== true) {
    header("Location: member_login.php");
    exit;
}

$user_id = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
$status = in_array($_POST['status'], ['active', 'suspended', 'banned', 'left']) ? $_POST['status'] : null;
$csrf_token = $_POST['csrf_token'] ?? '';

if (!$user_id || !$status || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
    set_message('error', 'Invalid request.');
    header("Location: admin_users.php");
    exit;
}

try {
    // --- New Logic for Handling Trainer Suspension ---
    if ($status === 'suspended' || $status === 'left') {
        $user_role_stmt = $pdo->prepare("SELECT role FROM users WHERE user_id = ?");
        $user_role_stmt->execute([$user_id]);
        $user_role = $user_role_stmt->fetchColumn();

        if ($user_role === 'trainer') {
            $pdo->beginTransaction();

            // 1. Defensively add 'cancelled' to the classes status ENUM if it doesn't exist
            try {
                $pdo->exec("ALTER TABLE classes MODIFY COLUMN status ENUM('scheduled', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled';");
            } catch (PDOException $e) {
                // This might fail if the ENUM is already correct, which is fine. Log for debugging.
                error_log("Could not modify classes status ENUM: " . $e->getMessage());
            }

            // 2. Find all future, scheduled classes for this trainer
            $future_classes_stmt = $pdo->prepare("SELECT class_id FROM classes WHERE instructor_id = ? AND class_date >= CURDATE() AND status = 'scheduled'");
            $future_classes_stmt->execute([$user_id]);
            $class_ids_to_cancel = $future_classes_stmt->fetchAll(PDO::FETCH_COLUMN);

            if (!empty($class_ids_to_cancel)) {
                $placeholders = implode(',', array_fill(0, count($class_ids_to_cancel), '?'));

                // 3. Cancel bookings and nullify charges for affected members
                $update_bookings_stmt = $pdo->prepare("UPDATE bookings SET status = 'cancelled', booking_fee = 0, penalty_fine = 0 WHERE class_id IN ($placeholders) AND status = 'active'");
                $update_bookings_stmt->execute($class_ids_to_cancel);

                // 4. Clear the waitlist for these classes
                $clear_waitlist_stmt = $pdo->prepare("DELETE FROM waitlists WHERE class_id IN ($placeholders)");
                $clear_waitlist_stmt->execute($class_ids_to_cancel);

                // 5. Mark the classes themselves as cancelled
                $cancel_classes_stmt = $pdo->prepare("UPDATE classes SET status = 'cancelled' WHERE class_id IN ($placeholders)");
                $cancel_classes_stmt->execute($class_ids_to_cancel);
            }
        }
    }

    // --- New Logic for Handling Trainer Re-activation ---
    if ($status === 'active') {
        $user_role_stmt = $pdo->prepare("SELECT role FROM users WHERE user_id = ?");
        $user_role_stmt->execute([$user_id]);
        $user_role = $user_role_stmt->fetchColumn();

        if ($user_role === 'trainer') {
            // Find all of this trainer's future classes that were previously cancelled
            // and reschedule them, as long as their start time has not passed.
            $reschedule_stmt = $pdo->prepare(
                "UPDATE classes 
                 SET status = 'scheduled'
                 WHERE instructor_id = ? AND status = 'cancelled' AND TIMESTAMP(class_date, start_time) > NOW()"
            );
            $reschedule_stmt->execute([$user_id]);
        }
    }

    $stmt = $pdo->prepare("UPDATE users SET account_status = ? WHERE user_id = ?");
    $stmt->execute([$status, $user_id]);
    set_message('success', 'User status updated successfully.');
 
    if (isset($pdo) && $pdo->inTransaction()) $pdo->commit();

    // --- Special Case: Admin suspends their own account ---
    if ($user_id == $_SESSION['user_id'] && $status == 'suspended') {
        session_unset();
        session_destroy();
        header("Location: member_login.php?message=self_suspended");
        exit;
    }
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    set_message('error', 'Failed to update user status.');
}

header("Location: admin_users.php");
exit;
?>