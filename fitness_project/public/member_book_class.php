<?php
require_once '../db/db.php';
require_once '../db/auth_functions.php';
require_once '../db/message_helper.php';

enforce_secure_page();

// --- 1. SECURITY CHECKS ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    set_message('error', 'Invalid request method.');
    header("Location: index.php");
    exit;
}

if (!check_login('member')) {
    set_message('error', 'You must be logged in to book a class.');
    header("Location: member_login.php");
    exit;
}

if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    set_message('error', 'Invalid request. CSRF token mismatch.');
    header("Location: index.php");
    exit;
}

// --- 2. GET AND VALIDATE INPUT ---
$class_id = filter_input(INPUT_POST, 'class_id', FILTER_VALIDATE_INT);
$user_id = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);

if (!$class_id || !$user_id || $user_id !== $_SESSION['user_id']) {
    set_message('error', 'Invalid booking information provided.');
    header("Location: index.php");
    exit;
}

// --- 3. BOOKING LOGIC ---
try {
    $pdo->beginTransaction();

    // Check for existing active booking
    $stmt_check = $pdo->prepare("SELECT booking_id FROM bookings WHERE class_id = ? AND user_id = ? AND status = 'active'");
    $stmt_check->execute([$class_id, $user_id]);
    if ($stmt_check->fetch()) {
        set_message('info', 'You are already booked for this class.');
        header("Location: my_bookings.php"); // Correct: Stay in the same directory
        exit;
    }

    // Final availability check (with table lock to prevent race conditions)
    $stmt_avail = $pdo->prepare("
        SELECT c.capacity, c.class_type, c.start_time, (SELECT COUNT(*) FROM bookings WHERE class_id = c.class_id AND status = 'active') as spots_taken
        FROM classes c
        WHERE c.class_id = ? FOR UPDATE
    ");
    $stmt_avail->execute([$class_id]);
    $class_info = $stmt_avail->fetch();

    if (!$class_info) {
        throw new Exception("Class details could not be found.");
    }

    if ($class_info['spots_taken'] >= $class_info['capacity']) {
        set_message('error', "Sorry, the class was fully booked just before you confirmed. You can join the waitlist instead.");
        header("Location: index.php");
        exit;
    }

    // Calculate the fee using the function from db.php
    $class_fee = calculate_class_fee($class_info['class_type'], $class_info['start_time']);

    // Insert the new booking
    $stmt_insert = $pdo->prepare(
        "INSERT INTO bookings (class_id, user_id, booking_fee, status) VALUES (?, ?, ?, 'active')"
    );
    $stmt_insert->execute([$class_id, $user_id, $class_fee]);

    $pdo->commit();

    set_message('success', 'Class booked successfully! You can view it in your dashboard.');
    header("Location: my_bookings.php"); // Correct: Stay in the same directory
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Booking error: ' . $e->getMessage());
    set_message('error', 'Booking failed: ' . $e->getMessage());
    // Redirect back to confirmation page if class_id is available
    if (isset($class_id)) {
        header("Location: ../confirm_booking.php?class_id=" . $class_id);
    } else {
        header("Location: index.php");
    }
    exit;
}
?>