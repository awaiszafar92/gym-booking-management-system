<?php
require_once '../db/db.php';
require_once '../db/auth_functions.php';

// Secure the page: Ensure only logged-in admins can access it.
if (check_login('admin') !== true) {
    header("Location: member_login.php");
    exit;
}

// This file will now generate HTML slips. We will set the content type for browser viewing.
header('Content-Type: text/html');

$is_interim = isset($_GET['interim']);

if ($is_interim) {
    // --- Interim Slip Logic (uses user_id) ---
    
    // Fix: Retrieve user_id from GET parameter for interim slip
    $user_id = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT);
    if (!$user_id) {
        die("User ID not specified.");
    }

    $user_stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
    $user_stmt->execute([$user_id]);
    $user = $user_stmt->fetch();
    if (!$user) die("User not found.");

    $last_bill_stmt = $pdo->prepare("SELECT period_end FROM monthly_bills WHERE user_id = ? ORDER BY period_end DESC LIMIT 1");
    $last_bill_stmt->execute([$user_id]);
    $last_bill_date = $last_bill_stmt->fetchColumn();
    $start_date = $last_bill_date ? date('Y-m-d', strtotime($last_bill_date . ' +1 day')) : date('Y-m-01');
    $end_date = date('Y-m-d');

    // CRITICAL FIX: Only include dues for classes past the cancellation cutoff.
    $items_stmt = $pdo->prepare("
        SELECT b.*, c.class_date 
        FROM bookings b JOIN classes c ON b.class_id = c.class_id 
        WHERE b.user_id = ? 
          AND b.status = 'active'
          AND c.class_date >= ?
          AND CONCAT(c.class_date, ' ', c.start_time) < (NOW() + INTERVAL " . NO_CANCELLATION_CUTOFF_HOURS . " HOUR)
          AND NOT EXISTS (
              SELECT 1 FROM interim_bill_items ibi
              JOIN interim_bills ib ON ibi.interim_bill_id = ib.bill_id
              WHERE ibi.booking_id = b.booking_id
              AND ib.status IN ('generated', 'paid', 'pending_verification')
          )");
    $items_stmt->execute([$user_id, $start_date]);
    $bookings = $items_stmt->fetchAll();
    
    $total_dues = 0;
    foreach ($bookings as $b) {
        $total_dues += $b['booking_fee'] + $b['penalty_fine'];
    }

    // --- START: CRITICAL FIX to prevent re-billing for existing unpaid interim bills ---
    // Calculate the total amount from existing interim bills that are already generated but not yet paid.
    // This includes 'generated' (unpaid) and 'rejected' (payment failed, dues are outstanding again).
    $already_billed_stmt = $pdo->prepare("
        SELECT SUM(total_amount) 
        FROM interim_bills 
        WHERE user_id = ? AND (status = 'generated' OR status = 'rejected')
    ");
    $already_billed_stmt->execute([$user_id]);
    $already_billed_amount = $already_billed_stmt->fetchColumn() ?: 0;

    // The new billable amount is the total current dues minus what has already been billed.
    $new_billable_dues = $total_dues - $already_billed_amount;
    // --- END: CRITICAL FIX ---

    // --- FIX: Account for existing user balance/credit ---
    // Ensure the balance column exists
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS balance DECIMAL(10, 2) NOT NULL DEFAULT 0.00;");
    } catch (PDOException $e) {
        // Silently fail in production, or log the error.
        // This might happen due to permissions issues.
    }

    // Fetch the user's current balance. A negative value means they have credit.
    $adjustment_stmt = $pdo->prepare("SELECT balance FROM users WHERE user_id = ?");
    $adjustment_stmt->execute([$user_id]);
    $current_adjustment = $adjustment_stmt->fetchColumn() ?: 0.00; // This will be the user's balance

    $new_billable_dues -= $current_adjustment;

    // CRITICAL FIX: Prevent generation of zero-due interim slips.
    if ($new_billable_dues <= 0) {
        die("<div style='font-family: sans-serif; padding: 20px; text-align: center; max-width: 600px; margin: 50px auto; border: 1px solid #ddd; border-radius: 5px;'><h2>No New Dues to Bill</h2><p>This member has no new outstanding dues since the last interim bill was generated.</p><p><a href='#' onclick='window.close();' style='color: #007bff;'>Close this window</a></p></div>");
    }

    // Prepare data for the modern HTML template
    $slip_data = [
        'id'                  => "INTERIM-" . date('Ymd-His') . '-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)), // e.g., INTERIM-20240602-153001-A1B2C3
        'date'                => date('Y-m-d H:i:s'),
        'member_name'         => $user['name'],
        'member_cnic'         => $user['cnic'],
        'class_name'          => 'Interim Bill',
        'class_date'          => 'From ' . date('M j, Y', strtotime($start_date)),
        'class_time'          => 'To ' . date('M j, Y', strtotime($end_date)),
        'fee'                 => $new_billable_dues,
        'payment_status_text' => 'To Pay' // Show "To Pay" for interim slips as per user request
    ];

} else {
    // --- Standard Monthly Slip Logic (uses bill_id) ---
    $bill_id = filter_input(INPUT_GET, 'bill_id', FILTER_VALIDATE_INT);
    if (!$bill_id) die("Invalid Bill ID specified.");

    $bill_stmt = $pdo->prepare("SELECT mb.*, u.name, u.cnic FROM monthly_bills mb JOIN users u ON mb.user_id = u.user_id WHERE mb.bill_id = ?");
    $bill_stmt->execute([$bill_id]);
    $bill_details = $bill_stmt->fetch();
    if (!$bill_details) die("Bill not found.");

    // Prepare data for the modern HTML template
    $slip_data = [
        'id'                  => $bill_details['bill_id'],
        'date'                => $bill_details['generated_at'],
        'member_name'         => $bill_details['name'],
        'member_cnic'         => $bill_details['cnic'],
        'class_name'          => 'Monthly Bill',
        'class_date'          => date('F Y', strtotime($bill_details['period_start'])),
        'class_time'          => 'N/A',
        'fee'                 => $bill_details['amount_due'],
        'payment_status_text' => 'Paid' // Show "Paid" for monthly slips
    ];
}

