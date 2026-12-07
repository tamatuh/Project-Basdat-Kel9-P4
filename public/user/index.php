<?php
require_once __DIR__ . '/_user.php';
$pdo = db();
$connected = true;
$services = $branches = $kapsters = [];
try {
  $services = $pdo->query('SELECT layanan_id,nama_layanan,harga_layanan FROM layanan ORDER BY nama_layanan')->fetchAll();
  $branches = $pdo->query('SELECT cabang_id,nama_cabang,alamat_cabang FROM cabang ORDER BY nama_cabang')->fetchAll();
  $kapsters = $pdo->query("SELECT k.staff_id,s.nama_staff,s.cabang_id,c.nama_cabang,k.spesialisasi,k.rating FROM kapster k JOIN staff s ON s.staff_id=k.staff_id JOIN cabang c ON c.cabang_id=s.cabang_id ORDER BY c.nama_cabang,s.nama_staff")->fetchAll();
} catch (Throwable $ex) {
  $connected = false;
}
bu_layout_start('Area Pelanggan', 'home');
?>
<section class="bu-hero">
  <div>
    <p class="eyebrow">AREA PELANGGAN</p>
    <h1>Waktunya tampil<br><em>lebih rapi.</em></h1>
    <p>Pilih layanan, temukan cabang dan kapster, lalu buat janji kunjungan tanpa perlu menghubungi barbershop secara manual.</p>
    <div class="bu-actions"><a class="button button-brass" href="/user/booking.php">Buat booking</a><a class="button button-light-outline" href="/user/riwayat.php">Cek booking saya</a></div>
  </div>
  <div class="bu-hero-art">
    <div class="bu-hero-art-content">
      <p>YOUR VISIT, WELL PLANNED</p>
      <div class="bu-hero-steps"><span><b>01</b> Pilih layanan</span><span><b>02</b> Tentukan cabang</span><span><b>03</b> Buat jadwal</span></div>
      <small>MUDAH · NYAMAN · TERATUR</small>
    </div>
  </div>
</section>
<?php if (!$connected): ?><div class="bu-alert bu-alert-error">Database belum dapat dibaca. Periksa koneksi PostgreSQL pada file .env.</div><?php endif; ?>
<section class="bu-section" id="services">
  <div class="bu-section-head">
    <div>
      <p class="eyebrow">01 / KATALOG</p>
      <h2>Layanan kami</h2>
    </div>
    <p>Pilih perawatan yang sesuai dengan kebutuhanmu.</p>
  </div>
  <?php if (!$services): ?><p class="empty-state">Belum ada layanan yang dapat ditampilkan.</p><?php else: ?><div class="catalog-grid"><?php foreach ($services as $sv): ?><article class="catalog-item"><span class="feature-number"><?= e($sv['layanan_id']) ?></span>
          <h3><?= e($sv['nama_layanan']) ?></h3><strong><?= e(rupiah($sv['harga_layanan'])) ?></strong>
        </article><?php endforeach; ?></div><?php endif; ?>
</section>
<section class="bu-section bu-section-alt" id="branches">
  <div class="bu-section-head">
    <div>
      <p class="eyebrow">02 / LOKASI</p>
      <h2>Cabang kami</h2>
    </div>
    <p>Tentukan lokasi yang paling nyaman untuk dikunjungi.</p>
  </div>
  <?php if (!$branches): ?><p class="empty-state">Belum ada cabang yang dapat ditampilkan.</p><?php else: ?><div class="bu-branch-grid"><?php foreach ($branches as $br): ?><article class="bu-info-card"><span class="feature-number"><?= e($br['cabang_id']) ?></span>
          <h3><?= e($br['nama_cabang']) ?></h3>
          <p><?= e($br['alamat_cabang']) ?></p>
        </article><?php endforeach; ?></div><?php endif; ?>
</section>
<section class="bu-section" id="kapsters">
  <div class="bu-section-head">
    <div>
      <p class="eyebrow">03 / TIM KAMI</p>
      <h2>Kenali kapster</h2>
    </div>
    <p>Kapster ditampilkan berdasarkan cabang tempat mereka bertugas.</p>
  </div>
  <?php if (!$kapsters): ?><p class="empty-state">Belum ada kapster yang dapat ditampilkan.</p><?php else: ?><div class="bu-kapster-grid"><?php foreach ($kapsters as $kp): ?><article class="bu-info-card bu-kapster-card"><span class="feature-number"><?= e($kp['nama_cabang']) ?></span>
          <h3><?= e($kp['nama_staff']) ?></h3>
          <p><?= e($kp['spesialisasi']) ?></p><strong>Rating <?= e(number_format((float)$kp['rating'], 1)) ?> / 5</strong>
        </article><?php endforeach; ?></div><?php endif; ?>
</section>
<section class="bu-cta">
  <div>
    <p class="eyebrow">READY WHEN YOU ARE</p>
    <h2>Jadwalkan kunjunganmu.</h2>
  </div><a class="button button-brass" href="/user/booking.php">Mulai booking</a>
</section>
<?php bu_layout_end('Area pelanggan ini merupakan mode demonstrasi tanpa autentikasi akun. Nomor telepon digunakan untuk menghubungkan riwayat booking.'); ?>