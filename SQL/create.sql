-- Pembuatan Database
CREATE DATABASE SistemManajemenBarbershop;

-- 1. Tabel cabang
CREATE TABLE cabang (
    cabang_id VARCHAR(10) PRIMARY KEY,
    nama_cabang VARCHAR(20) NOT NULL,
    alamat_cabang VARCHAR(100) NOT NULL
);

-- 2. Tabel staff
CREATE TABLE staff (
    staff_id VARCHAR(5) PRIMARY KEY,
    cabang_id VARCHAR(5) NOT NULL,
    supervisor_id VARCHAR(5),
    nama_staff VARCHAR(50) NOT NULL,
    jabatan TEXT NOT NULL CHECK (jabatan IN ('Kapster', 'Kasir', 'Manager', 'Admin')),
    gaji NUMERIC NOT NULL CHECK (gaji >= 0),
    FOREIGN KEY (cabang_id) REFERENCES cabang(cabang_id) ON DELETE RESTRICT,
    FOREIGN KEY (supervisor_id) REFERENCES staff(staff_id) ON DELETE SET NULL
);

-- 3. Tabel kapster
CREATE TABLE kapster (
    staff_id VARCHAR(5) PRIMARY KEY,
    spesialisasi VARCHAR(30) NOT NULL,
    rating NUMERIC NOT NULL CHECK (rating >= 0 AND rating <= 5),
    FOREIGN KEY (staff_id) REFERENCES staff(staff_id) ON DELETE CASCADE
);

-- 4. Tabel kasir
CREATE TABLE kasir (
    staff_id VARCHAR(5) PRIMARY KEY,
    FOREIGN KEY (staff_id) REFERENCES staff(staff_id) ON DELETE CASCADE
);

-- 5. Tabel pelanggan
CREATE TABLE pelanggan (
    pelanggan_id VARCHAR(5) PRIMARY KEY,
    nama_pelanggan VARCHAR(50) NOT NULL,
    no_telp VARCHAR(15) NOT NULL UNIQUE,
    email VARCHAR(50) UNIQUE
);

-- 6. Tabel booking
CREATE TABLE booking (
    booking_id VARCHAR(5) PRIMARY KEY,
    pelanggan_id VARCHAR(5) NOT NULL,
    cabang_id VARCHAR(5) NOT NULL,
    staffKapster_id VARCHAR(5) NOT NULL,
    waktu_booking TIMESTAMP NOT NULL,
    status VARCHAR(10) CHECK (status IN ('Pending', 'Confirmed', 'Done', 'Cancelled')),
    FOREIGN KEY (pelanggan_id) REFERENCES pelanggan(pelanggan_id) ON DELETE RESTRICT,
    FOREIGN KEY (cabang_id) REFERENCES cabang(cabang_id) ON DELETE RESTRICT,
    FOREIGN KEY (staffKapster_id) REFERENCES kapster(staff_id) ON DELETE RESTRICT
);

-- 7. Tabel layanan
CREATE TABLE layanan (
    layanan_id VARCHAR(5) PRIMARY KEY,
    nama_layanan VARCHAR(30) NOT NULL,
    harga_layanan NUMERIC NOT NULL CHECK (harga_layanan >= 0)
);

-- 8. Tabel detail_booking
CREATE TABLE detail_booking (
    detailBooking_id VARCHAR(5) PRIMARY KEY,
    booking_id VARCHAR(5) NOT NULL,
    layanan_id VARCHAR(5) NOT NULL,
    subtotal NUMERIC NOT NULL CHECK (subtotal >= 0),
    FOREIGN KEY (booking_id) REFERENCES booking(booking_id) ON DELETE CASCADE,
    FOREIGN KEY (layanan_id) REFERENCES layanan(layanan_id) ON DELETE RESTRICT
);

-- 9. Tabel produk
CREATE TABLE produk (
    produk_id VARCHAR(5) PRIMARY KEY,
    nama_produk VARCHAR(30) NOT NULL,
    harga_produk NUMERIC NOT NULL CHECK (harga_produk >= 0),
    stok INT NOT NULL CHECK (stok >= 0)
);

-- 10. Tabel produk_digunakan
CREATE TABLE produk_digunakan (
    produkDigunakan_id VARCHAR(5) PRIMARY KEY,
    detailBooking_id VARCHAR(5) NOT NULL,
    produk_id VARCHAR(5) NOT NULL,
    jumlah_produk INT NOT NULL CHECK (jumlah_produk > 0),
    FOREIGN KEY (detailBooking_id) REFERENCES detail_booking(detailBooking_id) ON DELETE CASCADE,
    FOREIGN KEY (produk_id) REFERENCES produk(produk_id) ON DELETE RESTRICT
);

-- 11. Tabel jadwal
CREATE TABLE jadwal (
    jadwal_id VARCHAR(10) PRIMARY KEY,
    staff_id VARCHAR(5) NOT NULL,
    tanggal_jadwal TIMESTAMP NOT NULL,
    waktu DATE NOT NULL,
    FOREIGN KEY (staff_id) REFERENCES kapster(staff_id) ON DELETE CASCADE
);

-- 12. Tabel pembayaran
CREATE TABLE pembayaran (
    pembayaran_id VARCHAR(10) PRIMARY KEY,
    booking_id VARCHAR(5) NOT NULL,
    staff_id VARCHAR(5) NOT NULL,
    tanggal_pembayaran DATE NOT NULL,
    jumlah_bayar NUMERIC NOT NULL CHECK (jumlah_bayar > 0),
    metode_pembayaran VARCHAR(10) NOT NULL,
    FOREIGN KEY (booking_id) REFERENCES booking(booking_id) ON DELETE RESTRICT,
    FOREIGN KEY (staff_id) REFERENCES kasir(staff_id) ON DELETE RESTRICT
);

-- 13. Tabel ulasan
CREATE TABLE ulasan (
    ulasan_id VARCHAR(5) PRIMARY KEY,
    booking_id VARCHAR(5) NOT NULL UNIQUE,
    skor NUMERIC NOT NULL CHECK (skor BETWEEN 1 AND 5),
    komentar TEXT NOT NULL,
    FOREIGN KEY (booking_id) REFERENCES booking(booking_id) ON DELETE CASCADE
);