<?php
/**
 * Tour packages + slot inventory overview (features C + D). Admin only.
 * Shows EVERY package (inactive ones too; archived ones under the "Archived" filter) with price, slot capacity,
 * occupied and remaining slots. Slot figures cover UPCOMING departures that are not cancelled:
 *   total slots = capacity x departures, occupied = capacity - available_slots, remaining = free slots on departures that are still open.
 */
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/catalog.php';
require_role('admin');

$q       = get_str('q', 80);
$nation  = get_int('nation');
$status  = get_str('status', 10);                    // '' = active + inactive | active | inactive | archived
$page    = max(1, get_int('page', 1));
if (!in_array($status, ['active', 'inactive', 'archived'], true)) { $status = ''; }

$where  = [];
$params = [];
if ($status === 'archived')      { $where[] = 'pk.deleted_at IS NOT NULL'; }
else                             { $where[] = 'pk.deleted_at IS NULL'; }
if ($status === 'active' || $status === 'inactive') { $where[] = 'pk.package_status = ?'; $params[] = $status; }
if ($q !== '')  { $where[] = '(pk.package_name LIKE ? OR n.nation_name LIKE ?)'; $like = '%' . like_escape($q) . '%'; array_push($params, $like, $like); }
if ($nation > 0) { $where[] = 'pk.nation_id = ?'; $params[] = $nation; }
$whereSql = 'WHERE ' . implode(' AND ', $where);

