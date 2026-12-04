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

if ($_POST) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        set_message('error', 'Invalid request.');
    } else {
        try {
            $name = trim($_POST['name']);
            $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
            $unique_id = trim($_POST['unique_id']);
            $password = $_POST['pass'];
            $role = in_array($_POST['role'], ['admin', 'trainer']) ? $_POST['role'] : null;

            if (empty($name) || empty($unique_id) || empty($password) || !$role || !$email) {
                throw new Exception("All fields are required.");
            }
            if (strlen($password) < 6) {
                throw new Exception("Password must be at least 6 characters long.");
            }

            $id_column = ($role === 'admin') ? 'admin_id' : 'trainer_id';

            // Check if ID or email is already taken
            $chk_stmt = $pdo->prepare("SELECT user_id FROM users WHERE $id_column = ? OR email = ?");
            $chk_stmt->execute([$unique_id, $email]);
            if ($chk_stmt->fetch()) {
                throw new Exception("The Unique ID or Email is already in use.");
            }

            $password_hash = password_hash($password, PASSWORD_BCRYPT);
            $specialty = ($role === 'trainer') ? trim($_POST['specialty']) : null;

            $sql = "INSERT INTO users (name, email, $id_column, password_hash, role, specialty) VALUES (?, ?, ?, ?, ?, ?)";
            $pdo->prepare($sql)->execute([$name, $email, $unique_id, $password_hash, $role, $specialty]);

            set_message('success', "User '$name' created successfully.");
            header("Location: admin_users.php");
            exit;

        } catch (Exception $e) {
            set_message('error', 'Failed to create user: ' . $e->getMessage());
        }
    }
    header("Location: admin_add_user.php");
    exit;
}
?>

<div class="form-container">
    <h2 class="form-branding">Add New Staff</h2>
    <?php display_message(); ?>
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <div class="form-group">
            <label>Role:</label>
            <select name="role" required style="width:100%; padding: 12px; background: var(--bg-primary); border: 1px solid var(--border-color); color: var(--text-primary); border-radius: 5px;"><option value="trainer">Trainer</option><option value="admin">Admin</option></select>
        </div>
        <input type="text" name="name" placeholder="Full Name" required>
        <input type="email" name="email" placeholder="Email Address" required>
        <input type="text" name="unique_id" placeholder="Unique ID (e.g., BSEF24M5XX)" required>
        <input type="text" name="specialty" placeholder="Specialty (for Trainers only)">
        <input type="password" name="pass" placeholder="Password (min. 6 characters)" required>
        <button class="btn" style="width:100%;">Create User</button>
    </form>
</div>

<?php require_once '../includes/footer.php'; ?>