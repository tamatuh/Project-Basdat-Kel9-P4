<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
bm_require_admin();

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$pdo = null;
$rows = [];
$editing = null;
$confirmDelete = null;
$error = '';
$success = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);
$search = trim((string)($_GET['q'] ?? ''));

function redirect_pelanggan(string $query = ''): never {
    header('Location: /admin/pelanggan.php' . ($query !== '' ? '?q=' . rawurlencode($query) : ''));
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
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'save') {
                $customerId = trim((string)($_POST['pelanggan_id'] ?? ''));
                $name = trim((string)($_POST['nama_pelanggan'] ?? ''));
                $phone = trim((string)($_POST['no_telp'] ?? ''));
                $email = trim((string)($_POST['email'] ?? ''));

                if ($name === '' || $phone === '') throw new RuntimeException('Nama pelanggan dan nomor telepon wajib diisi.');
                if (mb_strlen($name) > 50) throw new RuntimeException('Nama pelanggan maksimal 50 karakter.');
                if (mb_strlen($phone) > 15) throw new RuntimeException('Nomor telepon maksimal 15 karakter.');
                if (!preg_match('/^[0-9+() .-]{6,15}$/', $phone)) throw new RuntimeException('Format nomor telepon tidak valid. Gunakan angka dan karakter +, spasi, tanda kurung, atau strip.');
                if ($email !== '' && mb_strlen($email) > 50) throw new RuntimeException('Email maksimal 50 karakter.');
                if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Format email tidak valid.');

                if ($customerId !== '') {
                    $check = $pdo->prepare('SELECT pelanggan_id FROM pelanggan WHERE pelanggan_id = :id');
                    $check->execute(['id' => $customerId]);
                    if (!$check->fetchColumn()) throw new RuntimeException('Data pelanggan tidak ditemukan.');
                    $update = $pdo->prepare('UPDATE pelanggan SET nama_pelanggan=:name, no_telp=:phone, email=:email WHERE pelanggan_id=:id');
                    $update->execute(['name' => $name, 'phone' => $phone, 'email' => $email !== '' ? $email : null, 'id' => $customerId]);
                    $_SESSION['flash_success'] = 'Data pelanggan berhasil diperbarui.';
                    redirect_pelanggan($search);
                }

                $pdo->beginTransaction();
                $pdo->query('SELECT pg_advisory_xact_lock(90512026, 3)');
                $lastNumber = (int)$pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(pelanggan_id FROM 3) AS INTEGER)), 0) FROM pelanggan WHERE pelanggan_id ~ '^PL[0-9]+$'")->fetchColumn();
                $newId = 'PL' . str_pad((string)($lastNumber + 1), 3, '0', STR_PAD_LEFT);
                if (strlen($newId) > 5) throw new RuntimeException('Nomor ID pelanggan sudah mencapai batas kolom database (5 karakter).');
                $insert = $pdo->prepare('INSERT INTO pelanggan (pelanggan_id, nama_pelanggan, no_telp, email) VALUES (:id, :name, :phone, :email)');
                $insert->execute(['id' => $newId, 'name' => $name, 'phone' => $phone, 'email' => $email !== '' ? $email : null]);
                $pdo->commit();
                $_SESSION['flash_success'] = "Pelanggan baru berhasil ditambahkan dengan ID {$newId}.";
                redirect_pelanggan($search);
            }

            if ($action === 'delete') {
                $customerId = trim((string)($_POST['pelanggan_id'] ?? ''));
                if ($customerId === '') throw new RuntimeException('ID pelanggan tidak valid.');
                $delete = $pdo->prepare('DELETE FROM pelanggan WHERE pelanggan_id = :id');
                $delete->execute(['id' => $customerId]);
                if ($delete->rowCount() === 0) throw new RuntimeException('Data pelanggan tidak ditemukan.');
                $_SESSION['flash_success'] = 'Data pelanggan berhasil dihapus.';
                redirect_pelanggan($search);
            }
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($exception->getCode() === '23503') $error = 'Pelanggan tidak dapat dihapus karena masih memiliki riwayat booking.';
            elseif ($exception->getCode() === '23505') $error = 'Nomor telepon atau email sudah digunakan pelanggan lain.';
            elseif ($exception->getCode() === '23514') $error = 'Data tidak memenuhi aturan database. Periksa kembali isian.';
            else $error = 'Terjadi kesalahan database. Periksa log aplikasi jika masalah berlanjut.';
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'Terjadi kesalahan saat memproses data pelanggan.';
        }
    }
}

