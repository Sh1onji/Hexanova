<?php
/**
 * Project configuration.
 * XAMPP defaults: user "root", empty password. Change them here (or set env vars) to match your machine.
 */
define('DB_HOST', getenv('HX_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('HX_DB_PORT') ?: '3306');
define('DB_NAME', getenv('HX_DB_NAME') ?: 'hexanova');
define('DB_USER', getenv('HX_DB_USER') ?: 'root');
define('DB_PASS', getenv('HX_DB_PASS') !== false ? getenv('HX_DB_PASS') : 'acuya');

define('SESSION_IDLE_SECONDS', 1800);   // auto-logout after 30 min of inactivity
define('MAX_LOGIN_FAILS', 5);           // failed attempts before a temporary lock
define('LOGIN_LOCK_SECONDS', 300);      // lock length (5 min)
define('PAGE_SIZE', 15);                // rows per page in admin tables
define('CATALOG_PAGE_SIZE', 12);        // package cards per page in the customer catalog (packages.php)
define('MAX_TRAVELERS_PER_BOOKING', 10); // most travelers one booking can hold (the checkout stepper limit)
define('PAYMENT_WINDOW_DAYS', 3);       // booking.payment_deadline = booking time + this many days
define('PACKAGE_MAX_SLOTS', 100);       // largest slot capacity an admin can give a departure

// BASE_URL = folder of the project under the web root (e.g. "/Hexanova" on XAMPP, "" if it is the root)
$root = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
$doc  = str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
define('BASE_URL', ($doc !== '' && strpos($root, $doc) === 0) ? rtrim(substr($root, strlen($doc)), '/') : '');
