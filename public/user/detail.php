<?php
require_once __DIR__ . '/_user.php';
$pdo = db();
$customer = bu_require_customer($pdo);
$id = trim((string)($_GET['id'] ?? ''));
$error = '';
if ($id === '') {
    header('Location: /user/riwayat.php');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        bu_check_csrf();
        $action = $_POST['action'] ?? '';
        if ($action === 'cancel') {
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT status FROM booking WHERE booking_id=:b AND pelanggan_id=:p FOR UPDATE');
            $lock->execute(['b' => $id, 'p' => $customer['pelanggan_id']]);
            $status = $lock->fetchColumn();
            if ($status !== 'Pending') throw new RuntimeException('Booking hanya dapat dibatalkan sendiri saat status masih Pending.');
            $u = $pdo->prepare("UPDATE booking SET status='Cancelled' WHERE booking_id=:b AND pelanggan_id=:p");
            $u->execute(['b' => $id, 'p' => $customer['pelanggan_id']]);
            $pdo->commit();
            bu_flash('Booking ' . $id . ' berhasil dibatalkan.', '/user/detail.php?id=' . rawurlencode($id));
        }
        if ($action === 'review') {
            $score = (int)($_POST['score'] ?? 0);
            $comment = trim((string)($_POST['comment'] ?? ''));
            if ($score < 1 || $score > 5 || $comment === '') throw new RuntimeException('Pilih skor 1–5 dan isi komentar ulasan.');
            if (mb_strlen($comment) > 5000) throw new RuntimeException('Komentar terlalu panjang.');
            $pdo->beginTransaction();
            $b = $pdo->prepare("SELECT status FROM booking WHERE booking_id=:b AND pelanggan_id=:p FOR UPDATE");
            $b->execute(['b' => $id, 'p' => $customer['pelanggan_id']]);
            if ($b->fetchColumn() !== 'Done') throw new RuntimeException('Ulasan hanya dapat dikirim setelah booking berstatus Done.');
            $existing = $pdo->prepare('SELECT ulasan_id FROM ulasan WHERE booking_id=:b FOR UPDATE');
            $existing->execute(['b' => $id]);
            $reviewId = $existing->fetchColumn();
            if ($reviewId) {
                $u = $pdo->prepare('UPDATE ulasan SET skor=:s,komentar=:c WHERE ulasan_id=:id');
                $u->execute(['s' => $score, 'c' => $comment, 'id' => $reviewId]);
            } else {
                $reviewId = bu_id($pdo, 'ulasan', 'ulasan_id', 'U', 2, 18, 2);
                $u = $pdo->prepare('INSERT INTO ulasan(ulasan_id,booking_id,skor,komentar) VALUES(:id,:b,:s,:c)');
                $u->execute(['id' => $reviewId, 'b' => $id, 's' => $score, 'c' => $comment]);
            }
            $pdo->commit();
            bu_flash('Ulasan berhasil disimpan. Terima kasih atas masukanmu.', '/user/detail.php?id=' . rawurlencode($id));
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $ex->getMessage();
    }
}
$head = $pdo->prepare("SELECT b.booking_id,b.waktu_booking,b.status,p.nama_pelanggan,p.no_telp,c.nama_cabang,c.alamat_cabang,s.nama_staff AS nama_kapster,k.spesialisasi FROM booking b JOIN pelanggan p ON p.pelanggan_id=b.pelanggan_id JOIN cabang c ON c.cabang_id=b.cabang_id JOIN staff s ON s.staff_id=b.staffkapster_id JOIN kapster k ON k.staff_id=s.staff_id WHERE b.booking_id=:b AND b.pelanggan_id=:p");
$head->execute(['b' => $id, 'p' => $customer['pelanggan_id']]);
$booking = $head->fetch();
if (!$booking) {
    http_response_code(404);
    bu_layout_start('Booking tidak ditemukan', 'history');
    echo '<section class="bu-page-heading"><h1>Booking tidak ditemukan</h1><p>Booking ini tidak ditemukan pada riwayat nomor telepon yang sedang aktif.</p><a class="button button-outline" href="/user/riwayat.php">Kembali ke riwayat</a></section>';
    bu_layout_end();
    exit;
}
$ds = $pdo->prepare('SELECT d.detailbooking_id,l.nama_layanan,d.subtotal FROM detail_booking d JOIN layanan l ON l.layanan_id=d.layanan_id WHERE d.booking_id=:b ORDER BY d.detailbooking_id');
$ds->execute(['b' => $id]);
$details = $ds->fetchAll();
$total = 0;
foreach ($details as $d) $total += (float)$d['subtotal'];
$ps = $pdo->prepare('SELECT pm.pembayaran_id,pm.tanggal_pembayaran,pm.jumlah_bayar,pm.metode_pembayaran,st.nama_staff AS nama_kasir FROM pembayaran pm JOIN staff st ON st.staff_id=pm.staff_id WHERE pm.booking_id=:b ORDER BY pm.tanggal_pembayaran,pm.pembayaran_id');
$ps->execute(['b' => $id]);
$payments = $ps->fetchAll();
$paid = 0;
foreach ($payments as $p) $paid += (float)$p['jumlah_bayar'];
$rs = $pdo->prepare('SELECT ulasan_id,skor,komentar FROM ulasan WHERE booking_id=:b');
$rs->execute(['b' => $id]);
$review = $rs->fetch();
bu_layout_start('Detail Booking', 'history');
if ($error !== '') echo '<div class="bu-alert bu-alert-error">' . e($error) . '</div>';
?>
<section class="bu-page-heading">
    <p class="eyebrow">BOOKING DETAIL / <?= e($booking['booking_id']) ?></p>
    <h1>Rincian booking</h1>
    <p>Informasi kunjungan, layanan, dan pembayaranmu.</p>
