<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/inventory.php';
require_role('admin');

if (!is_post()) {
    redirect('/admin/bookings.php');
}
csrf_check();

$res = complete_booking_payment(post_int('booking_id'));
flash_set($res['ok'] ? 'ok' : 'error', $res['ok']
    ? 'Booking ' . $res['reference'] . ' payment is complete and the booking is confirmed.'
    : $res['error']);
redirect('/admin/bookings.php');
