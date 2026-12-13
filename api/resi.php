<?php
// =========================================================
// api/resi.php — jastiper input / koreksi nomor resi (POST, JSON)
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(405, 'Gunakan metode POST.');
$user = api_cek_login($conn, ['jastiper']);

$o = db_one($conn, "SELECT * FROM orders WHERE id = ? AND jastiper_id = ?", 'ii', [(int) post('order_id'), $user['id']]);
if (!$o) json_out(404, 'Order tidak ditemukan.');
if (!in_array($o['status'], ['siap_kirim', 'dikirim'])) json_out(400, 'Resi hanya bisa diinput setelah pesanan lunas (Siap Kirim).');

$kurir = post('kurir');
$resi = strtoupper(post('resi'));
if ($kurir === '' || !preg_match('/^[A-Z0-9\-]{6,30}$/', $resi)) json_out(400, 'Pilih kurir dan isi nomor resi yang valid (6–30 huruf/angka).');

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
