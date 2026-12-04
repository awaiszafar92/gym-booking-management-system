<?php
require_once '../db/auth_functions.php';
require_once '../db/db.php';
require_once '../includes/header.php';

enforce_secure_page(); // Add security enforcement

// 1. Secure the page: Ensure only logged-in trainers can access it.
if (check_login('trainer') !== true) {
    header("Location: member_login.php");
    exit;
}

$trainer_id = $_SESSION['user_id'];

// Fetch user's name if not already in session
if (empty($_SESSION['name'])) {
    $stmt = $pdo->prepare("SELECT name FROM users WHERE user_id = ?");
    $stmt->execute([$trainer_id]);
    $_SESSION['name'] = $stmt->fetchColumn();
}

// 2. Fetch all upcoming classes for the logged-in trainer.
$classes_stmt = $pdo->prepare(
    "SELECT c.class_id, c.title, c.class_date, c.start_time, COUNT(b.booking_id) as booked_count
     FROM classes c
     LEFT JOIN bookings b ON c.class_id = b.class_id AND b.status = 'active'
     WHERE c.instructor_id = ? AND c.class_date >= CURDATE()
     GROUP BY c.class_id, c.title, c.class_date, c.start_time
     ORDER BY c.class_date ASC, c.start_time ASC"
);
$classes_stmt->execute([$trainer_id]);
$upcoming_classes = $classes_stmt->fetchAll();
?>

<h2>Trainer Dashboard</h2>
<p>Welcome, <?php echo htmlspecialchars($_SESSION['name']); ?>! Here are your upcoming classes and member rosters.</p>
<h3>Your Upcoming Classes</h3>

<?php if (empty($upcoming_classes)): ?>
    <p>You have no upcoming classes scheduled.</p>
<?php else: ?>
    <?php foreach ($upcoming_classes as $class): ?>
        <div class="class-roster">
            <h4><?php echo htmlspecialchars($class['title']); ?></h4>
            <p><strong>Date:</strong> <?php echo date('l, F j, Y', strtotime($class['class_date'])); ?> at <?php echo date('g:i A', strtotime($class['start_time'])); ?></p>
            <h5>Total Booked: <?php echo $class['booked_count']; ?></h5>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require_once '../includes/footer.php'; ?>