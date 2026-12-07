<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /');
    exit;
}
bm_auth_check_csrf();
$destination = (string) ($_POST['redirect_to'] ?? '/admin/login.php');
if (!in_array($destination, ['/', '/user/'], true)) {
    $destination = '/admin/login.php';
}
unset($_SESSION['bm_admin_authenticated'], $_SESSION['bm_admin_login_at']);
session_regenerate_id(true);
header('Location: ' . $destination);
exit;
