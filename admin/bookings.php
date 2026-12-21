<?php
/** All bookings: search + filter, countdown to departure, payment deadline. Admin only (read). */
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/catalog.php';
require_once __DIR__ . '/../includes/booking_helpers.php';
require_role('admin');

$q      = get_str('q', 80);
$status = get_str('status', 20);
$nation = get_int('nation');
$from   = get_str('from', 10);
$to     = get_str('to', 10);
$page   = max(1, get_int('page', 1));
$statuses = ['pending', 'confirmed', 'cancelled', 'completed'];
if (!in_array($status, $statuses, true))               { $status = ''; }
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from))       { $from = ''; }
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))         { $to = ''; }

$where = []; $params = [];
if ($q !== '') {
    $where[] = '(b.booking_reference LIKE ? OR t.full_name LIKE ? OR t.email LIKE ? OR pk.package_name LIKE ?)';
    $like = '%' . like_escape($q) . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($status !== '') { $where[] = 'b.booking_status = ?';    $params[] = $status; }
if ($nation > 0)    { $where[] = 'pk.nation_id = ?';        $params[] = $nation; }
if ($from !== '')   { $where[] = 'ps.departure_date >= ?';  $params[] = $from; }
if ($to !== '')     { $where[] = 'ps.departure_date <= ?';  $params[] = $to; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$fromSql = 'FROM booking b
            JOIN traveler t          ON t.traveler_id  = b.traveler_id
            JOIN package_schedule ps ON ps.schedule_id = b.schedule_id
            JOIN `package` pk        ON pk.package_id  = ps.package_id
            JOIN nation n            ON n.nation_id    = pk.nation_id
            LEFT JOIN (SELECT booking_id, SUM(amount) AS paid FROM payment WHERE payment_status = \'paid\' GROUP BY booking_id) py
                   ON py.booking_id = b.booking_id ' . $whereSql;

$cs = db()->prepare("SELECT COUNT(*) $fromSql");
$cs->execute($params);
$total = (int) $cs->fetchColumn();
$pages = max(1, (int) ceil($total / PAGE_SIZE));
$page  = min($page, $pages);

$stmt = db()->prepare(
    "SELECT b.booking_id, b.booking_reference, b.booking_status, b.number_of_travelers, b.total_amount,
            t.full_name, t.email, pk.package_name, n.nation_name, ps.departure_date, ps.return_date,
            b.payment_deadline, COALESCE(py.paid, 0) AS paid
     $fromSql ORDER BY (b.booking_status IN ('pending','confirmed')) DESC, ps.departure_date ASC, b.booking_id DESC LIMIT ? OFFSET ?"
);
$i = 1;
foreach ($params as $v) { $stmt->bindValue($i++, $v); }
$stmt->bindValue($i++, PAGE_SIZE, PDO::PARAM_INT);
$stmt->bindValue($i,   ($page - 1) * PAGE_SIZE, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();
$nations = nation_list();

page_header('Bookings', 'admin');
?>
<h1>Bookings</h1>

<form method="get" class="filters">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search reference, customer, email or package" maxlength="80">
    <select name="status" aria-label="Booking status">
        <option value="">All statuses</option>
        <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?>
    </select>
    <select name="nation" aria-label="Nation">
        <option value="0">All nations</option>
        <?php foreach ($nations as $nn): ?><option value="<?= (int) $nn['nation_id'] ?>" <?= $nation === (int) $nn['nation_id'] ? 'selected' : '' ?>><?= e($nn['nation_name']) ?></option><?php endforeach; ?>
    </select>
    <label class="date-field">Departs from <input type="date" name="from" value="<?= e($from) ?>"></label>
    <label class="date-field">to <input type="date" name="to" value="<?= e($to) ?>"></label>
    <button type="submit" class="btn">Filter</button>
    <?php if ($q !== '' || $status !== '' || $nation > 0 || $from !== '' || $to !== ''): ?><a class="btn btn-ghost" href="bookings.php">Clear</a><?php endif; ?>
</form>

<p class="muted small"><?= $total ?> booking(s) found.</p>

<div class="table-wrap"><table>
    <thead><tr>
        <th>Reference</th><th>Customer</th><th>Package</th><th>Departure</th><th>Countdown / Deadline</th>
        <th class="num">Travelers</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th><th>Actions</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="11" class="muted">No bookings match your search.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r):
        $total_amt = (float) $r['total_amount']; $paid = (float) $r['paid']; $bal = max(0, $total_amt - $paid);
        $cd = booking_countdown($r['departure_date'], $r['booking_status'], $bal, $r['payment_deadline']); ?>
        <tr>
            <td><strong><?= e($r['booking_reference']) ?></strong></td>
            <td><?= e($r['full_name']) ?><br><span class="muted small"><?= e($r['email'] ?: '-') ?></span></td>
            <td><?= e($r['package_name']) ?><br><span class="muted small"><?= e($r['nation_name']) ?></span></td>
            <td><?= e(pretty_date($r['departure_date'])) ?><br><span class="muted small">to <?= e(pretty_date($r['return_date'])) ?></span></td>
            <td>
                <span class="pill pill-<?= e($cd['class']) ?>"><?= e($cd['label']) ?></span>
                <?php if ($cd['deadline_label'] !== ''): ?><br><span class="pill pill-<?= e($cd['deadline_class']) ?>"><?= e($cd['deadline_label']) ?></span><?php endif; ?>
            </td>
            <td class="num"><?= (int) $r['number_of_travelers'] ?></td>
            <td class="num"><?= e(peso($total_amt)) ?></td>
            <td class="num"><?= e(peso($paid)) ?></td>
            <td class="num"><?= e(peso($bal)) ?></td>
            <td><span class="pill pill-<?= e($r['booking_status']) ?>"><?= e(ucfirst($r['booking_status'])) ?></span></td>
            <td class="actions">
                <?php if ($bal > 0 && $r['booking_status'] === 'pending'): ?>
                    <form method="post" action="payment_complete.php" class="inline"
                          onsubmit="return confirm('Mark this payment complete and confirm booking <?= e($r['booking_reference']) ?>?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="booking_id" value="<?= (int) $r['booking_id'] ?>">
                        <button type="submit" class="btn btn-sm">Mark paid</button>
                    </form>
                <?php endif; ?>
                <?php if (in_array($r['booking_status'], ['pending', 'confirmed'], true)): ?>
                    <form method="post" action="booking_cancel.php" class="inline"
                          onsubmit="return confirm('Cancel booking <?= e($r['booking_reference']) ?>? This cannot be undone.');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="booking_id" value="<?= (int) $r['booking_id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger">Cancel</button>
                    </form>
                <?php endif; ?>
                <?php if ($r['booking_status'] === 'cancelled'): ?>
                    <form method="post" action="booking_delete.php" class="inline"
                          onsubmit="return confirm('Delete cancelled booking <?= e($r['booking_reference']) ?>? This cannot be undone.');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="booking_id" value="<?= (int) $r['booking_id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                    </form>
                <?php endif; ?>
                <a class="btn btn-sm" href="passengers.php?q=<?= e(urlencode($r['booking_reference'])) ?>">Passengers</a>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<?php pagination($page, $pages, array_filter(['q' => $q, 'status' => $status, 'nation' => $nation ?: '', 'from' => $from, 'to' => $to], fn($v) => $v !== '')); ?>
<?php page_footer();
