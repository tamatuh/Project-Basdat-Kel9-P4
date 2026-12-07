<?php

declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/bootstrap.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['bu_csrf'])) $_SESSION['bu_csrf'] = bin2hex(random_bytes(32));

function bu_csrf(): string
{
    return (string)$_SESSION['bu_csrf'];
}
function bu_hidden(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(bu_csrf()) . '">';
}
function bu_check_csrf(): void
{
    if (!hash_equals(bu_csrf(), (string)($_POST['csrf_token'] ?? ''))) {
        throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman dan coba lagi.');
    }
}
function bu_flash(string $message, string $url): never
{
    $_SESSION['bu_flash'] = $message;
    header('Location: ' . $url);
    exit;
}
function bu_error(string $message): void
{
    $GLOBALS['bu_error'] = $message;
}
function bu_current_customer(PDO $pdo): ?array
{
    $id = (string)($_SESSION['bu_customer_id'] ?? '');
    if ($id === '') return null;
    $s = $pdo->prepare('SELECT pelanggan_id,nama_pelanggan,no_telp,email FROM pelanggan WHERE pelanggan_id=:id');
    $s->execute(['id' => $id]);
    $row = $s->fetch();
    if (!$row) unset($_SESSION['bu_customer_id'], $_SESSION['bu_customer_phone'], $_SESSION['bu_customer_name']);
    else {
        $_SESSION['bu_customer_phone'] = $row['no_telp'];
        $_SESSION['bu_customer_name'] = $row['nama_pelanggan'];
    }
    return $row ?: null;
}
function bu_require_customer(PDO $pdo): array
{
    $customer = bu_current_customer($pdo);
    if (!$customer) {
        $_SESSION['bu_flash'] = 'Masukkan nomor telepon yang terdaftar untuk melihat riwayat booking.';
        header('Location: /user/riwayat.php');
        exit;
    }
    return $customer;
}
function bu_layout_start(string $title, string $active = ''): void
{
    page_start($title, 'user');
    $customerName = (string)($_SESSION['bu_customer_name'] ?? '');
    echo '<header class="site-header bu-header"><div class="site-kicker">AREA PELANGGAN</div><nav class="site-nav">';
    $links = [
        ['Beranda', '/user/', 'home'],
        ['Booking', '/user/booking.php', 'booking'],
        ['Riwayat', '/user/riwayat.php', 'history'],
        ['Pembayaran', '/user/pembayaran.php', 'payment'],
    ];
    foreach ($links as [$label, $url, $key]) echo '<a' . ($active === $key ? ' class="bu-nav-active"' : '') . ' href="' . e($url) . '">' . e($label) . '</a>';
    echo '</nav><div class="bu-mode-switch"><a href="/">Beranda</a><a class="bu-mode-current" href="/user/">Mode Pelanggan</a><a href="/admin/">Mode Admin</a></div><a class="button button-outline bu-header-identity" href="/user/riwayat.php">' . ($customerName !== '' ? 'Akun: ' . e($customerName) : 'Identifikasi pelanggan') . '</a></header><main class="bu-main">';
    if (!empty($_SESSION['bu_flash'])) {
        echo '<div class="bu-alert bu-alert-success">' . e($_SESSION['bu_flash']) . '</div>';
        unset($_SESSION['bu_flash']);
    }
    if (!empty($GLOBALS['bu_error'])) echo '<div class="bu-alert bu-alert-error">' . e($GLOBALS['bu_error']) . '</div>';
}
function bu_layout_end(string $note = ''): void
{
    if ($note !== '') echo '<p class="footnote bu-footnote">' . e($note) . '</p>';
    echo '</main><footer class="site-footer"><span>AREA PELANGGAN</span><span>Mode Demo · <a href="/admin/">Pindah ke Admin</a></span></footer>';
    page_end();
}
function bu_handle_post(PDO $pdo, callable $callback): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    try {
        bu_check_csrf();
        $callback();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($ex->getCode() === '23505') bu_error('Nomor telepon/email atau data booking sudah digunakan. Periksa data lalu coba lagi.');
        elseif ($ex->getCode() === '23503') bu_error('Data terkait tidak ditemukan atau masih terhubung dengan data lain.');
        elseif ($ex->getCode() === '23514') bu_error('Data tidak memenuhi aturan database. Periksa kembali isian.');
        else bu_error('Terjadi kesalahan database. Periksa data dan coba lagi. Detail: ' . $ex->getMessage());
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        bu_error($ex->getMessage());
    }
}
function bu_id(PDO $pdo, string $table, string $column, string $prefix, int $width, int $lock, int $substringStart): string
{
    $pdo->query('SELECT pg_advisory_xact_lock(90512026, ' . $lock . ')');
    $pattern = $prefix . '[0-9]+';
    $sql = 'SELECT COALESCE(MAX(CAST(SUBSTRING(' . $column . ' FROM ' . $substringStart . ') AS INTEGER)),0) FROM ' . $table . ' WHERE ' . $column . ' ~ ' . $pdo->quote('^' . $pattern . '$');
    $next = (int)$pdo->query($sql)->fetchColumn() + 1;
    $id = $prefix . str_pad((string)$next, $width, '0', STR_PAD_LEFT);
    if (strlen($id) > 5 && !in_array($table, ['pembayaran', 'jadwal'], true)) throw new RuntimeException('Kapasitas ID tabel sudah mencapai batas kolom.');
    return $id;
}
function bu_payment_state(float $total, float $paid): string
{
    if ($paid <= 0) return 'Belum dibayar';
    if ($paid + 0.0001 < $total) return 'Dibayar sebagian';
    if (abs($paid - $total) <= 0.0001) return 'Lunas';
    return 'Kelebihan bayar';
}
function bu_status_class(?string $status): string
{
    return match ($status) {
        'Pending' => 'pending',
        'Confirmed' => 'confirmed',
        'Done' => 'done',
        'Cancelled' => 'cancelled',
        default => 'unknown'
    };
}
