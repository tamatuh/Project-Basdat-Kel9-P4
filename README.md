# BARBERHOUSE – Sistem Manajemen Barbershop

Aplikasi web untuk membantu operasional barbershop melalui dua area penggunaan, yaitu **Admin** dan **Pelanggan**. Aplikasi menggunakan PHP untuk proses backend, PostgreSQL sebagai basis data, PDO untuk komunikasi database, serta CSS untuk tampilan antarmuka.

## Daftar Isi

- [Fitur](#fitur)
- [Teknologi dan kebutuhan](#teknologi-dan-kebutuhan)
- [Struktur folder](#struktur-folder)
- [Persiapan database](#persiapan-database)
- [Konfigurasi aplikasi](#konfigurasi-aplikasi)
- [Menjalankan aplikasi](#menjalankan-aplikasi)
- [Alur penggunaan](#alur-penggunaan)
- [Catatan teknis](#catatan-teknis)
- [Pemecahan masalah](#pemecahan-masalah)

## Fitur

### Area Admin

- Dashboard admin.
- Pengelolaan cabang.
- Pengelolaan staff, kapster, dan kasir.
- Pengelolaan data pelanggan.
- Pengelolaan layanan dan harga layanan.
- Pengelolaan produk serta stok.
- Pembuatan dan pencarian booking.
- Penambahan lebih dari satu layanan pada booking.
- Perubahan status booking dengan alur `Pending` → `Confirmed` → `Done`, atau `Pending` → `Cancelled`.
- Pembuatan/sinkronisasi jadwal kapster ketika booking menjadi `Confirmed`.
- Pencatatan produk yang digunakan pada detail layanan untuk booking `Done`, termasuk penyesuaian stok.
- Pengelolaan pembayaran dan ulasan.
- Laporan berdasarkan rentang tanggal.

### Area Pelanggan

- Beranda informasi layanan.
- Pembuatan booking dengan memilih cabang, kapster, layanan, dan waktu.
- Pemeriksaan waktu booking dan bentrok jadwal.
- Identifikasi pelanggan menggunakan nomor telepon terdaftar.
- Melihat riwayat booking dan rincian booking.
- Melihat status tagihan serta riwayat pembayaran.
- Mengirim ulasan sesuai ketentuan aplikasi.

## Teknologi dan kebutuhan

- PHP **8.1 atau lebih baru**.
- PostgreSQL.
- Ekstensi PHP `pdo_pgsql`.
- Web server Apache (atau server lain yang mendukung PHP dan aturan `.htaccess` jika menggunakan konfigurasi Apache).
- Browser modern.

## Struktur folder

```text
Projek Basdat/
├── config/
│   └── bootstrap.php       # Konfigurasi, helper, dan koneksi database
├── public/
│   ├── .htaccess            # Header keamanan dan pengaturan akses direktori
│   ├── index.php            # Halaman awal aplikasi
│   ├── assets/
│   │   └── css/app.css      # Styling seluruh halaman
│   ├── admin/               # Halaman dan proses sisi admin
│   │   ├── _auth.php        # Autentikasi dan proteksi admin
│   │   ├── _module.php      # Helper modul admin
│   │   └── *.php            # Modul cabang, staff, booking, pembayaran, dll.
│   └── user/                # Halaman dan proses sisi pelanggan
│       ├── _user.php        # Helper sesi dan halaman pelanggan
│       └── *.php            # Booking, detail, riwayat, dan pembayaran
├── storage/
│   └── logs/                # Lokasi file log (jika diperlukan)
├── .env                     # Konfigurasi lokal, dibuat sendiri
├── .gitignore
└── README.md
```

## Persiapan database

1. Pastikan PostgreSQL sudah terpasang dan berjalan.
2. Buat database dengan nama yang sesuai konfigurasi. Nilai bawaan aplikasi adalah `SistemManajemenBarbershop`.
3. Siapkan/import skema database beserta tabel dan data awal yang digunakan aplikasi.
4. Pastikan skema memiliki tabel yang digunakan oleh aplikasi, antara lain `cabang`, `staff`, `kapster`, `kasir`, `pelanggan`, `layanan`, `produk`, `booking`, `detail_booking`, `jadwal`, `pembayaran`, `produk_digunakan`, dan `ulasan`.

**Penting:** Arsip proyek ini tidak menyertakan file ekspor skema/database SQL. Jadi database harus disiapkan dari file SQL proyek yang kamu miliki secara terpisah. Nama tabel dan kolom harus sesuai dengan query pada kode PHP.

## Konfigurasi aplikasi

Buat file `.env` di folder utama proyek, sejajar dengan folder `config`, `public`, dan `storage`.

Contoh isi:

```dotenv
DB_HOST=127.0.0.1
DB_PORT=5432
DB_NAME=SistemManajemenBarbershop
DB_USER=postgres
DB_PASS=password_postgresql_kamu
ADMIN_PASSWORD_HASH=isi_hash_password_admin
```

Sesuaikan nilai koneksi dengan konfigurasi PostgreSQL di komputer masing-masing.

### Membuat hash password admin

Login admin menggunakan `password_verify()`, sehingga `ADMIN_PASSWORD_HASH` harus berisi hash, bukan password biasa. Buat hash melalui terminal:

```bash
php -r "echo password_hash('PasswordAdminKamu', PASSWORD_DEFAULT), PHP_EOL;"
```

Salin hasilnya ke nilai `ADMIN_PASSWORD_HASH` pada `.env`. Ganti contoh password dengan password milik sendiri dan jangan membagikan file `.env`.

## Menjalankan aplikasi

### Menggunakan Apache (XAMPP/Laragon)

1. Letakkan folder proyek di direktori web server, misalnya `htdocs`.
2. Pastikan Apache dan PostgreSQL aktif.
3. Pastikan ekstensi `pdo_pgsql` aktif pada konfigurasi PHP.
4. Buat dan isi file `.env` sesuai langkah konfigurasi.
5. Pastikan database sudah dibuat dan skemanya sudah di-import.
6. Arahkan document root/virtual host ke folder `public` agar file konfigurasi dan folder internal tidak menjadi direktori publik.
7. Buka alamat lokal proyek melalui browser.

### Menggunakan PHP built-in server untuk pengembangan

Jalankan perintah dari folder utama proyek:

```bash
php -S 127.0.0.1:8000 -t public
```

Kemudian buka `http://127.0.0.1:8000` di browser. Server bawaan PHP cocok untuk pengembangan lokal, bukan deployment produksi.

## Alur penggunaan

1. Buka halaman awal aplikasi.
2. Masuk ke area Admin dan login menggunakan password yang hash-nya disimpan pada `.env`.
3. Siapkan data master seperti cabang, staff, kapster, kasir, pelanggan, layanan, dan produk.
4. Buat booking melalui area Admin atau area Pelanggan.
5. Booking baru berstatus `Pending`. Admin dapat mengonfirmasi booking menjadi `Confirmed`.
6. Saat booking dikonfirmasi, aplikasi menyinkronkan jadwal kapster dan mencegah jadwal duplikat.
7. Setelah layanan selesai, booking dapat diubah menjadi `Done`. Admin kemudian dapat mencatat produk yang digunakan pada detail layanan; stok produk akan disesuaikan.
8. Kasir mencatat pembayaran. Area Pelanggan dapat digunakan untuk melihat tagihan dan riwayat transaksi.
9. Admin dapat melihat ulasan dan membuat laporan berdasarkan rentang tanggal.

## Catatan teknis

- Zona waktu aplikasi diatur ke `Asia/Jakarta`.
- Koneksi database menggunakan PDO dengan mode exception dan prepared statement native.
- Output dinamis HTML sebaiknya selalu melewati helper `e()` untuk mengurangi risiko XSS.
- Formulir perubahan data menggunakan token CSRF.
- Proses penting seperti pembuatan booking dan penyesuaian stok menggunakan transaksi database agar perubahan terkait tersimpan secara konsisten.
- ID beberapa tabel dibuat oleh helper aplikasi dengan penguncian transaksi PostgreSQL.
- Jadwal kapster untuk booking `Confirmed` disinkronkan melalui helper pada `public/admin/_module.php`.
- Komentar PHP ditambahkan untuk menjelaskan tujuan file, fungsi helper, serta alur logika penting. Komentar tidak mengubah perilaku program.

## Pemecahan masalah

| Masalah | Hal yang perlu diperiksa |
|---|---|
| Database belum terhubung | Pastikan PostgreSQL aktif dan nilai `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, serta `DB_PASS` benar. |
| Driver PostgreSQL tidak ditemukan | Aktifkan ekstensi PHP `pdo_pgsql`, lalu restart web server. |
| Login admin tidak bisa digunakan | Pastikan `ADMIN_PASSWORD_HASH` terisi dengan hash yang dibuat menggunakan `password_hash()`. |
| Tabel/kolom tidak ditemukan | Pastikan skema database sudah di-import dan nama tabel/kolom sesuai dengan kode. |
| Formulir ditolak karena sesi tidak valid | Muat ulang halaman agar token CSRF terbaru dibuat, lalu kirim ulang formulir. |
| Booking tidak dapat dibuat | Periksa kelengkapan data, jam booking (10.00–20.00 WIB), waktu yang dipilih, serta bentrok jadwal pelanggan/kapster. |

---

**Catatan:** README ini menjelaskan struktur dan perilaku yang ditemukan pada source code di arsip proyek. File SQL database dan kredensial admin tidak disertakan dalam arsip, sehingga keduanya perlu disiapkan secara lokal.
