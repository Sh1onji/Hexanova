<?php
/** My Bookings: the logged-in customer's own bookings with search, status filter and countdown/deadline. */
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/booking_helpers.php';
require_once __DIR__ . '/../includes/catalog.php';
require_role('customer');

$me     = my_traveler_id();
$q      = get_str('q', 80);
$status = get_str('status', 20);
$statuses = ['pending', 'confirmed', 'cancelled', 'completed'];
if (!in_array($status, $statuses, true)) { $status = ''; }

$where = ['b.traveler_id = ?']; $params = [$me];
if ($q !== '') {
    $where[] = '(b.booking_reference LIKE ? OR pk.package_name LIKE ? OR n.nation_name LIKE ?)';
    $like = '%' . like_escape($q) . '%';
    array_push($params, $like, $like, $like);
}
if ($status !== '') { $where[] = 'b.booking_status = ?'; $params[] = $status; }

$stmt = db()->prepare(
    "SELECT b.booking_id, b.booking_reference, b.booking_status, b.number_of_travelers, b.total_amount,
            pk.package_name, pk.image_path, n.nation_name, ps.departure_date, ps.return_date, b.payment_deadline, COALESCE(py.paid, 0) AS paid
       FROM booking b
       JOIN package_schedule ps ON ps.schedule_id = b.schedule_id
       JOIN `package` pk        ON pk.package_id  = ps.package_id
       JOIN nation n            ON n.nation_id    = pk.nation_id
       LEFT JOIN (SELECT booking_id, SUM(amount) AS paid FROM payment WHERE payment_status = 'paid' GROUP BY booking_id) py
              ON py.booking_id = b.booking_id
      WHERE " . implode(' AND ', $where) . "
      ORDER BY (b.booking_status IN ('pending','confirmed')) DESC, ps.departure_date ASC, b.booking_id DESC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

page_header('My Bookings', 'customer', true);
?>
<h1>My Bookings</h1>

<form method="get" class="filters">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search reference, package or nation" maxlength="80">
    <select name="status" aria-label="Booking status">
        <option value="">All statuses</option>
        <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if ($q !== '' || $status !== ''): ?><a class="btn btn-ghost" href="bookings.php">Clear</a><?php endif; ?>
</form>

<?php if (!$rows): ?>
    <section class="card"><p class="muted"><?= ($q !== '' || $status !== '') ? 'No bookings match your search.' : 'You have no bookings yet.' ?></p></section>
<?php endif; ?>

<?php foreach ($rows as $r):
    $bal = max(0, (float) $r['total_amount'] - (float) $r['paid']);
    $cd  = booking_countdown($r['departure_date'], $r['booking_status'], $bal, $r['payment_deadline']); ?>
    <section class="card">
        <h2><?= e($r['package_name']) ?> <span class="muted small">&middot; <?= e($r['nation_name']) ?></span></h2>
        <p>
            <span class="pill pill-<?= e($r['booking_status']) ?>"><?= e(ucfirst($r['booking_status'])) ?></span>
            <span class="pill pill-<?= e($cd['class']) ?>"><?= e($cd['label']) ?></span>
            <?php if ($cd['deadline_label'] !== ''): ?><span class="pill pill-<?= e($cd['deadline_class']) ?>"><?= e($cd['deadline_label']) ?></span><?php endif; ?>
        </p>
        <p class="muted">
            Ref <strong><?= e($r['booking_reference']) ?></strong> &middot;
            <?= e(pretty_date($r['departure_date'])) ?> to <?= e(pretty_date($r['return_date'])) ?> &middot;
            <?= (int) $r['number_of_travelers'] ?> traveler(s)
        </p>
        <p>Total <strong><?= e(peso((float) $r['total_amount'])) ?></strong> &middot; Paid <?= e(peso((float) $r['paid'])) ?> &middot; Balance <?= e(peso($bal)) ?></p>
        <a class="btn btn-sm" href="booking_view.php?id=<?= (int) $r['booking_id'] ?>">View &amp; manage passengers</a>
    </section>
<?php endforeach; ?>
<?php page_footer();