if ($pdo instanceof PDO) {
    try {
        if (isset($_GET['edit']) && $_GET['edit'] !== '') {
            $stmt = $pdo->prepare('SELECT pelanggan_id, nama_pelanggan, no_telp, email FROM pelanggan WHERE pelanggan_id = :id');
            $stmt->execute(['id' => (string)$_GET['edit']]);
            $editing = $stmt->fetch() ?: null;
            if (!$editing && $error === '') $error = 'Data pelanggan yang ingin diedit tidak ditemukan.';
        }
        if (isset($_GET['confirm_delete']) && $_GET['confirm_delete'] !== '') {
            $stmt = $pdo->prepare('SELECT pelanggan_id, nama_pelanggan, no_telp FROM pelanggan WHERE pelanggan_id = :id');
            $stmt->execute(['id' => (string)$_GET['confirm_delete']]);
            $confirmDelete = $stmt->fetch() ?: null;
        }
        $sql = 'SELECT p.pelanggan_id, p.nama_pelanggan, p.no_telp, p.email,
                       COUNT(b.booking_id) AS jumlah_booking,
                       MAX(b.waktu_booking) AS booking_terakhir
                FROM pelanggan p
                LEFT JOIN booking b ON b.pelanggan_id = p.pelanggan_id';
        $params = [];
        if ($search !== '') {
            $sql .= ' WHERE p.pelanggan_id ILIKE :search OR p.nama_pelanggan ILIKE :search OR p.no_telp ILIKE :search OR COALESCE(p.email, \'\') ILIKE :search';
            $params['search'] = '%' . $search . '%';
        }
        $sql .= ' GROUP BY p.pelanggan_id, p.nama_pelanggan, p.no_telp, p.email ORDER BY p.nama_pelanggan ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    } catch (Throwable $exception) {
        if ($error === '') $error = 'Data pelanggan gagal dimuat. Periksa struktur database dan koneksi.';
    }
}

