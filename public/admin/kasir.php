<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
bm_require_admin();

$cashiers = [];
$error = '';
$totalCashiers = 0;
$totalTransactions = 0;
$totalCollected = 0;

try {
    $pdo = db();
    $summary = $pdo->query("SELECT COUNT(*) AS total_cashiers FROM kasir")->fetch();
    $totalCashiers = (int)($summary['total_cashiers'] ?? 0);

    $paymentSummary = $pdo->query("SELECT COUNT(*) AS total_transactions, COALESCE(SUM(jumlah_bayar), 0) AS total_collected FROM pembayaran")->fetch();
    $totalTransactions = (int)($paymentSummary['total_transactions'] ?? 0);
    $totalCollected = $paymentSummary['total_collected'] ?? 0;

    $cashiers = $pdo->query("SELECT
            s.staff_id,
            s.nama_staff,
            s.cabang_id,
            c.nama_cabang,
            s.supervisor_id,
            sp.nama_staff AS nama_supervisor,
            s.gaji,
            COALESCE(p.payment_count, 0) AS payment_count,
            COALESCE(p.total_amount, 0) AS total_amount,
            p.last_payment
        FROM kasir k
        INNER JOIN staff s ON s.staff_id = k.staff_id
        LEFT JOIN cabang c ON c.cabang_id = s.cabang_id
        LEFT JOIN staff sp ON sp.staff_id = s.supervisor_id
        LEFT JOIN (
            SELECT staff_id, COUNT(*) AS payment_count,
                   SUM(jumlah_bayar) AS total_amount,
                   MAX(tanggal_pembayaran) AS last_payment
            FROM pembayaran
            GROUP BY staff_id
        ) p ON p.staff_id = k.staff_id
        ORDER BY s.nama_staff")->fetchAll();
} catch (Throwable $exception) {
    $error = 'Data kasir belum dapat dibaca. Periksa koneksi database dan pastikan struktur tabel sesuai file SQL proyek.';
}

page_start('Manajemen Kasir', 'admin');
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
        <a class="<?= $label === 'Kasir' ? 'active' : (str_starts_with($url, '#') ? 'disabled-link' : '') ?>" href="<?= e($url) ?>"><?= e($label) ?></a>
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
      <div><p class="eyebrow">OPERASIONAL TOKO</p><h1>Manajemen Kasir</h1></div>
      <a class="button button-dark" href="/admin/staff.php">+ Tambah kasir</a>
    </header>

    <?php if ($error !== ''): ?><div class="module-alert module-alert-error"><?= e($error) ?></div><?php endif; ?>

    <section class="stats-grid cashier-stats">
      <article class="stat-panel"><span>Jumlah kasir</span><strong><?= number_format($totalCashiers, 0, ',', '.') ?></strong><small>Terdaftar di tabel kasir</small></article>
      <article class="stat-panel"><span>Total transaksi pembayaran</span><strong><?= number_format($totalTransactions, 0, ',', '.') ?></strong><small>Seluruh kasir</small></article>
      <article class="stat-panel"><span>Total uang tercatat</span><strong><?= e(rupiah($totalCollected)) ?></strong><small>Akumulasi pembayaran tersimpan</small></article>
    </section>

    <section class="panel cashier-list-panel">
      <div class="panel-heading">
        <div><p class="eyebrow">DATA PEGAWAI KASIR</p><h2>Daftar kasir</h2></div>
        <span class="muted"><?= count($cashiers) ?> kasir</span>
      </div>
      <?php if (!$cashiers): ?>
        <p class="empty-state">Belum ada kasir terdaftar. Tambahkan staff dengan jabatan Kasir melalui tombol di atas.</p>
      <?php else: ?>
        <div class="table-wrap"><table>
          <thead><tr><th>ID Staff</th><th>Nama Kasir</th><th>Cabang</th><th>Supervisor</th><th>Jumlah Transaksi</th><th>Total Pembayaran</th><th>Pembayaran Terakhir</th><th>Gaji</th></tr></thead>
          <tbody>
          <?php foreach ($cashiers as $cashier): ?>
            <tr>
              <td class="cell-strong"><?= e($cashier['staff_id']) ?></td>
              <td><?= e($cashier['nama_staff']) ?></td>
              <td><?= e($cashier['nama_cabang'] ?? 'Cabang tidak ditemukan') ?></td>
              <td><?= e($cashier['nama_supervisor'] ?? '—') ?></td>
              <td><?= number_format((int)$cashier['payment_count'], 0, ',', '.') ?></td>
              <td><?= e(rupiah($cashier['total_amount'])) ?></td>
              <td><?= $cashier['last_payment'] ? e(date('d-m-Y', strtotime((string)$cashier['last_payment']))) : '—' ?></td>
              <td><?= e(rupiah($cashier['gaji'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </section>
    <p class="footnote">Data identitas, cabang, supervisor, dan gaji kasir dikelola melalui Modul Staff. Halaman ini menampilkan kasir yang tercatat pada tabel kasir beserta ringkasan pembayaran yang ditangani. Tidak ada perubahan struktur database.</p>
  </main>
</div>
<?php page_end(); ?>
