<?php
// Corrected paths for a file in the root directory.
// This ensures db.php (and all its functions like get_unbilled_dues) is loaded correctly.
require_once 'db/db.php';
require_once 'includes/header.php'; // Header is now included AFTER db.php
require_once 'db/auth_functions.php'; // This is also needed


enforce_secure_page();

// --- SECURITY: Ensure only admins can access this ---
if (check_login('admin') !== true) {
    set_message('error', 'Access denied. You must be an administrator.');
    header("Location: member_login.php");
    exit;
}

// Fetch all members to display in the billing dashboard
$stmt = $pdo->prepare("SELECT user_id, cnic, name, dues_cleared_until FROM users WHERE role = 'member' ORDER BY name ASC");
$stmt->execute();
$members = $stmt->fetchAll();

?>

<div class="container">
    <h1 class="page-title">Member Billing Dashboard</h1>

    <?php display_message(); ?>

    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Member ID (CNIC)</th>
                    <th>Member Name</th>
                    <th>Current Unbilled Dues</th>
                    <th>Dues Cleared Until</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($members)): ?>
                    <tr>
                        <td colspan="5">No members found in the system.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($members as $member): ?>
                        <tr>
                            <td>
                                <!-- This column now shows the unique CNIC as requested -->
                                <strong><?php echo htmlspecialchars($member['cnic']); ?></strong>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($member['name']); ?>
                            </td>
                            <td>
                                <?php
                                    // Use our centralized function to get the live unbilled dues
                                    $dues_data = get_unbilled_dues($pdo, $member['user_id']);
                                    $total_dues = $dues_data['total'];
                                    echo 'Rs. ' . number_format($total_dues, 2);
                                ?>
                            </td>
                            <td>
                                <?php
                                    if ($member['dues_cleared_until']) {
                                        $cleared_date = new DateTime($member['dues_cleared_until']);
                                        $today = new DateTime();
                                        // Use a simple color code: green if cleared up to today or future, red if past
                                        $status_color = ($cleared_date >= $today->setTime(0,0,0)) ? 'green' : 'red';
                                        echo '<span style="color:' . $status_color . ';">' . $cleared_date->format('M j, Y') . '</span>';
                                    } else {
                                        echo '<span style="color:red;">Never</span>';
                                    }
                                ?>
                            </td>
                            <td>
                                <form action="db/admin_generate_bill.php" method="POST" style="display:inline;">
                                    <input type="hidden" name="user_id" value="<?php echo $member['user_id']; ?>">
                                    <input type="hidden" name="bill_type" value="interim">
                                    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                    <button type="submit" class="btn btn-small" <?php echo ($total_dues <= 0) ? 'disabled' : ''; ?>>
                                        Generate Interim Bill
                                    </button>
                                </form>
                                <!-- You could add a link to view payment history here -->
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <h2 style="margin-top: 2rem;">Pending Verifications</h2>
    <p>This section would list all bills with status 'pending_verification', allowing you to approve or reject them.</p>
    <!-- 
        A query here would fetch from `monthly_bills` and `interim_bills` where status = 'pending_verification'.
        It would display the bill ID, user CNIC, amount, and a link to the uploaded receipt.
        Buttons would link to `admin_process_payment.php` with the correct action (approve/reject).
    -->

</div>

<?php require_once 'includes/footer.php'; ?>