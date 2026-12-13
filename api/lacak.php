<?php
// BAGIAN: Anggota 4
// ALUR: terima kode → cari order → samarkan nama pembeli → balas JSON berisi riwayat status
// PENJELASAN:
// File ini mencari pesanan berdasarkan kode, lalu membalas data dan riwayat statusnya dalam bentuk JSON.
// Karena bisa dibuka tanpa login, datanya dibatasi: nama pembeli disamarkan, sedangkan alamat, nomor HP, dan id order tidak dikirim.
// Contoh nama: Budi Santoso menjadi Bu*********o.
// =========================================================
// api/lacak.php — data Lacak Order berdasarkan kode (GET, JSON)
// Contoh: api/lacak.php?kode=JST-DEMO-0001
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';

// huruf kecil tetap diterima karena diubah jadi huruf besar
$kode = strtoupper(trim($_GET['kode'] ?? ''));
if ($kode === '') {
    json_out(400, 'Kode order wajib diisi.');
}

// JOIN tabel order dengan trip, jastiper, dan pembeli
$o = db_one($conn, "SELECT o.id, o.kode, o.status, o.skema, o.pilihan_bayar, o.is_temuan, o.total, o.kurir, o.resi, o.created_at,
        o.nama_zona, t.judul AS trip, t.tujuan, u.nama AS jastiper, u.id AS jastiper_id, p.nama AS pembeli
    FROM orders o JOIN trips t ON t.id = o.trip_id JOIN users u ON u.id = o.jastiper_id JOIN users p ON p.id = o.pembeli_id
    WHERE o.kode = ?", 's', [$kode]);

if (!$o) {
    json_out(404, 'Order dengan kode ' . $kode . ' tidak ditemukan.');
}

// samarkan nama pembeli untuk halaman publik
// halaman ini publik, jadi sebagian huruf nama pembeli diganti tanda bintang
$nama = $o['pembeli'];
$o['pembeli'] = mb_substr($nama, 0, 2) . str_repeat('*', max(1, mb_strlen($nama) - 3)) . mb_substr($nama, -1);
[$o['label_status']] = info_status($o['status']);
// id asli tidak dikirim ke publik
unset($o['id']);

$id = (int) db_val($conn, "SELECT id FROM orders WHERE kode = ?", 's', [$kode]);
$o['items'] = db_all($conn, "SELECT nama, qty, qty_dibeli, status FROM order_items WHERE order_id = ?", 'i', [$id]);
// tabel order_status_log diisi setiap kali status order berubah
$o['riwayat'] = db_all($conn, "SELECT status, keterangan, created_at FROM order_status_log WHERE order_id = ? ORDER BY created_at DESC, id DESC", 'i', [$id]);
foreach ($o['riwayat'] as &$r) {
    [$r['label']] = info_status($r['status']);
    $r['waktu'] = tgl($r['created_at'], true);
}
unset($r);
$o['tanggal'] = tgl($o['created_at'], true);

json_out(200, 'Order ditemukan', $o);
