<?php
// =========================================================
// api/cek_kuota.php — cek sisa kuota trip / stok Barang Live Jastip (GET)
// Contoh: api/cek_kuota.php?barang_id=1&qty=2
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';

$barang_id = (int) ($_GET['barang_id'] ?? 0);
$qty = max(1, (int) ($_GET['qty'] ?? 1));

$b = db_one($conn, "SELECT b.*, t.status AS status_trip, t.kuota FROM barang b JOIN trips t ON t.id = b.trip_id WHERE b.id = ?", 'i', [$barang_id]);
if (!$b) {
    json_out(404, 'Barang tidak ditemukan.');
}

$pembeli_id = (sudah_login() && $_SESSION['role'] === 'pembeli') ? (int) $_SESSION['user_id'] : 0;

// qty barang reguler lain di keranjang dari trip yang sama (ikut memakai kuota trip ini)
$lain = qty_reguler_sekeranjang($conn, $_SESSION['keranjang']['items'] ?? [], $b);

$m = maks_qty($conn, $b, $pembeli_id, $lain);
$bisa = barang_bisa_dipesan($b, $b['status_trip']);
$ok = $bisa && $qty <= $m['maks'];

if (!$bisa) {
    $pesan = $b['is_temuan'] ? 'Barang Live Jastip hanya bisa dipesan saat trip berstatus Berangkat.' : 'PO trip ini sudah ditutup.';
} elseif ($ok) {
    $pesan = 'Tersedia. Kamu masih bisa memesan maksimal ' . $m['maks'] . ' pcs.';
} elseif ($m['maks'] === 0) {
    $pesan = $m['batas_sisa'] === 0 ? 'Kamu sudah mencapai batas pembelian barang ini.' : ($b['is_temuan'] ? 'Stok Barang Live Jastip habis.' : 'Kuota trip sudah habis.');
} else {
    $pesan = 'Melebihi batas. Maksimal ' . $m['maks'] . ' pcs.';
}

json_out(200, $pesan, [
    'ok'          => $ok,
    'maks'        => $m['maks'],
    'sisa_kuota'  => $b['is_temuan'] ? null : sisa_kuota($conn, $b['trip_id']),
    'sisa_stok'   => $b['is_temuan'] ? sisa_stok_temuan($conn, $b['id']) : null,
    'batas_sisa'  => $m['batas_sisa'],
]);
