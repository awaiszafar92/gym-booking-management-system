<?php
require_once '../db/auth_functions.php';
require_once '../db/db.php';
require_once '../includes/header.php';
require_once '../db/message_helper.php';

if (check_login('admin') !== true) {
    header("Location: index.php");
    exit;
}

// Handle POST request to update status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bill_id'], $_POST['action'], $_POST['csrf_token'])) {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        set_message('error', 'Invalid CSRF token.');
    } else {
        $bill_id = $_POST['bill_id']; // Can be INT or STRING (for interim)
        $action = $_POST['action'];
        $new_status = ($action === 'approve') ? 'paid' : 'rejected';

        if ($bill_id) {
            try {
                $pdo->beginTransaction();
                
                // --- FIX: Handle both Interim and Monthly Bills ---
                if (strpos($bill_id, 'INTERIM-') === 0) {
                    // It's an interim bill
                    $update_bill_stmt = $pdo->prepare("UPDATE interim_bills SET status = ? WHERE bill_id = ?");
                    $update_bill_stmt->execute([$new_status, $bill_id]);


                } else {
                    // It's a monthly bill
                    $update_bill_stmt = $pdo->prepare("UPDATE monthly_bills SET status = ? WHERE bill_id = ?");
                    $update_bill_stmt->execute([$new_status, $bill_id]);
    
                    // If approved, update the user's 'dues_cleared_until' date for monthly bills
                    if ($action === 'approve') {
                        $bill_info_stmt = $pdo->prepare("SELECT user_id, period_end FROM monthly_bills WHERE bill_id = ?");
                        $bill_info_stmt->execute([$bill_id]);
                        $bill_info = $bill_info_stmt->fetch();
    
                        if ($bill_info) {
                            $update_user_stmt = $pdo->prepare("UPDATE users SET dues_cleared_until = ? WHERE user_id = ?");
                            $update_user_stmt->execute([$bill_info['period_end'], $bill_info['user_id']]);
                        }
                    }
                }
                $pdo->commit();
                set_message('success', "Bill #$bill_id has been marked as '$new_status'.");
            } catch (Exception $e) {
                $pdo->rollBack();
                set_message('error', 'Database update failed: ' . $e->getMessage());
            }
        } else {
            set_message('error', 'Invalid bill ID.');
        }
    }
    header("Location: admin_verify_payments.php");
    exit;
}

// Fetch bills pending verification
$stmt = $pdo->prepare("
    (SELECT bill_id, user_id, period_start, amount_due, status, payment_screenshot_path, slip_filename FROM monthly_bills WHERE status = 'pending_verification')
    UNION ALL
    (SELECT bill_id, user_id, generated_at as period_start, total_amount as amount_due, status, payment_screenshot_path, slip_filename FROM interim_bills WHERE status = 'pending_verification')
    ORDER BY period_start ASC
");
$stmt->execute();
$pending_bills = $stmt->fetchAll();
?>

<h2>Verify Member Payments</h2>
<?php display_message(); ?>

<div class="table-responsive">
    <table class="data-table">
        <thead><tr><th>Bill ID</th><th>Member</th><th>Period</th><th>Amount</th><th>Documents</th><th>Action</th></tr></thead>
        <tbody>
            <?php foreach ($pending_bills as $bill): 
                // Fetch member details for each bill
                $member_stmt = $pdo->prepare("SELECT name, cnic FROM users WHERE user_id = ?");
                $member_stmt->execute([$bill['user_id']]);
                $member = $member_stmt->fetch();
            ?>
            <tr>
                <td><?php echo htmlspecialchars($bill['bill_id']); ?></td>
                <td><?php echo htmlspecialchars($member['name']); ?><br><small><?php echo htmlspecialchars($member['cnic']); ?></small></td>
                <td>
                    <?php echo (strpos($bill['bill_id'], 'INTERIM-') === 0) ? 'Interim Bill' : date('M Y', strtotime($bill['period_start'])); ?>
                </td>
                <td>Rs. <?php echo number_format($bill['amount_due'], 2); ?></td>
                <td>
                    <?php
                        $is_interim = strpos($bill['bill_id'], 'INTERIM-') === 0;
                        $folder_type = $is_interim ? 'interim_slips' : 'monthly_bills';
                        $bill_slip_url = "../uploads/{$member['cnic']}/{$folder_type}/" . urlencode($bill['slip_filename']);
                    ?>
                    <a href="<?php echo htmlspecialchars($bill_slip_url); ?>" target="_blank" class="btn btn-small">View Bill</a>
                    <br>
                    <a href="<?php echo htmlspecialchars($bill['payment_screenshot_path']); ?>" target="_blank" class="btn btn-small btn-info" style="margin-top: 5px;">View Receipt</a>
                
                </td>
                <td>
                    <form method="POST" style="display: inline-block;">
                        <input type="hidden" name="bill_id" value="<?php echo $bill['bill_id']; ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <button type="submit" name="action" value="approve" class="btn btn-small btn-success">Approve</button>
                        <button type="submit" name="action" value="reject" class="btn btn-small btn-danger">Reject</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php require_once '../includes/footer.php'; ?>