<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Karachi');

// CONSTANTS
const NIGHT_SURCHARGE = 1000;
const FULL_REFUND_CUTOFF_HOURS = 8;
const NO_CANCELLATION_CUTOFF_HOURS = 4; // Also the 50% penalty cutoff
const BOOKING_WINDOW_DAYS = 3;

// DYNAMIC PRICING ENGINE - USES MASTER BLUEPRINT
function calculate_class_fee($type, $time) {
    // Load prices from the master blueprint using an absolute path
    require_once __DIR__ . '/CONFIG.PHP';
    $prices = get_class_prices();

    // Find the base fee from the blueprint, with a fallback to default
    $fee = $prices[strtoupper(trim($type))] ?? $prices['DEFAULT']; // Use DEFAULT as a safe fallback

    // Apply surcharge for classes starting at or after 6 PM
    if ($time >= '18:00:00') $fee += NIGHT_SURCHARGE;
    return $fee;
}

// DB CONNECTION
try {
    // --- Environment-Aware Database Configuration ---
    if ($_SERVER['SERVER_NAME'] == 'localhost' || $_SERVER['SERVER_NAME'] == '127.0.0.1') {
        // Local Development (XAMPP) Settings
        $host = '127.0.0.1';
        $port = '3306'; // The corrected port
        $dbname = 'fitness_db';
        $user = 'root';
        $pass = '';
    } else {
        // Live Production Server Settings
        // Replace these with the credentials from your web hosting provider.
        $host = 'your_live_database_host'; // e.g., 'sql.yourhost.com'
        $port = '3306'; // Default MySQL port for live servers
        $dbname = 'your_live_database_name';
        $user = 'your_live_database_username';
        $pass = 'your_live_database_password';
    }

    // Proceed with connecting to the specific database
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true
    ]);

} catch (PDOException $e) {
    // If connection fails (e.g., database doesn't exist), die with a helpful message.
    die("Database connection failed. Please run the setup script at <a href='setup.php'>setup.php</a> to install or refresh the database.");
}

// CSRF TOKEN GENERATION
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Logout Logic
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: /fitness_project/index.php');
    exit();
}

/**
 * Calculates the total unbilled dues for a specific user.
 * This function is the single source of truth for what a user owes before a bill is generated.
 * It finds:
 * 1. Fees for 'active' classes that are past the cancellation cutoff.
 * 2. Penalty fines for 'cancelled' classes.
 *
 * @param PDO $pdo The database connection object.
 * @param int $user_id The ID of the user.
 * @return array An associative array with 'total' amount and 'items' list.
 */
function get_unbilled_dues($pdo, $user_id) {
    $cutoff_hours = NO_CANCELLATION_CUTOFF_HOURS;
    $billable_items = [];

    // 1. Get active, locked-in, unbilled bookings
    $sql_active = "
        SELECT b.booking_id, b.booking_fee, c.title, c.class_date
        FROM bookings b JOIN classes c ON b.class_id = c.class_id
        WHERE b.user_id = ? AND b.status = 'active'
          AND CONCAT(c.class_date, ' ', c.start_time) < NOW() + INTERVAL ? HOUR
          AND NOT EXISTS (SELECT 1 FROM interim_bill_items ibi WHERE ibi.booking_id = b.booking_id AND ibi.item_type = 'class_fee')
          AND NOT EXISTS (SELECT 1 FROM monthly_bill_items mbi WHERE mbi.booking_id = b.booking_id AND mbi.item_type = 'class_fee')";
    $stmt_active = $pdo->prepare($sql_active);
    $stmt_active->execute([$user_id, $cutoff_hours]);
    foreach ($stmt_active->fetchAll() as $item) {
        $billable_items[] = ['id' => $item['booking_id'], 'fee' => $item['booking_fee'], 'desc' => "Class Fee: " . htmlspecialchars($item['title']) . " on " . $item['class_date']];
    }

    // 2. Get unbilled penalties from cancelled bookings
    $sql_penalties = "
        SELECT b.booking_id, b.penalty_fine, c.title, c.class_date
        FROM bookings b JOIN classes c ON b.class_id = c.class_id
        WHERE b.user_id = ? AND b.status = 'cancelled' AND b.penalty_fine > 0.00
          AND NOT EXISTS (SELECT 1 FROM interim_bill_items ibi WHERE ibi.booking_id = b.booking_id AND ibi.item_type = 'penalty')
          AND NOT EXISTS (SELECT 1 FROM monthly_bill_items mbi WHERE mbi.booking_id = b.booking_id AND mbi.item_type = 'penalty')";
    $stmt_penalties = $pdo->prepare($sql_penalties);
    $stmt_penalties->execute([$user_id]);
    foreach ($stmt_penalties->fetchAll() as $item) {
        $billable_items[] = ['id' => $item['booking_id'], 'fee' => $item['penalty_fine'], 'desc' => "50% Cancellation Penalty: " . htmlspecialchars($item['title']) . " on " . $item['class_date'], 'type' => 'penalty'];
    }

    return [
        'total' => array_sum(array_column($billable_items, 'fee')),
        'items' => $billable_items
    ];
}
?>
