<?php require_once '../db/auth_functions.php'; require_once '../db/db.php'; require_once '../includes/header.php';
require_once '../db/message_helper.php';

enforce_secure_page(); // Add security enforcement

// Secure the page: Ensure only logged-in members can access it.
if (check_login('member') !== true) {
    header("Location: member_login.php");
    exit;
}

$uid = $_SESSION['user_id'];

if($_POST){ 
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        set_message('error', 'Invalid request. Please try again.');
    } else {
        try {
            // --- Data Collection and Validation ---
            $name = trim(filter_input(INPUT_POST, 'n', FILTER_SANITIZE_SPECIAL_CHARS));
            $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
            $new_pass = $_POST['pass'];
            $confirm_pass = $_POST['pass_confirm'];

            if (!$email) {
                throw new Exception("A valid email address is required.");
            }

            // Check if the new email is already taken by another user
            $email_chk = $pdo->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ?");
            $email_chk->execute([$email, $uid]);
            if ($email_chk->fetch()) {
                throw new Exception("That email address is already in use by another account.");
            }

            // --- Dynamic Query Building ---
            $sql_parts = ["name = ?", "email = ?"];
            $params = [$name, $email];

            // --- Password Update Logic ---
            if (!empty($new_pass)) {
                if ($new_pass !== $confirm_pass) {
                    throw new Exception("New passwords do not match.");
                }
                if (strlen($new_pass) < 6) {
                    throw new Exception("Password must be at least 6 characters long.");
                }
                
                $sql_parts[] = "password_hash = ?";
                $params[] = password_hash($new_pass, PASSWORD_BCRYPT);
            }

            $params[] = $uid; // Add user_id for the WHERE clause
            $sql = "UPDATE users SET " . implode(", ", $sql_parts) . " WHERE user_id = ?";
            
            $pdo->prepare($sql)->execute($params); 
            set_message('success', 'Profile updated successfully.');

        } catch (Exception $e) {
            set_message('error', 'Update failed: ' . $e->getMessage());
        }
    }
    header("Location: profile.php");
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
$stmt->execute([$uid]);
$u = $stmt->fetch();
?>
<h2>Edit Profile</h2>
<?php display_message(); ?>
<form method="POST" class="styled-form">
    <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
    <div class="form-group">
        <label for="name">Full Name:</label>
        <input type="text" id="name" name="n" value="<?php echo htmlspecialchars($u['name']); ?>" required>
    </div>
    <div class="form-group">
        <label for="email">Email Address:</label>
        <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($u['email'] ?? ''); ?>" required placeholder="your.email@example.com">
    </div>
    <hr style="border-color: var(--border-color); margin: 2rem 0;">
    <p style="color: var(--text-secondary);">Leave password fields blank to keep your current password.</p>
    <div class="form-group">
        <label for="pass">New Password:</label>
        <input type="password" id="pass" name="pass" placeholder="Enter new password (min. 6 characters)">
    </div>
    <div class="form-group">
        <label for="pass_confirm">Confirm New Password:</label>
        <input type="password" id="pass_confirm" name="pass_confirm" placeholder="Confirm new password">
    </div>
    <button class="btn">Save Changes</button>
</form>
<?php require_once '../includes/footer.php'; ?>