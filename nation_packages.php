<?php
/**
 * HTML fragment: the package cards of ONE nation, straight from the database (only active packages).
 * js/catalog.js loads it into the .pk-grid of nations/*.html, so those pages keep their layout while the
 * cards, prices, availability and "inactive = hidden" rule come from the database instead of hardcoded HTML.
 * Read-only GET, nothing to change -> no CSRF token needed.
 */
require_once __DIR__ . '/includes/catalog.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');

$nation = get_str('nation', 50);
$cards  = $nation === '' ? [] : catalog_packages(['q' => '', 'nation' => 0, 'min' => '', 'max' => '', 'avail' => '', 'nation_name' => $nation]);

if (!$cards) {
    echo '<p class="pk-empty">No packages are open for this nation right now. Please check back soon or <a href="' . e(BASE_URL) . '/packages.php">browse all packages</a>.</p>';
    exit;
}
foreach ($cards as $p) {
    render_package_card($p);
}
