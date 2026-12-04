<?php
require_once 'db/db.php';
require_once 'db/auth_functions.php';
require_once 'db/message_helper.php';

enforce_secure_page();

// --- SECURITY: Ensure only logged-in members can access this ---
if (check_login('member') !== true) {
    set_message('error', 'Access denied. You must be logged in as a member.');
    header("Location: member_login.php");
    exit;
}

// --- Input Validation ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: my_bookings.php'); // Or wherever bills are displayed
    exit;
}

$bill_id = filter_input(INPUT_POST, 'bill_id');
$bill_type = filter_input(INPUT_POST, 'bill_type', FILTER_SANITIZE_STRING); // 'monthly' or 'interim'
$csrf_token = filter_input(INPUT_POST, 'csrf_token');
$user_id = $_SESSION['user_id'];

if (!$bill_id || !$bill_type || $csrf_token !== $_SESSION['csrf_token'] || !isset($_FILES['payment_receipt'])) {
    set_message('error', 'Invalid submission. Please try again.');
    header('Location: my_bookings.php');
    exit;
}

// --- File Upload Handling ---
$receipt_file = $_FILES['payment_receipt'];
if ($receipt_file['error'] !== UPLOAD_ERR_OK) {
    set_message('error', 'Error uploading file. Please try again.');
    header('Location: my_bookings.php');
    exit;
}

$upload_dir = 'uploads/receipts/';
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0755, true);
}
$file_extension = pathinfo($receipt_file['name'], PATHINFO_EXTENSION);
$new_filename = $bill_type . '-' . $bill_id . '-' . time() . '.' . $file_extension;
$upload_path = $upload_dir . $new_filename;

if (!move_uploaded_file($receipt_file['tmp_name'], $upload_path)) {
    set_message('error', 'Failed to save uploaded file.');
    header('Location: my_bookings.php');
    exit;
}

$pdo->beginTransaction();

try {
    // --- CORE LOGIC: Update bill status to 'pending_verification' ---
    // This is the ONLY database update this script performs on the bill.
    // It does NOT touch the users.dues_cleared_until column.

    $table_name = ($bill_type === 'monthly') ? 'monthly_bills' : 'interim_bills';
    $id_column = ($bill_type === 'monthly') ? 'bill_id' : 'bill_id'; // Assuming both use 'bill_id' as the identifier passed from the form

    // Verify the bill belongs to the user before updating
    $stmt = $pdo->prepare("UPDATE $table_name SET status = 'pending_verification', payment_screenshot_path = ? WHERE $id_column = ? AND user_id = ?");
    $stmt->execute([$upload_path, $bill_id, $user_id]);

    if ($stmt->rowCount() === 0) {
        throw new Exception("Bill not found or you do not have permission to update it.");
    }

    $pdo->commit();

    set_message('success', 'Your payment receipt has been uploaded successfully. It is now pending admin verification.');

} catch (Exception $e) {
    $pdo->rollBack();
    // Clean up the uploaded file if the DB operation fails
    if (file_exists($upload_path)) {
        unlink($upload_path);
    }
    error_log("Receipt upload failed: " . $e->getMessage());
    set_message('error', 'An error occurred. Your receipt was not submitted.');
}

header('Location: my_bookings.php'); // Redirect back to the member's billing page
exit;
?>