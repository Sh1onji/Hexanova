<?php
/** Shared helpers for My Bookings, countdown/deadline and booking KPIs. Require this after includes/auth.php. */

/** traveler_id of the logged-in customer (the session user's 'id', same as forms_payment.php uses). */
function my_traveler_id(): int
{
    $u = current_user();
    return (int) ($u['id'] ?? 0);
}

/**
 * Countdown to departure + payment deadline (booking.payment_deadline).
 * Returns: days, label, class (pill modifier), iso (departure, for live JS),
 *          deadline_label, deadline_class, deadline_iso (null when no payment is due).
 */
function booking_countdown(string $departure, string $status, float $balance, ?string $paymentDeadline = null): array
{
    $today = new DateTimeImmutable('today');
    $dep   = new DateTimeImmutable($departure);
    $days  = (int) $today->diff($dep)->format('%r%a');
    $out = ['days' => $days, 'label' => '-', 'class' => 'closed', 'iso' => $dep->format('Y-m-d\T00:00:00'),
            'deadline_label' => '', 'deadline_class' => 'closed', 'deadline_iso' => null];

    if (in_array($status, ['cancelled', 'completed'], true)) { return $out; }

    if ($days < 0)       { $out['label'] = 'Departed';      $out['class'] = 'closed'; }
    elseif ($days === 0) { $out['label'] = 'Departs today'; $out['class'] = 'full'; }
    else                 { $out['label'] = $days . ' day' . ($days === 1 ? '' : 's') . ' to go'; $out['class'] = $days <= 7 ? 'full' : 'open'; }

    // payment deadline only matters while the booking is pending and money is still owed
    if ($status === 'pending' && $balance > 0 && $paymentDeadline) {
        $dl   = new DateTimeImmutable($paymentDeadline);
        $secs = $dl->getTimestamp() - time();
        $out['deadline_iso'] = $dl->format('Y-m-d\TH:i:s');
        if ($secs < 0) {
            $out['deadline_label'] = 'Payment overdue (was due ' . $dl->format('M j, Y g:i A') . ')'; $out['deadline_class'] = 'cancelled';
        } elseif ($secs < 86400) {
            $hrs = max(1, (int) ceil($secs / 3600));
            $out['deadline_label'] = 'Pay within ' . $hrs . ' hour' . ($hrs === 1 ? '' : 's') . ' (by ' . $dl->format('M j, g:i A') . ')'; $out['deadline_class'] = 'full';
        } else {
            $d = (int) floor($secs / 86400);
            $out['deadline_label'] = 'Pay within ' . $d . ' day' . ($d === 1 ? '' : 's') . ' (by ' . $dl->format('M j, Y g:i A') . ')'; $out['deadline_class'] = $d <= 3 ? 'full' : 'open';
        }
    }
    return $out;
}

/** Booking counts for the director dashboard. */
function booking_kpis(): array
{
    $r = db()->query("SELECT COUNT(*) AS total,
                             COALESCE(SUM(booking_status = 'pending'), 0)   AS pending,
                             COALESCE(SUM(booking_status = 'confirmed'), 0) AS confirmed,
                             COALESCE(SUM(booking_status = 'cancelled'), 0) AS cancelled,
                             COALESCE(SUM(booking_status = 'completed'), 0) AS completed
                        FROM booking")->fetch();
    return array_map('intval', $r);
}
