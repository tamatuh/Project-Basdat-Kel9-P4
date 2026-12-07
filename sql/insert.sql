-- 1. INSERT cabang
INSERT INTO cabang VALUES 
('CB01', 'Cabang Bogor', 'Jl. Pajajaran No. 15'),
('CB02', 'Cabang Dramaga', 'Jl. Raya Dramaga No. 42'),
('CB03', 'Cabang Sukasari', 'Jl. Siliwangi No. 88'),
('CB04', 'Cabang Tajur', 'Jl. Raya Tajur No. 120'),
('CB05', 'Cabang Yasmin', 'Jl. KH Abdullah No. 7');

-- 2. INSERT staff
INSERT INTO staff VALUES 
('ST01', 'CB01', NULL, 'Budi Santoso', 'Manager', 7500000),
('ST02', 'CB01', 'ST01', 'Adit Pratama', 'Kapster', 4500000),
('ST03', 'CB02', 'ST01', 'Satrio Wicaksono', 'Kapster', 4600000),
('ST04', 'CB03', 'ST01', 'Tri Handoko', 'Kapster', 4400000),
('ST05', 'CB01', 'ST01', 'Dewi Lestari', 'Kasir', 4000000);

-- 3. INSERT kapster (Mengacu ke staff_id kapster)
INSERT INTO kapster VALUES 
('ST02', 'Cukur Standar', 4.8),
('ST03', 'Hair Coloring', 4.7),
('ST04', 'Shaving', 4.9);
-- Tambahan 2 data kapster baru dengan staff pendukungnya
INSERT INTO staff VALUES 
('ST06', 'CB04', 'ST01', 'Joko Susilo', 'Kapster', 4700000),
('ST07', 'CB05', 'ST01', 'Rian Hidayat', 'Kapster', 4300000);

INSERT INTO kapster VALUES 
('ST06', 'Classic Cut', 4.85),
('ST07', 'Pompadour', 4.65);

-- 4. INSERT kasir (Mengacu ke staff_id kasir)
INSERT INTO kasir VALUES 
('ST05');
-- Tambahan 4 data staff kasir baru
INSERT INTO staff VALUES 
('ST08', 'CB02', 'ST01', 'Siti Rahma', 'Kasir', 4000000),
('ST09', 'CB03', 'ST01', 'Ahmad Fauzi', 'Kasir', 4100000),
('ST10', 'CB04', 'ST01', 'Nisa Salsabila', 'Kasir', 4000000),
('ST11', 'CB05', 'ST01', 'Fitri Handayani', 'Kasir', 4000000);

INSERT INTO kasir VALUES 
('ST08'), ('ST09'), ('ST10'), ('ST11');

-- 5. INSERT pelanggan
INSERT INTO pelanggan VALUES 
('P001', 'Rama Wijaya', '081234567801', 'rama@gmail.com'),
('P002', 'Satria Bagaskara', '081234567802', 'satria@gmail.com'),
('P003', 'John Doe', '081234567803', 'john@gmail.com'),
('P004', 'Kevin Sanjaya', '081234567804', 'kevin@gmail.com'),
('P005', 'Marcus Gideon', '081234567805', 'marcus@gmail.com');

-- 6. INSERT layanan
INSERT INTO layanan VALUES 
('L01', 'Cukur Rambut Standard', 50000),
('L02', 'Hair Coloring', 150000),
('L03', 'Shaving Jenggot', 35000),
('L04', 'Hair Wash & Massage', 40000),
('L05', 'Pomade Styling', 25000);

-- 7. INSERT produk
INSERT INTO produk VALUES 
('PR01', 'Gel Rambut', 20000, 50),
('PR02', 'Cat Rambut', 75000, 30),
('PR03', 'Pisau Cukur', 25000, 100),
('PR04', 'Shampoo', 45000, 40),
('PR05', 'Pomade', 55000, 60);

-- 8. INSERT booking
INSERT INTO booking VALUES 
('B001', 'P001', 'CB01', 'ST02', '2026-05-02 10:00:00', 'Done'),
('B002', 'P002', 'CB02', 'ST03', '2026-05-04 14:00:00', 'Done'),
('B003', 'P003', 'CB03', 'ST04', '2026-06-14 11:00:00', 'Done'),
('B004', 'P004', 'CB04', 'ST06', '2026-06-15 13:00:00', 'Confirmed'),
('B005', 'P005', 'CB05', 'ST07', '2026-06-16 15:00:00', 'Done');

-- 9. INSERT detail_booking
INSERT INTO detail_booking VALUES 
('DB01', 'B001', 'L01', 50000),
('DB02', 'B002', 'L02', 150000),
('DB03', 'B003', 'L03', 35000),
('DB04', 'B004', 'L04', 40000),
('DB05', 'B005', 'L05', 25000);

-- 10. INSERT produk_digunakan
INSERT INTO produk_digunakan VALUES 
('PD01', 'DB01', 'PR01', 1),
('PD02', 'DB02', 'PR02', 2),
('PD03', 'DB03', 'PR03', 1),
('PD04', 'DB04', 'PR04', 1),
('PD05', 'DB05', 'PR05', 1);

-- 11. INSERT jadwal
INSERT INTO jadwal VALUES 
('J01', 'ST02', '2026-05-02 09:00:00', '2026-05-02'),
('J02', 'ST03', '2026-05-04 10:00:00', '2026-05-04'),
('J03', 'ST04', '2026-06-14 09:00:00', '2026-06-14'),
('J04', 'ST06', '2026-06-15 12:00:00', '2026-06-15'),
('J05', 'ST07', '2026-06-16 09:00:00', '2026-06-16');

-- 12. INSERT pembayaran
INSERT INTO pembayaran VALUES 
('PM01', 'B001', 'ST05', '2026-05-02', 50000, 'Cash'),
('PM02', 'B002', 'ST08', '2026-05-04', 150000, 'QRIS'),
('PM03', 'B003', 'ST09', '2026-06-14', 35000, 'Cash'),
('PM04', 'B004', 'ST10', '2026-06-15', 40000, 'Transfer'),
('PM05', 'B005', 'ST11', '2026-06-16', 25000, 'QRIS');

-- 13. INSERT ulasan
INSERT INTO ulasan VALUES 
('U01', 'B001', 5, 'Pelayanan sangat ramah dan rapi!'),
('U02', 'B002', 4, 'Hasil coloring bagus, tempat nyaman.'),
('U03', 'B003', 5, 'Cukur jenggot sangat bersih.'),
('U04', 'B005', 5, 'Styling pomade tahan lama.');