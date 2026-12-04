<?php
require_once '../db/auth_functions.php';
require_once '../db/db.php';
require_once '../includes/header.php';
require_once '../db/message_helper.php';

// Secure the page: Allow Admins and Trainers
if (!check_login('admin') && !check_login('trainer')) {
    header("Location: index.php");
    exit;
}

// --- Filtering Logic ---
$filter_cnic = trim($_GET['cnic'] ?? '');
$filter_date = $_GET['date'] ?? date('Y-m-d'); // Default to the current day
$filter_instructor = $_GET['instructor'] ?? 'all';
$filter_class = $_GET['class'] ?? 'all';
$filter_shift = $_GET['shift'] ?? 'all';

// --- Fetch data for filter dropdowns ---
$instructors = $pdo->query("SELECT user_id, name FROM users WHERE role = 'trainer' ORDER BY name")->fetchAll();
$class_titles = $pdo->query("SELECT DISTINCT title FROM classes ORDER BY title")->fetchAll(PDO::FETCH_COLUMN);

if (!empty($filter_cnic)) {
    // --- Member-specific attendance query ---
    $sql = "SELECT u.name as member_name, c.title, c.class_date, c.start_time, b.status as booking_status FROM bookings b JOIN classes c ON b.class_id = c.class_id JOIN users u ON b.user_id = u.user_id WHERE u.cnic = ? ORDER BY c.class_date DESC, c.start_time DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$filter_cnic]);
    $member_attendance = $stmt->fetchAll();
    $member_name = $member_attendance[0]['member_name'] ?? 'Unknown';
} else {
    // --- Class-based attendance query ---
// --- Build Dynamic Query ---
$sql = "
    SELECT 
        c.class_id, c.title, c.class_date, c.start_time, u.name as trainer_name, c.status,
        c.capacity, (SELECT COUNT(*) FROM bookings WHERE class_id = c.class_id AND status = 'active') as booked_count
    FROM classes c
    JOIN users u ON c.instructor_id = u.user_id
";

$where_clauses = [];
$params = [];

// DEFAULT VIEW: If no filters are set via GET, show only today's past classes.
if (empty($_GET)) {
    $where_clauses[] = "c.class_date = CURDATE()";
    $where_clauses[] = "c.start_time < CURTIME()";
} elseif (!empty($filter_date)) {
    // USER FILTERING: If a date filter is explicitly used.
    $where_clauses[] = "c.class_date = ?";
    $params[] = $filter_date;
}
if ($filter_instructor !== 'all') {
    $where_clauses[] = "c.instructor_id = ?";
    $params[] = $filter_instructor;
}
if ($filter_class !== 'all') {
    $where_clauses[] = "c.title = ?";
    $params[] = $filter_class;
}
if ($filter_shift === 'day') {
    $where_clauses[] = "c.start_time < '18:00:00'"; // Day shift is before 6 PM
}
if ($filter_shift === 'night') {
    $where_clauses[] = "c.start_time >= '18:00:00'"; // Night shift is 6 PM or later
}

if (!empty($where_clauses)) {
    $sql .= " WHERE " . implode(" AND ", $where_clauses);
}

$sql .= " ORDER BY c.class_date ASC, c.start_time ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$classes = $stmt->fetchAll();
}
?>

<h2>Class Rosters</h2>
<p>View class rosters and booking counts.</p>

<?php display_message(); ?>

