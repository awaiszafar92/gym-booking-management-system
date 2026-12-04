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

$search_query = trim($_GET['search_query'] ?? '');

// --- Build Dynamic Query ---
$sql = "SELECT user_id, name, email, cnic, admin_id, trainer_id, role, account_status FROM users";
$params = [];

if (!empty($search_query)) {
    // Clean the search ID for CNIC matching
    $cnic_cleaned = preg_replace('/[^0-9]/', '', $search_query);
    $sql .= " WHERE cnic = ? OR admin_id = ? OR trainer_id = ? OR name LIKE ?";
    $params = [$cnic_cleaned, $search_query, $search_query, '%' . $search_query . '%'];
}

$sql .= " ORDER BY role, name";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

// --- PERFORMANCE FIX (N+1 Query): Fetch all outstanding dues in a single query ---
$all_dues = [];
$dues_sql = "
    SELECT user_id, SUM(amount) as total_dues
    FROM (
        -- 1. Dues from unpaid/rejected monthly bills
        SELECT user_id, amount_due as amount 
        FROM monthly_bills 
        WHERE status IN ('generated', 'rejected')

        UNION ALL

        -- 2. Dues from unpaid/rejected interim bills
        SELECT user_id, total_amount as amount 
        FROM interim_bills 
        WHERE status IN ('generated', 'rejected')

        UNION ALL

        -- 3. Dues from bookings NOT yet included in ANY bill (monthly or interim)
        SELECT b.user_id, (b.booking_fee + b.penalty_fine) as amount
        FROM bookings b JOIN classes c ON b.class_id = c.class_id
        LEFT JOIN monthly_bill_items mbi ON b.booking_id = mbi.booking_id
        LEFT JOIN interim_bill_items ibi ON b.booking_id = ibi.booking_id
        WHERE b.status = 'active'
          AND mbi.booking_id IS NULL -- Not in a monthly bill
          AND ibi.booking_id IS NULL -- Not in an interim bill
          AND CONCAT(c.class_date, ' ', c.start_time) < (NOW() + INTERVAL " . NO_CANCELLATION_CUTOFF_HOURS . " HOUR)
    ) as outstanding_dues
    GROUP BY user_id;
";
$dues_stmt = $pdo->query($dues_sql);
foreach ($dues_stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $all_dues[$row['user_id']] = $row['total_dues'];
}
?>

<h2>User Management</h2>
<p>View, manage, and add new users to the system.</p>

<form method="GET" class="filter-form" style="margin: 20px 0; display: flex; gap: 10px;">
    <input type="text" name="search_query" placeholder="Search by Name, CNIC, or User ID..." value="<?php echo htmlspecialchars($search_query); ?>" style="flex-grow: 1; margin: 0;">
    <button type="submit" class="btn">Search</button>
    <a href="admin_users.php" class="btn-secondary">Clear</a>
</form>

<a href="admin_add_user.php" class="btn">Add New Admin or Trainer</a>

<?php display_message(); ?>

<div class="table-responsive" style="margin-top: 20px;">
    <table class="data-table">
        <thead>
            <tr>
                <th>Name</th>
                <th>Role</th>
                <th>Unique ID / CNIC</th>
                <th>Email</th>
                <th>Dues</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($users as $user): ?>
            <tr>
                <td><?php echo htmlspecialchars($user['name']); ?></td>
                <td><?php echo ucfirst($user['role']); ?></td>
                <td><?php echo htmlspecialchars($user['cnic'] ?? $user['admin_id'] ?? $user['trainer_id']); ?></td>
                <td><?php echo htmlspecialchars($user['email'] ?? 'N/A'); ?></td>
                <td>
                    <?php
                    if ($user['role'] === 'member') {
                        // Use the pre-fetched dues amount for this user
                        $dues = $all_dues[$user['user_id']] ?? 0;
                        echo 'Rs. ' . number_format($dues, 2);
                    } else {
                        $dues = 0; // Set dues to 0 for non-members for logic below
                        echo 'N/A'; // Display N/A for non-members
                    }
                    ?>
                </td>
                <td>
                    <span class="badge <?php echo $user['account_status'] == 'active' ? 'bg-green' : 'bg-red'; ?>">
                        <?php echo ucfirst($user['account_status']); ?>
                    </span>
                </td>
                <td>
                    <?php if ($user['role'] === 'member'): // Edit and Reset Pass only for members ?>
                        <a href="admin_edit_user_auth.php?id=<?php echo $user['user_id']; ?>" class="btn btn-small">Edit</a>
                        <a href="admin_reset_password.php?id=<?php echo $user['user_id']; ?>" class="btn btn-small">Reset Pass</a>
                    <?php endif; ?>
                    <?php if ($user['role'] === 'member'): ?>
                        <a href="admin_generate_slip.php?user_id=<?php echo $user['user_id']; ?>&interim=true" class="btn btn-small" target="_blank">Generate Interim Slip</a>
                    <?php endif; ?>
                    <?php if ($dues > 0 && $user['role'] === 'member'): ?>
             
                    <?php endif; ?>
                    <?php
                    // Logic to determine if status change buttons should be shown
                    $can_change_status = false;
                    if ($user['user_id'] != $_SESSION['user_id']) { // Admin cannot change their own status from this screen.
                        if ($user['role'] === 'member' || $user['role'] === 'trainer') {
                            $can_change_status = true;
                        } elseif ($user['role'] === 'admin') {
                            // Safeguard: Prevent suspending the last active admin.
                            $active_admin_count_stmt = $pdo->query("SELECT COUNT(user_id) FROM users WHERE role = 'admin' AND account_status = 'active'");
                            $active_admin_count = $active_admin_count_stmt->fetchColumn();
                            if ($active_admin_count > 1) {
                                $can_change_status = true;
                            }
                        }
                    }

                    if ($can_change_status):
                    ?>
                        <form action="admin_update_user_status.php" method="POST" style="display:inline-block;">
                            <input type="hidden" name="user_id" value="<?php echo $user['user_id']; ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                            <?php if ($user['role'] === 'member'): // Member actions ?>
                                <?php if ($user['account_status'] == 'active'): ?>
                                    <button type="submit" name="status" value="banned" class="btn btn-danger btn-small" onclick="return confirm('Are you sure you want to BAN this member? They will not be able to log in.');">Ban</button>
                                <?php elseif ($user['account_status'] == 'banned'): ?>
                                    <button type="submit" name="status" value="active" class="btn btn-success btn-small" onclick="return confirm('Are you sure you want to UNBAN this member?');">Unban</button>
                                <?php endif; ?>
                            <?php else: // Staff (Admin/Trainer) actions ?>
                                <?php if ($user['account_status'] === 'active'): ?>
                                    <button type="submit" name="status" value="left" class="btn btn-warning btn-small" onclick="return confirm('Are you sure you want to mark this user as LEFT? They will not be able to log in and their future classes will be cancelled.');">Mark as Left</button>
                                <?php else: ?>
                                    <button type="submit" name="status" value="active" class="btn btn-success btn-small" onclick="return confirm('Are you sure you want to mark this user as RE-JOINED? Their account will be reactivated.');">Mark as Re-Joined</button>
                                <?php endif; ?>
                            <?php endif; ?>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php require_once '../includes/footer.php'; ?>