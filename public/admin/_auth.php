<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/bootstrap.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

if (empty($_SESSION['bm_auth_csrf'])) {
    $_SESSION['bm_auth_csrf'] = bin2hex(random_bytes(32));
}

function bm_auth_csrf(): string
{
    return (string) $_SESSION['bm_auth_csrf'];
}

function bm_auth_hidden(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(bm_auth_csrf()) . '">';
}

function bm_auth_check_csrf(): void
{
    if (!hash_equals(bm_auth_csrf(), (string) ($_POST['csrf_token'] ?? ''))) {
        throw new RuntimeException('Sesi tidak valid. Muat ulang halaman dan coba lagi.');
    }
}

function bm_require_admin(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    if (empty($_SESSION['bm_admin_authenticated'])) {
        $next = (string) ($_SERVER['REQUEST_URI'] ?? '/admin/');
        if (!str_starts_with($next, '/admin/') || str_starts_with($next, '//')) {
            $next = '/admin/';
        }
        header('Location: /admin/login.php?next=' . rawurlencode($next));
        exit;
    }
}

function bm_logout_form(): string
{
    return '<form method="post" action="/admin/logout.php" class="bm-logout-form">'
        . bm_auth_hidden()
        . '<button type="submit" class="text-action">Keluar Admin</button></form>';
}

function bm_leave_admin_form(string $label, string $destination): string
{
    if (!in_array($destination, ['/', '/user/'], true)) {
        $destination = '/';
    }
    return '<form method="post" action="/admin/logout.php" class="bm-mode-form">'
        . bm_auth_hidden()
        . '<input type="hidden" name="redirect_to" value="' . e($destination) . '">'
        . '<button type="submit">' . e($label) . '</button></form>';
}
