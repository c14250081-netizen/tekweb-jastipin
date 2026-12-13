<?php
// BAGIAN: Anggota 4
// ALUR: form resi di jastiper/pesanan.php → $.ajax ke sini → status order jadi "dikirim"
// PENJELASAN:
// File ini menyimpan nomor resi pengiriman dari jastiper lewat AJAX. Ada 4 pemeriksaan: harus POST, harus jastiper pemilik order,
// pesanan harus sudah lunas, dan format nomor resinya benar.
// Saat resi pertama kali diisi, status berubah menjadi Dikirim dan waktunya dicatat. Dari waktu itu dihitung 3 hari:
// kalau pembeli tidak klik Diterima dan tidak komplain, pesanan dianggap selesai dan sisa uang cair ke jastiper.
// Kalau resinya salah ketik, jastiper bisa mengoreksi tanpa mengubah hitungan waktunya.
// =========================================================
// api/resi.php — jastiper input / koreksi nomor resi (POST, JSON)
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(405, 'Gunakan metode POST.');
$user = api_cek_login($conn, ['jastiper']);

// hanya jastiper pemilik order
$o = db_one($conn, "SELECT * FROM orders WHERE id = ? AND jastiper_id = ?", 'ii', [(int) post('order_id'), $user['id']]);
if (!$o) json_out(404, 'Order tidak ditemukan.');
// barang baru boleh dikirim setelah pembeli lunas
if (!in_array($o['status'], ['siap_kirim', 'dikirim'])) json_out(400, 'Resi hanya bisa diinput setelah pesanan lunas (Siap Kirim).');

$kurir = post('kurir');
$resi = strtoupper(post('resi'));
// regex: nomor resi hanya boleh huruf besar, angka, dan strip, dengan panjang tertentu
if ($kurir === '' || !preg_match('/^[A-Z0-9\-]{6,30}$/', $resi)) json_out(400, 'Pilih kurir dan isi nomor resi yang valid (6–30 huruf/angka).');

// resi pertama: status jadi "dikirim" dan waktunya dicatat (dipakai untuk konfirmasi otomatis)
if ($o['status'] === 'siap_kirim') {
    db_exec($conn, "UPDATE orders SET kurir = ?, resi = ?, dikirim_at = ? WHERE id = ?", 'sssi', [$kurir, $resi, sekarang(), $o['id']]);
    ubah_status_order($conn, $o['id'], 'dikirim', "Barang dikirim via $kurir, resi $resi. Konfirmasi otomatis " . AUTO_TERIMA_HARI . ' hari lagi bila tidak ada komplain.');
    $pesan = 'Resi disimpan, status order menjadi Dikirim.';
} else {
    db_exec($conn, "UPDATE orders SET kurir = ?, resi = ? WHERE id = ?", 'ssi', [$kurir, $resi, $o['id']]);
    log_status($conn, $o['id'], 'dikirim', "Koreksi resi: $kurir $resi.");
    $pesan = 'Nomor resi dikoreksi.';
}

json_out(200, $pesan, ['status' => 'dikirim', 'badge' => badge('dikirim'), 'kurir' => $kurir, 'resi' => $resi]);