// aggregate per package BEFORE joining, so a package is never counted twice
$from = 'FROM `package` pk
         JOIN nation n ON n.nation_id = pk.nation_id
         LEFT JOIN (SELECT ps.package_id, COUNT(*) AS deps,
                           SUM(pk2.max_group_size) AS total_cap,
                           SUM(GREATEST(CAST(pk2.max_group_size AS SIGNED) - ps.available_slots, 0)) AS occupied,
                           SUM(CASE WHEN ps.schedule_status = \'open\' THEN ps.available_slots ELSE 0 END) AS remaining
                      FROM package_schedule ps JOIN `package` pk2 ON pk2.package_id = ps.package_id
                     WHERE ps.departure_date >= CURDATE() AND ps.schedule_status <> \'cancelled\'
                     GROUP BY ps.package_id) i ON i.package_id = pk.package_id
         LEFT JOIN (SELECT ps.package_id, COUNT(*) AS bookings
                      FROM booking b JOIN package_schedule ps ON ps.schedule_id = b.schedule_id
                     GROUP BY ps.package_id) bk ON bk.package_id = pk.package_id ' . $whereSql;

$countStmt = db()->prepare("SELECT COUNT(*) $from");
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$pages = max(1, (int) ceil($total / PAGE_SIZE));
$page  = min($page, $pages);

$stmt = db()->prepare(
    "SELECT pk.package_id, pk.package_name, pk.rate_per_night, pk.max_group_size, pk.package_status, pk.deleted_at, n.nation_name,
            COALESCE(i.deps, 0) AS deps, COALESCE(i.total_cap, 0) AS total_cap, COALESCE(i.occupied, 0) AS occupied,
            COALESCE(i.remaining, 0) AS remaining, COALESCE(bk.bookings, 0) AS bookings
     $from ORDER BY n.nation_name, pk.package_id LIMIT ? OFFSET ?"
);
$i = 1;
foreach ($params as $val) { $stmt->bindValue($i++, $val); }
$stmt->bindValue($i++, PAGE_SIZE, PDO::PARAM_INT);
$stmt->bindValue($i,   ($page - 1) * PAGE_SIZE, PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();
$nations = nation_list();

page_header('Tour Packages', 'admin');
?>
<h1>Tour Packages &amp; Slot Inventory</h1>

<form method="get" class="filters">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search package or nation" maxlength="80">
    <select name="nation" aria-label="Nation">
        <option value="0">All nations</option>
        <?php foreach ($nations as $n): ?>
            <option value="<?= (int) $n['nation_id'] ?>" <?= $nation === (int) $n['nation_id'] ? 'selected' : '' ?>><?= e($n['nation_name']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="status" aria-label="Status">
        <option value="">Active + inactive</option>
        <option value="active"   <?= $status === 'active'   ? 'selected' : '' ?>>Active only</option>
        <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive only</option>
        <option value="archived" <?= $status === 'archived' ? 'selected' : '' ?>>Archived</option>
    </select>
    <button type="submit" class="btn">Filter</button>
    <?php if ($q !== '' || $nation > 0 || $status !== ''): ?><a class="btn btn-ghost" href="packages.php">Clear</a><?php endif; ?>
    <a class="btn btn-add" href="package_edit.php">+ Add package</a>
</form>

<p class="muted small"><?= $total ?> package(s) found.</p>

<div class="table-wrap"><table>
    <thead><tr>
        <th>Package</th><th>Nation</th><th class="num">Price / person / night</th><th class="num">Capacity per departure</th>
        <th class="num">Departures</th><th class="num">Total slots</th><th class="num">Occupied</th><th class="num">Remaining</th>
        <th>Status</th><th>Actions</th>
    </tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="10" class="muted">No packages match your search.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r):
        $archived = $r['deleted_at'] !== null;
        $deps = (int) $r['deps']; $rem = (int) $r['remaining'];
        $avail = $deps === 0 ? ['none', 'No departures'] : ($rem > 0 ? ['open', 'Available'] : ['full', 'Fully booked']); ?>
        <tr>
            <td><strong><?= e($r['package_name']) ?></strong><br><span class="muted small"><?= (int) $r['bookings'] ?> booking(s) on record</span></td>
            <td><?= e($r['nation_name']) ?></td>
            <td class="num"><?= e(peso((float) $r['rate_per_night'])) ?></td>
            <td class="num"><?= (int) $r['max_group_size'] ?></td>
            <td class="num"><?= $deps ?></td>
            <td class="num"><?= (int) $r['total_cap'] ?></td>
            <td class="num"><?= (int) $r['occupied'] ?></td>
            <td class="num"><?= $rem ?></td>
            <td>
                <?php if ($archived): ?><span class="pill pill-archived">Archived</span>
                <?php else: ?>
                    <span class="pill pill-<?= e($r['package_status']) ?>"><?= e(ucfirst($r['package_status'])) ?></span>
                    <?php if ($r['package_status'] === 'active'): ?><br><span class="pill pill-<?= e($avail[0]) ?>"><?= e($avail[1]) ?></span><?php endif; ?>
                <?php endif; ?>
            </td>
            <td class="actions">
                <?php if ($archived): ?>
                    <form method="post" action="package_status.php" class="inline">
                        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['package_id'] ?>"><input type="hidden" name="action" value="restore">
                        <button type="submit" class="btn btn-sm">Restore</button>
                    </form>
                <?php else: ?>
                    <a class="btn btn-sm" href="package_edit.php?id=<?= (int) $r['package_id'] ?>">Edit</a>
                    <a class="btn btn-sm btn-ghost-sm" href="package_slots.php?package_id=<?= (int) $r['package_id'] ?>">Slots</a>
                    <form method="post" action="package_status.php" class="inline">
                        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['package_id'] ?>">
                        <input type="hidden" name="action" value="<?= $r['package_status'] === 'active' ? 'deactivate' : 'activate' ?>">
                        <button type="submit" class="btn btn-sm <?= $r['package_status'] === 'active' ? 'btn-warn' : '' ?>"><?= $r['package_status'] === 'active' ? 'Deactivate' : 'Activate' ?></button>
                    </form>
                    <form method="post" action="package_delete.php" class="inline"
                          onsubmit="return confirm(<?= e(json_encode(
                              (int) $r['bookings'] > 0
                                  ? 'This package has ' . (int) $r['bookings'] . ' booking(s) on record, so it will be ARCHIVED (hidden from customers and from this list, bookings kept) instead of deleted.\n\nContinue?'
                                  : 'Delete "' . $r['package_name'] . '" and its departures permanently? This cannot be undone.',
                              JSON_HEX_APOS | JSON_HEX_QUOT)) ?>);">
                        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $r['package_id'] ?>">
                        <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<p class="muted small">Slot figures count upcoming departures that are not cancelled. <strong>Occupied</strong> = travelers on pending/confirmed bookings; <strong>Remaining</strong> = free slots on departures still open for booking (a closed departure keeps its slots but takes no new bookings).
Active packages with no free slot stay visible to customers as "Fully booked"; inactive packages are hidden from customers but stay here.</p>

<?php pagination($page, $pages, array_filter(['q' => $q, 'nation' => $nation ?: '', 'status' => $status], fn($v) => $v !== '')); ?>
<?php page_footer();
