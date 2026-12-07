<?php

declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
bm_require_admin();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$pdo = null;
$branches = [];
$editing = null;
$confirmDelete = null;
$error = '';
$success = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);

function redirect_cabang(): never
{
    header('Location: /admin/cabang.php');
    exit;
}

try {
    $pdo = db();
} catch (Throwable $exception) {
    $error = 'Koneksi database gagal. Periksa konfigurasi .env.';
}

if ($pdo instanceof PDO && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'save') {
                $name = trim((string)($_POST['nama_cabang'] ?? ''));
                $address = trim((string)($_POST['alamat_cabang'] ?? ''));
                $branchId = trim((string)($_POST['cabang_id'] ?? ''));

                if ($name === '' || $address === '') {
                    throw new RuntimeException('Nama cabang dan alamat wajib diisi.');
                }
                if (mb_strlen($name) > 20) {
                    throw new RuntimeException('Nama cabang maksimal 20 karakter.');
                }
                if (mb_strlen($address) > 100) {
                    throw new RuntimeException('Alamat cabang maksimal 100 karakter.');
                }

                if ($branchId !== '') {
                    $statement = $pdo->prepare('UPDATE cabang SET nama_cabang = :nama, alamat_cabang = :alamat WHERE cabang_id = :id');
                    $statement->execute(['nama' => $name, 'alamat' => $address, 'id' => $branchId]);
                    if ($statement->rowCount() === 0) {
                        $check = $pdo->prepare('SELECT 1 FROM cabang WHERE cabang_id = :id');
                        $check->execute(['id' => $branchId]);
                        if (!$check->fetchColumn()) {
                            throw new RuntimeException('Data cabang tidak ditemukan.');
                        }
                    }
                    $_SESSION['flash_success'] = 'Data cabang berhasil diperbarui.';
                } else {
                    $pdo->beginTransaction();
                    // Kunci transaksi mencegah dua proses membuat ID cabang yang sama.
                    $pdo->query("SELECT pg_advisory_xact_lock(90512026, 1)");
                    $lastNumber = (int)$pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(cabang_id FROM 3) AS INTEGER)), 0) FROM cabang WHERE cabang_id ~ '^CB[0-9]+$'")->fetchColumn();
                    $newId = 'CB' . str_pad((string)($lastNumber + 1), 3, '0', STR_PAD_LEFT);
                    if (strlen($newId) > 10) {
                        throw new RuntimeException('Nomor ID cabang sudah mencapai batas kolom database.');
                    }
                    $statement = $pdo->prepare('INSERT INTO cabang (cabang_id, nama_cabang, alamat_cabang) VALUES (:id, :nama, :alamat)');
                    $statement->execute(['id' => $newId, 'nama' => $name, 'alamat' => $address]);
                    $pdo->commit();
                    $_SESSION['flash_success'] = "Cabang baru berhasil ditambahkan dengan ID {$newId}.";
                }
                redirect_cabang();
            }

            if ($action === 'delete') {
                $branchId = trim((string)($_POST['cabang_id'] ?? ''));
                if ($branchId === '') {
                    throw new RuntimeException('ID cabang tidak valid.');
                }
                $statement = $pdo->prepare('DELETE FROM cabang WHERE cabang_id = :id');
                $statement->execute(['id' => $branchId]);
                if ($statement->rowCount() === 0) {
                    throw new RuntimeException('Data cabang tidak ditemukan.');
                }
                $_SESSION['flash_success'] = 'Data cabang berhasil dihapus.';
                redirect_cabang();
            }
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($exception->getCode() === '23503') {
                $error = 'Cabang tidak dapat dihapus karena masih digunakan oleh data staff atau booking.';
            } elseif ($exception->getCode() === '23505') {
                $error = 'ID cabang sudah digunakan. Muat ulang halaman dan coba lagi.';
            } else {
                $error = 'Operasi database gagal. Periksa data lalu coba kembali.';
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'Terjadi kesalahan saat memproses data.';
        }
    }
}

if ($pdo instanceof PDO) {
    try {
        $branches = $pdo->query('SELECT cabang_id, nama_cabang, alamat_cabang FROM cabang ORDER BY cabang_id')->fetchAll();
        $deleteId = trim((string)($_GET['confirm_delete'] ?? ''));
        if ($deleteId !== '') {
            $statement = $pdo->prepare('SELECT cabang_id, nama_cabang FROM cabang WHERE cabang_id = :id');
            $statement->execute(['id' => $deleteId]);
            $confirmDelete = $statement->fetch() ?: null;
        }
        $editId = trim((string)($_GET['edit'] ?? ''));
        if ($editId !== '') {
            $statement = $pdo->prepare('SELECT cabang_id, nama_cabang, alamat_cabang FROM cabang WHERE cabang_id = :id');
            $statement->execute(['id' => $editId]);
            $editing = $statement->fetch() ?: null;
            if (!$editing) {
                $error = 'Data cabang yang ingin diedit tidak ditemukan.';
            }
        }
    } catch (Throwable $exception) {
        $error = 'Data cabang tidak dapat dibaca dari database.';
    }
}

