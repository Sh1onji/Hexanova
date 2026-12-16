<?php
/** One of MY bookings: live countdown, payment deadline, passenger records (read + update companions). */
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/booking_helpers.php';
require_role('customer');

$me = my_traveler_id();
$id = is_post() ? post_int('booking_id') : get_int('id');

function load_my_booking(int $id, int $me)
{
    $s = db()->prepare(
        "SELECT b.booking_id, b.booking_reference, b.booking_status, b.number_of_travelers, b.total_amount, b.payment_deadline,
                pk.package_name, n.nation_name, ps.departure_date, ps.return_date,
                (SELECT COALESCE(SUM(amount), 0) FROM payment WHERE booking_id = b.booking_id AND payment_status = 'paid') AS paid
           FROM booking b
           JOIN package_schedule ps ON ps.schedule_id = b.schedule_id
           JOIN `package` pk        ON pk.package_id  = ps.package_id
           JOIN nation n            ON n.nation_id    = pk.nation_id
          WHERE b.booking_id = :id AND b.traveler_id = :me"       // ownership check: only the lead booker's own booking
    );
    $s->execute([':id' => $id, ':me' => $me]);
    return $s->fetch();
}

$b = $id > 0 ? load_my_booking($id, $me) : false;
if (!$b) { flash_set('error', 'Booking not found.'); redirect('/customer/bookings.php'); }

$editable = in_array($b['booking_status'], ['pending', 'confirmed'], true) && $b['departure_date'] >= date('Y-m-d');
$types = ['adult', 'child', 'infant'];

if (is_post()) {
    csrf_check();
    $btId = post_int('bt_id');
    $name = post_str('full_name', 60);
    $ph   = normalize_phone(post_str('phone_number', 20));
    $type = post_str('traveler_type', 10);

    $s = db()->prepare(
        'SELECT bt.traveler_id, t.password_hash,
                (SELECT COUNT(*) FROM booking_traveler x WHERE x.traveler_id = bt.traveler_id) AS uses
           FROM booking_traveler bt JOIN traveler t ON t.traveler_id = bt.traveler_id
          WHERE bt.booking_traveler_id = :bt AND bt.booking_id = :b'
    );
    $s->execute([':bt' => $btId, ':b' => $b['booking_id']]);
    $p = $s->fetch();

    if (!$editable)                                  { flash_set('error', 'This booking can no longer be edited.'); }
    elseif (!$p)                                     { flash_set('error', 'Passenger not found on this booking.'); }
    elseif ((int) $p['traveler_id'] === $me)         { flash_set('error', 'Update your own details from your profile.'); }
    elseif ($p['password_hash'] !== null || (int) $p['uses'] > 1) { flash_set('error', 'This passenger is linked to another account or booking and cannot be changed here.'); }
    elseif (!valid_name($name))                      { flash_set('error', 'Please enter the passenger\'s full name.'); }
    elseif (!in_array($type, $types, true))          { flash_set('error', 'Choose a traveler type from the list.'); }
    elseif ($ph !== '' && !valid_phone($ph))         { flash_set('error', 'Enter a valid mobile number, e.g., 09123456789.'); }
    else {
        try {
            $pdo = db(); $pdo->beginTransaction();
            $pdo->prepare('UPDATE traveler SET full_name = :n, phone_number = :ph WHERE traveler_id = :t')
                ->execute([':n' => $name, ':ph' => $ph === '' ? null : $ph, ':t' => $p['traveler_id']]);
            $pdo->prepare('UPDATE booking_traveler SET traveler_type = :ty WHERE booking_traveler_id = :bt')
                ->execute([':ty' => $type, ':bt' => $btId]);
            $pdo->commit();
            flash_set('ok', 'Passenger details updated.');
        } catch (PDOException $ex) {
            if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
            error_log($ex->getMessage());
            flash_set('error', 'Could not save. Please try again.');
        }
    }
    redirect('/customer/booking_view.php?id=' . (int) $b['booking_id']);
}

$ps = db()->prepare(
    'SELECT bt.booking_traveler_id, bt.traveler_type, bt.passenger_status, t.traveler_id, t.full_name, t.email, t.phone_number,
            (t.password_hash IS NOT NULL) AS has_account,
            (SELECT COUNT(*) FROM booking_traveler x WHERE x.traveler_id = bt.traveler_id) AS uses
       FROM booking_traveler bt JOIN traveler t ON t.traveler_id = bt.traveler_id
      WHERE bt.booking_id = :b ORDER BY (t.traveler_id = :me) DESC, bt.booking_traveler_id'
);
$ps->execute([':b' => $b['booking_id'], ':me' => $me]);
$passengers = $ps->fetchAll();

