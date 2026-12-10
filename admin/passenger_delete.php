<?php
require_once __DIR__ . '/../includes/auth.php';
require_role('admin');

// Deleting changes data, so it only works through a POST form that carries the CSRF token (never a plain link).
if (!is_post()) { redirect('/admin/passengers.php'); }
csrf_check();

$id = post_int('id');                       // booking_traveler_id
if ($id < 1) { flash_set('error', 'Invalid passenger.'); redirect('/admin/passengers.php'); }

/*
 * Design paper rule: booking.number_of_travelers must equal the number of booking_traveler rows, and
 * total_amount = rate_per_night x travelers x nights. So removing a passenger must, in ONE transaction:
 *   1) delete the booking_traveler row        2) lower number_of_travelers and recompute total_amount
 *   3) give the slot back to the departure (active bookings only)
 *   4) delete the traveler row too if it was only a companion with no account and no other bookings
 */
$pdo = db();
try {
    $pdo->beginTransaction();

    $sel = $pdo->prepare(
        'SELECT bt.booking_id, bt.traveler_id, b.traveler_id AS lead_id, b.number_of_travelers, b.booking_status,
                b.schedule_id, pk.rate_per_night, pk.max_group_size, DATEDIFF(ps.return_date, ps.departure_date) AS nights
           FROM booking_traveler bt
           JOIN booking          b  ON b.booking_id   = bt.booking_id
           JOIN package_schedule ps ON ps.schedule_id = b.schedule_id
           JOIN `package`        pk ON pk.package_id  = ps.package_id
          WHERE bt.booking_traveler_id = :id FOR UPDATE'
    );
    $sel->execute([':id' => $id]);
    $row = $sel->fetch();

    if (!$row) {
        $pdo->rollBack();
        flash_set('error', 'That passenger was already removed.');
        redirect('/admin/passengers.php');
    }
    if ((int) $row['traveler_id'] === (int) $row['lead_id']) {
        $pdo->rollBack();
        flash_set('error', 'The lead booker cannot be deleted. Cancel the booking instead.');
        redirect('/admin/passengers.php');
    }

    $pdo->prepare('DELETE FROM booking_traveler WHERE booking_traveler_id = :id')->execute([':id' => $id]);

    $newCount = max(1, (int) $row['number_of_travelers'] - 1);
    $newTotal = round((float) $row['rate_per_night'] * $newCount * (int) $row['nights'], 2);
    $pdo->prepare('UPDATE booking SET number_of_travelers = :n, total_amount = :t WHERE booking_id = :b')
        ->execute([':n' => $newCount, ':t' => $newTotal, ':b' => $row['booking_id']]);

    if (in_array($row['booking_status'], ['pending', 'confirmed'], true)) {
        $pdo->prepare("UPDATE package_schedule
                          SET available_slots = LEAST(available_slots + 1, :mx),
                              schedule_status = IF(schedule_status = 'full', 'open', schedule_status)
                        WHERE schedule_id = :s")
            ->execute([':mx' => $row['max_group_size'], ':s' => $row['schedule_id']]);
    }

    $pdo->prepare(
        'DELETE FROM traveler
          WHERE traveler_id = :t1 AND password_hash IS NULL
            AND NOT EXISTS (SELECT 1 FROM booking_traveler x WHERE x.traveler_id = :t2)
            AND NOT EXISTS (SELECT 1 FROM booking y WHERE y.traveler_id = :t3)'
    )->execute([':t1' => $row['traveler_id'], ':t2' => $row['traveler_id'], ':t3' => $row['traveler_id']]);

    $paid = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM payment WHERE booking_id = :b AND payment_status = 'paid'");
    $paid->execute([':b' => $row['booking_id']]);
    $paidAmount = (float) $paid->fetchColumn();

    $pdo->commit();

    $msg = 'Passenger removed. Booking now has ' . $newCount . ' traveler(s), total ' . peso($newTotal) . '.';
    if ($paidAmount > $newTotal) {
        $msg .= ' Note: ' . peso($paidAmount) . ' was already paid, so a refund of ' . peso($paidAmount - $newTotal) . ' may be due.';
    }
    flash_set('ok', $msg);
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log($ex->getMessage());
    flash_set('error', 'Could not delete the passenger. Nothing was changed.');
}
redirect('/admin/passengers.php');
