<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';

/* ===== Session start with hardened cookie ===== */
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,                 // cookie dies when the browser closes
        'path'     => '/',
        'httponly' => true,              // JavaScript cannot read the session cookie (limits XSS damage)
        'samesite' => 'Lax',             // cookie not sent on cross-site POSTs (extra CSRF protection)
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

/* Auto-logout after inactivity */
if (isset($_SESSION['user'])) {
    if (time() - ($_SESSION['last_activity'] ?? 0) > SESSION_IDLE_SECONDS) {
        auth_logout();
        session_start();
        flash_set('error', 'You were signed out because of inactivity. Please sign in again.');
    } else {
        $_SESSION['last_activity'] = time();
    }
}

/* Basic security headers on every page */
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

/* ===== Who is logged in? ===== */

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

/** Page guard. $role is 'customer' or 'admin'. Sends visitors to the right login page. */
function require_role(string $role): array
{
    $u = current_user();
    if ($u === null) {
        redirect($role === 'admin' ? '/admin/login.php' : '/login.php');
    }
    if ($u['role'] !== $role) {
        http_response_code(403);
        exit('403 Forbidden: your account does not have access to this page.');
    }
    return $u;
}

/* ===== Login / logout ===== */

/**
 * Tries to sign in. Returns null on success or an error message.
 * $portal = 'customer' -> looks in the traveler table (email + password)
 * $portal = 'admin'    -> looks in the admin table (username + password)
 * The two portals use different tables, so a customer can never sign in as the Director.
 */
function auth_login(string $identifier, string $password, string $portal): ?string
{
    // Temporary lock after too many failures (session based; see README for the production note)
    if (($_SESSION['lock_until'] ?? 0) > time()) {
        $mins = (int) ceil(($_SESSION['lock_until'] - time()) / 60);
        return "Too many failed attempts. Try again in about {$mins} minute(s).";
    }

    if ($portal === 'admin') {
        $stmt = db()->prepare(
            "SELECT admin_id AS id, username AS name, '' AS email, password_hash
               FROM admin WHERE username = :ident LIMIT 1"
        );
    } else {
        $stmt = db()->prepare(
            'SELECT traveler_id AS id, full_name AS name, email, password_hash
               FROM traveler WHERE email = :ident AND password_hash IS NOT NULL LIMIT 1'
        );
    }
    $stmt->execute([':ident' => $identifier]);
    $row = $stmt->fetch();

    // Always run password_verify, even for unknown accounts, so response time does not reveal which exist.
    $dummy = '$2y$10$BlQJx4AL5iM7TVyadVBSP.9KJMxx2eiAJE9TdTjxvivRguzCebzle';
    $ok = password_verify($password, $row['password_hash'] ?? $dummy);

    if (!$row || !$ok) {
        $_SESSION['fails'] = ($_SESSION['fails'] ?? 0) + 1;
        if ($_SESSION['fails'] >= MAX_LOGIN_FAILS) {
            $_SESSION['lock_until'] = time() + LOGIN_LOCK_SECONDS;
            $_SESSION['fails'] = 0;
        }
        return 'Incorrect ' . ($portal === 'admin' ? 'username' : 'email') . ' or password.';   // same message for every failure
    }

    // Upgrade the stored hash if PHP's default algorithm got stronger
    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
        $table = $portal === 'admin' ? 'admin' : 'traveler';          // fixed names, never user input
        $idCol = $portal === 'admin' ? 'admin_id' : 'traveler_id';
        db()->prepare("UPDATE $table SET password_hash = :h WHERE $idCol = :id")
            ->execute([':h' => password_hash($password, PASSWORD_DEFAULT), ':id' => $row['id']]);
    }

    session_regenerate_id(true);                    // new session id after login (prevents session fixation)
    $_SESSION['user'] = [
        'id'    => (int) $row['id'],
        'name'  => $row['name'],
        'email' => $row['email'],
        'role'  => $portal === 'admin' ? 'admin' : 'customer',
    ];
    $_SESSION['last_activity'] = time();
    unset($_SESSION['fails'], $_SESSION['lock_until']);
    return null;
}

function auth_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
