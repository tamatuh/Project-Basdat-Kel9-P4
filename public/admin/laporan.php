<?php
require_once __DIR__ . '/_module.php';
$pdo = db();

$from = (string)($_GET['from'] ?? date('Y-m-01'));
$to = (string)($_GET['to'] ?? date('Y-m-d'));
$validDate = static fn(string $value): bool => (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $value);
if (!$validDate($from) || !$validDate($to) || $from > $to) {
    $from = date('Y-m-01');
    $to = date('Y-m-d');
}

// Gunakan nama parameter yang sama persis dengan placeholder SQL (:f dan :t).
$range = ['f' => $from, 't' => $to];

$summary = $pdo->prepare(
    "SELECT COUNT(*) AS transactions,
            COALESCE(SUM(jumlah_bayar), 0) AS revenue,
            COUNT(DISTINCT booking_id) AS bookings
     FROM pembayaran
     WHERE tanggal_pembayaran BETWEEN :f AND :t"
);
$summary->execute($range);
$tot = $summary->fetch();

$branch = $pdo->prepare(
    "SELECT c.cabang_id, c.nama_cabang,
            COALESCE(SUM(pm.jumlah_bayar), 0) AS revenue,
            COUNT(pm.pembayaran_id) AS transactions
     FROM cabang c
     LEFT JOIN booking b ON b.cabang_id = c.cabang_id
     LEFT JOIN pembayaran pm
       ON pm.booking_id = b.booking_id
      AND pm.tanggal_pembayaran BETWEEN :f AND :t
     GROUP BY c.cabang_id, c.nama_cabang
     ORDER BY revenue DESC, c.nama_cabang"
);
$branch->execute($range);
$branches = $branch->fetchAll();

$kapster = $pdo->prepare(
    "SELECT s.staff_id, s.nama_staff, k.spesialisasi,
            COUNT(b.booking_id) FILTER (
                WHERE b.status = 'Done' AND b.waktu_booking::date BETWEEN :f1 AND :t1
            ) AS completed,
            COALESCE(ROUND(AVG(u.skor) FILTER (
                WHERE b.status = 'Done' AND b.waktu_booking::date BETWEEN :f2 AND :t2
            ), 2), 0) AS avg_review,
            COUNT(u.ulasan_id) FILTER (
                WHERE b.status = 'Done' AND b.waktu_booking::date BETWEEN :f3 AND :t3
            ) AS reviews
     FROM kapster k
     JOIN staff s ON s.staff_id = k.staff_id
     LEFT JOIN booking b ON b.staffkapster_id = k.staff_id
     LEFT JOIN ulasan u ON u.booking_id = b.booking_id
     GROUP BY s.staff_id, s.nama_staff, k.spesialisasi
     ORDER BY completed DESC, s.nama_staff"
);
$kapster->execute([
    'f1' => $from, 't1' => $to,
    'f2' => $from, 't2' => $to,
    'f3' => $from, 't3' => $to,
]);
$barbers = $kapster->fetchAll();

$popular = $pdo->prepare(
    "SELECT l.layanan_id, l.nama_layanan,
            COUNT(db.detailbooking_id) FILTER (WHERE b.booking_id IS NOT NULL) AS taken,
            COALESCE(SUM(db.subtotal) FILTER (WHERE b.booking_id IS NOT NULL), 0) AS subtotal
     FROM layanan l
     LEFT JOIN detail_booking db ON db.layanan_id = l.layanan_id
     LEFT JOIN booking b
       ON b.booking_id = db.booking_id
      AND b.waktu_booking::date BETWEEN :f1 AND :t1
     GROUP BY l.layanan_id, l.nama_layanan
     ORDER BY taken DESC, l.nama_layanan"
);
$popular->execute(['f1' => $from, 't1' => $to]);
$services = $popular->fetchAll();

$payStatus = $pdo->prepare(
    "SELECT b.booking_id, p.nama_pelanggan,
            COALESCE(SUM(d.subtotal), 0) AS bill,
            COALESCE(pm.paid, 0) AS paid,
            CASE
              WHEN COALESCE(pm.paid, 0) = 0 THEN 'Belum dibayar'
              WHEN COALESCE(pm.paid, 0) < COALESCE(SUM(d.subtotal), 0) THEN 'Dibayar sebagian'
              WHEN COALESCE(pm.paid, 0) = COALESCE(SUM(d.subtotal), 0) THEN 'Lunas'
              ELSE 'Kelebihan bayar'
            END AS payment_status
     FROM booking b
     JOIN pelanggan p ON p.pelanggan_id = b.pelanggan_id
     LEFT JOIN detail_booking d ON d.booking_id = b.booking_id
     LEFT JOIN (
         SELECT booking_id, SUM(jumlah_bayar) AS paid
         FROM pembayaran
         GROUP BY booking_id
     ) pm ON pm.booking_id = b.booking_id
     WHERE b.waktu_booking::date BETWEEN :f AND :t
     GROUP BY b.booking_id, p.nama_pelanggan, pm.paid, b.waktu_booking
     ORDER BY b.waktu_booking DESC"
);
$payStatus->execute($range);
$payments = $payStatus->fetchAll();

