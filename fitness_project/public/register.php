<?php require_once '../db/db.php'; require_once '../db/message_helper.php'; require_once '../includes/header.php';
if($_POST){
    // --- CNIC Validation ---
    if (empty(trim($_POST['cnic']))) {
        set_message('error', "CNIC is a required field.");
    } else {
        $c = preg_replace('/[^0-9]/', '', $_POST['cnic']);
        if (strlen($c) !== 13) {
            set_message('error', "Invalid CNIC format. It must contain 13 digits.");
        } else {
            $chk = $pdo->prepare("SELECT user_id FROM users WHERE cnic=?"); $chk->execute([$c]);
            if($chk->fetch()) {
                set_message('error', "A member with this CNIC already exists. <a href='member_login.php'>Login</a>");
            } else {
                $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
                if (!$email) {
                    set_message('error', "Please provide a valid email address.");
                } else {
                    $chk_email = $pdo->prepare("SELECT user_id FROM users WHERE email = ?");
                    $chk_email->execute([$email]);
                    if ($chk_email->fetch()) {
                        set_message('error', "This email address is already in use.");
                    } else {
                        $h=password_hash($_POST['pass'], PASSWORD_BCRYPT);
                        $pdo->prepare("INSERT INTO users (cnic, name, email, password_hash, role) VALUES (?, ?, ?, ?, ?)")->execute([$c, $_POST['name'], $email, $h, 'member']);
                        set_message('success', 'Registration successful! Please log in.');
                        header("Location: member_login.php");
                        exit;
                    }
                }
            }
        }
    }
}
?>
<div class="form-container">
    <h2 class="form-branding">Join The Club</h2>
    <p style="text-align: center; color: var(--text-secondary); margin-top: -1rem; margin-bottom: 2rem;">Create Your Member Account</p>

    <?php display_message(); ?>

    <form method="POST"><input type="text" name="name" placeholder="Full Name" required><input type="email" name="email" placeholder="Email Address" required><input type="text" name="cnic" placeholder="CNIC (e.g., 12345-1234567-1)" required><input type="password" name="pass" placeholder="Password" required><button class="btn" style="width:100%">Register</button></form>
</div>
<?php require_once '../includes/footer.php'; ?>