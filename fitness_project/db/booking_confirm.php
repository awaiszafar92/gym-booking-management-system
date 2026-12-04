<?php
// The only includes needed at the top.
require_once 'db.php';
require_once 'auth_functions.php';
require_once 'message_helper.php';

enforce_secure_page();

if (check_login('member') !== true) {
    header("Location: member_login.php");
    exit;
}

$class_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$class_id) {
    set_message('error', 'Invalid class specified.');
    header('Location: index.php');
    exit;
}

// --- 1. Fetch Class Details ---
$stmt = $pdo->prepare("SELECT c.*, u.name as trainer_name FROM classes c JOIN users u ON c.instructor_id = u.user_id WHERE c.class_id = ?");
$stmt->execute([$class_id]);
$class = $stmt->fetch();

if (!$class) {
    set_message('error', 'Could not retrieve class details.');
    header('Location: index.php');
    exit;
}

// --- 2. DIRECT FEE CALCULATION (RECONSTRUCTED LOGIC) ---
// This logic is now self-contained to prevent any file path or include errors.
$class_fee = 0;
$class_type_key = strtoupper(trim($class['class_type']));
$class_time = $class['start_time'];

// Get prices directly from the config file.
require_once 'config.php';
$prices = get_class_prices();

// Look up the base fee.
$class_fee = $prices[$class_type_key] ?? $prices['DEFAULT'];

// Apply night surcharge if applicable.
if ($class_time >= '18:00:00') {
    $class_fee += NIGHT_SURCHARGE;
}
// --- END OF DIRECT FEE CALCULATION ---


require_once '../includes/header.php';
?>

<div class="form-container" style="max-width: 700px;">
    <h2 class="form-branding">Confirm Your Booking</h2>

    <p>You are about to book a spot for the following class:</p>

    <div class="class-roster" style="text-align: left; margin-bottom: 2rem;">
        <h4><?php echo htmlspecialchars($class['title']); ?></h4>
        <p><strong>Instructor:</strong> <?php echo htmlspecialchars($class['trainer_name']); ?></p>
        <p><strong>Date:</strong> <?php echo date('l, F j, Y', strtotime($class['class_date'])); ?></p>
        <p><strong>Time:</strong> <?php echo date('g:i A', strtotime($class['start_time'])); ?></p>
        <!-- This is the simplified display line -->
        <p><strong>Booking Fee:</strong> Rs. <?php echo number_format($class_fee, 2); ?></p>
    </div>

    <div class="policy-notice">
        <h4>Booking & Cancellation Policy</h4>
        <p>
            By confirming this booking, a fee will be added to your account.
        </p>
    </div>

    <form action="/fitness_project/db/book.php?id=<?php echo $class_id; ?>" method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <button type="submit" class="btn" style="width:100%; margin-top: 1rem;">Confirm Booking</button>
        <a href="/fitness_project/index.php" class="btn-secondary" style="display: block; text-align: center; margin-top: 1rem; padding: 10px;">Cancel</a>
    </form>
</div>

<?php require_once '../includes/footer.php'; ?>