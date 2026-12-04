<?php
require_once '../db/auth_functions.php';
require_once '../db/db.php';
require_once '../includes/header.php';
require_once '../db/message_helper.php';

// Secure the page: Ensure only logged-in admins can access it.
if (check_login('admin') !== true) {
    header("Location: member_login.php");
    exit;
}

// --- Handle POST request to update payment status ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bill_id'], $_POST['action'], $_POST['csrf_token'])) {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        set_message('error', 'Invalid CSRF token.');
    } else {
        $bill_id = $_POST['bill_id'];
        $action = $_POST['action'];
        $new_status = ($action === 'approve') ? 'paid' : 'rejected';

        try {
            $pdo->beginTransaction();
            if (strpos($bill_id, 'INTERIM-') === 0) {
                $update_stmt = $pdo->prepare("UPDATE interim_bills SET status = ? WHERE bill_id = ?");
                $update_stmt->execute([$new_status, $bill_id]);

                // Adjust dues for interim bill payment status
                $interim_bill_stmt = $pdo->prepare("SELECT user_id, total_amount FROM interim_bills WHERE bill_id = ?");
                $interim_bill_stmt->execute([$bill_id]);
                $interim_bill = $interim_bill_stmt->fetch();
                if ($interim_bill) {
                    $user_id = $interim_bill['user_id'];
                    $amount = floatval($interim_bill['total_amount']);
                    $current_due_adjustment_stmt = $pdo->prepare("SELECT interim_due_adjustment FROM users WHERE user_id = ?");
                    $current_due_adjustment_stmt->execute([$user_id]);
                    $current_due_adjustment = floatval($current_due_adjustment_stmt->fetchColumn());

                    if ($new_status === 'paid') {
                        $new_due_adjustment = $current_due_adjustment - $amount;
                    } else {
                        $new_due_adjustment = $current_due_adjustment + $amount;
                    }
                    $update_user_due_stmt = $pdo->prepare("UPDATE users SET interim_due_adjustment = ? WHERE user_id = ?");
                    $update_user_due_stmt->execute([$new_due_adjustment, $user_id]);
                }
            } else {
                $update_stmt = $pdo->prepare("UPDATE monthly_bills SET status = ? WHERE bill_id = ?");
                $update_stmt->execute([$new_status, $bill_id]);
            }
            $pdo->commit();
            set_message('success', "Bill #$bill_id has been marked as '$new_status'.");
        } catch (Exception $e) {
            $pdo->rollBack();
            set_message('error', 'Database update failed: ' . $e->getMessage());
        }
    }
    // Redirect to the same page to prevent form resubmission
    header("Location: admin_billing.php?status=" . urlencode($_GET['status'] ?? 'all'));
    exit;
}

// --- Defensive Schema Update ---
// This is the definitive fix. It ensures the slip_filename column exists in the monthly_bills
// table before any query is run, making this page self-healing and robust.
try {
    $pdo->exec("ALTER TABLE monthly_bills ADD COLUMN IF NOT EXISTS slip_filename VARCHAR(255);");
} catch (PDOException $e) {
    // If this fails, log the error but don't crash the page.
    error_log("Could not alter monthly_bills table: " . $e->getMessage());
}

// --- Defensive Schema Update for Interim Dues ---
// This ensures the `interim_due_adjustment` column exists in the `users` table.
// This column is used to track credits/debits from interim bill payments.
try {
    $pdo->exec("ALTER TABLE users ADD COLUMN IF NOT EXISTS interim_due_adjustment DECIMAL(10, 2) NOT NULL DEFAULT 0.00;");
} catch (PDOException $e) {
    // If this fails, log the error but don't crash the page.
    error_log("Could not alter users table for interim_due_adjustment: " . $e->getMessage());
}

// --- Filtering Logic ---
$filter_status = $_GET['status'] ?? 'all';
$search_term = trim($_GET['search'] ?? '');

$sql = "
    SELECT b.bill_id, b.user_id, u.name as member_name, u.cnic, b.period_start, b.amount_due, b.status, b.payment_screenshot_path, b.slip_filename
    FROM (
        (SELECT bill_id, user_id, period_start, amount_due, status, payment_screenshot_path, slip_filename FROM monthly_bills)
        UNION ALL
        (SELECT bill_id, user_id, generated_at as period_start, total_amount as amount_due, status, payment_screenshot_path, slip_filename FROM interim_bills)
    ) as b
    JOIN users u ON b.user_id = u.user_id
";
$params = [];
$where_clauses = [];

if ($filter_status !== 'all' && in_array($filter_status, ['generated', 'pending_verification', 'paid', 'rejected'])) {
    $where_clauses[] = "b.status = ?";
    $params[] = $filter_status;
}

if (!empty($search_term)) {
    $where_clauses[] = "(u.name LIKE ? OR u.cnic LIKE ?)";
    $params[] = '%' . $search_term . '%';
    $params[] = '%' . $search_term . '%';
}

