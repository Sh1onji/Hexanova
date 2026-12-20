<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/inventory.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$packageId = is_post() ? post_int('package_id') : get_int('package_id');

if (!current_user()) {                                   // send visitors to log in, then bring them back here
    if ($packageId > 0) { $_SESSION['after_login'] = '/forms_payment.php?package_id=' . $packageId; }
    flash_set('error', 'Please log in (or create an account) to book a package.');
    redirect('/login.php');
}
$user = require_role('customer');

$package    = $packageId > 0 ? find_active_package($packageId) : null;   // inactive / archived / unknown -> null
$departures = $package ? bookable_departures($packageId) : [];
$errors     = [];

$_SESSION['bk_tokens'] = $_SESSION['bk_tokens'] ?? [];
$_SESSION['bk_done']   = $_SESSION['bk_done'] ?? [];

$me = db()->prepare('SELECT full_name, email, phone_number FROM traveler WHERE traveler_id = :id');
$me->execute([':id' => $user['id']]);
$account = $me->fetch() ?: ['full_name' => $user['name'], 'email' => $user['email'], 'phone_number' => ''];

$form = ['full_name' => $account['full_name'], 'phone' => (string) $account['phone_number'], 'schedule_id' => 0,
         'travelers' => 1, 'method' => 'card', 'companions' => []];
$token = '';

if (is_post()) {
    csrf_check();
    $token = post_str('form_token', 64);
    if ($token !== '' && isset($_SESSION['bk_done'][$token])) {          // already saved: show that booking, do not book again
        redirect('/confirmation.php?ref=' . rawurlencode($_SESSION['bk_done'][$token]));
    }
    [$clean, $errors] = validate_booking_input();
    $form = array_merge($form, ['full_name' => $clean['full_name'], 'phone' => $clean['phone'], 'schedule_id' => $clean['schedule_id'],
                                'travelers' => max(1, $clean['travelers']), 'method' => $clean['method'], 'companions' => $clean['companions']]);
    if ($token === '' || !isset($_SESSION['bk_tokens'][$token])) {
        $errors[] = 'This form expired. Please review your booking and press Confirm again.';
        $token = '';
    }
    if (!$errors) {
        $res = create_booking((int) $user['id'], $clean);
        if ($res['ok']) {
            unset($_SESSION['bk_tokens'][$token]);
            $_SESSION['bk_done'][$token] = $res['reference'];
            $_SESSION['bk_done'] = array_slice($_SESSION['bk_done'], -20, null, true);
            $_SESSION['user']['name'] = $clean['full_name'];
            redirect('/confirmation.php?ref=' . rawurlencode($res['reference']));
        }
        $errors[] = $res['error'];
        $departures = $package ? bookable_departures($packageId) : [];   // slots may have changed: show the fresh numbers
    }
}
if ($token === '') {
    $token = bin2hex(random_bytes(16));
    $_SESSION['bk_tokens'][$token] = time();
    $_SESSION['bk_tokens'] = array_slice($_SESSION['bk_tokens'], -20, null, true);
}

$theme   = $package ? nation_theme($package['nation_name']) : ['slug' => ''];
$maxSlot = $departures ? max(array_map(fn($d) => (int) $d['available_slots'], $departures)) : 1;
$maxTrav = min(MAX_TRAVELERS_PER_BOOKING, $maxSlot);
$selected = null;
foreach ($departures as $d) {
    if ((int) $d['schedule_id'] === (int) $form['schedule_id']) { $selected = $d; }
}
$selected = $selected ?? ($departures[0] ?? null);
$form['travelers'] = min(max(1, (int) $form['travelers']), $maxTrav);
$unit  = $selected ? round((float) $package['rate_per_night'] * (int) $selected['nights'], 2) : 0.0;
$img   = $package ? package_image_url($package['image_path']) : null;

site_header('Checkout', ['checkout.css', 'catalog.css'], $theme['slug']);
?>
<main class="checkout">
    <div class="crumbs">
        <span>1. Choose package</span><span class="on">2. Details &amp; payment</span><span>3. Confirmation</span>
    </div>

    <?php site_flash(); ?>
    <?php foreach ($errors as $err): ?><div class="alert alert-error" role="alert"><?= e($err) ?></div><?php endforeach; ?>

<?php if (!$package): ?>
    <div class="notice">This package is not available for booking. <a href="<?= e(BASE_URL) ?>/packages.php">Browse the available packages.</a></div>
<?php elseif (!$departures): ?>
    <div class="notice"><?= e($package['package_name']) ?> has no departure open for booking right now (fully booked or not scheduled yet).
        <a href="<?= e(BASE_URL) ?>/packages.php">Browse other packages.</a></div>
