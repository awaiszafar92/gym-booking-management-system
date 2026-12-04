<?php
require_once '../db/auth_functions.php';

// --- Redirect if already logged in ---
// This is the definitive fix. It prevents logged-in users from ever seeing the login page.
if (check_login('admin')) {
    header('Location: admin_panel.php');
    exit;
} elseif (check_login('trainer')) {
    header('Location: trainer_dashboard.php');
    exit;
} elseif (check_login('member')) {
    header('Location: index.php');
    exit;
}

// The files below should only be loaded if the user is NOT logged in.
require_once '../db/db.php'; 
require_once '../db/message_helper.php'; require_once '../includes/header.php';
if($_POST){
    $id_input = trim($_POST['id']); 
    $p = $_POST['pass'];

    // Check if the input contains any letters. If so, it's an admin/trainer.
    // Otherwise, it's a member's numeric CNIC.
    if (preg_match('/[a-zA-Z]/', $id_input)) {
        // Admin or Trainer Login
        $stmt = $pdo->prepare("SELECT * FROM users WHERE (admin_id = ? AND role = 'admin') OR (trainer_id = ? AND role = 'trainer')");
        $stmt->execute([$id_input, $id_input]);
    } else {
        // Member Login
        $cnic_cleaned = preg_replace('/[^0-9]/', '', $id_input);
        $stmt = $pdo->prepare("SELECT * FROM users WHERE cnic = ? AND role = 'member'");
        $stmt->execute([$cnic_cleaned]);
    }
 
    $d = $stmt->fetch();

    // --- Automatic Banning for Unpaid Dues ---
    if ($d && $d['role'] === 'member' && $d['account_status'] === 'active') {
        // Check for any 'generated' or 'rejected' bills where the due date (7th of the month after the period_end) has passed.
        $unpaid_stmt = $pdo->prepare("SELECT bill_id FROM monthly_bills WHERE user_id = ? AND (status = 'generated' OR status = 'rejected') AND DATE(CONCAT(YEAR(period_end + INTERVAL 1 MONTH), '-', MONTH(period_end + INTERVAL 1 MONTH), '-07')) < CURDATE()");
        $unpaid_stmt->execute([$d['user_id']]);
        if ($unpaid_stmt->fetch()) {
            $pdo->prepare("UPDATE users SET account_status = 'banned' WHERE user_id = ?")->execute([$d['user_id']]);
            $d['account_status'] = 'banned'; // Update status for the current request
        }
    }

    if(!$d) set_message('error', "ID Not Found. <a href='register.php'>Register</a>");
    elseif($d['account_status']=='banned') set_message('error', "This account has been BANNED due to unclear dues or other policy violations. Please contact administration.");
    elseif(password_verify($p,$d['password_hash'])) { 
        // CRITICAL SECURITY FIX: Regenerate session ID on login to prevent session fixation.
        session_regenerate_id(true);

        $_SESSION['user_id']=$d['user_id']; 
        $_SESSION['role']=$d['role']; 
        $_SESSION['name']=$d['name']; 
        
        if ($d['role'] == 'admin') {
            $redirect_url = 'admin_panel.php';
        } elseif ($d['role'] == 'member') {
            $redirect_url = 'my_bookings.php';
        } else {
            $redirect_url = $d['role'] . '_dashboard.php'; // For trainers
        }
        header("Location: " . $redirect_url);
        exit;
    }
    else set_message('error',"Invalid Password");
}
?>
<div class="form-container">
    <h2 class="form-branding">PUCIT GYMNASIUM</h2>
    <p style="text-align: center; color: var(--text-secondary); margin-top: -1rem; margin-bottom: 2rem;">Member & Staff Login</p>
    
    <?php display_message(); ?>

    <form method="POST">
        <input type="text" name="id" placeholder="CNIC / User ID" required><input type="password" name="pass" placeholder="Password" required><button class="btn" style="width:100%">Login</button>
    </form>
    <div style="text-align: center; margin-top: 1.5rem;">
        <p>Having trouble logging in? <a href="https://mail.google.com/mail/?view=cm&fs=1&to=arslansdk0@gmail.com" target="_blank">Contact Us</a></p>
    </div>
</div>
<?php require_once '../includes/footer.php'; ?>