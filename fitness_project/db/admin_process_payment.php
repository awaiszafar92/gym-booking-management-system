<?php
require_once '../db/db.php';
require_once '../db/auth_functions.php';
require_once '../db/message_helper.php';

enforce_secure_page();

// --- SECURITY: Ensure only admins can access this ---
if (check_login('admin') !== true) {
    set_message('error', 'Access denied. You must be an administrator.');
    header("Location: ../member_login.php");
    exit;
}

// --- Input Validation ---
$action = filter_input(INPUT_GET, 'action', FILTER_SANITIZE_STRING); // 'approve' or 'reject'
$bill_id = filter_input(INPUT_GET, 'bill_id', FILTER_VALIDATE_INT);
$bill_type = filter_input(INPUT_GET, 'type', FILTER_SANITIZE_STRING); // 'monthly' or 'interim'
$csrf_token = filter_input(INPUT_GET, 'csrf_token');

if (!$action || !$bill_id || !$bill_type || $csrf_token !== $_SESSION['csrf_token']) {
    set_message('error', 'Invalid request. Please try again.');
    header('Location: admin_billing.php'); // Redirect to the main billing page
    exit;
}

$pdo->beginTransaction();

try {
    // --- 1. Fetch Bill and User Info ---
    // Determine table and columns based on bill type
    $table_name = ($bill_type === 'monthly') ? 'monthly_bills' : 'interim_bills';
    $date_column = ($bill_type === 'monthly') ? 'period_end' : 'generated_at';

    $stmt = $pdo->prepare("SELECT user_id, status, $date_column AS bill_date FROM $table_name WHERE bill_id = ?");
    $stmt->execute([$bill_id]);
    $bill = $stmt->fetch();

    if (!$bill) {
        throw new Exception("Bill with ID $bill_id not found.");
    }

    $user_id = $bill['user_id'];
    $bill_was_paid = ($bill['status'] === 'paid');
    $new_status = ($action === 'approve') ? 'paid' : 'rejected';

    // --- 2. Update Bill Status ---
    $update_stmt = $pdo->prepare("UPDATE $table_name SET status = ? WHERE bill_id = ?");
    $update_stmt->execute([$new_status, $bill_id]);

    // --- 3. Recalculate and Update User's `dues_cleared_until` ---
    // This is the core logic for managing the user's financial standing.

    // Find the end date of the most recent 'paid' monthly bill for this user.
    $stmt_monthly = $pdo->prepare("SELECT MAX(period_end) FROM monthly_bills WHERE user_id = ? AND status = 'paid'");
    $stmt_monthly->execute([$user_id]);
    $max_paid_monthly_date = $stmt_monthly->fetchColumn();

    // Find the generation date of the most recent 'paid' interim bill for this user.
    $stmt_interim = $pdo->prepare("SELECT MAX(generated_at) FROM interim_bills WHERE user_id = ? AND status = 'paid'");
    $stmt_interim->execute([$user_id]);
    $max_paid_interim_date_str = $stmt_interim->fetchColumn();
    $max_paid_interim_date = $max_paid_interim_date_str ? date('Y-m-d', strtotime($max_paid_interim_date_str)) : null;

    // Determine the latest date from all paid bills
    $new_dues_cleared_date = null;
    if ($max_paid_monthly_date && $max_paid_interim_date) {
        $new_dues_cleared_date = max($max_paid_monthly_date, $max_paid_interim_date);
    } else {
        $new_dues_cleared_date = $max_paid_monthly_date ?: $max_paid_interim_date;
    }

    // Update the users table with the new date, or NULL if no paid bills exist.
    $update_user_stmt = $pdo->prepare("UPDATE users SET dues_cleared_until = ? WHERE user_id = ?");
    $update_user_stmt->execute([$new_dues_cleared_date, $user_id]);

    // --- 4. Create Audit Log ---
    $action_desc = "Admin (ID: {$_SESSION['user_id']}) changed status of $bill_type bill (ID: $bill_id) for user (ID: $user_id) to '$new_status'.";
    if ($action === 'reject' && $bill_was_paid) {
        $action_desc .= " This was a reversal of a previously 'paid' status. User dues have been reinstated.";
    }
    $log_stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action_type, action_desc) VALUES (?, 'BILLING', ?)");
    $log_stmt->execute([$_SESSION['user_id'], $action_desc]);

    $pdo->commit();

    // --- 5. Set Success Message and Redirect ---
    $message = "Payment for bill #$bill_id has been successfully {$new_status}.";
    if ($action === 'reject' && $bill_was_paid) {
        $message .= " The user's dues have been reinstated.";
    }
    set_message('success', $message);

} catch (Exception $e) {
    $pdo->rollBack();
    error_log("Payment processing failed: " . $e->getMessage());
    set_message('error', 'An error occurred while processing the payment. The action was reverted.');
}

header('Location: admin_billing.php');
exit;
?>