if (!empty($where_clauses)) {
    $sql .= " WHERE " . implode(' AND ', $where_clauses);
}

$sql .= " ORDER BY b.period_start DESC, b.bill_id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$bills = $stmt->fetchAll();
?>

<h2>Billing & Payments Overview</h2>
<p>View and manage all monthly bills in the system.</p>

<?php display_message(); ?>

<!-- Filter Form -->
<div class="schedule-controls">
    <form method="GET" style="display: flex; align-items: center; gap: 20px; width: 100%;">
        <div style="display: flex; align-items: center; gap: 10px;">
            <label for="status">Filter by Status:</label>
            <select name="status" id="status" style="padding: 10px; background: var(--bg-primary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 5px;">
                <option value="all" <?php if ($filter_status == 'all') echo 'selected'; ?>>All</option>
                <option value="pending_verification" <?php if ($filter_status == 'pending_verification') echo 'selected'; ?>>Pending Verification</option>
                <option value="paid" <?php if ($filter_status == 'paid') echo 'selected'; ?>>Paid</option>
                <option value="rejected" <?php if ($filter_status == 'rejected') echo 'selected'; ?>>Rejected</option>
                <option value="generated" <?php if ($filter_status == 'generated') echo 'selected'; ?>>Generated (Unpaid)</option>
            </select>
        </div>
        <div style="display: flex; align-items: center; gap: 10px; flex-grow: 1;">
            <label for="search">Search Name/CNIC:</label>
            <input type="text" name="search" id="search" value="<?php echo htmlspecialchars($search_term); ?>" placeholder="Enter member name or CNIC..." style="margin: 0; flex-grow: 1;">
        </div>
        <button type="submit" class="btn">Apply</button>
    </form>
</div>

<div class="table-responsive" style="margin-top: 20px;">
    <table class="data-table">
        <thead>
            <tr>
                <th>Bill ID</th>
                <th>Member</th>
                <th>Period</th>
                <th>Amount</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($bills)): ?>
                <tr>
                    <td colspan="6" style="text-align: center;">No bills found matching your criteria.</td>
                </tr>
            <?php endif; ?>
            <?php foreach ($bills as $bill): ?>
            <tr>
                <td>#<?php echo $bill['bill_id']; ?></td>
                <td><?php echo htmlspecialchars($bill['member_name']); ?><br><small><?php echo htmlspecialchars($bill['cnic']); ?></small></td>
                <td>
                    <?php 
                        echo (strpos($bill['bill_id'], 'INTERIM-') === 0) ? 'Interim Bill' : date('F Y', strtotime($bill['period_start'])); 
                    ?>
                </td>
                <td>Rs. <?php echo number_format($bill['amount_due'], 2); ?></td>
                <td>
                    <span class="badge <?php 
                        $status_classes = ['generated' => 'bg-blue', 'pending_verification' => 'bg-orange', 'paid' => 'bg-green', 'rejected' => 'bg-red'];
                        echo $status_classes[$bill['status']];
                    ?>"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $bill['status']))); ?></span>
                </td>
                <td>
                    <?php 
                    // Show verification actions if a receipt is uploaded and the bill is not yet paid.
                    // This allows admins to approve a previously rejected payment.
                    if (($bill['status'] == 'pending_verification' || $bill['status'] == 'rejected') && !empty($bill['payment_screenshot_path'])): ?>
                        <a href="../<?php echo htmlspecialchars($bill['payment_screenshot_path']); ?>" target="_blank" class="btn btn-small btn-info">View Receipt</a>
                        <form method="POST" style="display: inline-block; margin-left: 5px;">
                            <input type="hidden" name="bill_id" value="<?php echo $bill['bill_id']; ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                            <button type="submit" name="action" value="approve" class="btn btn-small btn-success">Approve</button>
                            <button type="submit" name="action" value="reject" class="btn btn-small btn-danger">Reject</button>
                        </form>
                    <?php elseif ($bill['status'] == 'paid'): ?>
                        <form method="POST" style="display: inline-block;">
                            <input type="hidden" name="bill_id" value="<?php echo $bill['bill_id']; ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                            <button type="submit" name="action" value="reject" class="btn btn-small btn-warning" onclick="return confirm('Are you sure you want to mark this bill as REJECTED? This will reverse the paid status.');">Mark as Rejected</button>
                        </form>

                    <?php elseif (!empty($bill['slip_filename'])): 
                        $is_interim = strpos($bill['bill_id'], 'INTERIM-') === 0;
                        $folder_type = $is_interim ? 'interim_slips' : 'monthly_slips';
                        $bill_slip_url = "../uploads/{$bill['cnic']}/{$folder_type}/" . urlencode($bill['slip_filename']);
                    ?>
                        <a href="<?php echo htmlspecialchars($bill_slip_url); ?>" class="btn btn-small" target="_blank">View Slip</a>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php require_once '../includes/footer.php'; ?>