<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/bookings_cancel.php';
$user = require_role('customer');

if (!is_post()) {
    redirect('/customer/dashboard.php');
    exit;
}
csrf_check();

$res = cancel_booking((int)$user['id'], (int)($_POST['booking_id'] ?? 0));
flash_set($res['ok'] ? 'ok' : 'error', $res['message']);
redirect('/customer/dashboard.php');
exit;