bm_layout_start('Laporan & Analitik', 'Laporan');
?>
<section class="panel bm-panel">
  <div class="panel-heading"><div><p class="eyebrow">REPORT FILTER</p><h2>Periode laporan</h2></div></div>
  <form method="get" class="bm-form">
    <label>Dari tanggal<input type="date" name="from" value="<?=e($from)?>" required></label>
    <label>Sampai tanggal<input type="date" name="to" value="<?=e($to)?>" required></label>
    <button class="button button-dark">Terapkan</button>
  </form>
</section>
<section class="stats-grid">
  <article class="stat-panel"><span>Pendapatan diterima</span><strong><?=e(rupiah($tot['revenue'] ?? 0))?></strong><small>Jumlah pembayaran pada periode</small></article>
  <article class="stat-panel"><span>Transaksi pembayaran</span><strong><?=number_format((int)($tot['transactions'] ?? 0), 0, ',', '.')?></strong><small>Transaksi tercatat</small></article>
  <article class="stat-panel"><span>Booking dibayar</span><strong><?=number_format((int)($tot['bookings'] ?? 0), 0, ',', '.')?></strong><small>Booking unik yang memiliki pembayaran</small></article>
</section>
<section class="panel bm-panel"><div class="panel-heading"><div><p class="eyebrow">BRANCH PERFORMANCE</p><h2>Pendapatan per cabang</h2></div></div><div class="table-wrap"><table><thead><tr><th>Cabang</th><th>Transaksi</th><th>Pendapatan</th></tr></thead><tbody>
<?php foreach ($branches as $r): ?><tr><td><?=e($r['nama_cabang'])?></td><td><?=e($r['transactions'])?></td><td><?=e(rupiah($r['revenue']))?></td></tr><?php endforeach; ?>
<?php if (!$branches): ?><tr><td colspan="3">Belum ada data cabang.</td></tr><?php endif; ?>
</tbody></table></div></section>
<section class="panel bm-panel"><div class="panel-heading"><div><p class="eyebrow">BARBER PERFORMANCE</p><h2>Performa kapster</h2></div></div><div class="table-wrap"><table><thead><tr><th>Kapster</th><th>Spesialisasi</th><th>Booking selesai</th><th>Rata-rata ulasan</th><th>Total ulasan</th></tr></thead><tbody>
<?php foreach ($barbers as $r): ?><tr><td><?=e($r['nama_staff'])?></td><td><?=e($r['spesialisasi'])?></td><td><?=e($r['completed'])?></td><td><?=e($r['avg_review'])?> / 5</td><td><?=e($r['reviews'])?></td></tr><?php endforeach; ?>
<?php if (!$barbers): ?><tr><td colspan="5">Belum ada data kapster.</td></tr><?php endif; ?>
</tbody></table></div></section>
<section class="panel bm-panel"><div class="panel-heading"><div><p class="eyebrow">POPULAR SERVICES</p><h2>Layanan terpopuler</h2></div></div><div class="table-wrap"><table><thead><tr><th>Layanan</th><th>Jumlah diambil</th><th>Total subtotal</th></tr></thead><tbody>
<?php foreach ($services as $r): ?><tr><td><?=e($r['nama_layanan'])?></td><td><?=e($r['taken'])?></td><td><?=e(rupiah($r['subtotal']))?></td></tr><?php endforeach; ?>
<?php if (!$services): ?><tr><td colspan="3">Belum ada data layanan.</td></tr><?php endif; ?>
</tbody></table></div></section>
<section class="panel bm-panel"><div class="panel-heading"><div><p class="eyebrow">PAYMENT MONITORING</p><h2>Status pembayaran per booking</h2></div></div><div class="table-wrap"><table><thead><tr><th>Booking</th><th>Pelanggan</th><th>Tagihan layanan</th><th>Dibayar</th><th>Status</th></tr></thead><tbody>
<?php foreach ($payments as $r): ?><tr><td><?=e($r['booking_id'])?></td><td><?=e($r['nama_pelanggan'])?></td><td><?=e(rupiah($r['bill']))?></td><td><?=e(rupiah($r['paid']))?></td><td><?=e($r['payment_status'])?></td></tr><?php endforeach; ?>
<?php if (!$payments): ?><tr><td colspan="5">Belum ada booking pada periode ini.</td></tr><?php endif; ?>
</tbody></table></div></section>
<?php bm_layout_end('Pendapatan dihitung berdasarkan tanggal pembayaran. Performa kapster dan layanan dihitung berdasarkan tanggal booking. Produk yang digunakan tidak dimasukkan ke tagihan layanan.'); ?>
