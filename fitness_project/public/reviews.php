<?php
require_once '../db/auth_functions.php';
require_once '../db/message_helper.php';

// --- Rating Feature Disabled ---
// This feature has been removed. Redirect users back to their dashboard.
set_message('info', 'The class rating feature is no longer available.');
header("Location: my_bookings.php");
exit;
?>