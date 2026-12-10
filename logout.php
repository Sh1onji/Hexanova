<?php
require_once __DIR__ . '/includes/auth.php';

if (is_post()) {
    csrf_check();
    auth_logout();
    session_start();                       // fresh session just to carry the message
    flash_set('ok', 'You have been logged out.');
}
redirect('/login.php');
