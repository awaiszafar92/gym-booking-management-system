<?php
require_once '../db/auth_functions.php';
require_once '../db/db.php';
require_once '../includes/header.php';
require_once '../db/message_helper.php';

// 1. Secure the page for admins only
if (check_login('admin') !== true) {
    header("Location: member_login.php");
    exit;
}

$user_id_to_edit = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$user_id_to_edit) {
    header("Location: admin_users.php");
    exit;
}

// 2. Fetch user details to show who is being edited
$stmt = $pdo->prepare("SELECT user_id, name, password_hash FROM users WHERE user_id = ?");
$stmt->execute([$user_id_to_edit]);
$user = $stmt->fetch();

if (!$user) {
    set_message('error', 'User not found.');
    header("Location: admin_users.php");
    exit;
}

// 3. Handle password verification
if ($_POST) {
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        set_message('error', 'Invalid request.');
    } elseif (password_verify($_POST['pass'], $user['password_hash'])) {
        // Password is correct! Authorize the edit session.
        $_SESSION['edit_user_authorized'] = $user_id_to_edit;
        header("Location: admin_edit_user.php?id=" . $user_id_to_edit);
        exit;
    } else {
        set_message('error', 'Incorrect password. Verification failed.');
    }
    header("Location: admin_edit_user_auth.php?id=" . $user_id_to_edit);
    exit;
}
?>

<div class="form-container">
    <h2 class="form-branding">Authorize Edit</h2>
    <p style="text-align: center; color: var(--text-secondary); margin-top: -1rem; margin-bottom: 2rem;">
        To edit the profile of <strong><?php echo htmlspecialchars($user['name']); ?></strong>, please enter their current password for verification.
    </p>
    <?php display_message(); ?>
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
        <input type="password" name="pass" placeholder="Enter User's Password" required>
        <button class="btn" style="width:100%;">Verify & Proceed to Edit</button>
    </form>
</div>

<?php require_once '../includes/footer.php'; ?>