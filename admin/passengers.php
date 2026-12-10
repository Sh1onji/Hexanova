<?php
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

$q        = get_str('q', 80);
$status   = get_str('status', 20);      // booking_status filter
$pstatus  = get_str('pstatus', 20);     // passenger_status filter
$page     = max(1, get_int('page', 1));
$bookingStatuses   = ['pending', 'confirmed', 'cancelled', 'completed'];   // whitelists = the ENUM values
$passengerStatuses = ['confirmed', 'cancelled', 'no_show'];
if (!in_array($status,  $bookingStatuses,   true)) { $status  = ''; }
if (!in_array($pstatus, $passengerStatuses, true)) { $pstatus = ''; }

// WHERE built from placeholders only. The user's text goes into $params, never into the SQL string.
$where  = [];
$params = [];
if ($q !== '') {
    $where[] = '(t.full_name LIKE ? OR b.booking_reference LIKE ? OR t.email LIKE ?)';
    $like = '%' . like_escape($q) . '%';
    array_push($params, $like, $like, $like);
}
if ($status  !== '') { $where[] = 'b.booking_status = ?';    $params[] = $status; }
if ($pstatus !== '') { $where[] = 'bt.passenger_status = ?'; $params[] = $pstatus; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$from = 'FROM booking_traveler bt
         JOIN traveler         t  ON t.traveler_id   = bt.traveler_id
         JOIN booking          b  ON b.booking_id    = bt.booking_id
         JOIN package_schedule ps ON ps.schedule_id  = b.schedule_id
         JOIN `package`        pk ON pk.package_id   = ps.package_id ' . $whereSql;

$countStmt = db()->prepare("SELECT COUNT(*) $from");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$pages = max(1, (int) ceil($total / PAGE_SIZE));
$page  = min($page, $pages);

$stmt = db()->prepare(
    "SELECT bt.booking_traveler_id, t.full_name, t.email, t.phone_number, bt.traveler_type, bt.passenger_status,
            (b.traveler_id = bt.traveler_id) AS is_lead,
            b.booking_reference, b.booking_status, pk.package_name, ps.departure_date
     $from ORDER BY bt.booking_traveler_id DESC LIMIT ? OFFSET ?"
);
$i = 1;
foreach ($params as $val) { $stmt->bindValue($i++, $val); }
$stmt->bindValue($i++, PAGE_SIZE, PDO::PARAM_INT);
$stmt->bindValue($i,   ($page - 1) * PAGE_SIZE, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

page_header('Passenger Records', 'admin');
?>
<h1>Passenger Records</h1>

<form method="get" class="filters">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, email or booking reference" maxlength="80">
    <select name="status" aria-label="Booking status">
        <option value="">All booking statuses</option>
        <?php foreach ($bookingStatuses as $s): ?>
            <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="pstatus" aria-label="Passenger status">
        <option value="">All passenger statuses</option>
        <?php foreach ($passengerStatuses as $s): ?>
            <option value="<?= e($s) ?>" <?= $pstatus === $s ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $s))) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if ($q !== '' || $status !== '' || $pstatus !== ''): ?><a class="btn btn-ghost" href="passengers.php">Clear</a><?php endif; ?>
</form>

<p class="muted small"><?= $total ?> passenger(s) found.</p>

<div class="table-wrap"><table>
    <thead><tr>
        <th>Passenger</th><th>Email</th><th>Mobile</th><th>Type</th><th>Passenger status</th>
        <th>Booking ref</th><th>Package</th><th>Departure</th><th>Booking</th><th>Actions</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?>
        <tr><td colspan="10" class="muted">No passengers match your search.</td></tr>
    <?php endif; ?>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td><?= e($r['full_name']) ?><?php if ($r['is_lead']): ?><span class="pill pill-lead">Lead</span><?php endif; ?></td>
            <td><?= e($r['email'] ?: '-') ?></td>
            <td><?= e($r['phone_number'] ?: '-') ?></td>
            <td><?= e(ucfirst($r['traveler_type'])) ?></td>
            <td><span class="pill pill-<?= e($r['passenger_status']) ?>"><?= e(ucfirst(str_replace('_', ' ', $r['passenger_status']))) ?></span></td>
            <td><?= e($r['booking_reference']) ?></td>
            <td><?= e($r['package_name']) ?></td>
            <td><?= e($r['departure_date']) ?></td>
            <td><span class="pill pill-<?= e($r['booking_status']) ?>"><?= e(ucfirst($r['booking_status'])) ?></span></td>
            <td class="actions">
                <a class="btn btn-sm" href="passenger_edit.php?id=<?= (int) $r['booking_traveler_id'] ?>">Edit</a>
                <?php if (!$r['is_lead']): ?>
                <form method="post" action="passenger_delete.php" class="inline"
                      onsubmit="return confirm('Remove this passenger from the booking?\n\nThe booking\'s traveler count and total will be recalculated and the departure slot freed. This cannot be undone.');">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $r['booking_traveler_id'] ?>">
                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<p class="muted small">The lead booker cannot be deleted here (cancel the booking instead). To keep a record but mark a traveler as not travelling, edit the passenger and set the status to Cancelled.</p>

<?php pagination($page, $pages, array_filter(['q' => $q, 'status' => $status, 'pstatus' => $pstatus], fn($v) => $v !== '')); ?>
<?php page_footer();
