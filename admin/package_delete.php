<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/inventory.php';
require_role('admin');

// Deleting changes data, so it only works through a POST form that carries the CSRF token (never a plain link).
if (!is_post()) { redirect('/admin/packages.php'); }
csrf_check();

$id = post_int('id');
if ($id < 1) { flash_set('error', 'Invalid package.'); redirect('/admin/packages.php'); }

/*
 * Strategy (see delete_or_archive_package): never booked -> really deleted. Any booking history -> ARCHIVED
 * (inactive + deleted_at), because deleting would orphan booking / payment / passenger records.
 */
try {
    $r = delete_or_archive_package($id);
    switch ($r['result']) {
        case 'deleted':          flash_set('ok', 'Package "' . $r['name'] . '" deleted.'); break;
        case 'archived':         flash_set('ok', 'Package "' . $r['name'] . '" has ' . (int) $r['bookings'] . ' booking(s) on record, so it was archived instead of deleted: hidden from customers, all bookings kept. Find it under the Archived filter.'); break;
        case 'already_archived': flash_set('error', 'That package is already archived.'); break;
        default:                 flash_set('error', 'That package was already removed.');
    }
} catch (PDOException $ex) {
    error_log($ex->getMessage());
    flash_set('error', 'Could not delete the package. Nothing was changed.');
}
redirect('/admin/packages.php');
