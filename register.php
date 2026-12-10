<?php
require_once __DIR__ . '/includes/layout.php';

if (current_user()) {
    redirect('/customer/dashboard.php');
}

$errors = [];
$old = ['full_name' => '', 'email' => '', 'phone' => ''];

if (is_post()) {
    csrf_check();
    $old['full_name'] = post_str('full_name', 60);
    $old['email']     = post_str('email', 100);
    $old['phone']     = normalize_phone(post_str('phone', 20));
    $password         = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm          = is_string($_POST['confirm'] ?? null) ? $_POST['confirm'] : '';

    if (!valid_name($old['full_name']))  $errors[] = 'Please enter your full name (2-60 characters; letters, spaces, periods, hyphens, apostrophes).';
    if (!valid_email($old['email']))     $errors[] = 'Please enter a valid email address.';
    if (!valid_phone($old['phone']))     $errors[] = 'Enter a valid mobile number, e.g., 09123456789.';
    if ($msg = password_problem($password)) $errors[] = $msg;
    if ($password !== $confirm)          $errors[] = 'Passwords do not match.';

    if (!$errors) {
        // Design paper (workflow step 6): a traveler is found again by email and reused.
        // A row with that email but no password is a person who was listed on someone else's booking:
        // we let them "claim" it by setting a password, so we never create a duplicate traveler.
        $check = db()->prepare('SELECT traveler_id, password_hash FROM traveler WHERE email = :email LIMIT 1');
        $check->execute([':email' => $old['email']]);
        $existing = $check->fetch();

        try {
            if ($existing && $existing['password_hash'] !== null) {
                $errors[] = 'That email is already registered. Try logging in instead.';
            } elseif ($existing) {
                db()->prepare('UPDATE traveler SET password_hash = :h, phone_number = COALESCE(phone_number, :p)
                                WHERE traveler_id = :id AND password_hash IS NULL')
                    ->execute([':h' => password_hash($password, PASSWORD_DEFAULT), ':p' => $old['phone'],
                               ':id' => $existing['traveler_id']]);
            } else {
                // New accounts are always travelers; there is no role field to tamper with.
                db()->prepare('INSERT INTO traveler (full_name, email, phone_number, password_hash)
                               VALUES (:n, :e, :p, :h)')
                    ->execute([':n' => $old['full_name'], ':e' => $old['email'], ':p' => $old['phone'],
                               ':h' => password_hash($password, PASSWORD_DEFAULT)]);
            }
            if (!$errors) {
                flash_set('ok', 'Account created! You can log in now.');
                redirect('/login.php');
            }
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {            // duplicate email (race condition)
                $errors[] = 'That email is already registered.';
            } else {
                error_log($ex->getMessage());
                $errors[] = 'Something went wrong. Please try again.';
            }
        }
    }
}

page_header('Create Account', 'public');
?>
<section class="card narrow">
    <h1>Create your account</h1>
    <?php foreach ($errors as $err): ?><div class="alert alert-error" role="alert"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <label for="full_name">Full name</label>
        <input type="text" id="full_name" name="full_name" value="<?= e($old['full_name']) ?>" maxlength="60" required>
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e($old['email']) ?>" maxlength="100" required>
        <label for="phone">Mobile number</label>
        <input type="tel" id="phone" name="phone" value="<?= e($old['phone']) ?>" placeholder="09123456789" maxlength="20" required>
        <label for="password">Password <span class="muted small">(8+ characters, a letter and a number)</span></label>
        <input type="password" id="password" name="password" autocomplete="new-password" required>
        <label for="confirm">Confirm password</label>
        <input type="password" id="confirm" name="confirm" autocomplete="new-password" required>
        <button type="submit" class="btn">Sign up</button>
    </form>
    <p class="muted small">Already registered? <a href="<?= e(BASE_URL) ?>/login.php">Log in</a>.</p>
</section>
<?php page_footer();
