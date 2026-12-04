<?php
require_once '../db/auth_functions.php';
require_once '../db/db.php';
require_once '../includes/header.php';
require_once '../db/message_helper.php';

enforce_secure_page(); // Add security enforcement

// Secure the page: Ensure only logged-in admins can access it.
if (check_login('admin') !== true) {
    header("Location: member_login.php");
    exit;
}

// Fetch user's name if not already in session
if (empty($_SESSION['name'])) {
    $stmt = $pdo->prepare("SELECT name FROM users WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $_SESSION['name'] = $stmt->fetchColumn();
}

// --- Logic to check if bills for last month have been generated ---
$previous_month_start = date('Y-m-01', strtotime('first day of last month'));
$check_bills_stmt = $pdo->prepare("SELECT bill_id FROM monthly_bills WHERE period_start = ? LIMIT 1");
$check_bills_stmt->execute([$previous_month_start]);
$bills_generated_for_last_month = $check_bills_stmt->fetch();
$is_last_day_of_month = (date('j') == date('t'));

// --- Logic to count pending payments for the new verification card ---
$pending_count_stmt = $pdo->query("
    SELECT SUM(count) as total_pending FROM (
        (SELECT COUNT(*) as count FROM monthly_bills WHERE status = 'pending_verification')
        UNION ALL
        (SELECT COUNT(*) as count FROM interim_bills WHERE status = 'pending_verification')
    ) as counts
");
$pending_count = $pending_count_stmt->fetchColumn();

// --- Logic to find unbilled periods for the new dropdown ---
$first_booking_date = $pdo->query("SELECT MIN(class_date) FROM classes")->fetchColumn();
if (!$first_booking_date) {
    $first_booking_date = date('Y-m-d');
}
$generated_periods_stmt = $pdo->query("SELECT DISTINCT DATE_FORMAT(period_start, '%Y-%m') as period FROM monthly_bills");
$generated_periods = $generated_periods_stmt->fetchAll(PDO::FETCH_COLUMN);

// --- Final Logic: Find all unbilled past months and always include the current month ---
$start = new DateTime($first_booking_date);
$end = new DateTime('first day of this month'); // Iterate up to last month
$interval = new DateInterval('P1M');
$period_range = new DatePeriod($start, $interval, $end);

$unbilled_periods = [];
foreach ($period_range as $date) {
    $period_string = $date->format('Y-m');
    if (!in_array($period_string, $generated_periods)) {
        $unbilled_periods[$period_string] = $date->format('F Y');
    }
}
krsort($unbilled_periods);

// Always add the current month to the top of the list.
$current_period_string = date('Y-m');
$unbilled_periods = [$current_period_string => date('F Y')] + $unbilled_periods;

?>

<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
    <h2>Admin Control Panel</h2>
    <form action="generate_bills.php" method="POST" style="display: flex; gap: 10px; align-items: center;">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <select name="billing_period" required style="padding: 8px; border-radius: 5px; border: 1px solid var(--border-color); background: var(--bg-secondary);">
            <?php foreach ($unbilled_periods as $value => $label): ?>
                <option value="<?php echo $value; ?>"><?php echo $label; ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-warning" onclick="return confirm('Are you sure you want to generate bills for the selected period? This will absorb any unpaid interim bills.');">Generate Bills</button>
    </form>
</div>
<p>Welcome, <?php echo htmlspecialchars($_SESSION['name']); ?>! Manage all aspects of the gym from this central hub.</p>

<?php display_message(); // Display success or error messages ?>

<div class="admin-actions">
    <div class="action-card">
        <h3>User Management</h3>
        <p>View, add, edit, and manage all member, trainer, and admin accounts.</p>
        <a href="admin_users.php" class="btn">Manage Users</a>
    </div>
    <div class="action-card">
        <h3>Billing & Payments</h3>
        <p>View all bills, generate new ones, and verify uploaded payment receipts from members.</p>
        <a href="admin_billing.php" class="btn">Manage All Billing</a>
        <?php if ($pending_count > 0): ?>
            <p style="margin-top: 10px;">There are <strong><?php echo $pending_count; ?> payment(s)</strong> awaiting approval.</p>
            <a href="admin_billing.php?status=pending_verification" class="btn btn-warning">Review Now</a>
        <?php endif; ?>
    </div>
    <div class="action-card">
        <h3>Attendance Reporting</h3>
        <p>View detailed attendance records for all members across all classes.</p>
        <a href="admin_attendance.php" class="btn">View Attendance</a>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>