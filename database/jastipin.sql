-- BAGIAN: Anggota 3
-- ALUR: Import file ini → database dibuat → tabel dibuat → data demo diisi
-- PENJELASAN:
-- File ini membuat seluruh database JastipIn: 16 tabel beserta data contohnya. Cukup di-import sekali lewat phpMyAdmin.
-- Tabel saling terhubung dengan FOREIGN KEY. Contohnya orders.pembeli_id menunjuk ke users.id,
-- jadi tidak mungkin ada order dari pembeli yang tidak terdaftar.
-- Hubungan utamanya: satu jastiper punya banyak trip, satu trip punya banyak barang dan order,
-- satu order punya banyak barang (order_items), pembayaran (payments), dan riwayat status (order_status_log).
-- Uang disimpan sebagai DECIMAL, bukan FLOAT, karena DECIMAL menghitung tepat tanpa selisih pembulatan.
-- =========================================================
-- JastipIn — Platform Jasa Titip dengan Rekening Bersama
-- Import file ini lewat phpMyAdmin (tab Import) atau:
--   mysql -u root -p < database/jastipin.sql
-- Semua akun demo memakai password: password123
-- =========================================================

-- HATI-HATI: database lama dihapus dulu, jadi data yang sudah ada akan hilang saat import ulang
DROP DATABASE IF EXISTS jastipin;
CREATE DATABASE jastipin CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE jastipin;

-- ---------------------------------------------------------
-- USERS (admin, jastiper, pembeli)
-- email, no_hp, dan no_rekening UNIQUE → akun yang diblokir
-- tidak bisa daftar ulang dengan data yang sama
-- ---------------------------------------------------------
-- [Anggota 3] satu tabel untuk 3 role, dibedakan oleh kolom role
-- PRIMARY KEY = nomor unik tiap baris. ENUM = nilainya hanya boleh salah satu dari daftar. UNIQUE = tidak boleh ada yang sama.
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(100) NOT NULL,
  email VARCHAR(100) NOT NULL UNIQUE,
  no_hp VARCHAR(20) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','jastiper','pembeli') NOT NULL DEFAULT 'pembeli',
  status ENUM('aktif','menunggu','ditolak','dibekukan','diblokir') NOT NULL DEFAULT 'aktif',
  bank VARCHAR(50) NULL,
  nama_rekening VARCHAR(100) NULL,
  no_rekening VARCHAR(30) NULL UNIQUE,
  sosmed VARCHAR(255) NULL,
  kota VARCHAR(100) NULL,
  bio TEXT NULL,
  foto VARCHAR(255) NULL,               -- foto profil (uploads/profil/...)
  saldo DECIMAL(14,2) NOT NULL DEFAULT 0,
  pelanggaran INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- TRIP / OPEN PO
