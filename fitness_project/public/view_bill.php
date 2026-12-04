<?php
require_once '../db/db.php';
require_once '../db/auth_functions.php';
require_once '../includes/header.php';

// 1. Ensure user is a logged-in member
if (check_login('member') !== true) {
    header("Location: member_login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$bill_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$bill_id) {
    header("Location: my_bookings.php");
    exit;
}

// 2. Fetch the main bill details and ensure the user owns it
$bill_stmt = $pdo->prepare("SELECT * FROM monthly_bills WHERE bill_id = ? AND user_id = ?");
$bill_stmt->execute([$bill_id, $user_id]);
$bill = $bill_stmt->fetch();

if (!$bill) {
    // Bill not found or doesn't belong to user
    header("Location: my_bookings.php");
    exit;
}

// 3. Fetch the itemized details for the bill
$items_stmt = $pdo->prepare("SELECT bi.*, c.title as class_title, c.class_date FROM monthly_bill_items bi LEFT JOIN bookings b ON bi.booking_id = b.booking_id LEFT JOIN classes c ON b.class_id = c.class_id WHERE bi.bill_id = ? ORDER BY c.class_date ASC, bi.type ASC");
$items_stmt->execute([$bill_id]);
$bill_items = $items_stmt->fetchAll();
?>

<h2>Bill Details for <?php echo date('F Y', strtotime($bill['period_start'])); ?></h2>
<p><strong>Total Amount Due:</strong> Rs. <?php echo number_format($bill['amount_due'], 2); ?></p>
<p><strong>Status:</strong> <span class="badge <?php 
    $status_classes = ['generated' => 'bg-blue', 'pending_verification' => 'bg-orange', 'paid' => 'bg-green', 'rejected' => 'bg-red'];
    echo $status_classes[$bill['status']];
?>"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $bill['status']))); ?></span></p>

<?php if (!empty($bill['payment_screenshot_path'])): ?>
    <p><strong>Payment Receipt:</strong> <br>
        <a href="<?php echo htmlspecialchars(str_replace('../', '', $bill['payment_screenshot_path'])); ?>" target="_blank" class="btn btn-small btn-info">View Receipt</a>
    </p>
<?php endif; ?>

<?php
$status_messages = [
    'generated' => 'Please upload your payment receipt.',
    'pending_verification' => 'Payment receipt uploaded, pending admin verification.',
    'paid' => 'Payment verified. Thank you!',
    'rejected' => 'Payment receipt rejected. Please re-upload.'
];
if (isset($status_messages[$bill['status']])) {
    echo '<p><small>' . htmlspecialchars($status_messages[$bill['status']]) . '</small></p>';
}
?>

<div class="table-responsive" style="margin-top: 2rem;">
    <table class="data-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Description</th>
                <th style="text-align: right;">Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($bill_items as $item): ?>
            <tr>
                <td><?php echo $item['class_date'] ? date('M d, Y', strtotime($item['class_date'])) : 'N/A'; ?></td>
                <td><?php echo htmlspecialchars($item['fee_desc']); ?> <?php if($item['class_title']) echo ' - ' . htmlspecialchars($item['class_title']); ?></td>
                <td style="text-align: right;">Rs. <?php echo number_format($item['amount'], 2); ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<a href="my_bookings.php" class="btn" style="margin-top: 1rem;">Back to Dashboard</a>

<?php require_once '../includes/footer.php'; ?>