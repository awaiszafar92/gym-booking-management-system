<?php
// This file acts as a safe, user-friendly gateway to the setup script.

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check for a specific action to run the setup
    if (isset($_POST['action']) && $_POST['action'] === 'run_setup') {
        
        echo "<div style='font-family: sans-serif; padding: 20px; max-width: 700px; margin: 50px auto; border: 1px solid #ddd; border-radius: 5px;'>";
        echo "<h2>Starting Installation...</h2>";
        echo "<pre style='background: #f4f4f4; padding: 15px; border-radius: 5px; white-space: pre-wrap; word-wrap: break-word;'>";

        // Execute the setup script and capture its output
        ob_start();
        require_once '../db/setup.php';
        $output = ob_get_clean();

        echo $output; // Display the output from setup.php

        echo "</pre>";
        echo "<p>Installation complete. You will be redirected to the homepage shortly.</p>";
        echo "<a href='index.php' style='display: inline-block; padding: 10px 20px; background: #28a745; color: white; text-decoration: none; border-radius: 5px;'>Go to Homepage</a>";
        echo "</div>";

        // We exit here to prevent the form from showing again.
        exit;
    }
}

// If it's a GET request, show the welcome screen.
require_once '../includes/header.php';
?>

<div class="form-container" style="max-width: 600px; text-align: center;">
    <h2 class="form-branding">Welcome to PUCIT GYM</h2>
    <p style="color: var(--text-secondary); margin-bottom: 2rem;">
        Thank you for choosing our system. It looks like this is the first time you're running the project.
    </p>
    <p>
        Click the button below to set up the database and install the application.
    </p>
    <form method="POST">
        <input type="hidden" name="action" value="run_setup">
        <button type="submit" class="btn" style="width:100%; margin-top: 1rem;">Install Now</button>
    </form>
</div>

<?php require_once '../includes/footer.php'; ?>