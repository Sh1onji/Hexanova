<?php
require_once __DIR__ . '/db.php';

/**
 * TOTAL REVENUE = sum of payment.amount where payment_status = 'paid'.
 * Pending, failed and refunded payments are not revenue. (Design paper: a booking can have several payments.)
 */
function total_revenue(): float
{
    return (float) db()->query("SELECT COALESCE(SUM(amount), 0) FROM payment WHERE payment_status = 'paid'")->fetchColumn();
}

function paid_payment_count(): int
{
    return (int) db()->query("SELECT COUNT(*) FROM payment WHERE payment_status = 'paid'")->fetchColumn();
}

/** Money still expected: total of active (pending/confirmed) bookings minus what was already paid on them. */
function outstanding_amount(): float
{
    $sql = "SELECT COALESCE(SUM(GREATEST(b.total_amount - COALESCE(p.paid, 0), 0)), 0)
              FROM booking b
              LEFT JOIN (SELECT booking_id, SUM(amount) AS paid FROM payment
                          WHERE payment_status = 'paid' GROUP BY booking_id) p ON p.booking_id = b.booking_id
             WHERE b.booking_status IN ('pending', 'confirmed')";
    return (float) db()->query($sql)->fetchColumn();
}

/** Paid revenue per month for the last $months months. */
function revenue_by_month(int $months = 6): array
{
    $stmt = db()->prepare(
        "SELECT DATE_FORMAT(payment_date, '%Y-%m') AS month, COUNT(*) AS payments, SUM(amount) AS revenue
           FROM payment
          WHERE payment_status = 'paid' AND payment_date >= DATE_SUB(CURDATE(), INTERVAL :m MONTH)
          GROUP BY month ORDER BY month DESC"
    );
    $stmt->bindValue(':m', $months, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}
