<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/bookings_cancel.php';
require_role('admin');

if (!is_post()) {
    redirect('/admin/bookings.php');
}
csrf_check();

$res = cancel_booking_as_admin(post_int('booking_id'));
flash_set($res['ok'] ? 'ok' : 'error', $res['message']);
redirect('/admin/bookings.php');
