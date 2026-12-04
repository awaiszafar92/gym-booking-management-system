<?php
// --- PRODUCTION SETTINGS ---
// Disable error reporting on a live server for security.
error_reporting(0);
ini_set('display_errors', 0);

require_once '../db/auth_functions.php';

// --- Logout Logic ---
// This is now a more thorough logout process.
if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    // Expire the session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params["path"], $params["domain"], $params["secure"], $params["httponly"]);
    }
    header('Location: index.php');
    exit;
}

// The db.php file must be included AFTER the auth_functions and logout logic
// to ensure the session is handled correctly before any database calls.

if (!check_login('member') && !check_login('admin') && !check_login('trainer')) {
    // --- Logged-Out User View ---
    // Only load the database and header if the user is NOT logged in.
    require_once '../db/db.php';
    require_once '../includes/header.php';
?>    
    <div class="welcome-box" style="margin-top: 5rem;">
        <h1>Welcome to PUCIT Gymnasium</h1>
        <p>Your journey to peak fitness and wellness starts here. Join a community dedicated to strength, health, and personal growth.</p>
        <div style="margin-top: 2rem;">
            <a href="member_login.php" class="btn">Login</a>
            <a href="register.php" class="btn">Join Now</a>
        </div>
    </div>
<?php 
} else {
    // --- Logged-In User View ---
    // Only load the database and header if the user IS logged in.
    require_once '../db/db.php';
    require_once '../db/message_helper.php'; // Include the message helper
    require_once '../includes/header.php';
    $selected_date = $_GET['date'] ?? date('Y-m-d');
    $today = new DateTime();
    $chosen_date = new DateTime($selected_date);
    $interval = $today->diff($chosen_date);
    $days_in_future = $interval->days;

    // Correctly determine if the date is in the past.
    // If the interval is inverted, it means the chosen date is before today.
    if ($interval->invert) {
        $days_in_future = -$days_in_future;
    }

    // --- Automatic Waitlist Pruning ---
    // Remove users from waitlists for classes starting in less than the no-cancellation cutoff period.
    $cleanup_stmt = $pdo->prepare("DELETE w FROM waitlists w JOIN classes c ON w.class_id = c.class_id WHERE c.class_date = CURDATE() AND c.start_time < ADDTIME(CURTIME(), '04:00:00')");
    $cleanup_stmt->execute();
    // Note: A more robust system would use a dedicated cron job for this.

    $schedule = [];
    if ($days_in_future < BOOKING_WINDOW_DAYS) {
        $sql = "SELECT c.class_id, c.title, c.class_date, c.start_time, c.capacity, u.name as trainer_name, u.specialty,
             (SELECT COUNT(b.booking_id) FROM bookings b WHERE b.class_id = c.class_id AND b.status = 'active') as spots_taken
             FROM classes c
             JOIN users u ON c.instructor_id = u.user_id
             WHERE c.class_date = ? AND c.status = 'scheduled'";

        // If viewing today's schedule, only show classes that haven't started yet.
        if ($selected_date == date('Y-m-d')) {
            $sql .= " AND c.start_time > CURTIME()";
        }

        $sql .= " ORDER BY c.start_time ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$selected_date]);
        $schedule = $stmt->fetchAll();

        // --- CRITICAL FIX: Fetch user's active bookings for the displayed classes ---
        $user_bookings = [];
        if (!empty($schedule) && isset($_SESSION['user_id'])) {
            $class_ids_on_page = array_column($schedule, 'class_id');
            $user_id = $_SESSION['user_id'];
            $placeholders = str_repeat('?,', count($class_ids_on_page) - 1) . '?';
            $bookings_stmt = $pdo->prepare("SELECT class_id FROM bookings WHERE user_id = ? AND status = 'active' AND class_id IN ($placeholders)");
            $bookings_stmt->execute(array_merge([$user_id], $class_ids_on_page));
            $user_bookings = $bookings_stmt->fetchAll(PDO::FETCH_COLUMN, 0); // Fetch just the class IDs
        }

        // Check waitlist status for all classes in a single optimized query
        $class_ids = array_column($schedule, 'class_id');
        $user_id = $_SESSION['user_id'] ?? 0;
        $user_on_waitlists_data = [];
        $all_waitlist_counts = [];
        
        if (!empty($class_ids)) {
            // Single efficient query: Get both user's status AND total counts for all classes
            $placeholders = str_repeat('?,', count($class_ids) - 1) . '?';
            $waitlist_sql = "
                SELECT 
                    w.class_id,
                    IF(w.user_id = ?, 1, 0) as user_is_on_waitlist,
                    (SELECT COUNT(*) FROM waitlists wc WHERE wc.class_id = w.class_id) as total_waitlist_count
                FROM waitlists w
                WHERE w.class_id IN ($placeholders)
                GROUP BY w.class_id
            ";
            
            $stmt_waitlist = $pdo->prepare($waitlist_sql);
            // Correctly merge parameters for the query
            $params = array_merge([$user_id], $class_ids);
            $stmt_waitlist->execute($params);
            
            foreach ($stmt_waitlist->fetchAll() as $row) {
                $user_on_waitlists_data[$row['class_id']] = $row['user_is_on_waitlist'];
                $all_waitlist_counts[$row['class_id']] = $row['total_waitlist_count'];
            }
        }
    }
?>
    <h2>Class Schedule</h2>
    
    <?php display_message(); // CRITICAL FIX: Display success or error messages from booking/cancellation ?>

    <div class="schedule-controls">
        <label for="schedule-date">Select a Date:</label>
        <input type="date" id="schedule-date" value="<?php echo htmlspecialchars($selected_date); ?>">
    </div>

    <?php if ($days_in_future >= BOOKING_WINDOW_DAYS): ?>
        <div class="message">Classes for this date have not been scheduled yet. Please check back later. Stay tuned!</div>
    <?php elseif (empty($schedule)): ?>
        <div class="message">No classes are scheduled for <?php echo date('F j, Y', strtotime($selected_date)); ?>.</div>
    <?php else: ?>
        <div class="class-card-grid">
            <?php foreach ($schedule as $class):
                $spots_available = $class['capacity'] - $class['spots_taken'];
                $is_full = $spots_available <= 0;
                $is_on_waitlist = !empty($user_on_waitlists_data[$class['class_id']]);
                $is_booked_by_user = in_array($class['class_id'], $user_bookings);
                $waitlist_count = $all_waitlist_counts[$class['class_id']] ?? 0;
            ?>
                <?php 
                // Admins see the card as info-only, members get a clickable link.
                // For members, the entire card is no longer a link. Actions are via buttons.
                $card_tag = 'div';
                ?>
                <div class="class-card <?php if ($_SESSION['role'] === 'admin') echo 'admin-view'; ?>">
                    <div class="class-card-header">
                        <h3><?php echo htmlspecialchars($class['title']); ?></h3>
                    </div>
                    <div class="class-card-body">
                        <p><strong>Spots Available:</strong> <?php echo $spots_available > 0 ? $spots_available : 'Full'; ?></p>
                        <p><strong>Time:</strong> <?php echo date('g:i A', strtotime($class['start_time'])); ?></p>
                        <p><strong>Instructor:</strong> <?php echo htmlspecialchars($class['trainer_name']); ?></p>
                        <?php if ($is_full): ?>
                            <p class="waitlist-info"><strong>On Waitlist:</strong> <?php echo $waitlist_count; ?></p>
                        <?php endif; ?>
                    </div>
                    <?php if ($_SESSION['role'] !== 'admin'): // Do not show the booking footer to admins ?>
                        <div class="class-card-footer">
                            <?php if ($is_booked_by_user): ?>
                                <button class="btn btn-disabled" disabled>Booked</button>
                            <?php elseif ($is_full): ?>
                                <?php if ($is_on_waitlist): ?>
                                    <form action="leave_waitlist.php" method="POST" style="display:inline;">
                                        <input type="hidden" name="class_id" value="<?php echo $class['class_id']; ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                        <button type="submit" class="btn btn-secondary">Leave Waitlist</button>
                                    </form>
                                <?php else: ?>
                                    <form action="join_waitlist.php" method="POST" style="display:inline;">
                                        <input type="hidden" name="class_id" value="<?php echo $class['class_id']; ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                        <button type="submit" class="btn btn-warning">Join Waitlist</button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <a href="../confirm_booking.php?id=<?php echo $class['class_id']; ?>" class="btn">Book Now</a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <script>
        document.getElementById('schedule-date').addEventListener('change', function() {
            if (this.value) {
                window.location.href = 'index.php?date=' + this.value;
            }
        });
    </script>

<?php }
require_once '../includes/footer.php'; 
?>