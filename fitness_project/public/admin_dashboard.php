<?php
require_once '../db/auth_functions.php';

// This is an old, deprecated dashboard. All logic has been moved to admin_panel.php.
// This redirect ensures any old links or bookmarks work correctly.
header("Location: admin_panel.php", true, 301); // Use a 301 redirect for permanent move
exit; // Ensure no further code is executed
?>