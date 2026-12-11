<?php
/**
 * Customer-facing package catalog (feature B + D).
 *
 * Everything shown to customers is read from the database here:
 *   - only packages with package_status = 'active' AND deleted_at IS NULL are ever returned,
 *   - "availability" comes from package_schedule (upcoming departures), NOT from package.package_status:
 *       active + slots left   -> can be booked
 *       active + no slots     -> visible, "Fully booked", cannot be booked
 *       inactive / archived   -> never returned here, and booking_create() refuses it as well.
 *   - one card renderer (render_package_card) is used by packages.php AND the nation pages
 *     (nation_packages.php), so the card design lives in one place (css/package-cards.css).
 * All queries are prepared statements; every printed value goes through e().
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';

/* ===== small helpers ===== */

/** 5800 -> "₱5,800" (the same format the old hardcoded cards used). */
function peso_sign(float $n, int $decimals = 0): string
{
    return '₱' . number_format($n, $decimals);
}

/** "2027-01-09" -> "Jan 9, 2027" */
function pretty_date(?string $ymd): string
{
    $t = $ymd ? strtotime($ymd) : false;
    return $t ? date('M j, Y', $t) : '-';
}

/**
 * Card colours per nation (same values as css/<nation>.css) so a card looks the same on the catalog page
 * as on its nation page. 'slug' is the value css/checkout.css expects in <body data-nation="...">.
 */
function nation_theme(string $nation): array
{
    static $themes = [
        'mondstadt' => ['slug' => 'monstadt',  'accent' => '#7f5af0', 'overlay' => '0, 0, 0'],
        'liyue'     => ['slug' => 'liyue',     'accent' => '#e0a72e', 'overlay' => '28, 14, 12'],
        'inazuma'   => ['slug' => 'inazuma',   'accent' => '#7f5af0', 'overlay' => '0, 0, 0'],
        'sumeru'    => ['slug' => 'sumeru',    'accent' => '#8bc34a', 'overlay' => '12, 38, 26'],
        'fontaine'  => ['slug' => 'fontaine',  'accent' => '#4fa8e8', 'overlay' => '10, 30, 66'],
        'natlan'    => ['slug' => 'natlan',    'accent' => '#ff5a1f', 'overlay' => '28, 14, 10'],
        'snezhnaya' => ['slug' => 'snezhnaya', 'accent' => '#8fc4e6', 'overlay' => '16, 24, 48'],
    ];
    return $themes[strtolower($nation)] ?? ['slug' => '', 'accent' => '#7f5af0', 'overlay' => '0, 0, 0'];
}

/** Stored image_path ("images/Name.webp") -> URL, or null when empty/invalid. Only files directly in /images are allowed. */
function package_image_url(?string $path): ?string
{
    if ($path === null || !preg_match('#^images/[^/\\\\]+\.(?:jpe?g|png|webp|avif|gif)$#i', $path)) {
        return null;
    }
    return BASE_URL . '/images/' . rawurlencode(substr($path, 7));
}

/** Picture files an admin may pick for a package (top level of /images only; no uploads, so nothing to exploit). */
function package_image_choices(): array
{
    $out = [];
    foreach (glob(__DIR__ . '/../images/*') ?: [] as $file) {
        $name = basename($file);
        if (is_file($file) && preg_match('/\.(?:jpe?g|png|webp|avif|gif)$/i', $name)) {
            $out[] = 'images/' . $name;
        }
    }
    sort($out, SORT_NATURAL | SORT_FLAG_CASE);
    return $out;
}

/* ===== filters ===== */

