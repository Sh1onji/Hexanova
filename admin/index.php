<?php
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/kpi.php';
require_once __DIR__ . '/../includes/booking_helpers.php';
require_role('admin');

$revenue     = total_revenue();
$outstanding = outstanding_amount();
$paidCount   = paid_payment_count();
$months      = revenue_by_month(6);
$pk          = package_kpis();
$bk          = booking_kpis();

page_header('Director Dashboard', 'admin');
?>
<h1>Director Dashboard</h1>

<section class="kpis">
    <article class="kpi">
        <span class="kpi-label">Total Bookings</span>
        <strong class="kpi-value"><?= (int) $bk['total'] ?></strong>
        <span class="kpi-note"><?= (int) $bk['completed'] ?> completed &middot; <?= (int) $bk['cancelled'] ?> cancelled (<a href="bookings.php">view all</a>)</span>
    </article>
    <article class="kpi">
        <span class="kpi-label">Pending Bookings</span>
        <strong class="kpi-value"><?= (int) $bk['pending'] ?></strong>
        <span class="kpi-note">Awaiting payment/confirmation (<a href="bookings.php?status=pending">view</a>)</span>
    </article>
    <article class="kpi">
        <span class="kpi-label">Confirmed Bookings</span>
        <strong class="kpi-value"><?= (int) $bk['confirmed'] ?></strong>
        <span class="kpi-note">Upcoming trips that are confirmed (<a href="bookings.php?status=confirmed">view</a>)</span>
    </article>
    <article class="kpi">
        <span class="kpi-label">Active Packages</span>
        <strong class="kpi-value"><?= (int) $pk['active'] ?></strong>
        <span class="kpi-note"><?= (int) $pk['bookable'] ?> bookable &middot; <?= (int) $pk['fully_booked'] ?> fully booked &middot; <?= (int) $pk['inactive'] ?> inactive (<a href="packages.php">manage</a>)</span>
    </article>
    <article class="kpi kpi-accent">
        <span class="kpi-label">Total Revenue</span>
        <strong class="kpi-value"><?= e(peso($revenue)) ?></strong>
        <span class="kpi-note"><?= $paidCount ?> paid payment(s); refunded/failed excluded</span>
    </article>
    <article class="kpi">
        <span class="kpi-label">Outstanding (unpaid)</span>
        <strong class="kpi-value"><?= e(peso($outstanding)) ?></strong>
        <span class="kpi-note">Active bookings minus payments received</span>
    </article>
</section>

<section class="card">
    <h2>Revenue by month (last 6 months)</h2>
    <?php if (!$months): ?>
        <p class="muted">No paid bookings in this period.</p>
    <?php else: ?>
        <div class="table-wrap"><table>
            <thead><tr><th>Month</th><th>Paid payments</th><th class="num">Revenue</th></tr></thead>
            <tbody>
            <?php foreach ($months as $m): ?>
                <tr><td><?= e($m['month']) ?></td><td><?= (int) $m['payments'] ?></td>
                    <td class="num"><?= e(peso((float) $m['revenue'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    <?php endif; ?>
</section>
<?php page_footer();
