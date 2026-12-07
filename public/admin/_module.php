<?php

declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
bm_require_admin();
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['bm_csrf'])) $_SESSION['bm_csrf'] = bin2hex(random_bytes(32));
function bm_csrf(): string
{
    return (string)$_SESSION['bm_csrf'];
}
function bm_check_csrf(): void
{
    if (!hash_equals(bm_csrf(), (string)($_POST['csrf_token'] ?? ''))) throw new RuntimeException('Sesi formulir tidak valid. Muat ulang halaman.');
}
function bm_flash(string $message): never
{
    $_SESSION['bm_flash'] = $message;
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}
function bm_id(PDO $pdo, string $table, string $column, string $prefix, int $width, int $lock): string
{
    $pdo->query('SELECT pg_advisory_xact_lock(90512026, ' . $lock . ')');
    $sql = 'SELECT COALESCE(MAX(CAST(SUBSTRING(' . $column . ' FROM ' . (strlen($prefix) + 1) . ') AS INTEGER)),0) FROM ' . $table . " WHERE " . $column . " ~ '^" . $prefix . "[0-9]+$'";
    $next = (int)$pdo->query($sql)->fetchColumn() + 1;
    $id = $prefix . str_pad((string)$next, $width, '0', STR_PAD_LEFT);
    if (strlen($id) > 5 && $table !== 'jadwal' && $table !== 'pembayaran') throw new RuntimeException('Kapasitas ID tabel sudah mencapai batas kolom.');
    if (strlen($id) > 10) throw new RuntimeException('Kapasitas ID sudah mencapai batas kolom.');
    return $id;
}
/** Sinkronkan jadwal kapster dari booking Confirmed tanpa membuat baris duplikat. */
function bm_sync_booking_schedule(PDO $pdo, string $bookingId): void
{
    $booking = $pdo->prepare("SELECT staffkapster_id, waktu_booking, status FROM booking WHERE booking_id = :id FOR UPDATE");
    $booking->execute(['id' => $bookingId]);
    $row = $booking->fetch();
    if (!$row || $row['status'] !== 'Confirmed') return;

    // Kunci transaksi agar dua proses konfirmasi tidak membuat jadwal yang sama.
    $pdo->query('SELECT pg_advisory_xact_lock(90512026, 16)');
    $exists = $pdo->prepare('SELECT 1 FROM jadwal WHERE staff_id = :staff AND tanggal_jadwal = CAST(:stamp AS timestamp) LIMIT 1');
    $exists->execute([
        'staff' => $row['staffkapster_id'],
        'stamp' => date('Y-m-d H:i:s', strtotime((string)$row['waktu_booking']))
    ]);
    if ($exists->fetchColumn()) return;

    $scheduleId = bm_id($pdo, 'jadwal', 'jadwal_id', 'J', 2, 16);
    $insert = $pdo->prepare('INSERT INTO jadwal(jadwal_id, staff_id, tanggal_jadwal, waktu) VALUES(:id, :staff, :stamp, CAST(:day AS date))');
    $stamp = date('Y-m-d H:i:s', strtotime((string)$row['waktu_booking']));
    $insert->execute([
        'id' => $scheduleId,
        'staff' => $row['staffkapster_id'],
        'stamp' => $stamp,
        'day' => substr($stamp, 0, 10)
    ]);
}

function bm_sync_all_confirmed_schedules(PDO $pdo): void
{
    $pdo->beginTransaction();
    try {
        $ids = $pdo->query("SELECT booking_id FROM booking WHERE status = 'Confirmed' ORDER BY waktu_booking, booking_id")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) bm_sync_booking_schedule($pdo, (string)$id);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function bm_layout_start(string $title, string $active): void
{
    page_start($title, 'admin');
    $items = [
        ['Dashboard', '/admin/'],
        ['Cabang', '/admin/cabang.php'],
        ['Staff', '/admin/staff.php'],
        ['Kapster', '/admin/kapster.php'],
        ['Kasir', '/admin/kasir.php'],
        ['Pelanggan', '/admin/pelanggan.php'],
        ['Layanan', '/admin/layanan.php'],
        ['Produk & Stok', '/admin/produk.php'],
        ['Booking', '/admin/booking.php'],
        ['Jadwal', '/admin/jadwal.php'],
        ['Pembayaran', '/admin/pembayaran.php'],
        ['Ulasan', '/admin/ulasan.php'],
        ['Laporan', '/admin/laporan.php']
    ];
    echo '<div class="admin-shell"><aside class="sidebar"><div class="brand brand-light">BARBER<span>HOUSE</span></div><p class="sidebar-label">WORKSPACE</p><nav class="sidebar-nav">';
    foreach ($items as [$label, $url]) echo '<a class="' . ($label === $active ? 'active' : '') . '" href="' . e($url) . '">' . e($label) . '</a>';
    echo '</nav><div class="admin-mode-switch">' . bm_leave_admin_form('Beranda', '/') . bm_leave_admin_form('Mode Pelanggan', '/user/') . '<a class="mode-current" href="/admin/">Mode Admin</a>' . '</div></aside><main class="admin-main"><header class="page-topbar"><div><p class="eyebrow">ADMINISTRATION</p><h1>' . e($title) . '</h1></div><span class="demo-tag">Admin terlindungi</span></header>';  
    if (!empty($_SESSION['bm_flash'])) {
        echo '<div class="bm-alert bm-success">' . e($_SESSION['bm_flash']) . '</div>';
        unset($_SESSION['bm_flash']);
    }
    if (!empty($GLOBALS['bm_page_error'])) echo '<div class="bm-alert bm-error">' . e($GLOBALS['bm_page_error']) . '</div>';
}
function bm_layout_end(string $note = ''): void
{
    if ($note !== '') echo '<p class="footnote">' . e($note) . '</p>';
    echo '</main></div>';
    page_end();
}
function bm_error(string $message): void
{
    $GLOBALS['bm_page_error'] = $message;
}
function bm_post(PDO $pdo, callable $handler): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    try {
        bm_check_csrf();
        $handler();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e->getCode() === '23505') bm_error('Data duplikat. Periksa ID atau nilai unik.');
        elseif ($e->getCode() === '23503') bm_error('Data tidak dapat diproses karena masih terhubung dengan data lain.');
        elseif ($e->getCode() === '23514') bm_error('Data tidak memenuhi aturan database.');
        else bm_error('Terjadi kesalahan database: ' . $e->getMessage());
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        bm_error($e->getMessage());
    }
}
function bm_hidden(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(bm_csrf()) . '">';
}
