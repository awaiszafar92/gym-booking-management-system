<?php require_once '../db/auth_functions.php'; require_once '../db/db.php';
require_once '../db/message_helper.php';

// Secure the page: Ensure only logged-in members can access it.
if (check_login('member') !== true) {
    header("Location: member_login.php");
    exit;
}

// CSRF Token Validation
if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
    set_message('error', 'Invalid request. Please try again.');
    header("Location: my_bookings.php");
    exit;
}

// Ensure a file was uploaded without errors
if (!isset($_FILES['receipt']) || $_FILES['receipt']['error'] !== UPLOAD_ERR_OK) {
    set_message('error', 'File upload failed. Please try again.');
    header("Location: my_bookings.php");
    exit;
}

// Ensure bill_id is provided
if (empty($_POST['bill_id'])) {
    set_message('error', 'Invalid bill specified.');
    header("Location: my_bookings.php");
    exit;
}

// Basic file validation (check if it's an image and within size limits)
$allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'];
$fileType = mime_content_type($_FILES['receipt']['tmp_name']);
$maxSize = 5 * 1024 * 1024; // 5 MB

if (!in_array($fileType, $allowedTypes) || $_FILES['receipt']['size'] > $maxSize) {
    set_message('error', 'Invalid file type or size. Max 5MB (JPG, PNG, GIF, PDF).');
    header("Location: my_bookings.php");
    exit;
}

$uid = $_SESSION['user_id'];
// Sanitize bill_id to be safe
$bill_id = $_POST['bill_id'];

// Use a prepared statement to prevent SQL injection
$stmt = $pdo->prepare("SELECT cnic FROM users WHERE user_id = ?");
$stmt->execute([$uid]);
$cnic = $stmt->fetchColumn();

$safe_cnic = preg_replace('/[^a-zA-Z0-9]/','', $cnic);
$upload_dir = dirname(__DIR__) . "/uploads/$safe_cnic/paid_receipts/";
if(!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

$file_extension = pathinfo($_FILES['receipt']['name'], PATHINFO_EXTENSION);
$new_filename = $bill_id . "." . $file_extension; // Use bill_id as the filename
$destination = $upload_dir . $new_filename;

if (move_uploaded_file($_FILES['receipt']['tmp_name'], $destination)) {
    // The path stored in the DB must be a web-accessible relative path from the public folder.
    $db_path = "uploads/$safe_cnic/paid_receipts/" . $new_filename;

    // --- Handle both Interim and Monthly Bills ---
    // Check if the bill_id is for an interim bill (contains 'INTERIM-')
    if (strpos($bill_id, 'INTERIM-') === 0) {
        // --- Defensive Schema Update for interim_bills ---
        // This ensures the status and payment_screenshot_path columns exist before we try to update them.
        try {
            $pdo->exec("ALTER TABLE interim_bills ADD COLUMN IF NOT EXISTS status VARCHAR(50) NOT NULL DEFAULT 'generated';");
            $pdo->exec("ALTER TABLE interim_bills ADD COLUMN IF NOT EXISTS payment_screenshot_path VARCHAR(255);");
        } catch (PDOException $e) {
            // Silently fail on permissions issues, but log for debugging.
            error_log("Could not alter interim_bills table: " . $e->getMessage());
        }

        // Update the interim_bills table
        $update_stmt = $pdo->prepare("UPDATE interim_bills SET status='pending_verification', payment_screenshot_path=? WHERE bill_id=? AND user_id=?");
        $update_stmt->execute([$db_path, $bill_id, $uid]);
    } else {
        // Otherwise, update the monthly_bills table
        $update_stmt = $pdo->prepare("UPDATE monthly_bills SET status='pending_verification', payment_screenshot_path=? WHERE bill_id=? AND user_id=?");
        $update_stmt->execute([$db_path, $bill_id, $uid]);
    }
    set_message('success', 'Payment receipt uploaded successfully! It is now pending verification.');
} else {
    set_message('error', 'Could not save the uploaded file.');
}

header("Location: my_bookings.php");
?>