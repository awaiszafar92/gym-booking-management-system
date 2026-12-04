<?php
// --- CRITICAL FIX: Load db.php FIRST to ensure constants are defined ---
require_once 'db/db.php'; 
require_once 'db/auth_functions.php';
require_once 'db/message_helper.php';

enforce_secure_page();

// --- 1. SECURITY & VALIDATION ---
if (check_login('member') !== true) {
    set_message('error', 'You must be logged in as a member to book a class.');
    header("Location: ./public/member_login.php");
    exit;
}

// Accept both 'id' and 'class_id' query parameters for backward compatibility
$class_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_GET, 'class_id', FILTER_VALIDATE_INT);
$user_id = $_SESSION['user_id'];

if (!$class_id) {
    set_message('error', 'Invalid class specified.');
    header('Location: public/index.php');
    exit;
}

// --- 2. Fetch Class Details ---
$stmt = $pdo->prepare("SELECT c.*, u.name as trainer_name FROM classes c JOIN users u ON c.instructor_id = u.user_id WHERE c.class_id = ?");
$stmt->execute([$class_id]);
$class = $stmt->fetch();

if (!$class) {
    set_message('error', 'Could not retrieve class details.');
    header('Location: public/index.php');
    exit;
}

// --- GET CLASS PRICE FROM CONFIG ---
require_once 'db/CONFIG.PHP';
$prices = get_class_prices();
$class_price = $prices[$class['class_type']] ?? $prices['DEFAULT'];

// --- 3. CRITICAL FIX (FROM YOUR CODE): Check for Existing Booking ---
// This prevents a user from booking the same class twice.
$booking_check_stmt = $pdo->prepare("SELECT booking_id FROM bookings WHERE user_id = ? AND class_id = ? AND status = 'active'");
$booking_check_stmt->execute([$user_id, $class_id]);
$existing_booking = $booking_check_stmt->fetch();

if ($existing_booking) {
    set_message('error', 'You are already booked for this class. One member can book only once per class.');
    header('Location: ./public/my_bookings.php');
    exit;
}

require_once 'includes/header.php';
?>

<div class="form-container" style="max-width: 800px;">
    <h2 class="form-branding" style="margin-bottom: 2rem;">Confirm Your Booking</h2>
    
    <?php display_message(); ?>

    <div class="summary-grid" style="display: grid; grid-template-columns: 1fr 2fr; gap: 0.75rem 1.5rem; align-items: center; margin-bottom: 2rem; font-size: 1.1rem;">
        <div style="color: var(--text-secondary); font-weight: 600;">Member Name</div>
        <div><?php echo htmlspecialchars($_SESSION['name']); ?></div>

        <div style="color: var(--text-secondary); font-weight: 600;">Class</div>
        <div><?php echo htmlspecialchars($class['title']); ?></div>

        <div style="color: var(--text-secondary); font-weight: 600;">Instructor</div>
        <div><?php echo htmlspecialchars($class['trainer_name']); ?></div>

        <div style="color: var(--text-secondary); font-weight: 600;">Date & Time</div>
        <div><?php echo date('l, F j, Y', strtotime($class['class_date'])); ?> at <?php echo date('g:i A', strtotime($class['start_time'])); ?></div>

        <div style="color: var(--text-secondary); font-weight: 600;">Booking Fee</div>
        <div style="font-weight: 700; font-size: 1.2rem;">Rs. <?php echo number_format($class_price, 2); ?></div>
    </div>

    <div class="policy-notice">
        <h4>Booking & Cancellation Policy</h4>
        <ul>
            <li>Full refund if cancelled more than <strong><?php echo FULL_REFUND_CUTOFF_HOURS; ?> hours</strong> before the class start.</li>
            <li>50% penalty if cancelled between <strong><?php echo NO_CANCELLATION_CUTOFF_HOURS; ?> and <?php echo FULL_REFUND_CUTOFF_HOURS; ?> hours</strong> before class.</li>
            <li>No cancellations or refunds within <strong><?php echo NO_CANCELLATION_CUTOFF_HOURS; ?> hours</strong> of the class start time.</li>
        </ul>
    </div>

    <form action="./public/member_book_class.php" method="POST">
        <input type="hidden" name="class_id" value="<?php echo htmlspecialchars($class_id); ?>">
        <input type="hidden" name="confirm" value="1"> <!-- This is required by book.php -->
        <input type="hidden" name="user_id" value="<?php echo htmlspecialchars($user_id); ?>">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">
        <button type="submit" class="btn" style="width:100%; margin-top: 1.5rem; padding: 12px;">Confirm & Book Now</button>
        <a href="./public/index.php" class="btn btn-secondary" style="background: transparent; border: 1px solid var(--border-color); display: block; text-align: center; margin-top: 1rem; padding: 10px; text-decoration: none;">Cancel</a>
    </form>
</div>

<?php require_once 'includes/footer.php'; ?>