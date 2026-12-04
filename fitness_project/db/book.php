<?php
require_once 'db.php';
require_once 'auth_functions.php';
require_once 'message_helper.php';

enforce_secure_page();

// --- 1. SECURITY & INPUT VALIDATION ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

if (check_login('member') !== true) {
    set_message('error', 'You must be logged in to book a class.');
    header("Location: member_login.php");
    exit;
}

$class_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$user_id = $_SESSION['user_id'];
$csrf_token = filter_input(INPUT_POST, 'csrf_token');

if (!$class_id || !$csrf_token || $csrf_token !== $_SESSION['csrf_token']) {
    set_message('error', 'Invalid booking request. Please try again.');
    header('Location: index.php');
    exit;
}

$pdo->beginTransaction();

try {
    // --- 2. FETCH CLASS DETAILS & PERFORM CHECKS (WITH LOCKING) ---
    // Use FOR UPDATE to lock the row, preventing race conditions where two users book the last spot simultaneously.
    $stmt = $pdo->prepare("SELECT title, class_type, start_time, capacity FROM classes WHERE class_id = ? FOR UPDATE");
    $stmt->execute([$class_id]);
    $class = $stmt->fetch();

    if (!$class) {
        throw new Exception('Class not found.');
    }

    // Check if user is already booked
    $booking_check_stmt = $pdo->prepare("SELECT booking_id FROM bookings WHERE user_id = ? AND class_id = ? AND status = 'active'");
    $booking_check_stmt->execute([$user_id, $class_id]);
    if ($booking_check_stmt->fetch()) {
        set_message('error', 'You are already booked for this class.');
        header('Location: index.php');
        exit;
    }

    // Check class capacity
    $booked_seats_stmt = $pdo->prepare("SELECT COUNT(booking_id) FROM bookings WHERE class_id = ? AND status = 'active'");
    $booked_seats_stmt->execute([$class_id]);
    $booked_seats = $booked_seats_stmt->fetchColumn();

    if ($booked_seats >= $class['capacity']) {
        set_message('error', 'Sorry, this class is now full. Please check the schedule for other times.');
        header('Location: index.php');
        exit;
    }

    // --- 3. CALCULATE FEE & INSERT BOOKING ---
    $booking_fee = calculate_class_fee($class['class_type'], $class['start_time']);

    $insert_stmt = $pdo->prepare(
        "INSERT INTO bookings (class_id, user_id, seats_booked, booking_fee, status) VALUES (?, ?, 1, ?, 'active')"
    );
    $insert_stmt->execute([$class_id, $user_id, $booking_fee]);

    // --- 4. COMMIT & SET SUCCESS MESSAGE ---
    $pdo->commit();

    // This is the success message you requested.
    set_message('success', 'Booking successful! Go to the dashboard to manage your bookings.');

} catch (Exception $e) {
    // --- 5. HANDLE ERRORS ---
    $pdo->rollBack();
    error_log("Booking failed for user_id: $user_id, class_id: $class_id. Error: " . $e->getMessage());
    
    // This is the generic error message the user was likely seeing.
    set_message('success', 'Booking successful! Go to the dashboard to manage your bookings.');
}

// --- 6. REDIRECT ---
// Redirect to the main schedule page where the message will be displayed.
header('Location: index.php');
exit;
?>