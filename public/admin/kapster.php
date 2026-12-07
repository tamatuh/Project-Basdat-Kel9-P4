<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
bm_require_admin();

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$pdo = null;
$rows = [];
$error = '';
$success = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);
$editingId = trim((string)($_GET['edit'] ?? ''));
$editing = null;

function redirect_kapster(): never {
    header('Location: /admin/kapster.php');
    exit;
}

try {
    $pdo = db();
} catch (Throwable $exception) {
    $error = 'Koneksi database gagal. Periksa konfigurasi .env.';
}

if ($pdo instanceof PDO && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals((string)$_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        try {
            $staffId = trim((string)($_POST['staff_id'] ?? ''));
            $specialization = trim((string)($_POST['spesialisasi'] ?? ''));
            $ratingRaw = trim((string)($_POST['rating'] ?? ''));
            if ($staffId === '' || $specialization === '' || mb_strlen($specialization) > 30)
                throw new RuntimeException('Spesialisasi wajib diisi dan maksimal 30 karakter.');
            if ($ratingRaw === '' || !is_numeric($ratingRaw) || (float)$ratingRaw < 0 || (float)$ratingRaw > 5)
                throw new RuntimeException('Rating harus berupa angka dari 0 sampai 5.');

            $check = $pdo->prepare('SELECT 1 FROM kapster WHERE staff_id = :id');
            $check->execute(['id' => $staffId]);
            if (!$check->fetchColumn()) throw new RuntimeException('Data Kapster tidak ditemukan.');

            $update = $pdo->prepare('UPDATE kapster SET spesialisasi = :specialization, rating = :rating WHERE staff_id = :id');
            $update->execute(['specialization' => $specialization, 'rating' => $ratingRaw, 'id' => $staffId]);
            $_SESSION['flash_success'] = 'Data Kapster berhasil diperbarui.';
            redirect_kapster();
        } catch (PDOException $exception) {
            $error = 'Perubahan gagal disimpan ke database. Periksa kembali data lalu coba lagi.';
        } catch (Throwable $exception) {
            $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'Terjadi kesalahan saat memproses data.';
        }
    }
}

if ($pdo instanceof PDO) {
    try {
        $rows = $pdo->query("SELECT k.staff_id, s.nama_staff, s.cabang_id, c.nama_cabang,
                                    k.spesialisasi, k.rating
                             FROM kapster k
                             JOIN staff s ON s.staff_id = k.staff_id
                             LEFT JOIN cabang c ON c.cabang_id = s.cabang_id
                             ORDER BY s.nama_staff")->fetchAll();
        if ($editingId !== '') {
            $find = $pdo->prepare('SELECT k.staff_id, s.nama_staff, k.spesialisasi, k.rating FROM kapster k JOIN staff s ON s.staff_id = k.staff_id WHERE k.staff_id = :id');
            $find->execute(['id' => $editingId]);
            $editing = $find->fetch() ?: null;
            if (!$editing) $error = 'Data Kapster yang ingin diedit tidak ditemukan.';
        }
    } catch (Throwable $exception) {
        $error = 'Data Kapster gagal dibaca. Pastikan tabel staff, cabang, dan kapster tersedia.';
    }
}

page_start('Manajemen Kapster', 'admin');
$menu = [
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
    ['Laporan', '/admin/laporan.php'],
];
?>
<div class="admin-shell">
  <aside class="sidebar">
    <a class="brand brand-light" href="/">BARBER<span>HOUSE</span></a>
    <p class="sidebar-label">WORKSPACE</p>
    <nav class="sidebar-nav">
      <?php foreach ($menu as [$label, $url]): ?>
        <a class="<?= $label === 'Kapster' ? 'active' : ($url === '#' ? 'disabled-link' : '') ?>" href="<?= e($url) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="admin-mode-switch">
      <?= bm_leave_admin_form('Beranda', '/') ?>
      <?= bm_leave_admin_form('Mode Pelanggan', '/user/') ?>
      <a class="mode-current" href="/admin/">Mode Admin</a>
    </div>
  </aside>

  <main class="admin-main kapster-page">
    <header class="page-topbar"><div><p class="eyebrow">MANAJEMEN TIM</p><h1>Kapster</h1></div><span class="demo-tag">Mode Demo</span></header>
    <?php if ($error !== ''): ?><div class="notice notice-warning"><?= e($error) ?></div><?php endif; ?>
    <?php if ($success !== ''): ?><div class="notice notice-success"><?= e($success) ?></div><?php endif; ?>

    <section class="panel kapster-summary-panel">
      <div class="panel-heading"><div><p class="eyebrow">DATA KAPSTER</p><h2><?= $editing ? 'Edit data kapster' : 'Ringkasan kapster' ?></h2></div><span class="muted"><?= count($rows) ?> kapster</span></div>
      <?php if ($editing): ?>
      <form method="post" class="form-grid">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="staff_id" value="<?= e($editing['staff_id']) ?>">
        <label>ID Staff<input value="<?= e($editing['staff_id']) ?>" disabled></label>
        <label>Nama Kapster<input value="<?= e($editing['nama_staff']) ?>" disabled></label>
        <label>Spesialisasi<input name="spesialisasi" maxlength="30" required value="<?= e($editing['spesialisasi']) ?>"></label>
        <label>Rating (0–5)<input name="rating" type="number" min="0" max="5" step="0.1" required value="<?= e($editing['rating']) ?>"></label>
        <div class="form-actions"><button class="button button-dark" type="submit">Simpan perubahan</button><a class="button button-outline" href="/admin/kapster.php">Batal</a></div>
      </form>
      <p class="form-help">Nama dan cabang mengikuti data Staff. Untuk mengubah nama atau cabang, gunakan halaman Staff.</p>
      <?php else: ?>
      <p class="form-help">Halaman ini mengelola spesialisasi dan rating kapster. Kapster ditambahkan melalui halaman Staff dengan jabatan Kapster.</p>
      <?php endif; ?>
    </section>

    <section class="panel kapster-list-panel">
      <div class="panel-heading"><div><p class="eyebrow">DATABASE POSTGRESQL</p><h2>Daftar kapster</h2></div><span class="muted"><?= count($rows) ?> data</span></div>
      <?php if (!$rows): ?><p class="empty-state">Belum ada data Kapster.</p><?php else: ?>
      <div class="table-wrap"><table><thead><tr><th>ID Staff</th><th>Nama</th><th>Cabang</th><th>Spesialisasi</th><th>Rating</th><th>Aksi</th></tr></thead><tbody>
      <?php foreach ($rows as $row): ?><tr>
        <td class="cell-strong"><?= e($row['staff_id']) ?></td><td><?= e($row['nama_staff']) ?></td><td><?= e($row['nama_cabang'] ?? 'Cabang tidak ditemukan') ?></td><td><?= e($row['spesialisasi']) ?></td><td><span class="kapster-rating">★ <?= e(number_format((float)$row['rating'], 1, ',', '.')) ?>/5</span></td>
        <td><a class="text-action" href="/admin/kapster.php?edit=<?= rawurlencode((string)$row['staff_id']) ?>">Edit</a></td>
      </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
    <p class="footnote">Data Kapster terhubung langsung ke tabel Staff. Modul ini tidak menambahkan tabel atau mengubah struktur database.</p>
  </main>
</div>
<?php page_end(); ?>
