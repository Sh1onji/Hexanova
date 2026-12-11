<?php
/**
 * Booking confirmation + invoice (feature A). Read from the database by booking reference, and only for the
 * logged-in customer who made the booking. Reached by redirect after a successful booking, so refreshing the page
 * can never submit the booking again.
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/inventory.php';

$user = require_role('customer');
$inv  = booking_invoice(get_str('ref', 20), (int) $user['id']);
if (!$inv) { http_response_code(404); }
$b = $inv['booking'] ?? null;
$theme = $b ? nation_theme($b['nation_name']) : ['slug' => ''];
$img   = $b ? package_image_url($b['image_path']) : null;

site_header($b ? 'Booking ' . $b['booking_reference'] : 'Booking not found', ['checkout.css', 'catalog.css'], $theme['slug']);
?>
<main class="checkout confirm">
    <div class="crumbs">
        <span>1. Choose package</span><span>2. Details &amp; payment</span><span class="on">3. Confirmation</span>
    </div>
<?php if (!$inv): ?>
    <div class="notice">We could not find that booking in your account. <a href="<?= e(BASE_URL) ?>/packages.php">Browse packages</a></div>
<?php else:
    $pay = $inv['payment']; ?>
    <section class="panel receipt" id="receipt">
        <?php if ($img): ?><img src="<?= e($img) ?>" alt="<?= e($b['package_name']) ?>"><?php endif; ?>
        <div class="receipt-body">
            <div class="check" aria-hidden="true">&#10003;</div>
            <h1>Booking received!</h1>
            <p class="sub">Thank you, <?= e($b['lead_name']) ?>. Your slots are reserved. Keep this invoice reference for your records.</p>
            <p class="ref">Invoice / booking reference <strong id="c-ref"><?= e($b['booking_reference']) ?></strong></p>

            <ul class="details">
                <li><span>Status</span><span><span class="status-pill status-<?= e($b['booking_status']) ?>"><?= e(ucfirst($b['booking_status'])) ?></span></span></li>
                <li><span>Booked on</span><span><?= e(date('M j, Y g:i A', strtotime($b['booking_date']))) ?></span></li>
                <li><span>Pay before</span><span><?= e(date('M j, Y g:i A', strtotime($b['payment_deadline']))) ?></span></li>
                <li><span>Customer</span><span><?= e($b['lead_name']) ?></span></li>
                <li><span>Email</span><span><?= e($b['lead_email']) ?></span></li>
                <li><span>Contact number</span><span><?= e($b['lead_phone']) ?></span></li>
                <li><span>Nation</span><span><?= e($b['nation_name']) ?></span></li>
                <li><span>Package</span><span><?= e($b['package_name']) ?></span></li>
                <li><span>Departure</span><span><?= e(pretty_date($b['departure_date'])) ?></span></li>
                <li><span>Return</span><span><?= e(pretty_date($b['return_date'])) ?></span></li>
                <li><span>Duration</span><span><?= (int) $b['nights'] ?> night<?= (int) $b['nights'] === 1 ? '' : 's' ?></span></li>
                <li><span>Persons</span><span><?= (int) $b['number_of_travelers'] ?></span></li>
                <?php if ($pay): ?>
                <li><span>Payment method</span><span><?= e(strtoupper($pay['payment_method']) === 'GCASH' ? 'GCash' : ucfirst($pay['payment_method'])) ?></span></li>
                <li><span>Payment status</span><span><?= e(ucfirst($pay['payment_status'])) ?></span></li>
                <?php endif; ?>
            </ul>

            <h2 class="inv-title">Itemized invoice</h2>
            <div class="table-scroll"><table class="invoice">
                <thead><tr><th>Item</th><th class="num">Persons</th><th class="num">Price per person</th><th class="num">Amount</th></tr></thead>
                <tbody>
                <?php $sub = 0.0; foreach ($inv['items'] as $it): $line = (float) $it['unit_price'] * (int) $it['quantity']; $sub += $line; ?>
                    <tr><td><?= e($it['description']) ?></td><td class="num"><?= (int) $it['quantity'] ?></td>
                        <td class="num"><?= e(peso_sign((float) $it['unit_price'], 2)) ?></td><td class="num"><?= e(peso_sign($line, 2)) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
                <tfoot><tr><td colspan="3">Subtotal</td><td class="num"><?= e(peso_sign($sub, 2)) ?></td></tr></tfoot>
            </table></div>
            <div class="total"><span>Total amount</span><strong id="c-total"><?= e(peso_sign((float) $b['total_amount'], 2)) ?></strong></div>

            <h2 class="inv-title">Travelers</h2>
            <ul class="details">
                <?php foreach ($inv['travelers'] as $t): ?>
                    <li><span><?= e($t['full_name']) ?><?= $t['is_lead'] ? ' (lead booker)' : '' ?></span><span><?= e(ucfirst($t['traveler_type'])) ?></span></li>
                <?php endforeach; ?>
            </ul>

            <div class="actions">
                <button type="button" id="print-btn">&#128424; Print / Save as PDF</button>
                <a class="button-link" href="<?= e(BASE_URL) ?>/packages.php">Book another trip</a>
            </div>
        </div>
    </section>
<?php endif; ?>
</main>
<script src="<?= e(BASE_URL) ?>/js/confirmation.js"></script>
<?php site_footer();
