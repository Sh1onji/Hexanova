<?php
function cancel_booking(int $travelerId, int $bookingId): array
{
    $pdo = db();
    try {
        $pdo->beginTransaction();

        // Lock the booking and its departure row; only the lead booker's own booking matches.
        $stmt = $pdo->prepare(
            'SELECT b.booking_reference, b.number_of_travelers, b.booking_status, b.schedule_id,
                    (s.departure_date > CURDATE()) AS is_future
               FROM booking b
               JOIN package_schedule s ON s.schedule_id = b.schedule_id
              WHERE b.booking_id = :b AND b.traveler_id = :t
              FOR UPDATE'
        );
        $stmt->execute([':b' => $bookingId, ':t' => $travelerId]);
        $bk = $stmt->fetch();

        if (!$bk) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Booking not found.'];
        }
        if (!in_array($bk['booking_status'], ['pending', 'confirmed'], true)) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'This booking can no longer be cancelled.'];
        }
        if (!(int)$bk['is_future']) {
            $pdo->rollBack();
            return ['ok' => false, 'message' => 'Bookings cannot be cancelled on or after the departure date.'];
        }

        $pdo->prepare("UPDATE booking SET booking_status = 'cancelled' WHERE booking_id = :b")
            ->execute([':b' => $bookingId]);

        $pdo->prepare("UPDATE booking_traveler SET passenger_status = 'cancelled' WHERE booking_id = :b")
            ->execute([':b' => $bookingId]);

        // Give the slots back (never above the package capacity) and reopen a full departure.
        $pdo->prepare(
            "UPDATE package_schedule s
               JOIN `package` p ON p.package_id = s.package_id
                SET s.available_slots = LEAST(CAST(s.available_slots AS UNSIGNED) + :n, p.max_group_size),
                    s.schedule_status = IF(s.schedule_status = 'full', 'open', s.schedule_status)
              WHERE s.schedule_id = :s"
        )->execute([':n' => (int)$bk['number_of_travelers'], ':s' => (int)$bk['schedule_id']]);

        // Cancelled bookings must not remain counted as paid revenue.
        $pdo->prepare(
            "UPDATE payment
                SET payment_status = CASE payment_status
                        WHEN 'paid' THEN 'failed'
                        WHEN 'pending' THEN 'failed'
                        ELSE payment_status END
              WHERE booking_id = :b"
        )->execute([':b' => $bookingId]);

        $pdo->commit();

        return ['ok' => true, 'message' => 'Booking ' . $bk['booking_reference'] . ' was cancelled.'];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('cancel_booking failed: ' . $ex->getMessage());
        return ['ok' => false, 'message' => 'Something went wrong. Nothing was changed.'];
    }
}
