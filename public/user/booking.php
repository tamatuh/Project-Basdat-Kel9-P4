<?php
require_once __DIR__ . '/_user.php';
$pdo = db();
$customer = bu_current_customer($pdo);
$branches = $pdo->query('SELECT cabang_id,nama_cabang FROM cabang ORDER BY nama_cabang')->fetchAll();
$services = $pdo->query('SELECT layanan_id,nama_layanan,harga_layanan FROM layanan ORDER BY nama_layanan')->fetchAll();
$values = [
    'name' => $customer['nama_pelanggan'] ?? '',
    'phone' => $customer['no_telp'] ?? '',
    'email' => $customer['email'] ?? '',
    'branch' => '',
    'kapster' => '',
    'when' => ''
];
$selectedServices = [];
$kapsters = [];
$error = '';
$showKapsters = false;
$action = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['name', 'phone', 'email', 'branch', 'kapster', 'when'] as $key) {
        $values[$key] = trim((string)($_POST[$key] ?? $values[$key]));
    }
    $selectedServices = array_values(array_unique(array_filter(array_map('trim', (array)($_POST['services'] ?? [])))));
    $action = trim((string)($_POST['action'] ?? 'create'));
    try {
        bu_check_csrf();
        // Validasi cabang dan muat kapster hanya dari cabang yang dipilih.
        if ($values['branch'] !== '') {
            $branchCheck = $pdo->prepare('SELECT COUNT(*) FROM cabang WHERE cabang_id=:id');
            $branchCheck->execute(['id' => $values['branch']]);
            if ((int)$branchCheck->fetchColumn() !== 1) throw new RuntimeException('Cabang yang dipilih tidak valid. Silakan pilih ulang.');
            $kapsterQuery = $pdo->prepare("SELECT k.staff_id,s.nama_staff,k.spesialisasi FROM kapster k JOIN staff s ON s.staff_id=k.staff_id WHERE s.cabang_id=:branch ORDER BY s.nama_staff");
            $kapsterQuery->execute(['branch' => $values['branch']]);
            $kapsters = $kapsterQuery->fetchAll();
            $showKapsters = true;
        }
        if ($action === 'filter') {
            if ($values['name'] === '' || $values['phone'] === '') throw new RuntimeException('Isi nama lengkap dan nomor telepon terlebih dahulu sebelum memilih cabang.');
            if ($values['branch'] === '') throw new RuntimeException('Silakan pilih cabang terlebih dahulu.');
            if (!$kapsters) throw new RuntimeException('Belum ada kapster yang terdaftar di cabang ini. Silakan pilih cabang lain.');
        } elseif ($action === 'create') {
            $name = $values['name'];
            $phone = $values['phone'];
            $email = $values['email'];
            $branch = $values['branch'];
            $kapster = $values['kapster'];
            $when = $values['when'];
            if ($name === '' || $phone === '' || $branch === '' || $kapster === '' || !$selectedServices || $when === '') throw new RuntimeException('Lengkapi data diri, cabang, kapster, minimal satu layanan, dan waktu booking.');
            if (mb_strlen($name) > 50) throw new RuntimeException('Nama maksimal 50 karakter.');
            if (mb_strlen($phone) > 15 || !preg_match('/^[0-9+() .-]{6,15}$/', $phone)) throw new RuntimeException('Format nomor telepon tidak valid.');
            if ($email !== '' && (mb_strlen($email) > 50 || !filter_var($email, FILTER_VALIDATE_EMAIL))) throw new RuntimeException('Format email tidak valid atau melebihi 50 karakter.');
            $dt = new DateTimeImmutable($when);
            $slot = $dt->format('H:i');
            if ($slot < '10:00' || $slot > '20:00') throw new RuntimeException('Jam mulai booking tersedia setiap hari pukul 10.00–20.00 WIB.');
            if ($dt->format('Y-m-d H:i') < (new DateTimeImmutable('now'))->format('Y-m-d H:i')) throw new RuntimeException('Waktu booking yang sudah lewat tidak dapat dipilih. Waktu saat ini masih diperbolehkan.');
            $pdo->beginTransaction();
            $pdo->query('SELECT pg_advisory_xact_lock(90512026, 3)');
            $find = $pdo->prepare('SELECT pelanggan_id,nama_pelanggan,email FROM pelanggan WHERE no_telp=:phone FOR UPDATE');
            $find->execute(['phone' => $phone]);
            $found = $find->fetch();
            if ($found) {
                $customerId = $found['pelanggan_id'];
                if ($email !== '' && $found['email'] !== null && $found['email'] !== $email) throw new RuntimeException('Nomor telepon sudah terdaftar dengan email berbeda. Gunakan email yang sesuai atau hubungi Admin.');
                if ($email !== '' && $found['email'] === null) {
                    $saveEmail = $pdo->prepare('UPDATE pelanggan SET email=:email WHERE pelanggan_id=:id');
                    $saveEmail->execute(['email' => $email, 'id' => $customerId]);
                }
            } else {
                $customerId = bu_id($pdo, 'pelanggan', 'pelanggan_id', 'PL', 3, 3, 3);
                $ins = $pdo->prepare('INSERT INTO pelanggan(pelanggan_id,nama_pelanggan,no_telp,email) VALUES(:id,:name,:phone,:email)');
                $ins->execute(['id' => $customerId, 'name' => $name, 'phone' => $phone, 'email' => $email !== '' ? $email : null]);
            }
            $kap = $pdo->prepare('SELECT k.staff_id FROM kapster k JOIN staff s ON s.staff_id=k.staff_id WHERE k.staff_id=:k AND s.cabang_id=:c FOR UPDATE OF k,s');
            $kap->execute(['k' => $kapster, 'c' => $branch]);
            if (!$kap->fetchColumn()) throw new RuntimeException('Kapster tidak terdaftar pada cabang yang dipilih. Silakan pilih ulang kapster.');
            $sv = $pdo->prepare('SELECT harga_layanan FROM layanan WHERE layanan_id=:id');
            $servicePrices = [];
            foreach ($selectedServices as $serviceId) {
                $sv->execute(['id' => $serviceId]);
                $price = $sv->fetchColumn();
                if ($price === false) throw new RuntimeException('Salah satu layanan yang dipilih tidak ditemukan.');
                $servicePrices[$serviceId] = $price;
            }
            $conf = $pdo->prepare("SELECT COUNT(*) FROM booking WHERE status IN ('Pending','Confirmed') AND (staffkapster_id=:k OR pelanggan_id=:p) AND ABS(EXTRACT(EPOCH FROM (waktu_booking-CAST(:w AS timestamp)))) < 3600");
            $conf->execute(['k' => $kapster, 'p' => $customerId, 'w' => $dt->format('Y-m-d H:i:s')]);
            if ((int)$conf->fetchColumn() > 0) throw new RuntimeException('Waktu bentrok. Pelanggan atau kapster memiliki booking Pending/Confirmed dalam rentang 1 jam.');
            $bookingId = bu_id($pdo, 'booking', 'booking_id', 'B', 3, 13, 2);
            $insertBooking = $pdo->prepare("INSERT INTO booking(booking_id,pelanggan_id,cabang_id,staffkapster_id,waktu_booking,status) VALUES(:id,:p,:c,:k,:w,'Pending')");
            $insertBooking->execute(['id' => $bookingId, 'p' => $customerId, 'c' => $branch, 'k' => $kapster, 'w' => $dt->format('Y-m-d H:i:s')]);
            $insertDetail = $pdo->prepare('INSERT INTO detail_booking(detailbooking_id,booking_id,layanan_id,subtotal) VALUES(:id,:b,:l,:s)');
            foreach ($servicePrices as $serviceId => $price) {
                $detailId = bu_id($pdo, 'detail_booking', 'detailbooking_id', 'DB', 2, 14, 3);
                $insertDetail->execute(['id' => $detailId, 'b' => $bookingId, 'l' => $serviceId, 's' => $price]);
            }
            $pdo->commit();
            $_SESSION['bu_customer_id'] = $customerId;
            $_SESSION['bu_customer_phone'] = $phone;
            $_SESSION['bu_customer_name'] = $found['nama_pelanggan'] ?? $name;
            bu_flash('Booking ' . $bookingId . ' berhasil dibuat. Status awal: Pending.', '/user/detail.php?id=' . rawurlencode($bookingId));
        } else {
            throw new RuntimeException('Aksi booking tidak dikenali. Silakan muat ulang halaman.');
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $ex->getMessage();
    }
}