page_start('Manajemen Pelanggan', 'admin');
?>
<div class="admin-shell">
  <aside class="sidebar">
    <a class="brand brand-light" href="/">BARBER<span>HOUSE</span></a>
    <p class="sidebar-label">WORKSPACE</p>
    <nav class="sidebar-nav">
      <?php
      $menu = [
        ['Dashboard', '/admin/'], ['Cabang', '/admin/cabang.php'], ['Staff', '/admin/staff.php'],
        ['Kapster', '/admin/kapster.php'], ['Kasir', '/admin/kasir.php'], ['Pelanggan', '/admin/pelanggan.php'],
        ['Layanan', '/admin/layanan.php'], ['Produk & Stok', '/admin/produk.php'], ['Booking', '/admin/booking.php'], ['Jadwal', '/admin/jadwal.php'],
        ['Pembayaran', '/admin/pembayaran.php'], ['Ulasan', '/admin/ulasan.php'], ['Laporan', '/admin/laporan.php'],
      ];
      foreach ($menu as [$label, $url]):
        $active = $label === 'Pelanggan';
      ?>
        <a class="<?= $active ? 'active' : (str_starts_with($url, '#') ? 'disabled-link' : '') ?>" href="<?= e($url) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="admin-mode-switch">
      <?= bm_leave_admin_form('Beranda', '/') ?>
      <?= bm_leave_admin_form('Mode Pelanggan', '/user/') ?>
      <a class="mode-current" href="/admin/">Mode Admin</a>
    </div>
  </aside>

  <main class="admin-main">
    <header class="page-topbar"><div><p class="eyebrow">CUSTOMER DATABASE</p><h1>Manajemen Pelanggan</h1></div><span class="demo-tag">Mode Demo</span></header>
    <?php if ($success !== ''): ?><div class="customer-alert customer-alert-success"><?= e($success) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="customer-alert customer-alert-error"><?= e($error) ?></div><?php endif; ?>

    <?php if ($confirmDelete): ?>
      <section class="customer-alert customer-alert-error customer-delete-confirm">
        <strong>Konfirmasi penghapusan</strong>
        <p>Yakin ingin menghapus <?= e($confirmDelete['nama_pelanggan']) ?> (<?= e($confirmDelete['pelanggan_id']) ?>)? Pelanggan yang masih memiliki booking tidak dapat dihapus.</p>
        <div class="customer-actions">
          <form method="post" action="/admin/pelanggan.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="pelanggan_id" value="<?= e($confirmDelete['pelanggan_id']) ?>"><button class="button button-dark" type="submit">Ya, hapus pelanggan</button></form>
          <a class="button button-outline" href="/admin/pelanggan.php">Batal</a>
        </div>
      </section>
    <?php endif; ?>

    <section class="panel customer-form-panel">
      <div class="panel-heading"><div><p class="eyebrow">CUSTOMER INFORMATION</p><h2><?= $editing ? 'Edit pelanggan' : 'Tambah pelanggan' ?></h2></div></div>
      <form method="post" action="/admin/pelanggan.php" class="customer-form">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="pelanggan_id" value="<?= e($editing['pelanggan_id'] ?? '') ?>">
        <label>Nama pelanggan <span>(maks. 50 karakter)</span><input type="text" name="nama_pelanggan" maxlength="50" required value="<?= e($editing['nama_pelanggan'] ?? '') ?>" placeholder="Nama lengkap pelanggan"></label>
        <label>Nomor telepon <span>(unik, maks. 15 karakter)</span><input type="tel" name="no_telp" maxlength="15" required value="<?= e($editing['no_telp'] ?? '') ?>" placeholder="Contoh: 081234567890"></label>
        <label>Email <span>(opsional, unik, maks. 50 karakter)</span><input type="email" name="email" maxlength="50" value="<?= e($editing['email'] ?? '') ?>" placeholder="nama@email.com"></label>
        <div class="customer-actions"><button class="button button-dark" type="submit"><?= $editing ? 'Simpan perubahan' : 'Tambah pelanggan' ?></button><?php if ($editing): ?><a class="button button-outline" href="/admin/pelanggan.php">Batal edit</a><?php endif; ?></div>
      </form>
      <p class="customer-help">ID pelanggan dibuat otomatis dengan format PL001, PL002, dan seterusnya. Email boleh dikosongkan. Nomor telepon dan email (jika diisi) harus unik.</p>
    </section>

    <section class="panel customer-list-panel">
      <div class="panel-heading"><div><p class="eyebrow">DATABASE POSTGRESQL</p><h2>Daftar pelanggan</h2></div><span class="muted"><?= count($rows) ?> data ditampilkan</span></div>
      <form method="get" action="/admin/pelanggan.php" class="customer-search"><label for="customer-search-input">Cari pelanggan</label><input id="customer-search-input" type="search" name="q" value="<?= e($search) ?>" placeholder="Cari ID, nama, nomor telepon, atau email"><button class="button button-dark" type="submit">Cari</button><?php if ($search !== ''): ?><a class="button button-outline" href="/admin/pelanggan.php">Reset</a><?php endif; ?></form>
      <?php if (!$rows): ?><p class="empty-state"><?= $search !== '' ? 'Tidak ada pelanggan yang cocok dengan pencarian.' : 'Belum ada data pelanggan.' ?></p><?php else: ?>
      <div class="table-wrap"><table><thead><tr><th>ID</th><th>Nama</th><th>Nomor telepon</th><th>Email</th><th>Jumlah booking</th><th>Booking terakhir</th><th>Aksi</th></tr></thead><tbody>
      <?php foreach ($rows as $row): ?><tr>
        <td class="cell-strong"><?= e($row['pelanggan_id']) ?></td><td><?= e($row['nama_pelanggan']) ?></td><td><?= e($row['no_telp']) ?></td><td><?= e($row['email'] ?: '—') ?></td><td><?= e($row['jumlah_booking']) ?></td><td><?= $row['booking_terakhir'] ? e(date('d/m/Y H:i', strtotime((string)$row['booking_terakhir']))) : '—' ?></td>
        <td><div class="customer-row-actions"><a class="text-action" href="/admin/pelanggan.php?edit=<?= rawurlencode((string)$row['pelanggan_id']) ?>">Edit</a><a class="text-action text-action-danger" href="/admin/pelanggan.php?confirm_delete=<?= rawurlencode((string)$row['pelanggan_id']) ?>">Hapus</a></div></td>
      </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
    <p class="footnote">Pelanggan yang sudah memiliki riwayat booking tidak dapat dihapus karena relasi booking menggunakan ON DELETE RESTRICT. Modul ini tidak mengubah struktur database.</p>
  </main>
</div>
<?php page_end(); ?>
