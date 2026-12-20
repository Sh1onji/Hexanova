<?php
require_once __DIR__ . '/auth.php';

/**
 * Menu links per portal. TEAMMATES: add your page by adding ONE line to the right array.
 */
function nav_items(string $portal): array
{
    if ($portal === 'admin') {
        return [
            ['Dashboard',  '/admin/index.php'],
            ['Bookings',   '/admin/bookings.php'],
            ['Passengers', '/admin/passengers.php'],
            ['Inquiries', '/admin/inquiries.php'],
            ['Packages',   '/admin/packages.php'],
            ['Inquiries',  '/admin/inquiries.php'],
            ['Comments',   '/admin/comments.php'],
        ];
    }
    if ($portal === 'customer') {
        return [
            ['Dashboard', '/customer/dashboard.php'],
            ['Packages',  '/packages.php'],
            // ['My Bookings', '/customer/bookings.php'],   // Ian
        ];
    }
    return [['Home', '/index.html'], ['Nations', '/index.html#nations']];
}

function page_header(string $title, string $portal = 'public'): void
{
    $user = current_user();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | Hexanova Agency</title>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/css/portal.css">
    <link rel="icon" href="<?= e(BASE_URL) ?>/images/Compass.webp">
</head>
<body class="<?= e($portal) ?>-portal">
<header class="topbar">
    <a class="brand" href="<?= e(BASE_URL) ?>/index.html">
        <img src="<?= e(BASE_URL) ?>/images/Compass.webp" alt="" width="36" height="36">
        <span>Hexanova Agency<?= $portal === 'admin' ? ' <em>Director</em>' : '' ?></span>
    </a>
    <nav>
        <?php foreach (nav_items($portal) as [$label, $href]): ?>
            <a href="<?= e(BASE_URL . $href) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
        <?php if ($user): ?>
            <span class="who"><?= e($user['name']) ?></span>
            <form method="post" action="<?= e(BASE_URL . ($user['role'] === 'admin' ? '/admin/logout.php' : '/logout.php')) ?>" class="inline">
                <?= csrf_field() ?>
                <button type="submit" class="link-btn">Log out</button>
            </form>
        <?php elseif ($portal === 'public'): ?>
            <a href="<?= e(BASE_URL) ?>/login.php">Log in</a>
        <?php endif; ?>
    </nav>
</header>
<main class="wrap">
<?php foreach (flash_take() as $f): ?>
    <div class="alert <?= $f['type'] === 'error' ? 'alert-error' : 'alert-ok' ?>" role="alert"><?= e($f['message']) ?></div>
<?php endforeach;
}

function page_footer(): void
{
    ?>
</main>
<footer class="foot">Hexanova Agency - Teyvat Travel</footer>
</body>
</html>
<?php
}

/** Pagination links that keep the current search/filter. */
function pagination(int $page, int $pages, array $query): void
{
    if ($pages <= 1) { return; }
    echo '<div class="pager">';
    if ($page > 1) {
        echo '<a href="?' . e(http_build_query($query + ['page' => $page - 1])) . '">&laquo; Prev</a>';
    }
    echo '<span>Page ' . (int) $page . ' of ' . (int) $pages . '</span>';
    if ($page < $pages) {
        echo '<a href="?' . e(http_build_query($query + ['page' => $page + 1])) . '">Next &raquo;</a>';
    }
    echo '</div>';
}

/**
 * Header for the customer-facing PHP pages that use the public site look (css/style.css, like index.html and
 * forms_payment.html used to): packages.php, forms_payment.php, confirmation.php.
 * $css = extra stylesheets (file names inside /css), $nation = optional nation slug for css/checkout.css colours.
 */
function site_header(string $title, array $css = [], string $nation = ''): void
{
    $user = current_user();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | Hexanova Agency</title>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/css/style.css">
    <?php foreach ($css as $file): ?>
    <link rel="stylesheet" href="<?= e(BASE_URL) ?>/css/<?= e($file) ?>">
    <?php endforeach; ?>
    <link rel="icon" href="<?= e(BASE_URL) ?>/images/Compass.webp">
</head>
<body<?= $nation !== '' ? ' data-nation="' . e($nation) . '"' : '' ?>>
<header>
    <a href="<?= e(BASE_URL) ?>/index.html" class="homepage-link"><img id="Inazuma" src="<?= e(BASE_URL) ?>/images/Compass.webp" width="50" alt="Logo"></a>
    <b id="top"><a href="<?= e(BASE_URL) ?>/index.html" class="homepage-link">Hexanova Agency</a></b>
    <div class="nav-right">
        <a href="<?= e(BASE_URL) ?>/index.html" class="linkpage">Home</a>
        <a href="<?= e(BASE_URL) ?>/index.html#nations" class="linkpage">Nations</a>
        <a href="<?= e(BASE_URL) ?>/packages.php" class="linkpage">Packages</a>
        <a href="<?= e(BASE_URL) ?>/about.html" class="linkpage">About</a>
        <a href="<?= e(BASE_URL) ?>/inquire.html" class="linkpage">Inquire</a>
        <?php if ($user && $user['role'] === 'customer'): ?>
            <a href="<?= e(BASE_URL) ?>/customer/dashboard.php" class="linkpage">My Account</a>
        <?php elseif (!$user): ?>
            <a href="<?= e(BASE_URL) ?>/login.php" class="linkpage">Log in</a>
        <?php endif; ?>
    </div>
</header>
<?php
}

function site_footer(): void
{
    ?>
<footer>
    <div class="foot-left">
        <img src="<?= e(BASE_URL) ?>/images/Compass.webp" alt="logo">
        <span>Teyvat Travel Agency</span>
    </div>
    <nav class="foot-nav" aria-label="Main navigation">
        <a href="<?= e(BASE_URL) ?>/index.html">Home</a>
        <a href="<?= e(BASE_URL) ?>/index.html#nations">Nations</a>
        <a href="<?= e(BASE_URL) ?>/packages.php">Packages</a>
        <a href="<?= e(BASE_URL) ?>/about.html">About</a>
    </nav>
    <nav class="foot-socials" aria-label="Social media">
        <a href="https://discord.com/">Discord</a>
        <a href="https://twitter.com/">Twitter</a>
        <a href="https://www.instagram.com/">Instagram</a>
        <a href="https://www.youtube.com/">YouTube</a>
    </nav>
</footer>
</body>
</html>
<?php
}

/** Flash messages for the public-site pages (portal pages print them inside page_header()). */
function site_flash(): void
{
    foreach (flash_take() as $f) {
        echo '<div class="alert ' . ($f['type'] === 'error' ? 'alert-error' : 'alert-ok') . '" role="alert">' . e($f['message']) . '</div>';
    }
}