$bal = max(0, (float) $b['total_amount'] - (float) $b['paid']);
$cd  = booking_countdown($b['departure_date'], $b['booking_status'], $bal, $b['payment_deadline']);

page_header('Booking ' . $b['booking_reference'], 'customer');
?>
<h1><?= e($b['package_name']) ?> <span class="muted small">&middot; <?= e($b['nation_name']) ?></span></h1>
<p><a href="bookings.php">&laquo; My bookings</a></p>

<section class="card">
    <p>
        <span class="pill pill-<?= e($b['booking_status']) ?>"><?= e(ucfirst($b['booking_status'])) ?></span>
        <span class="pill pill-<?= e($cd['class']) ?>"><?= e($cd['label']) ?></span>
        <?php if ($cd['deadline_label'] !== ''): ?><span class="pill pill-<?= e($cd['deadline_class']) ?>"><?= e($cd['deadline_label']) ?></span><?php endif; ?>
    </p>
    <?php if ($cd['days'] >= 0 && $b['booking_status'] !== 'cancelled' && $b['booking_status'] !== 'completed'): ?>
        <p>Time until departure: <strong data-countdown="<?= e($cd['iso']) ?>"><?= (int) $cd['days'] ?> days</strong></p>
    <?php endif; ?>
    <?php if ($cd['deadline_iso']): ?>
        <p>Time left to pay: <strong data-countdown="<?= e($cd['deadline_iso']) ?>" data-expired="Overdue"></strong></p>
    <?php endif; ?>
    <p class="muted">Reference <strong><?= e($b['booking_reference']) ?></strong> &middot;
       <?= e(pretty_date($b['departure_date'])) ?> to <?= e(pretty_date($b['return_date'])) ?> &middot; <?= (int) $b['number_of_travelers'] ?> traveler(s)</p>
    <p>Total <strong><?= e(peso((float) $b['total_amount'])) ?></strong> &middot; Paid <?= e(peso((float) $b['paid'])) ?> &middot; Balance <?= e(peso($bal)) ?></p>
</section>

<section class="card">
    <h2>Passenger records</h2>
    <?php if (!$editable): ?><p class="muted small">This booking is <?= e($b['booking_status']) ?> or already departed, so passenger details are read-only.</p><?php endif; ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>Mobile</th><th>Type</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($passengers as $p):
            $isLead = (int) $p['traveler_id'] === $me;
            $canEdit = $editable && !$isLead && !$p['has_account'] && (int) $p['uses'] === 1;
            $fid = 'pf' . (int) $p['booking_traveler_id']; ?>
            <tr>
            <?php if ($canEdit): ?>
                <td><input form="<?= $fid ?>" type="text" name="full_name" value="<?= e($p['full_name']) ?>" maxlength="60" required aria-label="Full name"></td>
                <td><input form="<?= $fid ?>" type="tel" name="phone_number" value="<?= e((string) $p['phone_number']) ?>" maxlength="20" placeholder="09123456789" aria-label="Mobile"></td>
                <td><select form="<?= $fid ?>" name="traveler_type" aria-label="Type">
                    <?php foreach ($types as $t): ?><option value="<?= e($t) ?>" <?= $p['traveler_type'] === $t ? 'selected' : '' ?>><?= e(ucfirst($t)) ?></option><?php endforeach; ?>
                </select></td>
            <?php else: ?>
                <td><?= e($p['full_name']) ?><?= $isLead ? ' <span class="pill pill-lead">Lead</span>' : '' ?></td>
                <td><?= e($p['phone_number'] ?: '-') ?></td>
                <td><?= e(ucfirst($p['traveler_type'])) ?></td>
            <?php endif; ?>
                <td><span class="pill pill-<?= e($p['passenger_status']) ?>"><?= e(ucfirst(str_replace('_', ' ', $p['passenger_status']))) ?></span></td>
                <td class="actions">
                    <?php if ($canEdit): ?>
                    <form id="<?= $fid ?>" method="post" class="inline">
                        <?= csrf_field() ?><input type="hidden" name="booking_id" value="<?= (int) $b['booking_id'] ?>">
                        <input type="hidden" name="bt_id" value="<?= (int) $p['booking_traveler_id'] ?>">
                        <button type="submit" class="btn btn-sm">Save</button>
                    </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
<script src="<?= e(BASE_URL) ?>/js/countdown.js" defer></script>
<?php page_footer();