/** Reads and validates the catalog filters from $_GET. Anything invalid is dropped, never trusted. */
function catalog_filters_from_get(): array
{
    $f = [
        'q'      => get_str('q', 80),
        'nation' => get_int('nation'),                 // nation_id, 0 = all
        'min'    => '',
        'max'    => '',
        'avail'  => get_str('avail', 10),              // '' | 'available' | 'full'
        'nation_name' => '',                           // (nation pages only) exact nation name
    ];
    foreach (['min', 'max'] as $k) {
        $v = str_replace(',', '', get_str($k, 12));
        $f[$k] = preg_match('/^\d{1,7}(\.\d{1,2})?$/', $v) ? $v : '';
    }
    if ($f['min'] !== '' && $f['max'] !== '' && (float) $f['min'] > (float) $f['max']) {
        [$f['min'], $f['max']] = [$f['max'], $f['min']];   // a swapped range is obvious; just fix it
    }
    if (!in_array($f['avail'], ['available', 'full'], true)) {
        $f['avail'] = '';
    }
    return $f;
}

function catalog_filters_active(array $f): bool
{
    return $f['q'] !== '' || $f['nation'] > 0 || $f['min'] !== '' || $f['max'] !== '' || $f['avail'] !== '';
}

/** Every nation (for the destination dropdown). */
function nation_list(): array
{
    return db()->query('SELECT nation_id, nation_name FROM nation ORDER BY nation_name')->fetchAll();
}

/* ===== queries ===== */

/**
 * FROM/JOIN part shared by the list and count queries.
 * The availability numbers come from a per-package aggregate of UPCOMING departures:
 *   slots_left     = free slots on departures that are open for booking
 *   open_deps      = how many such departures have free slots
 *   full_deps      = upcoming departures that are sold out
 *   next_departure = first upcoming departure that still has free slots
 * Aggregating first and joining once means a package is never counted twice.
 */
function catalog_from_sql(): string
{
    return "FROM `package` pk
            JOIN nation n ON n.nation_id = pk.nation_id
            LEFT JOIN (
                SELECT package_id,
                       SUM(CASE WHEN schedule_status = 'open' THEN available_slots ELSE 0 END)                       AS slots_left,
                       SUM(CASE WHEN schedule_status = 'open' AND available_slots > 0 THEN 1 ELSE 0 END)             AS open_deps,
                       SUM(CASE WHEN schedule_status = 'full' OR (schedule_status = 'open' AND available_slots = 0) THEN 1 ELSE 0 END) AS full_deps,
                       MIN(CASE WHEN schedule_status = 'open' AND available_slots > 0 THEN departure_date END)       AS next_departure
                  FROM package_schedule
                 WHERE departure_date >= CURDATE() AND schedule_status IN ('open', 'full')
                 GROUP BY package_id
            ) av ON av.package_id = pk.package_id";
}

/** WHERE clause + positional params. The two first conditions are the "inactive packages are hidden" rule. */
function catalog_where(array $f): array
{
    $where  = ["pk.package_status = 'active'", 'pk.deleted_at IS NULL'];
    $params = [];
    if ($f['q'] !== '') {
        $where[] = '(pk.package_name LIKE ? OR pk.description LIKE ? OR n.nation_name LIKE ?)';
        $like = '%' . like_escape($f['q']) . '%';
        array_push($params, $like, $like, $like);
    }
    if ($f['nation'] > 0)         { $where[] = 'pk.nation_id = ?';          $params[] = $f['nation']; }
    if (($f['nation_name'] ?? '') !== '') { $where[] = 'n.nation_name = ?'; $params[] = $f['nation_name']; }
    if ($f['min'] !== '')         { $where[] = 'pk.rate_per_night >= ?';    $params[] = $f['min']; }
    if ($f['max'] !== '')         { $where[] = 'pk.rate_per_night <= ?';    $params[] = $f['max']; }
    if ($f['avail'] === 'available') { $where[] = 'COALESCE(av.slots_left, 0) > 0'; }
    if ($f['avail'] === 'full')      { $where[] = 'COALESCE(av.slots_left, 0) = 0'; }
    return ['WHERE ' . implode(' AND ', $where), $params];
}