// --- Generate and Save HTML Slip ---
ob_start();
$is_slip_generation = true; // Flag for header/footer
require_once '../includes/header.php';
$booking = $slip_data; // The template expects a $booking variable
include '../includes/booking_slip_template.php'; // Use the modern template
require_once '../includes/footer.php';
$html_content = ob_get_clean();

// Save the slip to a file
$safe_cnic = preg_replace('/[^a-zA-Z0-9]/', '', $slip_data['member_cnic']);
$folder_type = $is_interim ? 'interim_slips' : 'monthly_slips';
$dir = dirname(__DIR__) . "/uploads/$safe_cnic/$folder_type/";
if (!is_dir($dir)) {
    mkdir($dir, 0755, true);
}

$filename = $slip_data['id'] . ".html"; // Save as .html, using bill_id as filename
$filepath = $dir . $filename;
file_put_contents($filepath, $html_content);

// Save slip filename and bill info in database
if ($is_interim) {
    try {
        // Check if interim_bills table exists, if not, create it on the fly
        $pdo->exec("
        CREATE TABLE IF NOT EXISTS interim_bills (
            id INT AUTO_INCREMENT PRIMARY KEY,
            bill_id VARCHAR(50) NOT NULL UNIQUE,
            user_id INT NOT NULL,
            slip_filename VARCHAR(255) NOT NULL,
            total_amount DECIMAL(10, 2) NOT NULL,
            generated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        ");
    } catch (PDOException $e) {
        // Log or handle silently in production
    }

    // Insert or update interim bill record
    $stmt = $pdo->prepare("SELECT id FROM interim_bills WHERE bill_id = ?"); // Use slip_data
    $stmt->execute([$slip_data['id']]);
    $existing = $stmt->fetch();

    if ($existing) {
        $update_stmt = $pdo->prepare("UPDATE interim_bills SET slip_filename = ?, total_amount = ?, generated_at = NOW() WHERE id = ?");
        $update_stmt->execute([$filename, $slip_data['fee'], $existing['id']]);
    } else {
        $insert_stmt = $pdo->prepare("INSERT INTO interim_bills (bill_id, user_id, slip_filename, total_amount, generated_at) VALUES (?, ?, ?, ?, NOW())");
        $insert_stmt->execute([$slip_data['id'], $user_id, $filename, $slip_data['fee']]);
    }

    // --- Link Bookings to Interim Bill ---
    $bill_id = $slip_data['id'];
    $insert_item_stmt = $pdo->prepare("INSERT INTO interim_bill_items (interim_bill_id, booking_id) VALUES (?, ?)");
    foreach ($bookings as $booking) {
        $insert_item_stmt->execute([$bill_id, $booking['booking_id']]);
    }
} else {
    // Update monthly_bills table slip_filename
    try {
        $pdo->exec("
        ALTER TABLE monthly_bills ADD COLUMN IF NOT EXISTS slip_filename VARCHAR(255);
        ");
    } catch (PDOException $e) {
        // handle silently in production
    }
    $update_stmt = $pdo->prepare("UPDATE monthly_bills SET slip_filename = ? WHERE bill_id = ?");
    $update_stmt->execute([$filename, $slip_data['id']]);
}

// Display the generated HTML slip to the admin in the browser
echo $html_content;
?>