<!-- Filter Form -->
<div class="schedule-controls">
    <!-- Filter by Member CNIC -->
    <form method="GET" class="filter-form" style="margin-bottom: 20px; border-bottom: 1px solid var(--border-color); padding-bottom: 20px;">
        <div class="filter-item" style="flex-grow: 1;">
            <label for="cnic">Filter by Member CNIC:</label>
            <input type="text" name="cnic" id="cnic" placeholder="Enter 13-digit CNIC without dashes" value="<?php echo htmlspecialchars($filter_cnic); ?>" style="width: 100%;">
        </div>
        <button type="submit" class="btn">Find Member</button>
        <a href="admin_attendance.php" class="btn-secondary">Clear</a>
    </form>

    <!-- Filter by Class Criteria -->
    <?php if (empty($filter_cnic)): ?>
        <form method="GET" class="filter-form" style="border-top: 1px solid var(--border-color); padding-top: 20px; display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">
            <strong style="margin-right: 5px;">Filter by:</strong>
            
            <input type="date" name="date" id="date" value="<?php echo htmlspecialchars($filter_date); ?>" title="Filter by Date">
            
            <select name="instructor" id="instructor" title="Filter by Instructor">
                <option value="all">All Instructors</option>
                <?php foreach ($instructors as $instructor): ?>
                    <option value="<?php echo $instructor['user_id']; ?>" <?php if ($filter_instructor == $instructor['user_id']) echo 'selected'; ?>><?php echo htmlspecialchars($instructor['name']); ?></option>
                <?php endforeach; ?>
            </select>
            
            <select name="class" id="class" title="Filter by Class">
                <option value="all">All Classes</option>
                <?php foreach ($class_titles as $title): ?>
                    <option value="<?php echo htmlspecialchars($title); ?>" <?php if ($filter_class == $title) echo 'selected'; ?>><?php echo htmlspecialchars($title); ?></option>
                <?php endforeach; ?>
            </select>
            
            <select name="shift" id="shift" title="Filter by Shift">
                <option value="all" <?php if ($filter_shift == 'all') echo 'selected'; ?>>All Shifts</option>
                <option value="day" <?php if ($filter_shift == 'day') echo 'selected'; ?>>Day (Before 6 PM)</option>
                <option value="night" <?php if ($filter_shift == 'night') echo 'selected'; ?>>Night (6 PM Onwards)</option>
            </select>
            
            <button type="submit" class="btn">Apply Filters</button>
        </form>
    <?php endif; ?>
</div>

<div class="table-responsive" style="margin-top: 20px;">
    <?php if (!empty($filter_cnic)): ?>
        <h3>Attendance History for <?php echo htmlspecialchars($member_name); ?> (CNIC: <?php echo htmlspecialchars($filter_cnic); ?>)</h3>
        <table class="data-table">
            <thead>
                <tr>
                    <th>Member Name</th>
                    <th>Date</th>
                    <th>Class</th>
                    <th>Time</th>
                    <th>Booking Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($member_attendance)): ?>
                    <tr><td colspan="5">No booking history found for this CNIC.</td></tr>
                <?php else: ?>
                    <?php foreach ($member_attendance as $record): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($record['member_name']); ?></td>
                        <td><?php echo date('M j, Y', strtotime($record['class_date'])); ?></td>
                        <td><?php echo htmlspecialchars($record['title']); ?></td>
                        <td><?php echo date('g:i A', strtotime($record['start_time'])); ?></td>
                        <td>
                            <span class="badge <?php
                                $status_map = ['active' => 'bg-green', 'cancelled' => 'bg-orange', 'refunded' => 'bg-blue'];
                                echo $status_map[$record['booking_status']] ?? 'bg-red'; ?>"><?php echo ucfirst($record['booking_status']); ?></span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    <?php else: ?>
        <table class="data-table">
            <thead><tr><th>Date</th><th>Class</th><th>Instructor</th><th>Time</th><th>Booked</th><th>Actions</th></tr></thead>
            <tbody>
                <?php if (empty($classes)): ?>
                    <tr><td colspan="6">No classes found matching your criteria.</td></tr>
                <?php else: ?>
                    <?php foreach ($classes as $class): ?>
                    <tr>
                        <td><?php echo date('M j, Y', strtotime($class['class_date'])); ?></td>
                        <td><?php echo htmlspecialchars($class['title']); ?></td>
                        <td><?php echo htmlspecialchars($class['trainer_name']); ?></td>
                        <td><?php echo date('g:i A', strtotime($class['start_time'])); ?></td>
                        <td><?php echo $class['booked_count']; ?> / <?php echo $class['capacity']; ?></td>
                        <td>
                            <?php if ($class['status'] === 'cancelled'): ?>
                                <span class="badge bg-red">Cancelled</span>
                            <?php else: ?>
                                <a href="admin_class_roster.php?class_id=<?php echo $class['class_id']; ?>" class="btn btn-small">View Roster</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php require_once '../includes/footer.php'; ?>