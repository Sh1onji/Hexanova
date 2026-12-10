<?php
/* ===== Output escaping (XSS prevention) ===== */

/** Escape ANY value before printing it in HTML. Use e() on every echo of user/database data. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/* ===== CSRF protection (forged form submissions) ===== */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Call at the top of every POST handler. */
function csrf_check(): void
{
    $sent     = $_POST['csrf'] ?? '';
    $expected = $_SESSION['csrf'] ?? '';
    // $expected must be non-empty: hash_equals('', '') would be TRUE for a visitor who never loaded a form.
    if ($expected === '' || !is_string($sent) || !hash_equals($expected, $sent)) {
        http_response_code(419);
        exit('This form has expired or is invalid. Please go back, refresh the page and try again.');
    }
}

/* ===== Flash messages & redirects ===== */

function flash_set(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flash_take(): array
{
    $all = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $all;
}

function redirect(string $path): void
{
    header('Location: ' . BASE_URL . $path);   // $path is always a fixed string from our code, never user input
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}

/* ===== Input helpers (always return a trimmed, length-limited string) ===== */

function post_str(string $key, int $max = 255): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim(mb_substr($v, 0, $max)) : '';
}

function get_str(string $key, int $max = 100): string
{
    $v = $_GET[$key] ?? '';
    return is_string($v) ? trim(mb_substr($v, 0, $max)) : '';
}

function get_int(string $key, int $default = 0): int
{
    $v = $_GET[$key] ?? null;
    return (is_string($v) && ctype_digit($v)) ? (int) $v : $default;
}

function post_int(string $key, int $default = 0): int
{
    $v = $_POST[$key] ?? null;
    return (is_string($v) && ctype_digit($v)) ? (int) $v : $default;
}

/* ===== Validators (server-side: browser checks can be bypassed) ===== */

function valid_name(string $v): bool
{
    // Design paper: 2-60 characters; letters, spaces, periods, hyphens and apostrophes only
    return mb_strlen($v) >= 2 && mb_strlen($v) <= 60
        && (bool) preg_match("/^[\p{L}\p{M}][\p{L}\p{M} .'\-]*$/u", $v);
}

function valid_email(string $v): bool
{
    return mb_strlen($v) <= 100 && filter_var($v, FILTER_VALIDATE_EMAIL) !== false;
}

/** Removes spaces, dashes and brackets so "0912 345 6789" is stored as "09123456789". */
function normalize_phone(string $v): string
{
    return preg_replace('/[\s\-()]/', '', $v);
}

/** Design paper: Philippine mobile format 09XXXXXXXXX or +639XXXXXXXXX (call on a normalized number). */
function valid_phone(string $v): bool
{
    return (bool) preg_match('/^(09\d{9}|\+639\d{9})$/', $v);
}

/** At least 8 characters with a letter and a number. Returns an error message or null. */
function password_problem(string $v): ?string
{
    if (strlen($v) < 8)                       return 'Password must be at least 8 characters.';
    if (strlen($v) > 72)                      return 'Password must be 72 characters or fewer.';
    if (!preg_match('/[A-Za-z]/', $v))        return 'Password must contain at least one letter.';
    if (!preg_match('/[0-9]/', $v))           return 'Password must contain at least one number.';
    return null;
}

function valid_date(string $v): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return $d && $d->format('Y-m-d') === $v;
}

/** Escape % and _ so a search box cannot act as a wildcard pattern. */
function like_escape(string $v): string
{
    return addcslashes($v, '%_\\');
}

function peso(float $n): string
{
    return 'PHP ' . number_format($n, 2);
}
