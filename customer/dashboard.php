<?php
require_once __DIR__ . '/../includes/layout.php';
$user = require_role('customer');          // only logged-in customers get past this line

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$stmt = db()->prepare(
    'SELECT b.booking_id, b.booking_reference, b.booking_date, b.number_of_travelers,
            b.total_amount, b.booking_status, s.departure_date, s.return_date, p.package_name,
            (SELECT payment_status FROM payment WHERE booking_id = b.booking_id
              ORDER BY payment_id DESC LIMIT 1) AS payment_status
       FROM booking b
       JOIN package_schedule s ON s.schedule_id = b.schedule_id
       JOIN `package` p ON p.package_id = s.package_id
      WHERE b.traveler_id = :uid
      ORDER BY b.booking_date DESC, b.booking_id DESC'
);
$stmt->execute([':uid' => $user['id']]);
$bookings = $stmt->fetchAll();
$today = date('Y-m-d');

page_header('My Dashboard', 'customer');
?>
<section class="card">
    <h1>Hello, <?= e($user['name']) ?>!</h1>
    <p class="muted">Signed in as <?= e($user['email']) ?></p>
    <?php
        $active = count(array_filter($bookings, fn($b) => in_array($b['booking_status'], ['pending', 'confirmed'], true)));
        $cancelled = count(array_filter($bookings, fn($b) => $b['booking_status'] === 'cancelled'));
    ?>
    <p>You have <strong><?= $active ?></strong> active booking(s)<?= $cancelled ? ' (' . $cancelled . ' cancelled)' : '' ?>.</p>
</section>

<?php if ($flash): ?>
    <div class="alert <?= $flash['ok'] ? '' : 'alert-error' ?>" role="alert"><?= e($flash['message']) ?></div>
<?php endif; ?>

<section class="card">
    <h2>My bookings</h2>
    <?php if (!$bookings): ?>
        <p class="muted">No bookings yet. Browse the <a href="../packages.php">packages</a> to book a trip.</p>
    <?php else: ?>
        <div style="overflow-x:auto;">
        <table style="width:100%;border-collapse:collapse;text-align:left;">
            <thead>
                <tr>
                    <th>Reference</th><th>Package</th><th>Departure</th><th>Travelers</th>
                    <th>Total</th><th>Status</th><th>Payment</th><th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($bookings as $b):
                $canCancel = in_array($b['booking_status'], ['pending', 'confirmed'], true)
                             && $b['departure_date'] > $today; ?>
                <tr>
                    <td><a href="../confirmation.php?ref=<?= e(urlencode($b['booking_reference'])) ?>"><?= e($b['booking_reference']) ?></a></td>
                    <td><?= e($b['package_name']) ?></td>
                    <td><?= e($b['departure_date']) ?> &rarr; <?= e($b['return_date']) ?></td>
                    <td><?= (int)$b['number_of_travelers'] ?></td>
                    <td>PHP <?= e(number_format((float)$b['total_amount'], 2)) ?></td>
                    <td><?= e(ucfirst($b['booking_status'])) ?></td>
                    <td><?= e(ucfirst((string)$b['payment_status'])) ?></td>
                    <td>
                        <?php if ($canCancel): ?>
                            <form method="post" action="booking_cancel.php"
                                  onsubmit="return confirm('Cancel booking <?= e($b['booking_reference']) ?>? This cannot be undone.');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                                <button type="submit" class="btn">Cancel</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</section>
<?php page_footer();