function catalog_count(array $f): int
{
    [$whereSql, $params] = catalog_where($f);
    $stmt = db()->prepare('SELECT COUNT(*) ' . catalog_from_sql() . ' ' . $whereSql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function catalog_packages(array $f, int $limit = 1000, int $offset = 0): array
{
    [$whereSql, $params] = catalog_where($f);
    $stmt = db()->prepare(
        'SELECT pk.package_id, pk.package_name, pk.description, pk.image_path, pk.rate_per_night, n.nation_name,
                COALESCE(av.slots_left, 0) AS slots_left, COALESCE(av.open_deps, 0) AS open_deps,
                COALESCE(av.full_deps, 0) AS full_deps, av.next_departure '
        . catalog_from_sql() . ' ' . $whereSql . ' ORDER BY pk.package_id LIMIT ? OFFSET ?'
    );
    $i = 1;
    foreach ($params as $val) { $stmt->bindValue($i++, $val); }
    $stmt->bindValue($i++, $limit,  PDO::PARAM_INT);
    $stmt->bindValue($i,   $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/* ===== availability + card ===== */

/** 'available' (can be booked) | 'full' (visible, sold out) | 'none' (visible, no departure open for booking). */
function package_availability(array $p): string
{
    if ((int) $p['slots_left'] > 0) { return 'available'; }
    return (int) $p['full_deps'] > 0 ? 'full' : 'none';
}

/**
 * One package card. Same markup/classes as the old hardcoded cards (.pk-card > .pk-content + img) with an
 * extra .pk-meta row for the availability. $themed = true adds the nation colours inline (catalog page, where
 * cards of different nations sit side by side; a nation page already sets them on .package-box).
 */
function render_package_card(array $p, bool $themed = false): void
{
    $state  = package_availability($p);
    $slots  = (int) $p['slots_left'];
    $style  = '';
    if ($themed) {
        $t = nation_theme($p['nation_name']);
        $style = ' style="--accent:' . e($t['accent']) . ';--overlay:' . e($t['overlay']) . '"';
    }
    $img = package_image_url($p['image_path'] ?? null);
    ?>
    <article class="pk-card pk-<?= e($state) ?><?= $img ? '' : ' pk-noimg' ?>"<?= $style ?> data-package-id="<?= (int) $p['package_id'] ?>">
      <div class="pk-content">
        <strong><?= e($p['package_name']) ?></strong>
        <span><?= nl2br(e($p['description'])) ?></span>
        <div class="pk-price"><?= e(peso_sign((float) $p['rate_per_night'], fmod((float) $p['rate_per_night'], 1.0) == 0.0 ? 0 : 2)) ?> <small>/ person / night</small></div>
        <div class="pk-meta">
          <?php if ($state === 'available'): ?>
            <em class="pk-badge pk-badge-ok">Available</em>
            <b class="pk-slots<?= $slots <= 3 ? ' pk-slots-low' : '' ?>"><?= $slots <= 3 ? 'Only ' : '' ?><?= $slots ?> slot<?= $slots === 1 ? '' : 's' ?> left</b>
            <small class="pk-next"><?= (int) $p['open_deps'] ?> departure<?= (int) $p['open_deps'] === 1 ? '' : 's' ?> open &middot; next <?= e(pretty_date($p['next_departure'])) ?></small>
          <?php elseif ($state === 'full'): ?>
            <em class="pk-badge pk-badge-full">Fully booked</em>
            <small class="pk-next">All upcoming departures are sold out.</small>
          <?php else: ?>
            <em class="pk-badge pk-badge-none">No open departures</em>
            <small class="pk-next">New dates will be announced soon.</small>
          <?php endif; ?>
        </div>
        <?php if ($state === 'available'): ?>
          <a class="order-button" href="<?= e(BASE_URL) ?>/forms_payment.php?package_id=<?= (int) $p['package_id'] ?>">Order Now</a>
        <?php else: ?>
          <span class="order-button is-disabled" role="link" aria-disabled="true"><?= $state === 'full' ? 'Fully Booked' : 'Unavailable' ?></span>
        <?php endif; ?>
      </div>
      <?php if ($img): ?><img src="<?= e($img) ?>" alt="<?= e($p['package_name']) ?>" loading="lazy"><?php endif; ?>
    </article>
    <?php
}
