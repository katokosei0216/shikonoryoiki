<?php
declare(strict_types=1);
require_once __DIR__ . '/bootstrap.php';

function start_app_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    $https = strtolower((string)($_SERVER['HTTPS'] ?? ''));
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https !== '' && $https !== 'off' && $https !== '0',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function session_user_id(): ?int {
    $id = positive_int($_SESSION['user_id'] ?? null);
    return $id === false ? null : $id;
}

function session_user_name(): string {
    return input_string($_SESSION, 'user_name');
}

function ensure_csrf(): string {
    if (!is_string($_SESSION['csrf'] ?? null) || $_SESSION['csrf'] === '') {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function valid_csrf(mixed $token): bool {
    return is_string($token) && $token !== '' &&
        is_string($_SESSION['csrf'] ?? null) && hash_equals($_SESSION['csrf'], $token);
}

function clear_app_session(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        unset($p['lifetime']);
        $p['expires'] = time() - 42000;
        setcookie(session_name(), '', $p);
    }
    session_destroy();
}
