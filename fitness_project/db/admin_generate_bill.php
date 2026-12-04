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
$user_id = filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);
$bill_type = filter_input(INPUT_POST, 'bill_type', FILTER_SANITIZE_STRING); // 'interim' or 'monthly'
$csrf_token = filter_input(INPUT_POST, 'csrf_token');

if (!$user_id || !$bill_type || $csrf_token !== $_SESSION['csrf_token']) {
    set_message('error', 'Invalid request. Please select a user and bill type.');
    header('Location: admin_billing.php'); // Redirect to the main billing page
    exit;
}

$pdo->beginTransaction();

try {
    // --- CORE LOGIC: Use the centralized function to get all unbilled dues ---
    $dues_data = get_unbilled_dues($pdo, $user_id);
    $billable_items = $dues_data['items'];
    $total_amount = $dues_data['total'];

    if ($total_amount <= 0) {
        set_message('info', 'No new locked-in bookings found for this user to bill.');
        header('Location: admin_billing.php?user_id=' . $user_id);
        exit;
    }

    // --- Bill Generation ---
    if ($bill_type === 'interim') {
        // 1. Calculate total and create the main interim bill record
        $interim_bill_id = 'INT-' . $user_id . '-' . time();

        $insert_bill_stmt = $pdo->prepare(
            "INSERT INTO interim_bills (bill_id, user_id, total_amount, status) VALUES (?, ?, ?, 'generated')"
        );
        $insert_bill_stmt->execute([$interim_bill_id, $user_id, $total_amount]);

        // 2. Create line items for each booking
        $insert_item_stmt = $pdo->prepare(
            "INSERT INTO interim_bill_items (interim_bill_id, booking_id, item_description, amount, item_type) VALUES (?, ?, ?, ?, ?)"
        );
        foreach ($billable_items as $item) {
            $item_type = $item['type'] ?? 'class_fee'; // Default to 'class_fee' if not specified
            $insert_item_stmt->execute([$interim_bill_id, $item['id'], $item['desc'], $item['fee'], $item_type]);
        }
 
        $message = "Interim bill #$interim_bill_id created successfully with " . count($billable_items) . " items.";

    } elseif ($bill_type === 'monthly') {
        // Monthly bill logic would be more complex (e.g., grouping by a date range).
        // For now, we'll just show a message that it's not fully implemented here.
        // The key is that it would use the same `$billable_items` query.
        set_message('info', 'Monthly bill generation logic would go here, using the same locked-in items principle.');
        header('Location: admin_billing.php?user_id=' . $user_id);
        exit;
    } else {
        throw new Exception("Invalid bill type specified.");
    }

    // --- Audit Log ---
    $log_stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action_type, action_desc) VALUES (?, 'BILLING', ?)");
    $log_stmt->execute([$_SESSION['user_id'], "Admin generated $bill_type bill for user ID $user_id."]);

    $pdo->commit();
    set_message('success', $message);

} catch (Exception $e) {
    $pdo->rollBack();
    error_log("Bill generation failed: " . $e->getMessage());
    set_message('error', 'An error occurred during bill generation. The action was reverted.');
}

header('Location: admin_billing.php?user_id=' . $user_id);
exit;
?>