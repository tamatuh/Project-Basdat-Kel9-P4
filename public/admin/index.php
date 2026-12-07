<?php
require_once __DIR__ . '/_auth.php';
bm_require_admin();
page_start('Dashboard Admin', 'admin');

$stats = [
    'Booking' => null,
    'Pelanggan' => null,
    'Cabang' => null,
    'Kapster' => null,
    'Pendapatan' => null,
];
$recentBookings = [];
$connected = db_is_available();

if ($connected) {
    try {
        $pdo = db();
        $stats['Booking'] = (int)$pdo->query('SELECT COUNT(*) FROM booking')->fetchColumn();
        $stats['Pelanggan'] = (int)$pdo->query('SELECT COUNT(*) FROM pelanggan')->fetchColumn();
        $stats['Cabang'] = (int)$pdo->query('SELECT COUNT(*) FROM cabang')->fetchColumn();
        $stats['Kapster'] = (int)$pdo->query('SELECT COUNT(*) FROM kapster')->fetchColumn();
        $stats['Pendapatan'] = (float)$pdo->query('SELECT COALESCE(SUM(jumlah_bayar), 0) FROM pembayaran')->fetchColumn();

        $sql = "SELECT b.booking_id, p.nama_pelanggan, c.nama_cabang,
                       s.nama_staff AS nama_kapster, b.waktu_booking, b.status
                FROM booking b
                JOIN pelanggan p ON p.pelanggan_id = b.pelanggan_id
                JOIN cabang c ON c.cabang_id = b.cabang_id
                JOIN staff s ON s.staff_id = b.staffkapster_id
                ORDER BY b.waktu_booking DESC
                LIMIT 6";
        $recentBookings = $pdo->query($sql)->fetchAll();
    } catch (Throwable $error) {
        $connected = false;
    }
}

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
    <div class="brand brand-light">BARBER<span>HOUSE</span></div>
    <p class="sidebar-label">WORKSPACE</p>
    <nav class="sidebar-nav">
      <?php foreach ($menu as [$label, $url]): ?>
        <a class="<?= $label === 'Dashboard' ? 'active' : '' ?>" href="<?= e($url) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="admin-mode-switch"><?=bm_leave_admin_form('Beranda', '/')?><?=bm_leave_admin_form('Mode Pelanggan', '/user/')?><a class="mode-current" href="/admin/">Mode Admin</a></div>
  </aside>

  <main class="admin-main">
    <header class="page-topbar"><div><p class="eyebrow">ADMINISTRATION</p><h1>Dashboard</h1></div><span class="demo-tag">Admin terlindungi</span></header>
    <?php if (!$connected) database_notice(); ?>

    <section class="stats-grid">
      <?php foreach ($stats as $label => $value): ?>
        <article class="stat-panel">
          <span><?= e($label) ?></span>
          <strong><?= $value === null ? '—' : ($label === 'Pendapatan' ? e(rupiah($value)) : e(number_format($value, 0, ',', '.'))) ?></strong>
          <small><?= $value === null ? 'Menunggu koneksi database' : ($label === 'Pendapatan' ? 'Data dari PostgreSQL' : 'Data dari PostgreSQL') ?></small>
        </article>
      <?php endforeach; ?>
    </section>

    <section class="panel">
      <div class="panel-heading"><div><p class="eyebrow">AKTIVITAS</p><h2>Booking terbaru</h2></div><span class="muted">6 data terakhir</span></div>
      <?php if (!$connected): ?>
        <p class="empty-state">Hubungkan database untuk melihat daftar booking.</p>
      <?php elseif (!$recentBookings): ?>
        <p class="empty-state">Belum ada data booking.</p>
      <?php else: ?>
        <div class="table-wrap"><table>
          <thead><tr><th>ID</th><th>Pelanggan</th><th>Cabang</th><th>Kapster</th><th>Waktu</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($recentBookings as $row): ?>
            <tr>
              <td class="cell-strong"><?= e($row['booking_id']) ?></td>
              <td><?= e($row['nama_pelanggan']) ?></td>
              <td><?= e($row['nama_cabang']) ?></td>
              <td><?= e($row['nama_kapster']) ?></td>
              <td><?= e(date('d/m/Y H:i', strtotime($row['waktu_booking']))) ?></td>
              <td><span class="status status-<?= e(strtolower((string)$row['status'])) ?>"><?= e($row['status'] ?? 'Tidak diketahui') ?></span></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </section>
    <p class="footnote">Navigasi modul Admin sudah diaktifkan. Detail booking dan penggunaan produk dikelola dari halaman Booking.</p>
  </main>
</div>
<?php page_end(); ?>