page_start('Kelola Cabang', 'admin');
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
                <a class="<?= $label === 'Cabang' ? 'active' : (str_starts_with($url, '#') ? 'disabled-link' : '') ?>" href="<?= e($url) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="admin-mode-switch">
      <?= bm_leave_admin_form('Beranda', '/') ?>
      <?= bm_leave_admin_form('Mode Pelanggan', '/user/') ?>
      <a class="mode-current" href="/admin/">Mode Admin</a>
    </div>
    </aside>

    <main class="admin-main">
        <header class="page-topbar">
            <div>
                <p class="eyebrow">ADMINISTRATION</p>
                <h1>Kelola Cabang</h1>
            </div>
        </header>

        <?php if ($success !== ''): ?><div class="module-alert module-alert-success"><?= e($success) ?></div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="module-alert module-alert-error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($confirmDelete): ?>
            <section class="module-alert module-alert-error delete-confirm-panel">
                <strong>Konfirmasi penghapusan</strong>
                <p>Yakin ingin menghapus <?= e($confirmDelete['nama_cabang']) ?> (<?= e($confirmDelete['cabang_id']) ?>)? Jika cabang masih digunakan staff atau booking, database akan menolak penghapusan.</p>
                <div class="form-actions">
                    <form method="post" action="/admin/cabang.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="cabang_id" value="<?= e($confirmDelete['cabang_id']) ?>"><button class="button button-dark" type="submit">Ya, hapus cabang</button></form>
                    <a class="button button-outline" href="/admin/cabang.php">Batal</a>
                </div>
            </section>
        <?php endif; ?>

        <section class="panel branch-form-panel">
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">DATA CABANG</p>
                    <h2><?= $editing ? 'Edit cabang' : 'Tambah cabang' ?></h2>
                </div>
            </div>
            <form method="post" action="/admin/cabang.php" class="branch-form">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="cabang_id" value="<?= e($editing['cabang_id'] ?? '') ?>">
                <label>Nama cabang <span>(maks. 20 karakter)</span>
                    <input type="text" name="nama_cabang" maxlength="20" required value="<?= e($editing['nama_cabang'] ?? '') ?>" placeholder="Contoh: Cabang Bogor">
                </label>
                <label>Alamat cabang <span>(maks. 50 karakter)</span>
                    <textarea name="alamat_cabang" maxlength="50" rows="3" required placeholder="Masukkan alamat lengkap cabang"><?= e($editing['alamat_cabang'] ?? '') ?></textarea>
                </label>
                <div class="form-actions">
                    <button class="button button-dark" type="submit"><?= $editing ? 'Simpan perubahan' : 'Tambah cabang' ?></button>
                    <?php if ($editing): ?><a class="button button-outline" href="/admin/cabang.php">Batal edit</a><?php endif; ?>
                </div>
            </form>
            <p class="form-help">ID cabang dibuat otomatis oleh sistem. Data yang sudah dipakai staff atau booking tidak dapat dihapus.</p>
        </section>

        <section class="panel branch-list-panel">
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">DATABASE POSTGRESQL</p>
                    <h2>Daftar cabang</h2>
                </div><span class="muted"><?= count($branches) ?> data</span>
            </div>
            <?php if (!$branches): ?>
                <p class="empty-state">Belum ada data cabang atau database belum dapat dibaca.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Nama cabang</th>
                                <th>Alamat</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($branches as $branch): ?>
                                <tr>
                                    <td class="cell-strong"><?= e($branch['cabang_id']) ?></td>
                                    <td><?= e($branch['nama_cabang']) ?></td>
                                    <td class="branch-address-cell"><?= e($branch['alamat_cabang']) ?></td>
                                    <td>
                                        <div class="row-actions">
                                            <a class="text-action" href="/admin/cabang.php?edit=<?= rawurlencode((string)$branch['cabang_id']) ?>">Edit</a>
                                            <a class="text-action text-action-danger" href="/admin/cabang.php?confirm_delete=<?= rawurlencode((string)$branch['cabang_id']) ?>">Hapus</a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
        <p class="footnote">Modul ini hanya mengelola tabel cabang. Tidak ada tabel, kolom, atau data lain yang dibuat atau diubah.</p>
    </main>
</div>
<?php page_end(); ?>