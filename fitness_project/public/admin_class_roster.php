<?php
require_once '../db/auth_functions.php';
require_once '../db/db.php';
require_once '../includes/header.php';
require_once '../db/message_helper.php';

$class_id = filter_input(INPUT_GET, 'class_id', FILTER_VALIDATE_INT);
if (!$class_id) {
    header("Location: admin_attendance.php");
    exit;
}

// --- Fetch class details to verify ownership for trainers ---
$class_stmt = $pdo->prepare("SELECT * FROM classes WHERE class_id = ?");
$class_stmt->execute([$class_id]);
$class = $class_stmt->fetch();

if (!$class) {
    set_message('error', 'Class not found.');
    header("Location: admin_attendance.php");
    exit;
}

// --- Security Check: Allow Admins OR the specific trainer for this class ---
$is_admin = check_login('admin');
$is_correct_trainer = (check_login('trainer') && $_SESSION['user_id'] == $class['instructor_id']);

if (!$is_admin && !$is_correct_trainer) {
    set_message('error', 'Access Denied. You are not authorized to view this roster.');
    header("Location: index.php");
    exit;
}

// --- Fetch all members booked for this class ---
$roster_stmt = $pdo->prepare("
    SELECT u.name, u.cnic
    FROM bookings b
    JOIN users u ON b.user_id = u.user_id
    WHERE b.class_id = ? AND b.status = 'active'
    ORDER BY u.name ASC
");
$roster_stmt->execute([$class_id]);
$roster = $roster_stmt->fetchAll();
?>

<h2>Class Roster: <?php echo htmlspecialchars($class['title']); ?></h2>
<p>
    <strong>Date:</strong> <?php echo date('F j, Y', strtotime($class['class_date'])); ?> | 
    <strong>Time:</strong> <?php echo date('g:i A', strtotime($class['start_time'])); ?>
</p>

<?php display_message(); ?>

<div class="table-responsive" style="margin-top: 20px;">
    <table class="data-table">
        <thead>
            <tr>
                <th>Member Name</th>
                <th>CNIC</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($roster)): ?>
                <tr><td colspan="2">No members are booked for this class.</td></tr>
            <?php else: ?>
                <?php foreach ($roster as $member): ?>
                <tr>
                    <td><?php echo htmlspecialchars($member['name']); ?></td>
                    <td><?php echo htmlspecialchars($member['cnic']); ?></td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>
<div style="margin-top: 20px;">
    <a href="admin_attendance.php?date=<?php echo $class['class_date']; ?>" class="btn-secondary">Back to Daily Report</a>
</div>

<?php require_once '../includes/footer.php'; ?>