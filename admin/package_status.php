<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/inventory.php';
require_role('admin');

// Changes data, so POST + CSRF only (never a plain link). Only the status flag changes: bookings and slots are untouched.
if (!is_post()) { redirect('/admin/packages.php'); }
csrf_check();

$id     = post_int('id');
$action = post_str('action', 12);
if ($id < 1) { flash_set('error', 'Invalid package.'); redirect('/admin/packages.php'); }

$err = set_package_status($id, $action);
if ($err !== null) {
    flash_set('error', $err);
} else {
    flash_set('ok', ['activate' => 'Package activated: customers can see and book it.',
                     'deactivate' => 'Package deactivated: hidden from customers and cannot be booked. Existing bookings are kept.',
                     'restore' => 'Package restored (inactive). Activate it when it should go live again.'][$action]);
}
redirect('/admin/packages.php' . ($action === 'restore' ? '?status=inactive' : ''));
