<?php
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

if (!is_post()) {
    redirect('/admin/bookings.php');
}
csrf_check();

$bookingId = post_int('booking_id');
$pdo = db();
try {
    $pdo->beginTransaction();
    $stmt = $pdo->prepare(
        "SELECT booking_id, booking_reference
           FROM booking
          WHERE booking_id = :b AND booking_status = 'cancelled'
          FOR UPDATE"
    );
    $stmt->execute([':b' => $bookingId]);
    $booking = $stmt->fetch();

    if (!$booking) {
        $pdo->rollBack();
        flash_set('error', 'Only a cancelled booking can be deleted.');
    } else {
        $pdo->prepare('DELETE FROM booking WHERE booking_id = :b')
            ->execute([':b' => $bookingId]);
        $pdo->commit();
        flash_set('ok', 'Cancelled booking ' . $booking['booking_reference'] . ' was deleted.');
    }
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('admin booking_delete failed: ' . $ex->getMessage());
    flash_set('error', 'The booking could not be deleted. Nothing was changed.');
}

redirect('/admin/bookings.php');
