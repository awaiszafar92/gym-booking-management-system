<?php
require_once '../db/auth_functions.php';
require_once '../db/db.php';

// Secure the page: Ensure only logged-in admins can access it.
if (check_login('admin') !== true) {
    set_message('error', 'Access Denied.');
    header("Location: index.php");
    exit;
}

// --- Handle POST request for bill generation ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['billing_period'], $_POST['csrf_token'])) {
    require_once '../db/message_helper.php'; // Load only when needed
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        set_message('error', 'Invalid CSRF token.');
        header("Location: generate_bills.php");
        exit;
    }

    $billing_period = $_POST['billing_period']; // e.g., "2023-11"

    // --- Prevent generating bills for the current month before it ends ---
    $current_month_period = date('Y-m');
    $is_last_day_of_month = (date('j') == date('t'));
    if ($billing_period === $current_month_period && !$is_last_day_of_month) {
        set_message('error', "Monthly bills for the current month can only be generated on the last day. You can generate an Interim Bill from the 'Manage Users' page for specific users.");
        header("Location: admin_panel.php");
        exit;
    }

    $period_start = date('Y-m-01', strtotime($billing_period));
    $period_end = date('Y-m-t', strtotime($billing_period));

    // --- Get all active members ---
    $members_stmt = $pdo->query("SELECT user_id, name FROM users WHERE role = 'member' AND account_status = 'active'");
    $active_members = $members_stmt->fetchAll();

    $bills_generated = 0;
    $interim_bills_absorbed = 0;
    $members_processed = 0;
    $members_skipped_no_dues = 0;
    $errors = [];

    foreach ($active_members as $member) {
        $user_id = $member['user_id'];
        $members_processed++;

        try {
            // --- Check if a monthly bill for this period already exists ---
            $check_stmt = $pdo->prepare("SELECT bill_id FROM monthly_bills WHERE user_id = ? AND period_start = ?");
            $check_stmt->execute([$user_id, $period_start]);
            if ($check_stmt->fetch()) {
                continue;
            }

            $pdo->beginTransaction();

            // --- Handle Existing Interim Bills for the User ---
            $interim_bills_stmt = $pdo->prepare("SELECT * FROM interim_bills WHERE user_id = ?");
            $interim_bills_stmt->execute([$user_id]);
            $interim_bills = $interim_bills_stmt->fetchAll();

            $absorbed_interim_dues = 0;
            $dates_to_exclude = [];

            foreach ($interim_bills as $interim_bill) {
                if ($interim_bill['status'] == 'generated' || $interim_bill['status'] == 'rejected') {
                    $absorbed_interim_dues += $interim_bill['total_amount'];
                    $delete_stmt = $pdo->prepare("DELETE FROM interim_bills WHERE bill_id = ?");
                    $delete_stmt->execute([$interim_bill['bill_id']]);
                    if (!empty($interim_bill['slip_filename'])) {
                        $user_cnic_stmt = $pdo->prepare("SELECT cnic FROM users WHERE user_id = ?");
                        $user_cnic_stmt->execute([$user_id]);
                        $cnic = $user_cnic_stmt->fetchColumn();
                        $slip_path = dirname(__DIR__) . "/uploads/$cnic/interim_slips/" . $interim_bill['slip_filename'];
                        if (file_exists($slip_path)) unlink($slip_path);
                    }
                    $interim_bills_absorbed++;
                } else {
                    $interim_details_stmt = $pdo->prepare("SELECT MIN(c.class_date) as start_date, MAX(c.class_date) as end_date FROM bookings b JOIN classes c ON b.class_id = c.class_id WHERE b.user_id = ? AND b.booking_time <= ?");
                    $interim_details_stmt->execute([$user_id, $interim_bill['generated_at']]);
                    $range = $interim_details_stmt->fetch();
                    if ($range && $range['start_date']) {
                        $dates_to_exclude[] = "c.class_date BETWEEN '{$range['start_date']}' AND '{$range['end_date']}'";
                    }
                }
            }

            // --- Calculate Remaining Dues from Bookings ---
            // CRITICAL FIX: Dues are only added when a class is past the cancellation cutoff.
            // This prevents billing for classes that a member can still cancel for a full refund.
            $sql = "SELECT b.booking_fee, b.penalty_fine 
                    FROM bookings b 
                    JOIN classes c ON b.class_id = c.class_id 
                    WHERE b.user_id = ? 
                      AND b.status != 'refunded' 
                      AND c.class_date BETWEEN ? AND ?
                      AND CONCAT(c.class_date, ' ', c.start_time) < (NOW() + INTERVAL " . NO_CANCELLATION_CUTOFF_HOURS . " HOUR)";

            if (!empty($dates_to_exclude)) {
                $sql .= " AND NOT (" . implode(' OR ', $dates_to_exclude) . ")";
            }
            $bookings_stmt = $pdo->prepare($sql);
            $bookings_stmt->execute([$user_id, $period_start, $period_end]);
            $user_bookings = $bookings_stmt->fetchAll();

            $remaining_dues = 0;
            foreach ($user_bookings as $booking) {
                $remaining_dues += $booking['booking_fee'] + $booking['penalty_fine'];
            }

            $total_due = $remaining_dues + $absorbed_interim_dues;

            // --- Create the Monthly Bill if there's an amount due ---
            if ($total_due > 0) {
                $bill_stmt = $pdo->prepare("INSERT INTO monthly_bills (user_id, period_start, period_end, amount_due, status) VALUES (?, ?, ?, ?, 'generated')");
                $bill_stmt->execute([$user_id, $period_start, $period_end, $total_due]);
                $bills_generated++;
            } else {
                $members_skipped_no_dues++;
            }

            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = "Error processing user {$member['name']} (ID: $user_id): " . $e->getMessage();
        }
    }

    $success_message = "Billing process for " . date('F Y', strtotime($billing_period)) . " complete. Processed $members_processed members, generated $bills_generated new monthly bills, and absorbed $interim_bills_absorbed unpaid interim bills. $members_skipped_no_dues members were skipped as they had no outstanding dues.";
    set_message('success', $success_message);

    if (!empty($errors)) $_SESSION['billing_errors'] = $errors;

    header("Location: admin_billing.php");
    exit;
}

// If the script is accessed directly via GET, redirect back to the admin panel.
header("Location: admin_panel.php");
exit;
?>