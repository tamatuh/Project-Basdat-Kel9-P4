---CABANG---
-- Insert
INSERT INTO cabang VALUES ('CB11', 'Cabang Baru', 'Jl. Baru No. 10, Bogor');
SELECT * FROM cabang;
-- Update
UPDATE cabang SET alamat_cabang = 'Jl. Raya Baru No. 15, Bogor' WHERE cabang_id = 'CB11';
SELECT * FROM cabang;
-- Delete
DELETE FROM cabang WHERE cabang_id = 'CB11';
SELECT * FROM cabang;

---STAFF---
-- Insert
INSERT INTO staff VALUES ('ST12', 'CB01', 'ST01', 'Bambang Pamungkas', 'Kapster', 4500000);
SELECT * FROM staff;
-- Update
UPDATE staff SET gaji = 4800000 WHERE staff_id = 'ST12';
SELECT * FROM staff;
-- Delete
DELETE FROM staff WHERE staff_id = 'ST12';
SELECT * FROM staff;

---KASIR---
-- Insert (Pastikan staff sudah terdaftar di tabel staff terlebih dahulu)
INSERT INTO staff VALUES ('ST13', 'CB01', 'ST01', 'Ani Yudhoyono', 'Kasir', 4000000);
SELECT * FROM staff;
INSERT INTO kasir VALUES ('ST13');
SELECT * FROM kasir;
-- Update (Dilakukan pada tabel induk staff)
UPDATE staff SET nama_staff = 'Ani Lestari' WHERE staff_id = 'ST13';
SELECT * FROM staff;
-- Delete (Menghapus dari kasir lalu staff)
DELETE FROM kasir WHERE staff_id = 'ST13';
SELECT * FROM kasir;
DELETE FROM staff WHERE staff_id = 'ST13';
SELECT * FROM staff;

---PELANGGAN---
-- Insert
INSERT INTO pelanggan VALUES ('P011', 'Budi Setiawan', '081299998888', 'budi@gmail.com');
SELECT * FROM pelanggan;
-- Update
UPDATE pelanggan SET no_telp = '081277776666' WHERE pelanggan_id = 'P011';
SELECT * FROM pelanggan;
-- Delete
DELETE FROM pelanggan WHERE pelanggan_id = 'P011';
SELECT * FROM pelanggan;

---LAYANAN---
-- Insert
INSERT INTO layanan VALUES ('L11', 'Hair Styling VIP', 175000);
SELECT * FROM layanan;
-- Update
UPDATE layanan SET harga_layanan = 185000 WHERE layanan_id = 'L11';
SELECT * FROM layanan;
-- Delete
DELETE FROM layanan WHERE layanan_id = 'L11';
SELECT * FROM layanan;

---BOOKING---
-- Insert
INSERT INTO booking VALUES ('B011', 'P001', 'CB01', 'ST02', '2026-06-25 10:00:00', 'Pending');
SELECT * FROM booking;
-- Update
UPDATE booking SET status = 'Confirmed' WHERE booking_id = 'B011';
SELECT * FROM booking;
-- Delete
DELETE FROM booking WHERE booking_id = 'B011';
SELECT * FROM booking;

---DETAIL BOOKING---
-- Insert
INSERT INTO detail_booking VALUES ('DB11', 'B001', 'L01', 50000);
SELECT * FROM detail_booking;
-- Update
UPDATE detail_booking SET subtotal = 55000 WHERE detailBooking_id = 'DB11';
SELECT * FROM detail_booking;
-- Delete
DELETE FROM detail_booking WHERE detailBooking_id = 'DB11';
SELECT * FROM detail_booking;

---PRODUK DIGUNAKAN---
-- Insert
INSERT INTO produk_digunakan VALUES ('PD11', 'DB01', 'PR01', 2);
SELECT * FROM produk_digunakan;
-- Update
UPDATE produk_digunakan SET jumlah_produk = 3 WHERE produkDigunakan_id = 'PD11';
SELECT * FROM produk_digunakan;
-- Delete
DELETE FROM produk_digunakan WHERE produkDigunakan_id = 'PD11';
SELECT * FROM produk_digunakan;

---JADWAL---
-- Insert
INSERT INTO jadwal VALUES ('J11', 'ST02', '2026-06-25 09:00:00', '2026-06-25');
SELECT * FROM jadwal;
-- Update
UPDATE jadwal SET tanggal_jadwal = '2026-06-26 09:00:00' WHERE jadwal_id = 'J11';
SELECT * FROM jadwal;
-- Delete
DELETE FROM jadwal WHERE jadwal_id = 'J11';
SELECT * FROM jadwal;