</section>
<section class="bu-detail-overview">
    <div><span class="eyebrow">STATUS BOOKING</span><span class="bu-status bu-status-<?= e(bu_status_class($booking['status'])) ?>"><?= e($booking['status'] ?? 'Tidak diketahui') ?></span>
        <h2><?= e($booking['nama_cabang']) ?></h2>
        <p><?= e($booking['alamat_cabang']) ?></p>
    </div>
    <div class="bu-detail-meta"><span>Waktu kunjungan<strong><?= e(date('l, d F Y · H:i', strtotime($booking['waktu_booking']))) ?></strong></span><span>Kapster<strong><?= e($booking['nama_kapster']) ?> · <?= e($booking['spesialisasi']) ?></strong></span><span>Pelanggan<strong><?= e($booking['nama_pelanggan']) ?> · <?= e($booking['no_telp']) ?></strong></span></div>
</section>
<section class="bu-content-panel">
    <div class="bu-section-head">
        <div>
            <p class="eyebrow">SERVICE SUMMARY</p>
            <h2>Layanan yang dipilih</h2>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Layanan</th>
                    <th>Subtotal</th>
                </tr>
            </thead>
            <tbody><?php foreach ($details as $d): ?><tr>
                        <td><?= e($d['nama_layanan']) ?></td>
                        <td><?= e(rupiah($d['subtotal'])) ?></td>
                    </tr><?php endforeach; ?></tbody>
            <tfoot>
                <tr>
                    <th>Total layanan</th>
                    <th><?= e(rupiah($total)) ?></th>
                </tr>
            </tfoot>
        </table>
    </div>
</section>
<section class="bu-content-panel">
    <div class="bu-section-head">
        <div>
            <p class="eyebrow">PAYMENT INFORMATION</p>
            <h2>Informasi pembayaran</h2>
        </div><span class="bu-status bu-status-<?= ($paid + 0.0001 < $total ? 'pending' : 'done') ?>"><?= e(bu_payment_state($total, $paid)) ?></span>
    </div>
    <div class="bu-payment-summary">
        <div><span>Total tagihan</span><strong><?= e(rupiah($total)) ?></strong></div>
        <div><span>Sudah dibayar</span><strong><?= e(rupiah($paid)) ?></strong></div>
        <div><span>Sisa tagihan</span><strong><?= e(rupiah(max(0, $total - $paid))) ?></strong></div>
    </div>
    <?php if (!$payments): ?><p class="empty-state">Belum ada pembayaran yang dicatat oleh kasir.</p><?php else: ?><div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Metode</th>
                        <th>Kasir</th>
                        <th>Jumlah</th>
                    </tr>
                </thead>
                <tbody><?php foreach ($payments as $p): ?><tr>
                            <td><?= e(date('d/m/Y', strtotime($p['tanggal_pembayaran']))) ?></td>
                            <td><?= e($p['metode_pembayaran']) ?></td>
                            <td><?= e($p['nama_kasir']) ?></td>
                            <td><?= e(rupiah($p['jumlah_bayar'])) ?></td>
                        </tr><?php endforeach; ?></tbody>
            </table>
        </div><?php endif; ?>
</section>
<?php if ($booking['status'] === 'Pending'): ?><section class="bu-content-panel bu-cancel-panel">
        <div>
            <p class="eyebrow">BOOKING ACTION</p>
            <h2>Perlu membatalkan booking?</h2>
            <p>Booking hanya dapat dibatalkan dari sisi pelanggan selama status masih Pending.</p>
        </div>
        <form method="post"><?= bu_hidden() ?><input type="hidden" name="action" value="cancel"><button class="button button-danger">Batalkan booking</button></form>
    </section><?php endif; ?>
<?php if ($booking['status'] === 'Done'): ?><section class="bu-content-panel">
        <div class="bu-section-head">
            <div>
                <p class="eyebrow">YOUR FEEDBACK</p>
                <h2><?= $review ? 'Ulasanmu' : 'Bagikan pengalamanmu' ?></h2>
            </div>
        </div><?php if ($review): ?><div class="bu-existing-review"><strong><?= e($review['skor']) ?> / 5</strong>
                <p><?= nl2br(e($review['komentar'])) ?></p><span class="muted">Ulasan dapat diperbarui melalui formulir di bawah.</span>
            </div><?php endif; ?><form method="post" class="bu-form"><?= bu_hidden() ?><input type="hidden" name="action" value="review">
            <div class="bu-form-grid"><label>Skor<select name="score" required><?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>" <?= ((int)($review['skor'] ?? 5) === $i ? 'selected' : '') ?>><?= $i ?> / 5</option><?php endfor; ?></select></label><label class="bu-wide">Komentar<textarea name="comment" rows="4" maxlength="5000" required placeholder="Ceritakan pengalamanmu..."><?= e($review['komentar'] ?? '') ?></textarea></label></div><button class="button button-brass"><?= $review ? 'Perbarui ulasan' : 'Kirim ulasan' ?></button>
        </form>
    </section><?php endif; ?>
<?php bu_layout_end('Pembayaran dicatat oleh kasir pada sisi Admin. Pelanggan hanya dapat melihat riwayat pembayaran, bukan mengubah catatan transaksi.'); ?>