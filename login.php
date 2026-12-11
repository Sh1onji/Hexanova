<?php
require_once __DIR__ . '/includes/layout.php';

if (current_user()) {
    redirect(current_user()['role'] === 'admin' ? '/admin/index.php' : '/customer/dashboard.php');
}

$error = null;
$email = '';
if (is_post()) {
    csrf_check();
    $email    = post_str('email', 100);
    $password = $_POST['password'] ?? '';
    if (!valid_email($email) || !is_string($password) || $password === '') {
        $error = 'Please enter your email and password.';
    } else {
        $error = auth_login($email, $password, 'customer');
        if ($error === null) {
            // came here from "Order Now"? go back to that checkout. Only the fixed path set by forms_payment.php is accepted.
            $next = $_SESSION['after_login'] ?? '';
            unset($_SESSION['after_login']);
            redirect(is_string($next) && preg_match('#^/forms_payment\.php\?package_id=\d+$#', $next) ? $next : '/customer/dashboard.php');
        }
    }
}

page_header('Customer Login', 'public');
?>
<section class="card narrow">
    <h1>Welcome back, traveler</h1>
    <p class="muted">Sign in to book packages and manage your trips.</p>
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="email" required>
        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required>
        <button type="submit" class="btn">Log in</button>
    </form>
    <p class="muted small">No account yet? <a href="<?= e(BASE_URL) ?>/register.php">Create one</a>.</p>
</section>
<?php page_footer();
