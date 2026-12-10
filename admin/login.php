<?php
require_once __DIR__ . '/../includes/layout.php';

if (current_user()) {
    redirect(current_user()['role'] === 'admin' ? '/admin/index.php' : '/customer/dashboard.php');
}

$error = null;
$email = '';
if (is_post()) {
    csrf_check();
    $email    = post_str('username', 50);                  // (variable name kept: holds the username)
    $password = $_POST['password'] ?? '';
    if (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $email) || !is_string($password) || $password === '') {
        $error = 'Please enter your username and password.';
    } else {
        $error = auth_login($email, $password, 'admin');      // 'admin' = only director accounts pass
        if ($error === null) {
            redirect('/admin/index.php');
        }
    }
}

page_header('Director Login', 'admin');
?>
<section class="card narrow">
    <h1>Director sign in</h1>
    <p class="muted">Authorized staff only.</p>
    <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" novalidate>
        <?= csrf_field() ?>
        <label for="username">Username</label>
        <input type="text" id="username" name="username" value="<?= e($email) ?>" autocomplete="username" maxlength="50" required>
        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="current-password" required>
        <button type="submit" class="btn">Sign in</button>
    </form>
</section>
<?php page_footer();
