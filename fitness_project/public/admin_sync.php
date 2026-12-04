<?php
require_once '../db/auth_functions.php';
require_once '../includes/header.php';

// Secure this page for admins only
if (check_login('admin') !== true) {
    header("Location: index.php");
    exit;
}

// Handle the POST request to run the script
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'run_sync') {
    
    echo "<div style='font-family: sans-serif; padding: 20px; max-width: 700px; margin: 50px auto; border: 1px solid #ddd; border-radius: 5px;'>";
    echo "<h2>Running Configuration Sync...</h2>";
    echo "<p>This will update default admin/trainer accounts and check for database schema changes without deleting any member data.</p>";
    echo "<pre style='background: #f4f4f4; padding: 15px; border-radius: 5px; white-space: pre-wrap; word-wrap: break-word;'>";

    // Execute the setup script and capture its output
    ob_start();
    require_once '../db/setup.php';
    $output = ob_get_clean();

    echo $output; // Display the output from setup.php

    echo "</pre>";
    echo "<a href='admin_panel.php' style='display: inline-block; padding: 10px 20px; background: #28a745; color: white; text-decoration: none; border-radius: 5px;'>Back to Admin Panel</a>";
    echo "</div>";

    exit; // Stop to prevent the form from re-displaying
}

// Show the confirmation page on GET request
?>
<div class="form-container" style="max-width: 600px; text-align: center;">
    <h2 class="form-branding">Synchronize Configuration</h2>
    <p style="color: var(--text-secondary); margin-bottom: 2rem;">
        You should run this process after making any changes to the default user accounts in the <code>db/config.php</code> file.
    </p>
    <p>This is a safe operation and **will not** delete any member data, bookings, or payment history.</p>
    <form method="POST">
        <input type="hidden" name="action" value="run_sync">
        <button type="submit" class="btn btn-warning" style="width:100%; margin-top: 1rem;">Run Synchronization</button>
    </form>
</div>

<?php require_once '../includes/footer.php'; ?>