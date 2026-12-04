<?php
require_once '../db/db.php';
require_once '../db/auth_functions.php';
require_once '../db/message_helper.php';
use Dompdf\Dompdf; // FIX: Import the Dompdf class


// Secure the page: Ensure only logged-in members can access it.
if (check_login('member') !== true) {
    header("Location: member_login.php");
    exit;
}

// --- CRITICAL FIX: Ensure this script is only run after confirmation ---
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['confirm'])) {
    // If someone tries to access this page directly, send them to the confirmation page.
    header('Location: ../confirm_booking.php?id=' . ($class_id ?? ''));
    exit;
}

$class_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$user_id = $_SESSION['user_id'];

if (!$class_id) {
    set_message('error', 'Invalid class specified.');
    header('Location: index.php');
    exit;
}

// --- Fetch Class and User Details ---
$stmt = $pdo->prepare("SELECT c.*, u.name as trainer_name FROM classes c JOIN users u ON c.instructor_id = u.user_id WHERE c.class_id = ?");
$stmt->execute([$class_id]);
$class = $stmt->fetch();

$user_stmt = $pdo->prepare("SELECT name, cnic FROM users WHERE user_id = ?");
$user_stmt->execute([$user_id]);
$user = $user_stmt->fetch();

if (!$class || !$user) {
    set_message('error', 'Could not retrieve class or user details.');
    header('Location: index.php');
    exit;
}

// --- Check for Existing Booking ---
$booking_check_stmt = $pdo->prepare("SELECT booking_id FROM bookings WHERE user_id = ? AND class_id = ? AND status = 'active'");
$booking_check_stmt->execute([$user_id, $class_id]);
if ($booking_check_stmt->fetch()) {
    set_message('info', 'You are already booked for this class.');
    header('Location: my_bookings.php');
    exit;
}

$pdo->beginTransaction();
try {
    // --- Create Booking Record ---

    // --- CRITICAL FIX: Final availability check to prevent overbooking ---
    // This query locks the tables to prevent race conditions.
    $availability_stmt = $pdo->prepare("
        SELECT c.capacity, (SELECT COUNT(*) FROM bookings WHERE class_id = c.class_id AND status = 'active') as spots_taken
        FROM classes c
        WHERE c.class_id = ? FOR UPDATE
    ");
    $availability_stmt->execute([$class_id]);
    $availability = $availability_stmt->fetch();

    if ($availability && $availability['spots_taken'] >= $availability['capacity']) {
        throw new Exception("Sorry, the class was fully booked just before you confirmed. Please try joining the waitlist.");
    }

    $fee = calculate_class_fee($class['type'], $class['start_time']);
    $booking_stmt = $pdo->prepare(
        "INSERT INTO bookings (user_id, class_id, booking_fee, status) VALUES (?, ?, ?, 'active')"
    );
    $booking_stmt->execute([$user_id, $class_id, $fee]);
    $booking_id = $pdo->lastInsertId();

    // --- Defensive Schema Update ---
    // This ensures the slip_path and pdf_slip_path columns exist before we try to update them.
    try {
        $pdo->exec("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS slip_path VARCHAR(255);");
        $pdo->exec("ALTER TABLE bookings ADD COLUMN IF NOT EXISTS pdf_slip_path VARCHAR(255);");
    } catch (PDOException $e) {
        // Silently fail on permissions issues, but log for debugging.
        error_log("Could not alter bookings table: " . $e->getMessage());
    }
    // --- START: NEW HTML SLIP GENERATION ---

    // 1. Prepare data for the slip template
    $booking_data_for_slip = [
        'id'          => $booking_id,
        'date'        => date('Y-m-d H:i:s'),
        'member_name' => $user['name'],
        'member_cnic' => $user['cnic'],
        'class_name'  => $class['title'],
        'class_date'  => date('l, F j, Y', strtotime($class['class_date'])),
        'class_time'  => date('g:i A', strtotime($class['start_time'])),
        'fee'         => $fee,
    ];

    // 2. Generate HTML content using an output buffer
    ob_start();
    $booking = $booking_data_for_slip; // The template expects a $booking variable
    include '../includes/booking_slip_template.php';
    $html_content = ob_get_clean();

    // 3. Save the slip as an .html file
    $slip_dir = "../uploads/{$user['cnic']}/booking_slips/";
    if (!is_dir($slip_dir)) {
        mkdir($slip_dir, 0775, true);
    }
    $slip_filename_html = "booking_{$booking_id}.html";
    $slip_path_html = $slip_dir . $slip_filename_html;
    file_put_contents($slip_path_html, $html_content);

    // --- PDF Generation (Temporarily Disabled) ---
    // The following code is for generating a PDF slip. It is disabled because the
    // required 'Dompdf' library is not installed, which was causing a fatal error.
    // To re-enable this, you would need to run 'composer require dompdf/dompdf' in your project root.
    
    // require_once '../vendor/autoload.php';
    // $dompdf = new Dompdf\Dompdf();
    // $dompdf->loadHtml($html_content);
    // $dompdf->setPaper('A4', 'portrait');
    // $dompdf->render();
    // $pdf_output = $dompdf->output();
    // $slip_filename_pdf = "booking_{$booking_id}.pdf";
    // $slip_path_pdf = $slip_dir . $slip_filename_pdf;
    // file_put_contents($slip_path_pdf, $pdf_output);
    $slip_path_pdf = null; // Set PDF path to null since it's not being generated.

    // 5. Update the booking record with the HTML slip path
    $update_stmt = $pdo->prepare("UPDATE bookings SET slip_path = ?, pdf_slip_path = ? WHERE booking_id = ?");
    $update_stmt->execute([$slip_path_html, $slip_path_pdf, $booking_id]);

    // --- END: NEW HTML SLIP GENERATION ---

    $pdo->commit();

    // --- SUCCESS: Redirect to the dedicated slip viewer page ---
    // This avoids header conflicts and separates logic from presentation.
    set_message('success', "Successfully booked for '{$class['title']}'.");
    header("Location: view_slip.php?booking_id=" . $booking_id);
    exit;

} catch (Exception $e) {
    // CRITICAL FIX: Check if a transaction is active before attempting to roll back.
    // This prevents a fatal error if the database has already automatically rolled back the transaction due to certain errors.
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // Log the detailed error for the developer
    error_log('Booking failed: ' . $e->getMessage());
    // Show a generic message to the user
    set_message('error', 'A database error occurred. Could not complete your booking. Please try again.');
    header('Location: index.php');
    exit;
}
?>