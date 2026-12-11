<?php
/**
 * Slot inventory of ONE package: its departures with capacity / occupied / available (feature C).
 * Add a departure, close/reopen it (stops new bookings, keeps existing ones), or delete it if nobody ever booked it.
 */
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/inventory.php';
require_role('admin');

$packageId = is_post() ? post_int('package_id') : get_int('package_id');
$stmt = db()->prepare('SELECT p.package_id, p.package_name, p.max_group_size, p.package_status, p.deleted_at, n.nation_name
                         FROM `package` p JOIN nation n ON n.nation_id = p.nation_id WHERE p.package_id = :id');
$stmt->execute([':id' => $packageId]);
$pkg = $stmt->fetch();
if (!$pkg || $pkg['deleted_at'] !== null) { flash_set('error', 'That package is not available.'); redirect('/admin/packages.php'); }

$back = '/admin/package_slots.php?package_id=' . (int) $packageId;
if (is_post()) {
    csrf_check();
    $action = post_str('action', 10);
    $sid    = post_int('schedule_id');
    if ($action === 'add') {
        $err = add_departure($packageId, post_str('dep_date', 10), post_int('nights'));
        $err === null ? flash_set('ok', 'Departure added with ' . (int) $pkg['max_group_size'] . ' open slots.') : flash_set('error', $err);
    } elseif ($action === 'delete') {
        $err = delete_departure($packageId, $sid);
        $err === null ? flash_set('ok', 'Departure deleted.') : flash_set('error', $err);
    } elseif ($action === 'close' || $action === 'reopen') {
        $err = set_departure_status($packageId, $sid, $action);
        $err === null ? flash_set('ok', $action === 'close' ? 'Departure closed to new bookings.' : 'Departure reopened.') : flash_set('error', $err);
    } else {
        flash_set('error', 'Unknown action.');
    }
    redirect($back);
}

$deps = db()->prepare(
    "SELECT ps.schedule_id, ps.departure_date, ps.return_date, DATEDIFF(ps.return_date, ps.departure_date) AS nights,
            ps.available_slots, ps.schedule_status, (ps.departure_date < CURDATE()) AS past,
            COALESCE(bk.bookings, 0) AS bookings, COALESCE(bk.travelers, 0) AS travelers
       FROM package_schedule ps
       LEFT JOIN (SELECT schedule_id, COUNT(*) AS bookings,
                         SUM(CASE WHEN booking_status IN ('pending', 'confirmed') THEN number_of_travelers ELSE 0 END) AS travelers
                    FROM booking GROUP BY schedule_id) bk ON bk.schedule_id = ps.schedule_id
      WHERE ps.package_id = :id ORDER BY ps.departure_date"
);
$deps->execute([':id' => $packageId]);
$rows = $deps->fetchAll();
$cap = (int) $pkg['max_group_size'];

page_header('Slots: ' . $pkg['package_name'], 'admin');
?>
<h1>Slot inventory: <?= e($pkg['package_name']) ?></h1>
<p class="muted"><?= e($pkg['nation_name']) ?> &middot; capacity <strong><?= $cap ?></strong> slots per departure &middot;
    <span class="pill pill-<?= e($pkg['package_status']) ?>"><?= e(ucfirst($pkg['package_status'])) ?></span>
    &middot; <a href="package_edit.php?id=<?= (int) $packageId ?>">Edit package / capacity</a> &middot; <a href="packages.php">&laquo; All packages</a></p>

<div class="table-wrap"><table>
    <thead><tr><th>Departure</th><th>Return</th><th class="num">Nights</th><th class="num">Capacity</th><th class="num">Occupied</th>
        <th class="num">Available</th><th class="num">Bookings</th><th>Status</th><th>Actions</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="9" class="muted">No departures yet. Add one below so customers can book this package.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): $occupied = max(0, $cap - (int) $r['available_slots']); ?>
        <tr>
            <td><?= e(pretty_date($r['departure_date'])) ?><?= $r['past'] ? ' <span class="muted small">(past)</span>' : '' ?></td>
            <td><?= e(pretty_date($r['return_date'])) ?></td>
            <td class="num"><?= (int) $r['nights'] ?></td>
            <td class="num"><?= $cap ?></td>
            <td class="num"><?= $occupied ?></td>
            <td class="num"><?= (int) $r['available_slots'] ?></td>
            <td class="num"><?= (int) $r['bookings'] ?></td>
            <td><span class="pill pill-<?= e($r['schedule_status']) ?>"><?= e(ucfirst($r['schedule_status'])) ?></span></td>
            <td class="actions">
                <?php if ($r['schedule_status'] !== 'cancelled'): ?>
                <form method="post" class="inline">
                    <?= csrf_field() ?><input type="hidden" name="package_id" value="<?= (int) $packageId ?>"><input type="hidden" name="schedule_id" value="<?= (int) $r['schedule_id'] ?>">
                    <input type="hidden" name="action" value="<?= $r['schedule_status'] === 'closed' ? 'reopen' : 'close' ?>">
                    <button type="submit" class="btn btn-sm <?= $r['schedule_status'] === 'closed' ? '' : 'btn-warn' ?>"><?= $r['schedule_status'] === 'closed' ? 'Reopen' : 'Close' ?></button>
                </form>
                <?php endif; ?>
                <?php if ((int) $r['bookings'] === 0): ?>
                <form method="post" class="inline" onsubmit="return confirm('Delete this departure? This cannot be undone.');">
                    <?= csrf_field() ?><input type="hidden" name="package_id" value="<?= (int) $packageId ?>"><input type="hidden" name="schedule_id" value="<?= (int) $r['schedule_id'] ?>">
                    <input type="hidden" name="action" value="delete">
                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<p class="muted small">Occupied = capacity minus available. A departure with booking history cannot be deleted; close it to stop new bookings. Full departures reopen automatically when a slot is freed.</p>

<section class="card narrow">
    <h2>Add departure</h2>
    <form method="post">
        <?= csrf_field() ?><input type="hidden" name="package_id" value="<?= (int) $packageId ?>"><input type="hidden" name="action" value="add">
        <label for="dep_date">Departure date</label>
        <input type="date" id="dep_date" name="dep_date" min="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>" required>
        <label for="nights">Nights</label>
        <input type="number" id="nights" name="nights" value="4" min="1" max="30" required>
        <button type="submit" class="btn">Add departure (<?= $cap ?> slots)</button>
    </form>
</section>
<?php page_footer();
