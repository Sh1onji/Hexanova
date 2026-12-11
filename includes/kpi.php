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

/**
 * ACTIVE PACKAGES KPI. 'active' = package_status 'active' and not archived (what customers can see).
 * 'bookable' = active AND at least one upcoming open departure with free slots; 'fully_booked' = active but none;
 * 'inactive' = switched off by the Director (still managed in the admin, hidden from customers). Archived packages are not counted.
 */
function package_kpis(): array
{
    $row = db()->query(
        "SELECT SUM(pk.package_status = 'active')   AS active,
                SUM(pk.package_status = 'inactive') AS inactive,
                SUM(pk.package_status = 'active' AND COALESCE(av.slots_left, 0) > 0)  AS bookable,
                SUM(pk.package_status = 'active' AND COALESCE(av.slots_left, 0) = 0)  AS fully_booked
           FROM `package` pk
           LEFT JOIN (SELECT package_id, SUM(CASE WHEN schedule_status = 'open' THEN available_slots ELSE 0 END) AS slots_left
                        FROM package_schedule WHERE departure_date >= CURDATE() AND schedule_status IN ('open', 'full')
                       GROUP BY package_id) av ON av.package_id = pk.package_id
          WHERE pk.deleted_at IS NULL"
    )->fetch();
    return array_map('intval', $row ?: ['active' => 0, 'inactive' => 0, 'bookable' => 0, 'fully_booked' => 0]);
}
