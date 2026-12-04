<?php
require_once '../db/auth_functions.php';
require_once '../db/db.php';
require_once '../db/message_helper.php';

// --- SECURITY ENFORCEMENT ---
// Ensure only logged-in members can access this script.
if (check_login('member') !== true) {
    header("Location: member_login.php");
    exit;
}

$class_id = filter_input(INPUT_POST, 'class_id', FILTER_VALIDATE_INT);
$user_id = $_SESSION['user_id'];
$csrf_token = $_POST['csrf_token'] ?? '';

if (!$class_id || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
    set_message('error', 'Invalid request.');
    header("Location: index.php");
    exit;
}

try {
    $pdo->beginTransaction();

    // 1. Get class details and lock the row for update
    $stmt = $pdo->prepare("SELECT * FROM classes WHERE class_id = ? FOR UPDATE");
    $stmt->execute([$class_id]);
    $class = $stmt->fetch();

    if (!$class) {
        throw new Exception("Class not found.");
    }

    if ($class['status'] !== 'scheduled') {
        throw new Exception("This class is no longer available for booking.");
    }

    // 2. Check if user is already booked or on the waitlist
    $stmt = $pdo->prepare("SELECT booking_id FROM bookings WHERE user_id = ? AND class_id = ? AND status = 'active'");
    $stmt->execute([$user_id, $class_id]);
    if ($stmt->fetch()) {
        throw new Exception("You are already booked for this class.");
    }

    $stmt = $pdo->prepare("SELECT waitlist_id FROM waitlists WHERE user_id = ? AND class_id = ?");
    $stmt->execute([$user_id, $class_id]);
    if ($stmt->fetch()) {
        throw new Exception("You are already on the waitlist for this class.");
    }

    // 3. Check class capacity
    $stmt = $pdo->prepare("SELECT SUM(seats_booked) as total_booked FROM bookings WHERE class_id = ? AND status = 'active'");
    $stmt->execute([$class_id]);
    $total_booked = $stmt->fetchColumn() ?? 0;

    if ($total_booked < $class['capacity']) {
        // --- Space available: Create a booking ---
        $booking_fee = calculate_class_fee($class['class_type'], $class['start_time']);
        $receipt_code = 'BK-' . $user_id . '-' . $class_id . '-' . time();

        // --- CRITICAL FIX: Create user directory if it doesn't exist ---
        $user_cnic_stmt = $pdo->prepare("SELECT cnic FROM users WHERE user_id = ?");
        $user_cnic_stmt->execute([$user_id]);
        $cnic = $user_cnic_stmt->fetchColumn();
        if (!$cnic) {
            throw new Exception("User CNIC not found. Cannot create booking slip directory.");
        }
        $slip_dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $cnic . DIRECTORY_SEPARATOR . 'booking_slips';
        if (!is_dir($slip_dir)) {
            mkdir($slip_dir, 0777, true);
        }


        // Generate a simple text slip
        $slip_content = "Booking Receipt\n" .
                        "-----------------\n" .
                        "Receipt Code: $receipt_code\n" .
                        "Class: {$class['title']}\n" .
                        "Date: {$class['class_date']}\n" .
                        "Time: " . date('h:i A', strtotime($class['start_time'])) . "\n" .
                        "Amount: Rs. " . number_format($booking_fee, 2) . "\n" .
                        "Status: BOOKED (Payment due with monthly bill)\n";
        
        $slip_filename = "slip_" . $receipt_code . ".txt";
        $slip_path = $slip_dir . DIRECTORY_SEPARATOR . $slip_filename;
        file_put_contents($slip_path, $slip_content);

        $stmt = $pdo->prepare(
            "INSERT INTO bookings (class_id, user_id, seats_booked, booking_fee, receipt_code, slip_path) VALUES (?, ?, 1, ?, ?, ?)"
        );
        $stmt->execute([$class_id, $user_id, $booking_fee, $receipt_code, $cnic . '/booking_slips/' . $slip_filename]);

        set_message('success', "You have successfully booked a spot in {$class['title']}! The fee will be added to your next bill.");

    } else {
        // --- No space: Add to waitlist ---
        $stmt = $pdo->prepare("INSERT INTO waitlists (class_id, user_id, seats_requested) VALUES (?, ?, 1)");
        $stmt->execute([$class_id, $user_id]);
        set_message('success', "This class is full. You have been added to the waitlist. You will be notified if a spot opens up.");
    }

    $pdo->commit();

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    set_message('error', "Booking failed: " . $e->getMessage());
}

header("Location: ../public/index.php");
exit;

?>