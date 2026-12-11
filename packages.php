<?php
/**
 * Filterable package catalog (feature B). Public page: customers need no account to browse.
 * Filters (all GET, all validated in catalog_filters_from_get): destination/nation, keyword, price range, availability.
 * Only active (and not archived) packages are ever listed; fully booked ones stay visible but cannot be ordered.
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/catalog.php';

$f       = catalog_filters_from_get();
$total   = catalog_count($f);
$pages   = max(1, (int) ceil($total / CATALOG_PAGE_SIZE));
$page    = min(max(1, get_int('page', 1)), $pages);
$cards   = catalog_packages($f, CATALOG_PAGE_SIZE, ($page - 1) * CATALOG_PAGE_SIZE);
$nations = nation_list();

site_header('Tour Packages', ['package-cards.css', 'catalog.css']);
?>
<main class="catalog">
    <div class="catalog-head">
        <h1>Tour Packages</h1>
        <p class="catalog-sub">Choose your destination across Teyvat. Prices are per person, per night.</p>
    </div>

    <?php site_flash(); ?>

    <form method="get" class="catalog-filters" aria-label="Filter packages">
        <div class="cf-field cf-grow">
            <label for="q">Search</label>
            <input type="search" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="Package or destination" maxlength="80">
        </div>
        <div class="cf-field">
            <label for="nation">Nation</label>
            <select id="nation" name="nation">
                <option value="0">All nations</option>
                <?php foreach ($nations as $n): ?>
                    <option value="<?= (int) $n['nation_id'] ?>" <?= $f['nation'] === (int) $n['nation_id'] ? 'selected' : '' ?>><?= e($n['nation_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="cf-field cf-price">
            <label for="min">Price per night (&#8369;)</label>
            <div class="cf-range">
                <input type="number" id="min" name="min" value="<?= e($f['min']) ?>" placeholder="Min" min="0" max="9999999" step="any" inputmode="decimal" aria-label="Minimum price">
                <span aria-hidden="true">&ndash;</span>
                <input type="number" id="max" name="max" value="<?= e($f['max']) ?>" placeholder="Max" min="0" max="9999999" step="any" inputmode="decimal" aria-label="Maximum price">
            </div>
        </div>
        <div class="cf-field">
            <label for="avail">Availability</label>
            <select id="avail" name="avail">
                <option value="">All packages</option>
                <option value="available" <?= $f['avail'] === 'available' ? 'selected' : '' ?>>Available (slots left)</option>
                <option value="full" <?= $f['avail'] === 'full' ? 'selected' : '' ?>>Fully booked</option>
            </select>
        </div>
        <div class="cf-actions">
            <button type="submit">Filter</button>
            <?php if (catalog_filters_active($f)): ?><a class="cf-clear" href="packages.php">Clear</a><?php endif; ?>
        </div>
    </form>

    <p class="catalog-count" aria-live="polite"><?= $total ?> package<?= $total === 1 ? '' : 's' ?> found</p>

    <section class="package-box">
        <div class="pk-grid">
            <?php if (!$cards): ?>
                <p class="pk-empty">No packages match your filters. <a href="packages.php">Show all packages</a></p>
            <?php endif; ?>
            <?php foreach ($cards as $p) { render_package_card($p, true); } ?>
        </div>
    </section>

    <?php pagination($page, $pages, array_filter(
        ['q' => $f['q'], 'nation' => $f['nation'] ?: '', 'min' => $f['min'], 'max' => $f['max'], 'avail' => $f['avail']],
        fn($v) => $v !== '' && $v !== 0
    )); ?>
</main>
<?php site_footer();
