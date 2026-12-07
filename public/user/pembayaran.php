<?php
require_once __DIR__ . '/_user.php';
$pdo = db();
$customer = bu_current_customer($pdo);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        bu_check_csrf();
        $phone = trim((string)($_POST['phone'] ?? ''));
        if ($phone === '' || !preg_match('/^[0-9+() .-]{6,15}$/', $phone)) throw new RuntimeException('Masukkan nomor telepon yang valid.');
        $s = $pdo->prepare('SELECT pelanggan_id,nama_pelanggan,no_telp FROM pelanggan WHERE no_telp=:p');
        $s->execute(['p' => $phone]);
        $r = $s->fetch();
        if (!$r) throw new RuntimeException('Nomor telepon belum terdaftar.');
        $_SESSION['bu_customer_id'] = $r['pelanggan_id'];
        $_SESSION['bu_customer_phone'] = $r['no_telp'];
        $_SESSION['bu_customer_name'] = $r['nama_pelanggan'];
        bu_flash('Identitas pelanggan berhasil ditemukan.', '/user/pembayaran.php');
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
}
$customer = bu_current_customer($pdo);
$rows = [];
$payments = [];
if ($customer) {
    $s = $pdo->prepare("SELECT b.booking_id,b.waktu_booking,b.status,COALESCE(SUM(d.subtotal),0) AS total,COALESCE((SELECT SUM(p.jumlah_bayar) FROM pembayaran p WHERE p.booking_id=b.booking_id),0) AS paid FROM booking b LEFT JOIN detail_booking d ON d.booking_id=b.booking_id WHERE b.pelanggan_id=:id GROUP BY b.booking_id ORDER BY b.waktu_booking DESC");
    $s->execute(['id' => $customer['pelanggan_id']]);
    $rows = $s->fetchAll();
    $s = $pdo->prepare('SELECT pm.pembayaran_id,pm.booking_id,pm.tanggal_pembayaran,pm.jumlah_bayar,pm.metode_pembayaran,st.nama_staff AS kasir FROM pembayaran pm JOIN booking b ON b.booking_id=pm.booking_id JOIN staff st ON st.staff_id=pm.staff_id WHERE b.pelanggan_id=:id ORDER BY pm.tanggal_pembayaran DESC,pm.pembayaran_id DESC');
    $s->execute(['id' => $customer['pelanggan_id']]);
    $payments = $s->fetchAll();
}
bu_layout_start('Pembayaran', 'payment');
if ($error !== '') echo '<div class="bu-alert bu-alert-error">' . e($error) . '</div>';
?>
<section class="bu-page-heading">
    <p class="eyebrow">PAYMENT HISTORY</p>
    <h1>Pembayaran</h1>
    <p>Pantau total tagihan, pembayaran yang sudah dicatat kasir, dan sisa pembayaran.</p>
</section>
<?php if (!$customer): ?><section class="bu-form-panel bu-identity-panel">
        <h2>Identifikasi pelanggan</h2>
        <p>Masukkan nomor telepon yang digunakan saat booking untuk melihat informasi pembayaran.</p>
        <form method="post" class="bu-inline-form"><?= bu_hidden() ?><label class="bu-grow">Nomor telepon<input name="phone" maxlength="15" required placeholder="08xxxxxxxxxx"></label><button class="button button-brass">Lihat pembayaran</button></form>
    </section><?php else: ?>
    <section class="bu-customer-bar">
        <div><span class="eyebrow">PELANGGAN</span>
            <h2><?= e($customer['nama_pelanggan']) ?></h2>
            <p><?= e($customer['no_telp']) ?></p>
        </div><a class="button button-outline" href="/user/riwayat.php">Lihat riwayat booking</a>
    </section>
    <section class="bu-booking-list">
        <div class="bu-section-head">
            <div>
                <p class="eyebrow">BILLING OVERVIEW</p>
                <h2>Ringkasan tagihan</h2>
            </div>
        </div><?php if (!$rows): ?><p class="empty-state">Belum ada booking.</p><?php else: foreach ($rows as $r): $total = (float)$r['total'];
                                                                                    $paid = (float)$r['paid']; ?><article class="bu-payment-card">
                    <div><span class="feature-number"><?= e($r['booking_id']) ?> · <?= e(date('d/m/Y H:i', strtotime($r['waktu_booking']))) ?></span>
                        <h3><?= e(rupiah($total)) ?></h3>
                        <p><?= e($r['status']) ?></p>
                    </div>
                    <div class="bu-payment-card-right"><span class="bu-status bu-status-<?= ($paid + 0.0001 < $total ? 'pending' : 'done') ?>"><?= e(bu_payment_state($total, $paid)) ?></span><strong>Dibayar: <?= e(rupiah($paid)) ?></strong><strong>Sisa: <?= e(rupiah(max(0, $total - $paid))) ?></strong><a class="text-action" href="/user/detail.php?id=<?= e(rawurlencode($r['booking_id'])) ?>">Rincian booking →</a></div>
                </article><?php endforeach;
                                                                            endif; ?>
    </section>
    <section class="bu-content-panel">
        <div class="bu-section-head">
            <div>
                <p class="eyebrow">TRANSACTION HISTORY</p>
                <h2>Riwayat transaksi</h2>
            </div><span class="muted"><?= count($payments) ?> transaksi</span>
        </div><?php if (!$payments): ?><p class="empty-state">Belum ada pembayaran yang dicatat kasir.</p><?php else: ?><div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>ID Pembayaran</th>
                            <th>Booking</th>
                            <th>Tanggal</th>
                            <th>Metode</th>
                            <th>Kasir</th>
                            <th>Jumlah</th>
                        </tr>
                    </thead>
                    <tbody><?php foreach ($payments as $p): ?><tr>
                                <td><?= e($p['pembayaran_id']) ?></td>
                                <td><a class="text-action" href="/user/detail.php?id=<?= e(rawurlencode($p['booking_id'])) ?>"><?= e($p['booking_id']) ?></a></td>
                                <td><?= e(date('d/m/Y', strtotime($p['tanggal_pembayaran']))) ?></td>
                                <td><?= e($p['metode_pembayaran']) ?></td>
                                <td><?= e($p['kasir']) ?></td>
                                <td><?= e(rupiah($p['jumlah_bayar'])) ?></td>
                            </tr><?php endforeach; ?></tbody>
                </table>
            </div><?php endif; ?>
    </section>
<?php endif; ?>
<?php bu_layout_end('Pembayaran hanya dapat dicatat atau dikoreksi oleh kasir melalui area Admin. Halaman ini bersifat informasi untuk pelanggan.'); ?>