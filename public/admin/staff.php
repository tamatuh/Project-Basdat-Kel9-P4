<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
bm_require_admin();

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

$pdo = null;
$staffRows = $branches = $supervisors = [];
$editing = null;
$confirmDelete = null;
$error = '';
$success = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);

function redirect_staff(): never {
    header('Location: /admin/staff.php');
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
                $staffId = trim((string)($_POST['staff_id'] ?? ''));
                $name = trim((string)($_POST['nama_staff'] ?? ''));
                $branchId = trim((string)($_POST['cabang_id'] ?? ''));
                $supervisorId = trim((string)($_POST['supervisor_id'] ?? ''));
                $position = trim((string)($_POST['jabatan'] ?? ''));
                $salaryRaw = trim((string)($_POST['gaji'] ?? ''));
                $specialization = trim((string)($_POST['spesialisasi'] ?? ''));

                if ($name === '' || $branchId === '' || $position === '' || $salaryRaw === '')
                    throw new RuntimeException('Nama, cabang, jabatan, dan gaji wajib diisi.');
                if (mb_strlen($name) > 50) throw new RuntimeException('Nama staff maksimal 50 karakter.');
                if (!in_array($position, ['Kapster', 'Kasir', 'Manager', 'Admin'], true))
                    throw new RuntimeException('Jabatan tidak valid.');
                if (!is_numeric($salaryRaw) || (float)$salaryRaw < 0)
                    throw new RuntimeException('Gaji harus berupa angka minimal 0.');
                if ($supervisorId !== '' && $supervisorId === $staffId)
                    throw new RuntimeException('Staff tidak dapat menjadi supervisor untuk dirinya sendiri.');
                if ($position === 'Kapster' && ($specialization === '' || mb_strlen($specialization) > 30))
                    throw new RuntimeException('Spesialisasi Kapster wajib diisi (maksimal 30 karakter).');

                $checkBranch = $pdo->prepare('SELECT 1 FROM cabang WHERE cabang_id = :id');
                $checkBranch->execute(['id' => $branchId]);
                if (!$checkBranch->fetchColumn()) throw new RuntimeException('Cabang yang dipilih tidak ditemukan.');
                if ($supervisorId !== '') {
                    $checkSupervisor = $pdo->prepare('SELECT 1 FROM staff WHERE staff_id = :id');
                    $checkSupervisor->execute(['id' => $supervisorId]);
                    if (!$checkSupervisor->fetchColumn()) throw new RuntimeException('Supervisor yang dipilih tidak ditemukan.');
                }

                if ($staffId !== '') {
                    $existingQuery = $pdo->prepare('SELECT jabatan FROM staff WHERE staff_id = :id');
                    $existingQuery->execute(['id' => $staffId]);
                    $existingPosition = $existingQuery->fetchColumn();
                    if ($existingPosition === false) throw new RuntimeException('Data staff tidak ditemukan.');
                    if ($existingPosition !== $position)
                        throw new RuntimeException('Jabatan tidak dapat diubah melalui edit Staff. Ini untuk menjaga relasi Kapster/Kasir dan data booking atau pembayaran.');

                    // Tolak supervisor baru yang berada di bawah staff ini, agar tidak membentuk siklus.
                    if ($supervisorId !== '') {
                        $cycle = $pdo->prepare("WITH RECURSIVE descendants(staff_id) AS (
                            SELECT staff_id FROM staff WHERE supervisor_id = :root
                            UNION ALL
                            SELECT s.staff_id FROM staff s JOIN descendants d ON s.supervisor_id = d.staff_id
                        ) SELECT 1 FROM descendants WHERE staff_id = :candidate LIMIT 1");
                        $cycle->execute(['root' => $staffId, 'candidate' => $supervisorId]);
                        if ($cycle->fetchColumn()) throw new RuntimeException('Supervisor yang dipilih akan membentuk hubungan atasan-bawahan melingkar.');
                    }
                    $update = $pdo->prepare('UPDATE staff SET cabang_id=:branch, supervisor_id=:supervisor, nama_staff=:name, gaji=:salary WHERE staff_id=:id');
                    $update->execute([
                        'branch' => $branchId,
                        'supervisor' => $supervisorId !== '' ? $supervisorId : null,
                        'name' => $name,
                        'salary' => $salaryRaw,
                        'id' => $staffId,
                    ]);
                    if ($position === 'Kapster') {
                        $upsert = $pdo->prepare('INSERT INTO kapster (staff_id, spesialisasi, rating) VALUES (:id, :specialization, 0) ON CONFLICT (staff_id) DO UPDATE SET spesialisasi = EXCLUDED.spesialisasi');
                        $upsert->execute(['id' => $staffId, 'specialization' => $specialization]);
                    } elseif ($position === 'Kasir') {
                        $pdo->prepare('INSERT INTO kasir (staff_id) VALUES (:id) ON CONFLICT (staff_id) DO NOTHING')->execute(['id' => $staffId]);
                    }
                    $_SESSION['flash_success'] = 'Data staff berhasil diperbarui.';
                    redirect_staff();
                }

                $pdo->beginTransaction();
                $pdo->query('SELECT pg_advisory_xact_lock(90512026, 2)');
                $lastNumber = (int)$pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(staff_id FROM 3) AS INTEGER)), 0) FROM staff WHERE staff_id ~ '^ST[0-9]+$'")->fetchColumn();
                $newId = 'ST' . str_pad((string)($lastNumber + 1), 3, '0', STR_PAD_LEFT);
                if (strlen($newId) > 5) throw new RuntimeException('Nomor ID staff sudah mencapai batas kolom database (5 karakter).');
                $insert = $pdo->prepare('INSERT INTO staff (staff_id, cabang_id, supervisor_id, nama_staff, jabatan, gaji) VALUES (:id, :branch, :supervisor, :name, :position, :salary)');
                $insert->execute([
                    'id' => $newId,
                    'branch' => $branchId,
                    'supervisor' => $supervisorId !== '' ? $supervisorId : null,
                    'name' => $name,
                    'position' => $position,
                    'salary' => $salaryRaw,
                ]);
                if ($position === 'Kapster') {
                    $pdo->prepare('INSERT INTO kapster (staff_id, spesialisasi, rating) VALUES (:id, :specialization, 0)')
                        ->execute(['id' => $newId, 'specialization' => $specialization]);
                } elseif ($position === 'Kasir') {
                    $pdo->prepare('INSERT INTO kasir (staff_id) VALUES (:id)')->execute(['id' => $newId]);
                }
                $pdo->commit();
                $_SESSION['flash_success'] = "Staff baru berhasil ditambahkan dengan ID {$newId}.";
                redirect_staff();
            }

            if ($action === 'delete') {
                $staffId = trim((string)($_POST['staff_id'] ?? ''));
                if ($staffId === '') throw new RuntimeException('ID staff tidak valid.');
                // Jadwal akan terhapus CASCADE melalui tabel kapster, jadi lindungi jadwal yang sudah ada.
                $scheduleCheck = $pdo->prepare('SELECT 1 FROM jadwal WHERE staff_id = :id LIMIT 1');
                $scheduleCheck->execute(['id' => $staffId]);
                if ($scheduleCheck->fetchColumn()) throw new RuntimeException('Staff tidak dapat dihapus karena masih memiliki data jadwal.');
                $delete = $pdo->prepare('DELETE FROM staff WHERE staff_id = :id');
                $delete->execute(['id' => $staffId]);
                if ($delete->rowCount() === 0) throw new RuntimeException('Data staff tidak ditemukan.');
                $_SESSION['flash_success'] = 'Data staff berhasil dihapus.';
                redirect_staff();
            }
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($exception->getCode() === '23503') $error = 'Staff tidak dapat dihapus atau diubah karena masih digunakan oleh booking, pembayaran, atau data terkait.';
            elseif ($exception->getCode() === '23505') $error = 'ID staff sudah digunakan. Muat ulang halaman lalu coba lagi.';
            elseif ($exception->getCode() === '23514') $error = 'Data tidak memenuhi aturan pada database. Periksa kembali jabatan atau nilainya.';
            else $error = 'Operasi database gagal. Periksa data lalu coba kembali.';
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $exception instanceof RuntimeException ? $exception->getMessage() : 'Terjadi kesalahan saat memproses data.';
        }
    }
}

