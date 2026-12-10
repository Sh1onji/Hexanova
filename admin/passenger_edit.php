<?php
require_once __DIR__ . '/../includes/layout.php';
require_role('admin');

$id = is_post() ? post_int('id') : get_int('id');          // booking_traveler_id
if ($id < 1) { redirect('/admin/passengers.php'); }

$stmt = db()->prepare(
    'SELECT bt.booking_traveler_id, bt.traveler_id, bt.traveler_type, bt.passenger_status,
            t.full_name, t.email, t.phone_number, (t.password_hash IS NOT NULL) AS has_account,
            (b.traveler_id = bt.traveler_id) AS is_lead, b.booking_reference, b.booking_status
       FROM booking_traveler bt
       JOIN traveler t ON t.traveler_id = bt.traveler_id
       JOIN booking  b ON b.booking_id  = bt.booking_id
      WHERE bt.booking_traveler_id = :id'
);
$stmt->execute([':id' => $id]);
$p = $stmt->fetch();
if (!$p) {
    flash_set('error', 'That passenger no longer exists.');
    redirect('/admin/passengers.php');
}

$types    = ['adult', 'child', 'infant'];
$statuses = ['confirmed', 'cancelled', 'no_show'];
$errors   = [];
$form = [
    'full_name'     => $p['full_name'],
    'email'         => (string) $p['email'],
    'phone_number'  => (string) $p['phone_number'],
    'traveler_type' => $p['traveler_type'],
    'passenger_status' => $p['passenger_status'],
];

if (is_post()) {
    csrf_check();
    $form['full_name']        = post_str('full_name', 60);
    $form['phone_number']     = normalize_phone(post_str('phone_number', 20));
    $form['traveler_type']    = post_str('traveler_type', 10);
    $form['passenger_status'] = post_str('passenger_status', 12);
    // Accounts keep their own email: changing it here could lock the customer out or hijack the login.
    $form['email'] = $p['has_account'] ? (string) $p['email'] : post_str('email', 100);

    if (!valid_name($form['full_name'])) $errors[] = 'Please enter the passenger\'s full name.';
    if (!in_array($form['traveler_type'], $types, true))        $errors[] = 'Choose a traveler type from the list.';
    if (!in_array($form['passenger_status'], $statuses, true))  $errors[] = 'Choose a passenger status from the list.';

    // Design paper: email and mobile are required for the lead booker, optional for other travelers.
    if ($form['email'] === '') {
        if ($p['is_lead']) $errors[] = 'The lead booker needs an email address.';
    } elseif (!valid_email($form['email'])) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($form['phone_number'] === '') {
        if ($p['is_lead']) $errors[] = 'The lead booker needs a mobile number.';
    } elseif (!valid_phone($form['phone_number'])) {
        $errors[] = 'Enter a valid mobile number, e.g., 09123456789.';
    }

    if (!$errors && $form['email'] !== '' && !$p['has_account']) {
        $dup = db()->prepare('SELECT 1 FROM traveler WHERE email = :e AND traveler_id <> :id LIMIT 1');
        $dup->execute([':e' => $form['email'], ':id' => $p['traveler_id']]);
        if ($dup->fetch()) $errors[] = 'Another traveler already uses that email.';
    }

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE traveler SET full_name = :n, email = :e, phone_number = :ph WHERE traveler_id = :tid')
                ->execute([':n' => $form['full_name'], ':e' => $form['email'] === '' ? null : $form['email'],
                           ':ph' => $form['phone_number'] === '' ? null : $form['phone_number'], ':tid' => $p['traveler_id']]);
            $pdo->prepare('UPDATE booking_traveler SET traveler_type = :ty, passenger_status = :st WHERE booking_traveler_id = :id')
                ->execute([':ty' => $form['traveler_type'], ':st' => $form['passenger_status'], ':id' => $id]);
            $pdo->commit();
            flash_set('ok', 'Passenger record updated.');
            redirect('/admin/passengers.php');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log($ex->getMessage());
            $errors[] = $ex->getCode() === '23000' ? 'Another traveler already uses that email.' : 'Could not save. Please try again.';
        }
    }
}

page_header('Edit Passenger', 'admin');
?>
<h1>Edit passenger</h1>
<p class="muted">Booking <strong><?= e($p['booking_reference']) ?></strong> -
   <span class="pill pill-<?= e($p['booking_status']) ?>"><?= e(ucfirst($p['booking_status'])) ?></span>
   <?php if ($p['is_lead']): ?><span class="pill pill-lead">Lead booker</span><?php endif; ?></p>

<section class="card narrow">
    <?php foreach ($errors as $err): ?><div class="alert alert-error" role="alert"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $id ?>">

        <label for="full_name">Full name</label>
        <input type="text" id="full_name" name="full_name" value="<?= e($form['full_name']) ?>" maxlength="60" required>

        <label for="email">Email <?= $p['is_lead'] ? '' : '<span class="muted small">(optional)</span>' ?></label>
        <input type="email" id="email" name="email" value="<?= e($form['email']) ?>" maxlength="100"
               <?= $p['has_account'] ? 'readonly' : '' ?>>
        <?php if ($p['has_account']): ?><p class="muted small">This traveler has a login account, so the email can only be changed by them.</p><?php endif; ?>

        <label for="phone_number">Mobile number <?= $p['is_lead'] ? '' : '<span class="muted small">(optional)</span>' ?></label>
        <input type="tel" id="phone_number" name="phone_number" value="<?= e($form['phone_number']) ?>" placeholder="09123456789" maxlength="20">

        <label for="traveler_type">Traveler type</label>
        <select id="traveler_type" name="traveler_type" required>
            <?php foreach ($types as $t): ?>
                <option value="<?= e($t) ?>" <?= $form['traveler_type'] === $t ? 'selected' : '' ?>><?= e(ucfirst($t)) ?></option>
            <?php endforeach; ?>
        </select>

        <label for="passenger_status">Passenger status</label>
        <select id="passenger_status" name="passenger_status" required>
            <?php foreach ($statuses as $s): ?>
                <option value="<?= e($s) ?>" <?= $form['passenger_status'] === $s ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $s))) ?></option>
            <?php endforeach; ?>
        </select>

        <div class="row">
            <button type="submit" class="btn">Save changes</button>
            <a class="btn btn-ghost" href="passengers.php">Cancel</a>
        </div>
    </form>
</section>
<?php page_footer();
