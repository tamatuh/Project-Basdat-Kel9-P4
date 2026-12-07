<?php
require_once dirname(__DIR__) . '/config/bootstrap.php';
page_start('Sistem Manajemen Barbershop');
?>
<header class="site-header">
  <div class="site-kicker">SISTEM MANAJEMEN BARBERSHOP</div>
  <nav class="site-nav">
    <a href="#layanan">Layanan</a>
    <a href="#akses">Akses Sistem</a>
  </nav>
</header>

<main>
  <section class="hero">
    <div class="hero-copy">
      <p class="eyebrow">BARBERHOUSE · BOOKING & OPERATIONS</p>
      <h1>Good grooming.<br><em>Better experience.</em></h1>
      <p class="hero-description">Nikmati proses booking yang lebih praktis, dengan pengelolaan layanan dan operasional barbershop yang tertata dalam satu tempat.</p>
      <div class="hero-actions" id="akses">
        <a class="button button-dark" href="/admin/login.php">Login Admin</a>
        <a class="button button-outline" href="/user/">Book Now</a>
      </div>
    </div>
    <div class="hero-art" aria-label="Ringkasan fitur sistem">
      <div class="hero-art-content">
        <p>ONE CONNECTED WORKSPACE</p>
        <div class="hero-art-list">
          <span><b>01</b> Booking pelanggan</span>
          <span><b>02</b> Layanan & kapster</span>
          <span><b>03</b> Pembayaran & stok</span>
        </div>
        <small>LEBIH RAPI · LEBIH TERATUR</small>
      </div>
    </div>
  </section>

  <section class="section" id="layanan">
    <div class="section-heading">
      <div><p class="eyebrow">APA YANG TERSEDIA</p><h2>Semua lebih tertata.</h2></div>
      <p>Informasi layanan, cabang, kapster, booking, pembayaran, dan laporan berada dalam satu sistem.</p>
    </div>
    <div class="feature-grid">
      <article class="feature-item"><span class="feature-number">01</span><h3>Operasional</h3><p>Kelola data cabang, staff, kapster, kasir, pelanggan, dan layanan.</p></article>
      <article class="feature-item"><span class="feature-number">02</span><h3>Booking</h3><p>Catat layanan, waktu, kapster, status booking, serta detail pelanggan.</p></article>
      <article class="feature-item"><span class="feature-number">03</span><h3>Pelaporan</h3><p>Pantau pembayaran, penggunaan produk, ulasan, dan performa operasional.</p></article>
    </div>
  </section>
</main>

<footer class="site-footer"><span>SISTEM MANAJEMEN BARBERSHOP</span><span>Grooming · Booking · Experience</span></footer>
<?php page_end(); ?>