bu_layout_start('Buat Booking', 'booking');
if ($error !== '') echo '<div class="bu-alert bu-alert-error">' . e($error) . '</div>';
?>
<section class="bu-page-heading">
    <p class="eyebrow">BOOK AN APPOINTMENT</p>
    <h1>Buat booking</h1>
    <p>Isi data diri terlebih dahulu, pilih cabang, lalu tentukan kapster dari cabang tersebut.</p>
</section>
<section class="bu-form-panel">
    <form method="post" action="/user/booking.php" class="bu-form">
        <?= bu_hidden() ?>
        <div class="bu-form-section">
            <h2>01. Data pelanggan</h2>
            <p>Isi identitas sebelum memilih cabang. Jika nomor telepon sudah terdaftar, booking akan dihubungkan ke data pelanggan tersebut.</p>
        </div>
        <div class="bu-form-grid">
            <label>Nama lengkap<input name="name" maxlength="50" required value="<?= e($values['name']) ?>" autocomplete="name"></label>
            <label>Nomor telepon<input name="phone" maxlength="15" required value="<?= e($values['phone']) ?>" placeholder="08xxxxxxxxxx" autocomplete="tel"></label>
            <label class="bu-wide">Email <span class="muted">(opsional)</span><input type="email" name="email" maxlength="50" value="<?= e($values['email']) ?>" autocomplete="email"></label>
        </div>
        <div class="bu-form-section">
            <h2>02. Pilih cabang</h2>
            <p>Pilih cabang yang ingin dikunjungi. Kapster akan ditampilkan setelah cabang dipilih.</p>
        </div>
        <div class="bu-form-grid bu-branch-step">
            <label class="bu-wide">Cabang<select name="branch" required>
                    <option value="">Pilih cabang</option><?php foreach ($branches as $r): ?><option value="<?= e($r['cabang_id']) ?>" <?= ($values['branch'] === $r['cabang_id'] ? 'selected' : '') ?>><?= e($r['nama_cabang']) ?></option><?php endforeach; ?>
                </select></label>
            <div class="bu-form-actions bu-wide"><button class="button button-brass" type="submit" name="action" value="filter">Tampilkan kapster</button></div>
        </div>
        <?php if ($showKapsters): ?>
            <div class="bu-selected-branch"><strong>Cabang terpilih:</strong> <?php foreach ($branches as $br) {
                                                                                    if ($br['cabang_id'] === $values['branch']) {
                                                                                        echo e($br['nama_cabang']);
                                                                                        break;
                                                                                    }
                                                                                } ?> <span class="muted">— daftar kapster di bawah ini khusus cabang tersebut</span></div>
            <?php if (!$kapsters): ?><div class="bu-alert bu-alert-error">Belum ada kapster yang terdaftar di cabang ini. Silakan pilih cabang lain.</div><?php else: ?>
                <div class="bu-form-section">
                    <h2>03. Pilih kapster, layanan, dan waktu</h2>
                    <p>Kapster yang muncul hanya berasal dari cabang yang kamu pilih.</p>
                </div>
                <div class="bu-form-grid">
                    <label>Kapster<select name="kapster" required>
                            <option value="">Pilih kapster</option><?php foreach ($kapsters as $r): ?><option value="<?= e($r['staff_id']) ?>" <?= ($values['kapster'] === $r['staff_id'] ? 'selected' : '') ?>><?= e($r['nama_staff'] . ($r['spesialisasi'] ? ' — ' . $r['spesialisasi'] : '')) ?></option><?php endforeach; ?>
                        </select></label>
                    <div class="bu-wide bu-service-picker"><span class="bu-field-label">Pilih layanan <span class="muted">(boleh lebih dari satu)</span></span>
                        <div class="bu-service-options"><?php foreach ($services as $r): ?><label class="bu-service-option"><input type="checkbox" name="services[]" value="<?= e($r['layanan_id']) ?>" <?= in_array($r['layanan_id'], $selectedServices, true) ? 'checked' : '' ?>><span><strong><?= e($r['nama_layanan']) ?></strong><small><?= e(rupiah($r['harga_layanan'])) ?></small></span></label><?php endforeach; ?></div>
                    </div>
                    <label class="bu-wide">Tanggal dan waktu<input type="datetime-local" name="when" required min="<?= e(date('Y-m-d\TH:i')) ?>" max="<?= e(date('Y-m-d\TH:i', strtotime('+1 year'))) ?>" step="60" value="<?= e($values['when']) ?>"><small class="muted">Buka setiap hari pukul 10.00–20.00 WIB. Waktu mulai booking terakhir pukul 20.00.</small></label>
                </div>
                <div class="bu-form-actions"><button class="button button-brass" type="submit" name="action" value="create">Kirim booking</button><a class="button button-outline" href="/user/">Kembali</a></div>
            <?php endif; ?>
        <?php endif; ?>
    </form>
</section>
<div class="bu-note"><strong>Catatan jadwal:</strong> Pemeriksaan bentrok menggunakan booking Pending/Confirmed dengan asumsi durasi 1 jam. Data tabel jadwal hanya informasi dan tidak memblokir booking. Jam mulai booking tersedia setiap hari pukul 10.00–20.00 WIB. Waktu yang sudah lewat ditolak, sedangkan waktu saat ini diperbolehkan.</div>
<?php bu_layout_end('Tidak ada pembayaran yang diproses saat membuat booking. Pembayaran dicatat oleh kasir dan dapat dilihat pada halaman Pembayaran setelah tercatat.'); ?>