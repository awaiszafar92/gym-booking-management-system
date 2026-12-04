<?php
require_once '../db/db.php';
require_once '../db/auth_functions.php';
require_once '../db/message_helper.php';

// Secure the page: Ensure only logged-in members can access it.
if (check_login('member') !== true) {
    header("Location: member_login.php");
    exit;
}

$booking_id = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);
$user_id = $_SESSION['user_id'];

if (!$booking_id) {
    set_message('error', 'Invalid booking ID specified.');
    header('Location: my_bookings.php');
    exit;
}

// --- Fetch all necessary details for the slip in one go ---
$stmt = $pdo->prepare("
    SELECT 
        b.booking_id, b.booking_fee, b.created_at,
        c.title as class_name, c.class_date, c.start_time,
        u.name as member_name, u.cnic as member_cnic
    FROM bookings b
    JOIN classes c ON b.class_id = c.class_id
    JOIN users u ON b.user_id = u.user_id
    WHERE b.booking_id = ? AND b.user_id = ?
");
$stmt->execute([$booking_id, $user_id]);
$booking_details = $stmt->fetch();

if (!$booking_details) {
    set_message('error', 'Could not find the specified booking.');
    header('Location: my_bookings.php');
    exit;
}

// Prepare data in the format the template expects
$booking = [
    'id'          => $booking_details['booking_id'],
    'date'        => $booking_details['created_at'],
    'member_name' => $booking_details['member_name'],
    'member_cnic' => $booking_details['member_cnic'],
    'class_name'  => $booking_details['class_name'],
    'class_date'  => date('l, F j, Y', strtotime($booking_details['class_date'])),
    'class_time'  => date('g:i A', strtotime($booking_details['start_time'])),
    'fee'         => $booking_details['booking_fee'],
];

// Now, include the template. This is the only output of this script.
include '../includes/booking_slip_template.php';