<?php else: ?>
    <div class="checkout-grid">
        <!-- Booking summary -->
        <aside class="panel summary" id="summary" data-rate="<?= e(number_format((float) $package['rate_per_night'], 2, '.', '')) ?>">
            <?php if ($img): ?><img id="summary-img" src="<?= e($img) ?>" alt="<?= e($package['package_name']) ?>"><?php endif; ?>
            <div class="summary-body">
                <span class="badge"><?= e($package['nation_name']) ?></span>
                <h2><?= e($package['package_name']) ?></h2>
                <p class="rating" id="rating-line"></p>
                <h3 class="sum-title">Itemized booking summary</h3>
                <ul>
                    <li><span>Customer</span><span id="s-name"><?= e($form['full_name']) ?></span></li>
                    <li><span>Email</span><span id="s-email"><?= e($account['email']) ?></span></li>
                    <li><span>Contact number</span><span id="s-phone"><?= e($form['phone']) ?></span></li>
                    <li><span>Package</span><span><?= e($package['package_name']) ?></span></li>
                    <li><span>Departure</span><span id="s-dep"><?= e(pretty_date($selected['departure_date'])) ?></span></li>
                    <li><span>Return</span><span id="s-ret"><?= e(pretty_date($selected['return_date'])) ?></span></li>
                    <li><span>Duration</span><span id="s-nights"><?= (int) $selected['nights'] ?> night<?= (int) $selected['nights'] === 1 ? '' : 's' ?></span></li>
                    <li><span>Persons</span><span id="s-trav"><?= (int) $form['travelers'] ?></span></li>
                    <li><span>Rate per person / night</span><span><?= e(peso_sign((float) $package['rate_per_night'], 2)) ?></span></li>
                    <li><span>Price per person</span><span id="s-unit"><?= e(peso_sign($unit, 2)) ?></span></li>
                    <li><span>Subtotal</span><span id="s-sub"><?= e(peso_sign($unit * (int) $form['travelers'], 2)) ?></span></li>
                </ul>
                <div class="total"><span>Total</span><strong id="s-total"><?= e(peso_sign($unit * (int) $form['travelers'], 2)) ?></strong></div>
                <p class="fine">Price per person = rate &times; nights. Total = price per person &times; persons. The final amount is calculated again by our server when you confirm.</p>
                <a class="change" href="<?= e(BASE_URL) ?>/packages.php">&larr; Change package</a>
                <a class="change" href="<?= e(BASE_URL) ?>/customer/dashboard.php">My Account &rarr;</a>
            </div>
        </aside>

        <!-- RIGHT: form -->
        <form class="panel" id="booking-form" method="post" action="<?= e(BASE_URL) ?>/forms_payment.php"
              data-dashboard-url="<?= e(BASE_URL) ?>/customer/dashboard.php">
            <?= csrf_field() ?>
            <input type="hidden" name="form_token" value="<?= e($token) ?>">
            <input type="hidden" name="package_id" value="<?= (int) $package['package_id'] ?>">

            <h2>Traveler details</h2>
            <div class="row">
                <div class="field"><label for="full_name">Full name</label>
                    <input type="text" id="full_name" name="full_name" value="<?= e($form['full_name']) ?>" autocomplete="name"
                           minlength="2" maxlength="60" required></div>
                <div class="field"><label for="email">Email <span class="muted-s">(from your account)</span></label>
                    <input type="email" id="email" value="<?= e($account['email']) ?>" readonly></div>
            </div>
            <div class="field"><label for="phone">Contact number</label>
                <input type="tel" id="phone" name="phone" value="<?= e($form['phone']) ?>" autocomplete="tel" placeholder="+63 9XX XXX XXXX"
                       pattern="(\+63|0)\s?9\d{2}[\s\-]?\d{3}[\s\-]?\d{4}" title="Enter a valid PH mobile number, e.g. 0912 345 6789" maxlength="20" required></div>

            <h2>Departure</h2>
            <div class="methods departures" role="radiogroup" aria-label="Departure date">
                <?php foreach ($departures as $i => $d): ?>
                    <div>
                        <input type="radio" id="dep-<?= (int) $d['schedule_id'] ?>" name="schedule_id" value="<?= (int) $d['schedule_id'] ?>"
                               data-dep="<?= e(pretty_date($d['departure_date'])) ?>" data-ret="<?= e(pretty_date($d['return_date'])) ?>"
                               data-nights="<?= (int) $d['nights'] ?>" data-slots="<?= (int) $d['available_slots'] ?>"
                               <?= (int) $d['schedule_id'] === (int) $selected['schedule_id'] ? 'checked' : '' ?> required>
                        <label for="dep-<?= (int) $d['schedule_id'] ?>">
                            <?= e(pretty_date($d['departure_date'])) ?> &rarr; <?= e(pretty_date($d['return_date'])) ?><br>
                            <small><?= (int) $d['nights'] ?> night<?= (int) $d['nights'] === 1 ? '' : 's' ?> &middot; <?= (int) $d['available_slots'] ?> slot<?= (int) $d['available_slots'] === 1 ? '' : 's' ?> left</small>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="field"><label for="travelers">Travelers</label>
                <div class="stepper">
                    <button type="button" data-step="-1" aria-label="Fewer travelers">&minus;</button>
                    <input type="number" id="travelers" name="travelers" value="<?= (int) $form['travelers'] ?>" min="1" max="<?= (int) $maxTrav ?>" required>
                    <button type="button" data-step="1" aria-label="More travelers">+</button>
                </div>
                <p class="fine" id="slots-note"></p></div>

            <div id="companions" class="companions" data-max-name="60">
                <?php for ($i = 0; $i < (int) $form['travelers'] - 1; $i++): $c = $form['companions'][$i] ?? ['name' => '', 'type' => 'adult']; ?>
                    <div class="comp">
                        <div class="field"><label for="comp-name-<?= $i ?>">Traveler <?= $i + 2 ?> full name</label>
                            <input type="text" id="comp-name-<?= $i ?>" name="companions[<?= $i ?>][name]" value="<?= e($c['name']) ?>" minlength="2" maxlength="60" required></div>
                        <div class="field"><label for="comp-type-<?= $i ?>">Type</label>
                            <select id="comp-type-<?= $i ?>" name="companions[<?= $i ?>][type]">
                                <?php foreach (TRAVELER_TYPES as $t): ?><option value="<?= e($t) ?>" <?= $c['type'] === $t ? 'selected' : '' ?>><?= e(ucfirst($t)) ?></option><?php endforeach; ?>
                            </select></div>
                    </div>
                <?php endfor; ?>
            </div>

            <h2>Payment method</h2>
            <div class="methods">
                <div><input type="radio" id="m-card" name="method" value="card" <?= $form['method'] === 'card' ? 'checked' : '' ?> required><label for="m-card">&#128179; Card</label></div>
                <div><input type="radio" id="m-gcash" name="method" value="gcash" <?= $form['method'] === 'gcash' ? 'checked' : '' ?>><label for="m-gcash">GCash</label></div>
                <div><input type="radio" id="m-maya" name="method" value="maya" <?= $form['method'] === 'maya' ? 'checked' : '' ?>><label for="m-maya">Maya</label></div>
            </div>

            <!-- Card fields are intentionally not submitted. -->
            <div id="card-fields">
                <p id="card-error" class="alert alert-error" role="alert" hidden></p>
                <div class="field"><label for="card_number">Card number <span class="muted-s">(required for card, not sent or stored)</span></label>
                    <input type="text" id="card_number" inputmode="numeric" autocomplete="cc-number" placeholder="1234 5678 9012 3456"
                           minlength="19" maxlength="19" required></div>
                <div class="row">
                    <div class="field"><label for="expiry_date">Expiry</label>
                        <input type="text" id="expiry_date" inputmode="numeric" autocomplete="cc-exp" placeholder="MM/YY"
                               minlength="5" maxlength="5" required></div>
                    <div class="field"><label for="cvv">CVV</label>
                        <input type="password" id="cvv" inputmode="numeric" autocomplete="cc-csc" minlength="3" maxlength="4" required></div>
                </div>
            </div>

            <div id="form-error" class="alert alert-error" role="alert" hidden>Please complete all required fields before confirming your booking.</div>
            <button type="submit" class="pay-btn" id="pay-btn">Confirm Booking</button>
            <p class="secure">Your booking is held as <strong>pending</strong> until payment is received within <?= (int) PAYMENT_WINDOW_DAYS ?> days. No card details are collected or stored by this site.</p>
        </form>
    </div>

    <section class="reviews" id="reviews" hidden>
        <h2>What travelers say about <?= e($package['nation_name']) ?></h2>
        <div class="review-grid" id="review-grid"></div>
    </section>
<?php endif; ?>
</main>
<script src="<?= e(BASE_URL) ?>/js/packages.js"></script>
<script src="<?= e(BASE_URL) ?>/js/checkout.js"></script>
<?php site_footer();