---PEMBAYARAN---
-- Insert
INSERT INTO pembayaran VALUES ('PM11', 'B001', 'ST05', '2026-05-02', 50000, 'Cash');
SELECT * FROM pembayaran;
-- Update
UPDATE pembayaran SET metode_pembayaran = 'QRIS' WHERE pembayaran_id = 'PM11';
SELECT * FROM pembayaran;
-- Delete
DELETE FROM pembayaran WHERE pembayaran_id = 'PM11';
SELECT * FROM pembayaran;

---ULASAN---
-- Insert
INSERT INTO ulasan VALUES ('U09', 'B003', 5, 'Sangat puas dengan layanannya!');
SELECT * FROM ulasan;
-- Update
UPDATE ulasan SET komentar = 'Layanan sangat memuaskan dan tempat bersih.' WHERE ulasan_id = 'U09';
SELECT * FROM ulasan;
-- Delete
DELETE FROM ulasan WHERE ulasan_id = 'U09';
SELECT * FROM ulasan;

---SEARCH---
-- 1. Pencarian data Cabang
SELECT * FROM cabang WHERE nama_cabang ILIKE '%Bogor%';

-- 2. Pencarian data Staff
SELECT * FROM staff WHERE nama_staff ILIKE '%Budi%';

-- 3. Pencarian data Pelanggan
SELECT * FROM pelanggan WHERE no_telp = '081234567801';

-- 4. Pencarian data Booking
SELECT * FROM booking WHERE status = 'Done' AND cabang_id = 'CB01';

-- 5. Pencarian data Layanan
SELECT * FROM layanan WHERE harga_layanan <= 100000;

-- 6. Pencarian data Pembayaran
SELECT * FROM pembayaran WHERE metode_pembayaran = 'QRIS';

---TRACKING---
-- 1. Melacak Status Booking
SELECT booking_id, pelanggan_id, status, waktu_booking 
FROM booking;

-- 2. Melacak Status Ketersediaan / Jadwal Kapster
SELECT j.jadwal_id, s.nama_staff AS nama_kapster, j.tanggal_jadwal, j.waktu AS jam_mulai
FROM jadwal j
JOIN kapster k ON j.staff_id = k.staff_id
JOIN staff s ON k.staff_id = s.staff_id;

-- 3. Melacak Status Pembayaran
SELECT pembayaran_id, booking_id, jumlah_bayar, metode_pembayaran, tanggal_pembayaran 
FROM pembayaran;

---REPORTING---
-- 1. Melaporkan Pendapatan per Cabang
SELECT c.nama_cabang, SUM(pm.jumlah_bayar) AS total_pendapatan
FROM pembayaran pm
JOIN booking b ON pm.booking_id = b.booking_id
JOIN cabang c ON b.cabang_id = c.cabang_id
GROUP BY c.nama_cabang;

-- 2. Melaporkan Performa Kapster
SELECT s.nama_staff AS nama_kapster, k.spesialisasi, COUNT(b.booking_id) AS total_layanan_selesai
FROM booking b
JOIN kapster k ON b.staffKapster_id = k.staff_id
JOIN staff s ON k.staff_id = s.staff_id
WHERE b.status = 'Done'
GROUP BY s.nama_staff, k.spesialisasi;

-- 3. Melaporkan Layanan Terpopuler
SELECT l.nama_layanan, COUNT(db.layanan_id) AS total_diambil, SUM(db.subtotal) AS total_pendapatan_layanan
FROM detail_booking db
JOIN layanan l ON db.layanan_id = l.layanan_id
GROUP BY l.nama_layanan
ORDER BY total_diambil DESC;

-- 4. Melaporkan Rating Rata-rata per Kapster
SELECT s.nama_staff AS nama_kapster, k.rating AS rating_sistem, 
       ROUND(AVG(u.skor), 2) AS rata_skor_ulasan, COUNT(u.ulasan_id) AS total_ulasan
FROM booking b
JOIN kapster k ON b.staffKapster_id = k.staff_id
JOIN staff s ON k.staff_id = s.staff_id
LEFT JOIN ulasan u ON b.booking_id = u.booking_id
GROUP BY s.nama_staff, k.rating;
