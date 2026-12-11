<?php
/** Add or edit a tour package (feature C: CREATE / UPDATE, feature D: status). Admin only. ?id=N edits, no id adds. */
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/inventory.php';
require_role('admin');

$id = is_post() ? post_int('id') : get_int('id');            // 0 = new package
$pkg = null;
if ($id > 0) {
    $stmt = db()->prepare('SELECT * FROM `package` WHERE package_id = :id');
    $stmt->execute([':id' => $id]);
    $pkg = $stmt->fetch();
    if (!$pkg) { flash_set('error', 'That package no longer exists.'); redirect('/admin/packages.php'); }
    if ($pkg['deleted_at'] !== null) { flash_set('error', 'Archived packages cannot be edited. Restore it first.'); redirect('/admin/packages.php'); }
}

$errors = [];
$form = $pkg ? [
    'nation_id' => (int) $pkg['nation_id'], 'package_name' => $pkg['package_name'], 'description' => $pkg['description'],
    'image_path' => (string) $pkg['image_path'], 'rate_per_night' => number_format((float) $pkg['rate_per_night'], 2, '.', ''),
    'max_group_size' => (string) $pkg['max_group_size'], 'package_status' => $pkg['package_status'], 'dep_date' => '', 'nights' => '4',
] : [
    'nation_id' => 0, 'package_name' => '', 'description' => '', 'image_path' => '', 'rate_per_night' => '',
    'max_group_size' => '10', 'package_status' => 'active', 'dep_date' => '', 'nights' => '4',
];

if (is_post()) {
    csrf_check();
    [$clean, $errors] = package_form_from_post($pkg ? $id : null);
    $form = array_merge($form, $clean);
    if (!$errors) {
        if ($pkg) {
            $err = update_package($id, $clean);
            if ($err === null) { flash_set('ok', 'Package "' . $clean['package_name'] . '" updated.'); redirect('/admin/packages.php'); }
            $errors[] = $err;
        } else {
            try {
                $newId = create_package($clean);
                flash_set('ok', 'Package "' . $clean['package_name'] . '" created.' . ($clean['dep_date'] === '' ? ' It has no departures yet: add them under Slots so customers can book it.' : ''));
                redirect($clean['dep_date'] === '' ? '/admin/package_slots.php?package_id=' . $newId : '/admin/packages.php');
            } catch (PDOException $ex) {
                error_log($ex->getMessage());
                $errors[] = 'Could not save the package. Please try again.';
            }
        }
    }
}

// inventory snapshot for the edit page (upcoming departures)
$inv = null;
if ($pkg) {
    $s = db()->prepare("SELECT COUNT(*) AS deps, COALESCE(SUM(GREATEST(CAST(:cap AS SIGNED) - available_slots, 0)), 0) AS occupied,
                               COALESCE(SUM(CASE WHEN schedule_status = 'open' THEN available_slots ELSE 0 END), 0) AS remaining
                          FROM package_schedule WHERE package_id = :id AND departure_date >= CURDATE() AND schedule_status <> 'cancelled'");
    $s->execute([':cap' => (int) $pkg['max_group_size'], ':id' => $id]);
    $inv = $s->fetch();
}
$nations = nation_list();
$images  = package_image_choices();

page_header($pkg ? 'Edit Package' : 'Add Package', 'admin');
?>
<h1><?= $pkg ? 'Edit package' : 'Add package' ?></h1>
<?php if ($pkg): ?>
<p class="muted">
    <?= (int) $inv['deps'] ?> upcoming departure(s) &middot; <?= (int) $inv['occupied'] ?> slot(s) occupied &middot; <?= (int) $inv['remaining'] ?> open slot(s) remaining.
    <a href="package_slots.php?package_id=<?= (int) $id ?>">Manage departures &amp; slots</a>
</p>
<?php endif; ?>

<section class="card">
    <?php foreach ($errors as $err): ?><div class="alert alert-error" role="alert"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">
        <div class="form-grid">
            <div>
                <label for="nation_id">Destination (nation)</label>
                <select id="nation_id" name="nation_id" required>
                    <option value="">Choose a nation</option>
                    <?php foreach ($nations as $n): ?>
                        <option value="<?= (int) $n['nation_id'] ?>" <?= (int) $form['nation_id'] === (int) $n['nation_id'] ? 'selected' : '' ?>><?= e($n['nation_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="package_name">Package name</label>
                <input type="text" id="package_name" name="package_name" value="<?= e($form['package_name']) ?>" maxlength="100" required>
            </div>
            <div class="span-2">
                <label for="description">Description</label>
                <textarea id="description" name="description" rows="5" maxlength="2000" required><?= e($form['description']) ?></textarea>
            </div>
            <div>
                <label for="rate_per_night">Price per person per night (PHP)</label>
                <input type="text" id="rate_per_night" name="rate_per_night" value="<?= e($form['rate_per_night']) ?>" inputmode="decimal" placeholder="5000.00" required>
                <p class="muted small">Applies to new bookings only. Existing bookings keep the price they were made at.</p>
            </div>
            <div>
                <label for="max_group_size">Slot capacity per departure</label>
                <input type="number" id="max_group_size" name="max_group_size" value="<?= e($form['max_group_size']) ?>" min="1" max="<?= (int) PACKAGE_MAX_SLOTS ?>" required>
                <p class="muted small">Every departure of this package gets this many slots (1-<?= (int) PACKAGE_MAX_SLOTS ?>). Cannot go below what is already booked.</p>
            </div>
            <div>
                <label for="package_status">Status</label>
                <select id="package_status" name="package_status" required>
                    <option value="active"   <?= $form['package_status'] === 'active'   ? 'selected' : '' ?>>Active (visible to customers)</option>
                    <option value="inactive" <?= $form['package_status'] === 'inactive' ? 'selected' : '' ?>>Inactive (hidden, cannot be booked)</option>
                </select>
            </div>
            <div>
                <label for="image_path">Card picture</label>
                <select id="image_path" name="image_path">
                    <option value="">No picture</option>
                    <?php foreach ($images as $im): ?>
                        <option value="<?= e($im) ?>" <?= $form['image_path'] === $im ? 'selected' : '' ?>><?= e(substr($im, 7)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (!$pkg): ?>
            <div>
                <label for="dep_date">First departure date <span class="muted small">(optional)</span></label>
                <input type="date" id="dep_date" name="dep_date" value="<?= e($form['dep_date']) ?>" min="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>">
            </div>
            <div>
                <label for="nights">Nights for that departure</label>
                <input type="number" id="nights" name="nights" value="<?= e($form['nights']) ?>" min="1" max="30">
            </div>
            <?php endif; ?>
        </div>
        <div class="row">
            <button type="submit" class="btn"><?= $pkg ? 'Save changes' : 'Create package' ?></button>
            <a class="btn btn-ghost" href="packages.php">Cancel</a>
        </div>
    </form>
</section>
<?php page_footer();