-- ---------------------------------------------------------
-- [Anggota 1] FOREIGN KEY jastiper_id = trip harus dimiliki user yang ada di tabel users
CREATE TABLE trips (
  id INT AUTO_INCREMENT PRIMARY KEY,
  jastiper_id INT NOT NULL,
  judul VARCHAR(150) NOT NULL,
  tujuan VARCHAR(100) NOT NULL,
  deskripsi TEXT NULL,
  cover VARCHAR(255) NULL,
  tgl_buka DATE NOT NULL,
  tgl_tutup DATE NOT NULL,
  tgl_berangkat DATE NOT NULL,
  kuota INT NOT NULL DEFAULT 0,
  status ENUM('open','closed','berangkat','selesai','dibatalkan') NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (jastiper_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- [Anggota 1] tarif ongkir flat per zona, milik satu trip
-- ON DELETE CASCADE = kalau trip dihapus, zona ongkirnya ikut terhapus otomatis.
CREATE TABLE zona_ongkir (
  id INT AUTO_INCREMENT PRIMARY KEY,
  trip_id INT NOT NULL,
  nama_zona VARCHAR(60) NOT NULL,
  tarif DECIMAL(12,2) NOT NULL DEFAULT 0,
  FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- KATALOG BARANG (termasuk Barang Live Jastip)
-- ---------------------------------------------------------
-- [Anggota 2] is_temuan = 1 berarti barang Live Jastip
CREATE TABLE barang (
  id INT AUTO_INCREMENT PRIMARY KEY,
  trip_id INT NOT NULL,
  nama VARCHAR(150) NOT NULL,
  deskripsi TEXT NULL,
  foto VARCHAR(255) NULL,
  harga DECIMAL(12,2) NOT NULL,
  batas_per_pembeli INT NOT NULL DEFAULT 5,
  skema ENUM('dp','lunas') NOT NULL DEFAULT 'dp',
  is_temuan TINYINT(1) NOT NULL DEFAULT 0,
  stok INT NULL,                       -- hanya untuk barang Live Jastip
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- ORDER (transaksi utama / POS)
-- ---------------------------------------------------------
-- [Anggota 3] tabel utama. Kolom uangnya mencatat dana masuk, refund, dan pencairan per order
-- Uang satu order bisa ditelusuri dari kolom dibayar, refund, kompensasi, tahap1, tahap2, dan biaya_layanan.
-- dibayar dikurangi semua kolom lainnya = uang yang masih ditahan platform.
CREATE TABLE orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(30) NOT NULL UNIQUE,
  pembeli_id INT NOT NULL,
  trip_id INT NOT NULL,
  jastiper_id INT NOT NULL,
  zona_id INT NULL,
  nama_zona VARCHAR(60) NULL,
  ongkir DECIMAL(12,2) NOT NULL DEFAULT 0,
  subtotal DECIMAL(14,2) NOT NULL DEFAULT 0,
  total DECIMAL(14,2) NOT NULL DEFAULT 0,
  dp DECIMAL(14,2) NOT NULL DEFAULT 0,
  pelunasan DECIMAL(14,2) NOT NULL DEFAULT 0,
  skema ENUM('dp','lunas') NOT NULL DEFAULT 'dp',
  pilihan_bayar ENUM('dp','lunas') NOT NULL DEFAULT 'dp',
  is_temuan TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('menunggu_bayar','dana_ditahan','barang_dibeli','siap_kirim','dikirim','selesai','dibatalkan','komplain') NOT NULL DEFAULT 'menunggu_bayar',
  batas_bayar DATETIME NULL,
  nama_penerima VARCHAR(100) NULL,
  hp_penerima VARCHAR(20) NULL,
  alamat TEXT NULL,
  catatan TEXT NULL,
  belanja_final TINYINT(1) NOT NULL DEFAULT 0,
  foto_bukti VARCHAR(255) NULL,
  foto_status ENUM('belum','menunggu','valid','ditolak') NOT NULL DEFAULT 'belum',
  dibayar DECIMAL(14,2) NOT NULL DEFAULT 0,       -- total pembayaran valid yang masuk
  refund DECIMAL(14,2) NOT NULL DEFAULT 0,        -- total dikembalikan ke pembeli
  kompensasi DECIMAL(14,2) NOT NULL DEFAULT 0,    -- DP hangus untuk jastiper
  tahap1 DECIMAL(14,2) NOT NULL DEFAULT 0,
  tahap2 DECIMAL(14,2) NOT NULL DEFAULT 0,
  biaya_layanan DECIMAL(14,2) NOT NULL DEFAULT 0,
  kurir VARCHAR(50) NULL,
  resi VARCHAR(60) NULL,
  dikirim_at DATETIME NULL,
  selesai_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (pembeli_id) REFERENCES users(id),
  FOREIGN KEY (trip_id) REFERENCES trips(id),
  FOREIGN KEY (jastiper_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- [Anggota 3] barang di dalam order. nama dan harga disalin supaya tidak berubah kalau barang diedit
-- Dipisah dari tabel orders karena satu order bisa berisi banyak barang. qty = jumlah dipesan, qty_dibeli = jumlah yang berhasil dibeli.
CREATE TABLE order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  barang_id INT NOT NULL,
  nama VARCHAR(150) NOT NULL,
  harga DECIMAL(12,2) NOT NULL,
  qty INT NOT NULL,
  qty_dibeli INT NOT NULL DEFAULT 0,
  catatan VARCHAR(200) NULL,            -- catatan pembeli per barang (warna/ukuran/varian)
  status ENUM('menunggu','dibeli','sebagian','gagal') NOT NULL DEFAULT 'menunggu',
  FOREIGN KEY (order_id) REFERENCES orders(id),
  FOREIGN KEY (barang_id) REFERENCES barang(id)
) ENGINE=InnoDB;

-- [Anggota 3] satu order bisa punya beberapa pembayaran: DP, pelunasan, atau yang ditolak
CREATE TABLE payments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  jenis ENUM('dp','lunas','pelunasan') NOT NULL,
  nominal DECIMAL(14,2) NOT NULL,
  bank_pengirim VARCHAR(50) NULL,
  nama_pengirim VARCHAR(100) NULL,
  no_referensi VARCHAR(60) NULL,
  bukti VARCHAR(255) NULL,
  status ENUM('menunggu','valid','ditolak','batal') NOT NULL DEFAULT 'menunggu',
  catatan VARCHAR(255) NULL,
  verified_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB;

-- [Anggota 4] riwayat status untuk Lacak Order
-- Satu baris per perubahan status, tidak pernah ditimpa, jadi seluruh perjalanan order bisa dilihat dari awal.
CREATE TABLE order_status_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  status VARCHAR(30) NOT NULL,
  keterangan VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- PEMBELIAN (struk) — diupload per pembelian, bukan per order
-- ---------------------------------------------------------
-- [Anggota 2] satu baris = satu struk belanja
-- Struk dicatat per belanja, bukan per order, karena satu struk toko biasanya berisi titipan banyak pembeli.
CREATE TABLE pembelian (
  id INT AUTO_INCREMENT PRIMARY KEY,
  trip_id INT NOT NULL,
  jastiper_id INT NOT NULL,
  nama_toko VARCHAR(100) NULL,
  foto_struk VARCHAR(255) NULL,
  total_struk DECIMAL(14,2) NOT NULL,
  status ENUM('menunggu','valid','ditolak') NOT NULL DEFAULT 'menunggu',
  catatan VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (trip_id) REFERENCES trips(id),
  FOREIGN KEY (jastiper_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- [Anggota 2] rincian barang di dalam struk
CREATE TABLE pembelian_detail (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pembelian_id INT NOT NULL,
  barang_id INT NOT NULL,
  qty INT NOT NULL,
  harga DECIMAL(12,2) NOT NULL,
  FOREIGN KEY (pembelian_id) REFERENCES pembelian(id) ON DELETE CASCADE,
  FOREIGN KEY (barang_id) REFERENCES barang(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- SALDO (read only, dibuat otomatis oleh sistem)
-- ---------------------------------------------------------
-- [Anggota 4] catatan uang masuk dan keluar, seperti buku tabungan
CREATE TABLE mutasi_saldo (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  order_id INT NULL,
  jenis ENUM('cair_tahap1','cair_tahap2','kompensasi','refund','penarikan','penarikan_batal') NOT NULL,
  nominal DECIMAL(14,2) NOT NULL,
  keterangan VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- [Anggota 4] pengajuan tarik saldo oleh jastiper
CREATE TABLE penarikan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  jastiper_id INT NOT NULL,
  nominal DECIMAL(14,2) NOT NULL,
  status ENUM('diajukan','diproses','selesai','ditolak','dibatalkan') NOT NULL DEFAULT 'diajukan',
  bukti VARCHAR(255) NULL,
  catatan VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (jastiper_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------
-- LAPORAN & KOMPLAIN, ULASAN
-- ---------------------------------------------------------
-- [Anggota 4] jenis "laporan" = pelanggaran, "komplain" = masalah satu order
CREATE TABLE laporan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pelapor_id INT NOT NULL,
  terlapor_id INT NOT NULL,
  order_id INT NULL,
  jenis ENUM('laporan','komplain') NOT NULL DEFAULT 'laporan',
  judul VARCHAR(150) NOT NULL,
  isi TEXT NOT NULL,
  status ENUM('menunggu','valid','tidak_valid','ditarik') NOT NULL DEFAULT 'menunggu',
  keputusan ENUM('refund','cair') NULL,
  catatan_admin TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (pelapor_id) REFERENCES users(id),
  FOREIGN KEY (terlapor_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- [Anggota 1] satu order hanya bisa diulas satu kali
CREATE TABLE ulasan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL UNIQUE,
  pembeli_id INT NOT NULL,
  jastiper_id INT NOT NULL,
  rating TINYINT NOT NULL,
  komentar TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id),
  FOREIGN KEY (pembeli_id) REFERENCES users(id),
  FOREIGN KEY (jastiper_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- =========================================================
-- DATA DEMO
-- =========================================================
SET @pw = '$2y$10$/yZTdWzu7lxZlURzN/z/J.O.bsdcU9VMohUJhi1ANvNSW5YpOfKVW'; -- password123

INSERT INTO users (id, nama, email, no_hp, password, role, status, bank, nama_rekening, no_rekening, sosmed, kota, bio, saldo, created_at) VALUES
(1, 'Admin JastipIn', 'admin@jastipin.id', '081200000000', @pw, 'admin', 'aktif', NULL, NULL, NULL, NULL, 'Surabaya', NULL, 0, '2025-01-01 08:00:00'),
(2, 'Rina Kusuma', 'rina@jastipin.id', '081211110001', @pw, 'jastiper', 'aktif', 'BCA', 'Rina Kusuma', '1234567890', 'instagram.com/rinajastip', 'Jakarta', 'Jastiper Jepang & Korea sejak 2019. Rutin trip tiap bulan, packing aman, update real-time!', 385000, '2025-03-01 09:00:00'),
(3, 'Kevin Tan', 'kevin@jastipin.id', '081211110002', @pw, 'jastiper', 'aktif', 'Mandiri', 'Kevin Tan', '9876543210', 'tiktok.com/@kevinjastip', 'Surabaya', 'Spesialis jastip Bangkok. Sering live TikTok dari Chatuchak!', 0, '2026-08-10 10:00:00'),
(4, 'Dimas Pratama', 'dimas@jastipin.id', '081211110003', @pw, 'jastiper', 'menunggu', 'BNI', 'Dimas Pratama', '5556667778', 'instagram.com/dimasjastip', 'Bandung', 'Mau buka jastip Singapura.', 0, NOW()),
(5, 'Budi Santoso', 'budi@jastipin.id', '081322220001', @pw, 'pembeli', 'aktif', NULL, NULL, NULL, NULL, 'Surabaya', NULL, 0, '2025-04-01 12:00:00'),
(6, 'Sari Dewi', 'sari@jastipin.id', '081322220002', @pw, 'pembeli', 'aktif', NULL, NULL, NULL, NULL, 'Jakarta', NULL, 0, '2025-05-01 12:00:00');

-- Trip aktif
INSERT INTO trips (id, jastiper_id, judul, tujuan, deskripsi, cover, tgl_buka, tgl_tutup, tgl_berangkat, kuota, status, created_at) VALUES
(1, 2, 'Tokyo Snack & Beauty Haul', 'Jepang', 'Jastip snack & skincare Jepang langsung dari Don Quijote, Matsumoto Kiyoshi, dan Tokyo Station. Harga fix, sudah termasuk fee jastip.', 'trip/tokyo.jpg', DATE_SUB(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 21 DAY), DATE_ADD(CURDATE(), INTERVAL 24 DAY), 60, 'open', NOW()),
(2, 2, 'Seoul K-Pop Album Run', 'Korea Selatan', 'Album, photocard, dan merchandise resmi dari Myeongdong & Hongdae. Barang ready stock langsung lunas.', 'trip/seoul.jpg', DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 18 DAY), DATE_ADD(CURDATE(), INTERVAL 21 DAY), 40, 'open', NOW()),
(3, 3, 'Bangkok Street Finds', 'Thailand', 'Lagi di Bangkok! Pantau live TikTok untuk barang Live Jastip dari Chatuchak & Platinum Mall.', 'trip/bangkok.jpg', DATE_SUB(CURDATE(), INTERVAL 10 DAY), DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_SUB(CURDATE(), INTERVAL 1 DAY), 30, 'berangkat', NOW());

-- Trip lama Rina yang sudah selesai (rekam jejak)
INSERT INTO trips (id, jastiper_id, judul, tujuan, deskripsi, cover, tgl_buka, tgl_tutup, tgl_berangkat, kuota, status, created_at) VALUES
(4, 2, 'Singapore Haul Mei', 'Singapura', 'Trip selesai.', 'trip/singapura.jpg', '2025-05-01', '2025-05-10', '2025-05-15', 30, 'selesai', '2025-05-01 08:00:00'),
(5, 2, 'Osaka Spring Trip', 'Jepang', 'Trip selesai.', 'trip/osaka.jpg', '2025-06-01', '2025-06-10', '2025-06-15', 30, 'selesai', '2025-06-01 08:00:00'),
(6, 2, 'Seoul Summer Merch', 'Korea Selatan', 'Trip selesai.', 'trip/seoul.jpg', '2025-07-01', '2025-07-10', '2025-07-15', 30, 'selesai', '2025-07-01 08:00:00'),
(7, 2, 'Kuala Lumpur Mini Trip', 'Malaysia', 'Trip selesai.', 'trip/kualalumpur.jpg', '2025-08-01', '2025-08-10', '2025-08-15', 30, 'selesai', '2025-08-01 08:00:00'),
(8, 2, 'Hong Kong Snack Haul', 'Hong Kong', 'Trip selesai.', 'trip/hongkong.jpg', '2025-09-01', '2025-09-10', '2025-09-15', 30, 'selesai', '2025-09-01 08:00:00');

INSERT INTO zona_ongkir (trip_id, nama_zona, tarif) VALUES
(1,'Jabodetabek',15000),(1,'Pulau Jawa',20000),(1,'Luar Jawa',35000),(1,'Ambil Sendiri',0),
(2,'Jabodetabek',15000),(2,'Pulau Jawa',20000),(2,'Luar Jawa',35000),(2,'Ambil Sendiri',0),
(3,'Jabodetabek',15000),(3,'Pulau Jawa',20000),(3,'Luar Jawa',35000),(3,'Ambil Sendiri',0),
(4,'Pulau Jawa',20000),(5,'Pulau Jawa',20000),(6,'Pulau Jawa',20000),(7,'Pulau Jawa',20000),(8,'Pulau Jawa',20000);

INSERT INTO barang (id, trip_id, nama, deskripsi, foto, harga, batas_per_pembeli, skema, is_temuan, stok) VALUES
(1, 1, 'Kit Kat Matcha', 'Kit Kat Uji Matcha edisi Jepang, isi 3 bar.', 'barang/kitkat-matcha.jpg', 60000, 5, 'dp', 0, NULL),
(2, 1, 'Sunscreen Anessa Perfect UV', 'Shiseido Anessa Perfect UV Sunscreen Milk SPF50+ PA++++, 60 ml.', 'barang/anessa-perfect-uv.jpg', 150000, 3, 'dp', 0, NULL),
(3, 1, 'Tokyo Banana Original', 'Bolu pisang isi krim khas Tokyo, box isi 8.', 'barang/tokyo-banana.jpg', 120000, 4, 'dp', 0, NULL),
(4, 1, 'Shiroi Koibito Chocolat Blanc', 'Biskuit langue de chat isi cokelat putih khas Hokkaido.', 'barang/shiroi-koibito-pack.jpg', 110000, 3, 'dp', 0, NULL),
(5, 1, 'Shiseido The Collagen Drink', 'Minuman kolagen Shiseido, paket 3 botol 50 ml.', 'barang/shiseido-collagen.jpg', 140000, 3, 'dp', 0, NULL),
(6, 1, 'Royce Nama Chocolate', 'Cokelat Royce Nama varian original, dikirim dengan ice pack.', 'barang/royce-nama-chocolate.jpg', 185000, 2, 'dp', 0, NULL),
(7, 2, 'Album 2NE1 + Goodies', 'Album resmi 2NE1 lengkap dengan kartu dan goodies bawaan.', 'barang/album-2ne1.jpg', 320000, 2, 'dp', 0, NULL),
(8, 2, 'Official Lightstick K-Pop', 'Lightstick resmi, bisa request grup sesuai stok di toko.', 'barang/lightstick-kpop.jpg', 850000, 1, 'dp', 0, NULL),
(9, 2, 'Photocard Set Taeyeon', 'Set photocard resmi Taeyeon edisi The Magic of Christmas Time.', 'barang/photocard-taeyeon.jpg', 150000, 3, 'dp', 0, NULL),
(10, 2, 'Boneka Hanbok (Ready)', 'Boneka mini berpakaian hanbok, ready stock di tangan jastiper.', 'barang/boneka-hanbok.jpg', 60000, 4, 'lunas', 0, NULL),
(11, 3, 'Thai Tea Mix ChaTraMue', 'Bubuk Thai tea ChaTraMue original 400 g.', 'barang/chatramue-thai-tea.jpg', 85000, 5, 'dp', 0, NULL),
(12, 3, 'Bantal Segitiga Thailand', 'Live Jastip: bantal segitiga motif khas Thailand dari Chatuchak.', 'barang/bantal-segitiga.jpg', 175000, 2, 'lunas', 1, 5),
(13, 3, 'Dried Mango Premium', 'Live Jastip: mangga kering 500 g dari Chatuchak.', 'barang/dried-mango.jpg', 70000, 4, 'lunas', 1, 10),
(14, 4, 'Ya Kun Kaya Jam', NULL, 'barang/yakun-kaya.jpg', 100000, 2, 'dp', 0, NULL),
(15, 5, 'Shiroi Koibito', NULL, 'barang/shiroi-koibito.jpg', 100000, 2, 'dp', 0, NULL),
(16, 6, 'Boneka Hanbok Pengantin', NULL, 'barang/boneka-hanbok-pengantin.jpg', 100000, 2, 'dp', 0, NULL),
(17, 7, 'TWG Tea Grand Jasmine', NULL, 'barang/twg-grand-jasmine.jpg', 100000, 2, 'dp', 0, NULL),
(18, 8, 'Egg Roll Hong Kong (Kaleng)', NULL, 'barang/egg-roll-hk.jpg', 100000, 2, 'dp', 0, NULL);

-- Order demo 1 (sesuai contoh perhitungan di proposal): menunggu verifikasi pembayaran DP
INSERT INTO orders (id, kode, pembeli_id, trip_id, jastiper_id, zona_id, nama_zona, ongkir, subtotal, total, dp, pelunasan, skema, pilihan_bayar, is_temuan, status, batas_bayar, nama_penerima, hp_penerima, alamat, created_at) VALUES
(1, 'JST-DEMO-0001', 5, 1, 2, 2, 'Pulau Jawa', 20000, 270000, 290000, 135000, 155000, 'dp', 'dp', 0, 'menunggu_bayar', DATE_ADD(NOW(), INTERVAL 20 HOUR), 'Budi Santoso', '081322220001', 'Jl. Siwalankerto 121, Surabaya', DATE_SUB(NOW(), INTERVAL 4 HOUR));
INSERT INTO order_items (order_id, barang_id, nama, harga, qty) VALUES
(1, 1, 'Kit Kat Matcha', 60000, 2), (1, 2, 'Sunscreen Anessa Perfect UV', 150000, 1);
INSERT INTO payments (order_id, jenis, nominal, bank_pengirim, nama_pengirim, no_referensi, status, created_at) VALUES
(1, 'dp', 135000, 'BCA', 'Budi Santoso', 'TRX88120034', 'menunggu', DATE_SUB(NOW(), INTERVAL 3 HOUR));
INSERT INTO order_status_log (order_id, status, keterangan, created_at) VALUES
(1, 'menunggu_bayar', 'Order dibuat, menunggu pembayaran DP', DATE_SUB(NOW(), INTERVAL 4 HOUR)),
(1, 'menunggu_bayar', 'Pembeli mengirim bukti pembayaran DP', DATE_SUB(NOW(), INTERVAL 3 HOUR));

-- Order demo 2: sudah lunas & dana ditahan di trip Bangkok (siap untuk upload struk)
INSERT INTO orders (id, kode, pembeli_id, trip_id, jastiper_id, zona_id, nama_zona, ongkir, subtotal, total, dp, pelunasan, skema, pilihan_bayar, is_temuan, status, batas_bayar, nama_penerima, hp_penerima, alamat, dibayar, created_at) VALUES
(2, 'JST-DEMO-0002', 6, 3, 3, 9, 'Jabodetabek', 15000, 170000, 185000, 85000, 0, 'dp', 'lunas', 0, 'dana_ditahan', NULL, 'Sari Dewi', '081322220002', 'Jl. Kemang Raya 8, Jakarta Selatan', 185000, DATE_SUB(NOW(), INTERVAL 5 DAY));
INSERT INTO order_items (order_id, barang_id, nama, harga, qty) VALUES (2, 11, 'Thai Tea Mix ChaTraMue', 85000, 2);
INSERT INTO payments (order_id, jenis, nominal, bank_pengirim, nama_pengirim, no_referensi, status, verified_at, created_at) VALUES
(2, 'lunas', 185000, 'Mandiri', 'Sari Dewi', 'TRX77001122', 'valid', DATE_SUB(NOW(), INTERVAL 5 DAY), DATE_SUB(NOW(), INTERVAL 5 DAY));
INSERT INTO order_status_log (order_id, status, keterangan, created_at) VALUES
(2, 'menunggu_bayar', 'Order dibuat', DATE_SUB(NOW(), INTERVAL 5 DAY)),
(2, 'dana_ditahan', 'Pembayaran lunas diverifikasi admin. Dana ditahan platform.', DATE_SUB(NOW(), INTERVAL 5 DAY));

-- Order selesai (rekam jejak Rina): subtotal 100.000 + ongkir 20.000, lunas
-- tahap1 = 50.000 ; biaya = 3% x 100.000 = 3.000 ; tahap2 = 120.000 - 50.000 - 3.000 = 67.000
INSERT INTO orders (id, kode, pembeli_id, trip_id, jastiper_id, zona_id, nama_zona, ongkir, subtotal, total, dp, pelunasan, skema, pilihan_bayar, status, nama_penerima, hp_penerima, alamat, belanja_final, foto_status, dibayar, tahap1, tahap2, biaya_layanan, kurir, resi, dikirim_at, selesai_at, created_at) VALUES
(3, 'JST-HIST-0003', 5, 4, 2, 13, 'Pulau Jawa', 20000, 100000, 120000, 50000, 0, 'dp', 'lunas', 'selesai', 'Budi Santoso', '081322220001', 'Surabaya', 1, 'valid', 120000, 50000, 67000, 3000, 'JNE', 'JNE1100223344', '2025-05-20 10:00:00', '2025-05-22 10:00:00', '2025-05-03 10:00:00'),
(4, 'JST-HIST-0004', 6, 5, 2, 14, 'Pulau Jawa', 20000, 100000, 120000, 50000, 0, 'dp', 'lunas', 'selesai', 'Sari Dewi', '081322220002', 'Jakarta', 1, 'valid', 120000, 50000, 67000, 3000, 'J&T', 'JT55667788', '2025-06-20 10:00:00', '2025-06-22 10:00:00', '2025-06-03 10:00:00'),
(5, 'JST-HIST-0005', 5, 6, 2, 15, 'Pulau Jawa', 20000, 100000, 120000, 50000, 0, 'dp', 'lunas', 'selesai', 'Budi Santoso', '081322220001', 'Surabaya', 1, 'valid', 120000, 50000, 67000, 3000, 'SiCepat', 'SC0099887766', '2025-07-20 10:00:00', '2025-07-22 10:00:00', '2025-07-03 10:00:00'),
(6, 'JST-HIST-0006', 6, 7, 2, 16, 'Pulau Jawa', 20000, 100000, 120000, 50000, 0, 'dp', 'lunas', 'selesai', 'Sari Dewi', '081322220002', 'Jakarta', 1, 'valid', 120000, 50000, 67000, 3000, 'JNE', 'JNE9988776655', '2025-08-20 10:00:00', '2025-08-22 10:00:00', '2025-08-03 10:00:00'),
(7, 'JST-HIST-0007', 5, 8, 2, 17, 'Pulau Jawa', 20000, 100000, 120000, 50000, 0, 'dp', 'lunas', 'selesai', 'Budi Santoso', '081322220001', 'Surabaya', 1, 'valid', 120000, 50000, 67000, 3000, 'AnterAja', 'AA1234509876', '2025-09-20 10:00:00', '2025-09-22 10:00:00', '2025-09-03 10:00:00');

INSERT INTO order_items (order_id, barang_id, nama, harga, qty, qty_dibeli, status) VALUES
(3, 14, 'Ya Kun Kaya Jam', 100000, 1, 1, 'dibeli'),
(4, 15, 'Shiroi Koibito', 100000, 1, 1, 'dibeli'),
(5, 16, 'Boneka Hanbok Pengantin', 100000, 1, 1, 'dibeli'),
(6, 17, 'TWG Tea Grand Jasmine', 100000, 1, 1, 'dibeli'),
(7, 18, 'Egg Roll Hong Kong (Kaleng)', 100000, 1, 1, 'dibeli');

INSERT INTO order_status_log (order_id, status, keterangan, created_at) VALUES
(3,'selesai','Pesanan diterima pembeli','2025-05-22 10:00:00'),
(4,'selesai','Pesanan diterima pembeli','2025-06-22 10:00:00'),
(5,'selesai','Pesanan diterima pembeli','2025-07-22 10:00:00'),
(6,'selesai','Pesanan diterima pembeli','2025-08-22 10:00:00'),
(7,'selesai','Pesanan diterima pembeli','2025-09-22 10:00:00');

INSERT INTO ulasan (order_id, pembeli_id, jastiper_id, rating, komentar, created_at) VALUES
(3, 5, 2, 5, 'Barang original, packing rapi banget. Update-nya juga cepat!', '2025-05-23 09:00:00'),
(4, 6, 2, 5, 'Amanah, harga sesuai sejak awal. Recommended!', '2025-06-23 09:00:00'),
(5, 5, 2, 4, 'Album aman sampai, cuma pengiriman agak lama.', '2025-07-23 09:00:00'),
(6, 6, 2, 5, 'Sudah langganan, selalu memuaskan.', '2025-08-23 09:00:00'),
(7, 5, 2, 5, 'Fotonya jelas, ada label kode order. Mantap!', '2025-09-23 09:00:00');

INSERT INTO mutasi_saldo (user_id, order_id, jenis, nominal, keterangan, created_at) VALUES
(2,3,'cair_tahap1',50000,'Pencairan tahap 1 JST-HIST-0003','2025-05-18 10:00:00'),
(2,3,'cair_tahap2',67000,'Pencairan tahap 2 JST-HIST-0003','2025-05-22 10:00:00'),
(2,4,'cair_tahap1',50000,'Pencairan tahap 1 JST-HIST-0004','2025-06-18 10:00:00'),
(2,4,'cair_tahap2',67000,'Pencairan tahap 2 JST-HIST-0004','2025-06-22 10:00:00'),
(2,5,'cair_tahap1',50000,'Pencairan tahap 1 JST-HIST-0005','2025-07-18 10:00:00'),
(2,5,'cair_tahap2',67000,'Pencairan tahap 2 JST-HIST-0005','2025-07-22 10:00:00'),
(2,6,'cair_tahap1',50000,'Pencairan tahap 1 JST-HIST-0006','2025-08-18 10:00:00'),
(2,6,'cair_tahap2',67000,'Pencairan tahap 2 JST-HIST-0006','2025-08-22 10:00:00'),
(2,7,'cair_tahap1',50000,'Pencairan tahap 1 JST-HIST-0007','2025-09-18 10:00:00'),
(2,7,'cair_tahap2',67000,'Pencairan tahap 2 JST-HIST-0007','2025-09-22 10:00:00'),
(2,NULL,'penarikan',-200000,'Penarikan saldo #1','2025-10-01 10:00:00');

INSERT INTO penarikan (jastiper_id, nominal, status, catatan, created_at) VALUES
(2, 200000, 'selesai', 'Ditransfer ke BCA 1234567890', '2025-10-01 10:00:00');

-- ---------------------------------------------------------
-- Trip open PO tambahan (supaya setiap negara punya trip aktif)
-- Tanggal relatif terhadap hari import, jadi selalu masih open.
-- ---------------------------------------------------------

-- Jepang: Osaka (Rina)
INSERT INTO trips (jastiper_id, judul, tujuan, deskripsi, cover, tgl_buka, tgl_tutup, tgl_berangkat, kuota, status, created_at) VALUES
(2, 'Osaka Dotonbori Snack Haul', 'Jepang', 'Snack & oleh-oleh khas Osaka langsung dari Dotonbori dan Kuromon Market. Harga fix, sudah termasuk fee jastip.', 'trip/osaka.jpg', DATE_SUB(CURDATE(), INTERVAL 2 DAY), DATE_ADD(CURDATE(), INTERVAL 20 DAY), DATE_ADD(CURDATE(), INTERVAL 24 DAY), 50, 'open', NOW());
SET @t := LAST_INSERT_ID();
INSERT INTO zona_ongkir (trip_id, nama_zona, tarif) VALUES (@t,'Jabodetabek',15000),(@t,'Pulau Jawa',20000),(@t,'Luar Jawa',35000),(@t,'Ambil Sendiri',0);
INSERT INTO barang (trip_id, nama, deskripsi, foto, harga, batas_per_pembeli, skema, is_temuan, stok) VALUES
(@t, 'Paket Snack Jepang Mix', 'Isi ±25 snack: Pocky Matcha, Kit Kat, Bourbon, Taiyaki choco, dan lainnya.', 'hero/snack-jepang.webp', 285000, 3, 'dp', 0, NULL),
(@t, 'Shiroi Koibito (Isi 12)', 'Biskuit langue de chat isi cokelat putih khas Hokkaido.', 'barang/shiroi-koibito.jpg', 165000, 4, 'dp', 0, NULL),
(@t, 'Boneka Sanrio Blind Box', 'Boneka gantungan karakter Sanrio, karakter random per box.', 'hero/boneka-sanrio.webp', 175000, 4, 'dp', 0, NULL);

-- Korea Selatan: beauty & stationery (Rina)
INSERT INTO trips (jastiper_id, judul, tujuan, deskripsi, cover, tgl_buka, tgl_tutup, tgl_berangkat, kuota, status, created_at) VALUES
(2, 'Seoul Beauty & Stationery', 'Korea Selatan', 'Skincare Olive Young, alat tulis lucu dari Artbox, dan fashion Hongdae.', 'trip/seoul.jpg', DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 16 DAY), DATE_ADD(CURDATE(), INTERVAL 20 DAY), 45, 'open', NOW());
SET @t := LAST_INSERT_ID();
INSERT INTO zona_ongkir (trip_id, nama_zona, tarif) VALUES (@t,'Jabodetabek',15000),(@t,'Pulau Jawa',20000),(@t,'Luar Jawa',35000),(@t,'Ambil Sendiri',0);
INSERT INTO barang (trip_id, nama, deskripsi, foto, harga, batas_per_pembeli, skema, is_temuan, stok) VALUES
(@t, 'Paket Skincare Korea', 'Torriden Dive-In, SKIN1004 Centella, dan innisfree. Bisa request isi paket.', 'hero/skincare-korea.webp', 480000, 2, 'dp', 0, NULL),
(@t, 'Paket Alat Tulis Korea', 'Masking tape, sticker, pulpen, dan notebook dari Artbox.', 'hero/alat-tulis-korea.webp', 135000, 4, 'dp', 0, NULL),
(@t, 'Lightstick BLACKPINK + Photocard', 'Official lightstick limited edition lengkap dengan set photocard.', 'hero/lightstick-kpop.webp', 950000, 1, 'dp', 0, NULL),
(@t, 'Dress Denim Pita Hongdae', 'Dress dan atasan denim motif pita, ready stock di tangan jastiper.', 'hero/fashion-korea.webp', 285000, 3, 'lunas', 0, NULL);

-- Singapura (Rina)
INSERT INTO trips (jastiper_id, judul, tujuan, deskripsi, cover, tgl_buka, tgl_tutup, tgl_berangkat, kuota, status, created_at) VALUES
(2, 'Singapore Marina Bay Haul', 'Singapura', 'Teh TWG, kaya Ya Kun, dan oleh-oleh khas Singapura.', 'trip/singapura.jpg', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 14 DAY), DATE_ADD(CURDATE(), INTERVAL 17 DAY), 30, 'open', NOW());
SET @t := LAST_INSERT_ID();
INSERT INTO zona_ongkir (trip_id, nama_zona, tarif) VALUES (@t,'Jabodetabek',15000),(@t,'Pulau Jawa',20000),(@t,'Luar Jawa',35000),(@t,'Ambil Sendiri',0);
INSERT INTO barang (trip_id, nama, deskripsi, foto, harga, batas_per_pembeli, skema, is_temuan, stok) VALUES
(@t, 'TWG Tea Grand Jasmine', 'Teh melati premium TWG, isi 15 tea bag.', 'barang/twg-grand-jasmine.jpg', 210000, 3, 'dp', 0, NULL),
(@t, 'Ya Kun Kaya Jam', 'Selai kaya original Ya Kun, 280 g.', 'barang/yakun-kaya.jpg', 95000, 5, 'dp', 0, NULL);

-- Hong Kong (Kevin)
INSERT INTO trips (jastiper_id, judul, tujuan, deskripsi, cover, tgl_buka, tgl_tutup, tgl_berangkat, kuota, status, created_at) VALUES
(3, 'Hong Kong Snack Run', 'Hong Kong', 'Egg roll legendaris dan camilan khas Hong Kong.', 'trip/hongkong.jpg', DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 12 DAY), DATE_ADD(CURDATE(), INTERVAL 15 DAY), 30, 'open', NOW());
SET @t := LAST_INSERT_ID();
INSERT INTO zona_ongkir (trip_id, nama_zona, tarif) VALUES (@t,'Jabodetabek',15000),(@t,'Pulau Jawa',20000),(@t,'Luar Jawa',35000),(@t,'Ambil Sendiri',0);
INSERT INTO barang (trip_id, nama, deskripsi, foto, harga, batas_per_pembeli, skema, is_temuan, stok) VALUES
(@t, 'Egg Roll Hong Kong (Kaleng)', 'Egg roll renyah dalam kaleng, cocok untuk oleh-oleh.', 'barang/egg-roll-hk.jpg', 155000, 4, 'dp', 0, NULL);

-- Malaysia (Kevin)
INSERT INTO trips (jastiper_id, judul, tujuan, deskripsi, cover, tgl_buka, tgl_tutup, tgl_berangkat, kuota, status, created_at) VALUES
(3, 'Kuala Lumpur Weekend Haul', 'Malaysia', 'Belanja akhir pekan di KLCC dan Bukit Bintang.', 'trip/kualalumpur.jpg', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 10 DAY), DATE_ADD(CURDATE(), INTERVAL 13 DAY), 25, 'open', NOW());
SET @t := LAST_INSERT_ID();
INSERT INTO zona_ongkir (trip_id, nama_zona, tarif) VALUES (@t,'Jabodetabek',15000),(@t,'Pulau Jawa',20000),(@t,'Luar Jawa',35000),(@t,'Ambil Sendiri',0);
INSERT INTO barang (trip_id, nama, deskripsi, foto, harga, batas_per_pembeli, skema, is_temuan, stok) VALUES
(@t, 'Kaya Jam Original', 'Selai kaya kelapa khas Malaysia & Singapura.', 'barang/yakun-kaya.jpg', 90000, 5, 'dp', 0, NULL),
(@t, 'Teh Melati Premium', 'Teh melati kemasan premium dari KLCC.', 'barang/twg-grand-jasmine.jpg', 205000, 3, 'dp', 0, NULL);

-- Thailand: mall haul (Kevin)
INSERT INTO trips (jastiper_id, judul, tujuan, deskripsi, cover, tgl_buka, tgl_tutup, tgl_berangkat, kuota, status, created_at) VALUES
(3, 'Bangkok Mall & Duty Free Haul', 'Thailand', 'Belanja di King Power, Terminal 21, dan ICONSIAM: fashion, snack, dan boneka.', 'trip/bangkok.jpg', DATE_SUB(CURDATE(), INTERVAL 1 DAY), DATE_ADD(CURDATE(), INTERVAL 18 DAY), DATE_ADD(CURDATE(), INTERVAL 22 DAY), 40, 'open', NOW());
SET @t := LAST_INSERT_ID();
INSERT INTO zona_ongkir (trip_id, nama_zona, tarif) VALUES (@t,'Jabodetabek',15000),(@t,'Pulau Jawa',20000),(@t,'Luar Jawa',35000),(@t,'Ambil Sendiri',0);
INSERT INTO barang (trip_id, nama, deskripsi, foto, harga, batas_per_pembeli, skema, is_temuan, stok) VALUES
(@t, 'Kaos & Fashion Bangkok', 'Kaos Bangkok, kemeja, dan atasan dari Terminal 21 & King Power. Request ukuran di catatan.', 'hero/fashion-bangkok.webp', 225000, 3, 'dp', 0, NULL),
(@t, 'Thai Tea Mix ChaTraMue', 'Bubuk Thai tea ChaTraMue original 400 g.', 'barang/chatramue-thai-tea.jpg', 85000, 5, 'dp', 0, NULL),
(@t, 'Dried Mango Premium', 'Mangga kering 500 g.', 'barang/dried-mango.jpg', 70000, 5, 'dp', 0, NULL);

-- ---------------------------------------------------------
-- BUKU ALAMAT pembeli (dipilih saat checkout)
-- ---------------------------------------------------------
-- [Anggota 3] satu user bisa punya banyak alamat, is_utama = 1 menandai alamat yang otomatis terpilih saat checkout.
CREATE TABLE IF NOT EXISTS alamat (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  label VARCHAR(40) NOT NULL DEFAULT 'Rumah',
  nama_penerima VARCHAR(100) NOT NULL,
  hp_penerima VARCHAR(20) NOT NULL,
  alamat TEXT NOT NULL,
  is_utama TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT INTO alamat (user_id, label, nama_penerima, hp_penerima, alamat, is_utama) VALUES
(5, 'Rumah', 'Budi Santoso', '081322220001', 'Jl. Siwalankerto 121, Wonocolo, Surabaya, Jawa Timur 60236', 1),
(5, 'Kos', 'Budi Santoso', '081322220001', 'Jl. Raya Kertajaya Indah 45 Blok C-7, Sukolilo, Surabaya 60116', 0),
(6, 'Rumah', 'Sari Dewi', '081322220002', 'Jl. Kemang Raya 8, Mampang Prapatan, Jakarta Selatan 12730', 1);

-- ---------------------------------------------------------
-- KERANJANG pembeli (tetap tersimpan walau logout)
-- ---------------------------------------------------------
-- [Anggota 3] PRIMARY KEY gabungan (user_id, barang_id) = satu barang hanya punya satu baris per user, yang berubah jumlahnya.
CREATE TABLE IF NOT EXISTS keranjang (
  user_id INT NOT NULL,
  barang_id INT NOT NULL,
  qty INT NOT NULL DEFAULT 1,
  catatan VARCHAR(200) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, barang_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (barang_id) REFERENCES barang(id) ON DELETE CASCADE
) ENGINE=InnoDB;
