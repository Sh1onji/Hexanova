<?php
require_once __DIR__ . '/../includes/layout.php';
$user = require_role('customer');          // only logged-in customers get past this line

$stmt = db()->prepare('SELECT COUNT(*) FROM booking WHERE traveler_id = :uid');
$stmt->execute([':uid' => $user['id']]);
$bookingCount = (int) $stmt->fetchColumn();

page_header('My Dashboard', 'customer');
?>
<section class="card">
    <h1>Hello, <?= e($user['name']) ?>!</h1>
    <p class="muted">Signed in as <?= e($user['email']) ?></p>
    <p>You have <strong><?= $bookingCount ?></strong> booking(s).</p>
    <p class="muted small">
        Package catalog, booking and "My Bookings" pages plug into this portal (see the menu array in
        <code>includes/layout.php</code>).
    </p>
</section>
<?php page_footer();