if ($pdo instanceof PDO) {
    try {
        $branches = $pdo->query('SELECT cabang_id, nama_cabang FROM cabang ORDER BY nama_cabang')->fetchAll();
        $supervisors = $pdo->query('SELECT staff_id, nama_staff FROM staff ORDER BY nama_staff')->fetchAll();
        $staffRows = $pdo->query("SELECT s.staff_id, s.nama_staff, s.jabatan, s.gaji, s.cabang_id,
                    c.nama_cabang, s.supervisor_id, sp.nama_staff AS nama_supervisor,
                    k.spesialisasi, k.rating
                FROM staff s
                LEFT JOIN cabang c ON c.cabang_id = s.cabang_id
                LEFT JOIN staff sp ON sp.staff_id = s.supervisor_id
                LEFT JOIN kapster k ON k.staff_id = s.staff_id
                ORDER BY s.staff_id")->fetchAll();
        $deleteId = trim((string)($_GET['confirm_delete'] ?? ''));
        if ($deleteId !== '') {
            $q = $pdo->prepare('SELECT staff_id, nama_staff, jabatan FROM staff WHERE staff_id=:id');
            $q->execute(['id' => $deleteId]);
            $confirmDelete = $q->fetch() ?: null;
        }
        $editId = trim((string)($_GET['edit'] ?? ''));
        if ($editId !== '') {
            $q = $pdo->prepare("SELECT s.staff_id, s.nama_staff, s.cabang_id, s.supervisor_id, s.jabatan, s.gaji, k.spesialisasi
                FROM staff s LEFT JOIN kapster k ON k.staff_id=s.staff_id WHERE s.staff_id=:id");
            $q->execute(['id' => $editId]);
            $editing = $q->fetch() ?: null;
            if (!$editing) $error = 'Data staff yang ingin diedit tidak ditemukan.';
        }
    } catch (Throwable $exception) {
        $error = 'Data staff tidak dapat dibaca dari database. Pastikan struktur tabel sesuai dengan file SQL proyek.';
    }
}

page_start('Kelola Staff', 'admin');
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
        <a class="<?= $label === 'Staff' ? 'active' : (str_starts_with($url, '#') ? 'disabled-link' : '') ?>" href="<?= e($url) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="admin-mode-switch">
      <?= bm_leave_admin_form('Beranda', '/') ?>
      <?= bm_leave_admin_form('Mode Pelanggan', '/user/') ?>
      <a class="mode-current" href="/admin/">Mode Admin</a>
    </div>
  </aside>
  <main class="admin-main">
    <header class="page-topbar"><div><p class="eyebrow">ADMINISTRATION</p><h1>Kelola Staff</h1></div></header>
    <?php if ($success !== ''): ?><div class="module-alert module-alert-success"><?= e($success) ?></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="module-alert module-alert-error"><?= e($error) ?></div><?php endif; ?>

    <?php if ($confirmDelete): ?>
      <section class="module-alert module-alert-error delete-confirm-panel">
        <strong>Konfirmasi penghapusan</strong>
        <p>Yakin ingin menghapus <?= e($confirmDelete['nama_staff']) ?> (<?= e($confirmDelete['staff_id']) ?> — <?= e($confirmDelete['jabatan']) ?>)? Jika masih dipakai booking atau pembayaran, database akan menolak penghapusan.</p>
        <div class="form-actions">
          <form method="post" action="/admin/staff.php"><input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="staff_id" value="<?= e($confirmDelete['staff_id']) ?>"><button class="button button-dark" type="submit">Ya, hapus staff</button></form>
          <a class="button button-outline" href="/admin/staff.php">Batal</a>
        </div>
      </section>
    <?php endif; ?>

    <section class="panel staff-form-panel">
      <div class="panel-heading"><div><p class="eyebrow">DATA KEPEGAWAIAN</p><h2><?= $editing ? 'Edit staff' : 'Tambah staff' ?></h2></div></div>
      <form method="post" action="/admin/staff.php" class="staff-form">
        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="staff_id" value="<?= e($editing['staff_id'] ?? '') ?>">
        <label>Nama staff <span>(maks. 50 karakter)</span><input type="text" name="nama_staff" maxlength="50" required value="<?= e($editing['nama_staff'] ?? '') ?>" placeholder="Nama lengkap staff"></label>
        <label>Cabang<select name="cabang_id" required><option value="">Pilih cabang</option><?php foreach ($branches as $branch): ?><option value="<?= e($branch['cabang_id']) ?>" <?= (($editing['cabang_id'] ?? '') === $branch['cabang_id']) ? 'selected' : '' ?>><?= e($branch['nama_cabang']) ?> (<?= e($branch['cabang_id']) ?>)</option><?php endforeach; ?></select></label>
        <label>Jabatan<select name="jabatan" id="staff-position" required <?= $editing ? 'disabled' : '' ?>><option value="">Pilih jabatan</option><?php foreach (['Kapster','Kasir','Manager','Admin'] as $position): ?><option value="<?= e($position) ?>" <?= (($editing['jabatan'] ?? '') === $position) ? 'selected' : '' ?>><?= e($position) ?></option><?php endforeach; ?></select><?php if ($editing): ?><input type="hidden" name="jabatan" value="<?= e($editing['jabatan']) ?>"><small>Jabatan dikunci saat edit untuk menjaga relasi Kapster/Kasir.</small><?php endif; ?></label>
        <label>Supervisor<select name="supervisor_id"><option value="">Tidak ada supervisor</option><?php foreach ($supervisors as $supervisor): ?><?php if (($editing['staff_id'] ?? '') !== $supervisor['staff_id']): ?><option value="<?= e($supervisor['staff_id']) ?>" <?= (($editing['supervisor_id'] ?? '') === $supervisor['staff_id']) ? 'selected' : '' ?>><?= e($supervisor['nama_staff']) ?> (<?= e($supervisor['staff_id']) ?>)</option><?php endif; ?><?php endforeach; ?></select></label>
        <label>Gaji <span>(angka, minimal 0)</span><input type="number" name="gaji" min="0" step="0.01" required value="<?= e($editing['gaji'] ?? '') ?>" placeholder="Contoh: 3500000"></label>
        <label>Spesialisasi Kapster <span>(maks. 30 karakter)</span><input type="text" name="spesialisasi" maxlength="30" value="<?= e($editing['spesialisasi'] ?? '') ?>" placeholder="Contoh: Classic haircut"></label>
        <div class="form-actions"><button class="button button-dark" type="submit"><?= $editing ? 'Simpan perubahan' : 'Tambah staff' ?></button><?php if ($editing): ?><a class="button button-outline" href="/admin/staff.php">Batal edit</a><?php endif; ?></div>
      </form>
      <p class="form-help">ID staff dibuat otomatis (ST001, ST002, dan seterusnya). Rating Kapster awal diisi 0. Untuk jabatan Kasir/Kapster, sistem juga membuat data pada tabel terkait. Jabatan tidak dapat diubah melalui halaman ini.</p>
    </section>

    <section class="panel staff-list-panel">
      <div class="panel-heading"><div><p class="eyebrow">DATABASE POSTGRESQL</p><h2>Daftar staff</h2></div><span class="muted"><?= count($staffRows) ?> data</span></div>
      <?php if (!$staffRows): ?><p class="empty-state">Belum ada data staff atau database belum dapat dibaca.</p><?php else: ?>
      <div class="table-wrap"><table><thead><tr><th>ID</th><th>Nama</th><th>Jabatan</th><th>Cabang</th><th>Supervisor</th><th>Spesialisasi</th><th>Gaji</th><th>Aksi</th></tr></thead><tbody>
      <?php foreach ($staffRows as $row): ?><tr>
        <td class="cell-strong"><?= e($row['staff_id']) ?></td><td><?= e($row['nama_staff']) ?></td><td><?= e($row['jabatan']) ?></td><td><?= e($row['nama_cabang'] ?? 'Cabang tidak ditemukan') ?></td><td><?= e($row['nama_supervisor'] ?? '—') ?></td><td><?= e($row['spesialisasi'] ?? '—') ?></td><td><?= e(rupiah($row['gaji'])) ?></td>
        <td><div class="row-actions"><a class="text-action" href="/admin/staff.php?edit=<?= rawurlencode((string)$row['staff_id']) ?>">Edit</a><a class="text-action text-action-danger" href="/admin/staff.php?confirm_delete=<?= rawurlencode((string)$row['staff_id']) ?>">Hapus</a></div></td>
      </tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
    </section>
    <p class="footnote">Penghapusan staff yang memiliki jadwal, booking, atau pembayaran terkait akan dibatasi agar data relasi tidak hilang. Modul ini tidak mengubah struktur database.</p>
  </main>
</div>

<?php page_end(); ?>
