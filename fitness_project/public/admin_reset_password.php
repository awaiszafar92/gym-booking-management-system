<?php require_once '../db/auth_functions.php'; require_once '../db/db.php'; require_once '../includes/header.php';

if(check_login('admin') !== true) die("Access Denied");

if($_POST && isset($_GET['id'])){
    // CSRF Check
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        die("Invalid CSRF token.");
    }
    $h=password_hash($_POST['np'], PASSWORD_BCRYPT);
    $pdo->prepare("UPDATE users SET password_hash=? WHERE user_id=?")->execute([$h, $_GET['id']]);
    echo "<div class='message success'>Password updated successfully for user ID {$_GET['id']}.</div>";
}
?>
<h2>Reset User Password</h2>
<p>You are resetting the password for user ID: <strong><?php echo htmlspecialchars($_GET['id'] ?? ''); ?></strong></p>
<form method="POST"><input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>"><input type="text" name="np" placeholder="Enter New Password"><button class="btn">Update Password</button></form>
<?php require_once '../includes/footer.php'; ?>