<?php
require_once '../db/auth_functions.php';
require_once '../db/db.php';
require_once '../includes/header.php';
require_once '../db/message_helper.php';

// 1. Secure the page for authorized admins only
if (check_login('admin') !== true) {
    header("Location: member_login.php");
    exit;
}

$user_id_to_edit = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

// 2. Authorization Check: Ensure admin has verified password in this session
if (empty($_SESSION['edit_user_authorized']) || $_SESSION['edit_user_authorized'] != $user_id_to_edit) {
    set_message('error', 'Authorization required to edit user data.');
    header("Location: admin_users.php");
    exit;
}

// 3. Fetch user data for the form
$stmt = $pdo->prepare("SELECT * FROM users WHERE user_id = ?");
$stmt->execute([$user_id_to_edit]);
$user = $stmt->fetch();

if (!$user) {
    set_message('error', 'User not found.');
    header("Location: admin_users.php");
    exit;
}

// 4. Handle form submission to update data
if ($_POST) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        set_message('error', 'Invalid request.');
    } else {
        try {
            $name = trim($_POST['name']);
            $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
            $unique_id = trim($_POST['unique_id']);

            if (empty($name) || !$email || empty($unique_id)) {
                throw new Exception("Name, Email, and Unique ID are required.");
            }

            // Check for duplicate email/ID against OTHER users
            $id_column = ($user['role'] === 'member') ? 'cnic' : (($user['role'] === 'admin') ? 'admin_id' : 'trainer_id');
            $chk_stmt = $pdo->prepare("SELECT user_id FROM users WHERE (email = ? OR $id_column = ?) AND user_id != ?");
            $chk_stmt->execute([$email, $unique_id, $user_id_to_edit]);
            if ($chk_stmt->fetch()) {
                throw new Exception("The Email or Unique ID is already in use by another account.");
            }

            $sql = "UPDATE users SET name = ?, email = ?, $id_column = ? WHERE user_id = ?";
            $pdo->prepare($sql)->execute([$name, $email, $unique_id, $user_id_to_edit]);

            unset($_SESSION['edit_user_authorized']); // Clear authorization after successful edit
            set_message('success', "User details for '$name' updated successfully.");
            header("Location: admin_users.php");
            exit;

        } catch (Exception $e) {
            set_message('error', 'Update failed: ' . $e->getMessage());
        }
    }
    header("Location: admin_edit_user.php?id=" . $user_id_to_edit);
    exit;
}
?>

<div class="form-container">
    <h2 class="form-branding">Editing User: <?php echo htmlspecialchars($user['name']); ?></h2>
    <?php display_message(); ?>
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <div class="form-group">
            <label>Full Name:</label>
            <input type="text" name="name" value="<?php echo htmlspecialchars($user['name']); ?>" required>
        </div>
        <div class="form-group">
            <label>Email Address:</label>
            <input type="email" name="email" value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" required>
        </div>
        <div class="form-group">
            <label>Unique ID (<?php echo $user['role'] === 'member' ? 'CNIC' : 'Staff ID'; ?>):</label>
            <input type="text" name="unique_id" value="<?php echo htmlspecialchars($user['cnic'] ?? $user['admin_id'] ?? $user['trainer_id']); ?>" required>
        </div>
        <button class="btn" style="width:100%;">Save Changes</button>
    </form>
</div>

<?php require_once '../includes/footer.php'; ?>