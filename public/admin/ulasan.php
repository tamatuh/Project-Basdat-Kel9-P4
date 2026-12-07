<?php
require_once __DIR__ . '/_module.php';
$pdo = db();
$q = trim((string)($_GET['q'] ?? ''));

// Admin hanya membaca ulasan. Penambahan ulasan dilakukan dari sisi Pelanggan.
$sql = "SELECT u.ulasan_id, u.booking_id, u.skor, u.komentar,
               p.nama_pelanggan, s.nama_staff AS nama_kapster,
               b.waktu_booking
        FROM ulasan u
        JOIN booking b ON b.booking_id = u.booking_id
        JOIN pelanggan p ON p.pelanggan_id = b.pelanggan_id
        JOIN staff s ON s.staff_id = b.staffkapster_id";
$params = [];
if ($q !== '') {
    $sql .= " WHERE u.ulasan_id ILIKE :q1
              OR u.booking_id ILIKE :q2
              OR p.nama_pelanggan ILIKE :q3
              OR s.nama_staff ILIKE :q4
              OR u.komentar ILIKE :q5";
    $term = '%' . $q . '%';
    $params = ['q1'=>$term, 'q2'=>$term, 'q3'=>$term, 'q4'=>$term, 'q5'=>$term];
}
$sql .= ' ORDER BY b.waktu_booking DESC, u.ulasan_id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

bm_layout_start('Ulasan Pelanggan', 'Ulasan');
?>
<section class="panel bm-panel">
  <div class="panel-heading">
    <div><p class="eyebrow">CUSTOMER FEEDBACK</p><h2>Daftar ulasan pelanggan</h2></div>
    <span class="muted"><?=number_format(count($rows), 0, ',', '.') ?> ulasan</span>
  </div>
  <p class="bm-note">Halaman ini hanya untuk melihat ulasan yang dikirim pelanggan. Admin tidak dapat mengubah atau menghapus isi ulasan.</p>
  <form class="bm-search" method="get">
    <input name="q" value="<?=e($q)?>" placeholder="Cari ID, booking, pelanggan, kapster, atau komentar">
    <button class="button button-dark">Cari</button>
    <?php if ($q !== ''): ?><a class="button button-outline" href="/admin/ulasan.php">Reset</a><?php endif; ?>
  </form>
  <div class="table-wrap"><table>
    <thead><tr><th>ID Ulasan</th><th>Booking</th><th>Tanggal Booking</th><th>Pelanggan</th><th>Kapster</th><th>Skor</th><th>Komentar</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="cell-strong"><?=e($r['ulasan_id'])?></td>
        <td><?=e($r['booking_id'])?></td>
        <td><?=e(date('d/m/Y H:i', strtotime($r['waktu_booking'])))?></td>
        <td><?=e($r['nama_pelanggan'])?></td>
        <td><?=e($r['nama_kapster'])?></td>
        <td><?=e($r['skor'])?> / 5</td>
        <td style="white-space:normal;min-width:220px;max-width:420px"><?=e($r['komentar'])?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7">Belum ada ulasan yang cocok.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</section>
<?php bm_layout_end('Ulasan dibuat oleh pelanggan setelah booking selesai. Admin hanya dapat membaca dan memantau masukan pelanggan.'); ?>
