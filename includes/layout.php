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
            ['Passengers', '/admin/passengers.php'],
            // ['Bookings', '/admin/bookings.php'],   // Ian
            // ['Packages', '/admin/packages.php'],   // MJ
        ];
    }
    if ($portal === 'customer') {
        return [
            ['Dashboard', '/customer/dashboard.php'],
            // ['Packages',    '/customer/packages.php'],   // MJ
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
