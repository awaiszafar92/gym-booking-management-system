<?php
function set_message($type, $text) { $_SESSION['msg'] = ['type'=>$type, 'text'=>$text]; }
function display_message() {
    if(isset($_SESSION['msg'])) { echo "<div class='message {$_SESSION['msg']['type']}'>{$_SESSION['msg']['text']}</div>"; unset($_SESSION['msg']); }
}
?>
