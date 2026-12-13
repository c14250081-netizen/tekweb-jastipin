<?php
// =========================================================
// api/keranjang.php — keranjang belanja (disimpan di tabel keranjang,
// lalu disalin ke SESSION supaya tetap ada setelah logout / login lagi)
// Keranjang boleh berisi barang dari BEBERAPA trip sekaligus.
// Saat checkout, sistem membuat satu order per trip.
//   GET               → lihat isi keranjang (dikelompokkan per trip)
//   POST aksi=tambah  → barang_id, qty
//   POST aksi=ubah    → barang_id, qty
//   POST aksi=catatan → barang_id, catatan (warna/ukuran/varian)
//   POST aksi=hapus   → barang_id
//   POST aksi=kosongkan
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';

if (!isset($_SESSION['keranjang']['items'])) {
    $_SESSION['keranjang'] = ['items' => []];
}
$krj = &$_SESSION['keranjang'];

function isi_keranjang($conn, $krj)
{
    $grup = [];      // per trip
    $items = [];     // daftar datar (untuk kotak keranjang ringkas)
    $subtotal = 0;
    foreach ($krj['items'] as $bid => $qty) {
        $b = db_one($conn, "SELECT b.id, b.nama, b.harga, b.skema, b.is_temuan, b.foto, b.trip_id, t.judul AS trip, t.tujuan, u.nama AS jastiper
            FROM barang b JOIN trips t ON t.id = b.trip_id JOIN users u ON u.id = t.jastiper_id WHERE b.id = ?", 'i', [$bid]);
        if (!$b) continue;
        $sub = $b['harga'] * $qty;
        $subtotal += $sub;
        $item = [
            'barang_id' => (int) $b['id'], 'nama' => $b['nama'], 'harga' => (float) $b['harga'], 'qty' => (int) $qty,
            'subtotal' => (float) $sub, 'skema' => $b['skema'], 'is_temuan' => (int) $b['is_temuan'],
            'foto' => $b['foto'] ? foto_url($b['foto']) : null, 'trip_id' => (int) $b['trip_id'], 'trip' => $b['trip'],
        ];
        $items[] = $item;
        $tid = (int) $b['trip_id'];
        if (!isset($grup[$tid])) {
            $grup[$tid] = ['trip_id' => $tid, 'judul' => $b['trip'], 'tujuan' => $b['tujuan'], 'jastiper' => $b['jastiper'], 'items' => [], 'subtotal' => 0];
        }
        $grup[$tid]['items'][] = $item;
        $grup[$tid]['subtotal'] += $sub;
    }
    return ['grup' => array_values($grup), 'items' => $items, 'jumlah_trip' => count($grup), 'jumlah' => array_sum($krj['items']), 'subtotal' => $subtotal];
}

// ---------- READ (GET) ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    json_out(200, 'Isi keranjang', isi_keranjang($conn, $krj));
}

// ---------- CREATE / UPDATE / DELETE (POST) ----------
$user = api_cek_login($conn, ['pembeli']);
$aksi = post('aksi');
$barang_id = (int) post('barang_id', 0);
$qty = (int) post('qty', 1);

if ($aksi === 'kosongkan') {
    $krj = ['items' => []];
    $keranjangModel->kosongkan($user['id']);
    json_out(200, 'Keranjang dikosongkan.', isi_keranjang($conn, $krj));
}

$b = db_one($conn, "SELECT b.*, t.status AS status_trip FROM barang b JOIN trips t ON t.id = b.trip_id WHERE b.id = ?", 'i', [$barang_id]);
if (!$b) json_out(404, 'Barang tidak ditemukan.');

// Catatan per barang (mis. warna/ukuran/varian cadangan) → disimpan otomatis
if ($aksi === 'catatan') {
    if (!isset($krj['items'][$barang_id])) json_out(404, 'Barang tidak ada di keranjang.');
    $keranjangModel->simpanCatatan($user['id'], $barang_id, post('catatan'));
    json_out(200, 'Catatan disimpan.');
}

if ($aksi === 'hapus') {
    unset($krj['items'][$barang_id]);
    $keranjangModel->simpan($user['id'], $krj['items']);
    json_out(200, 'Barang dihapus dari keranjang.', isi_keranjang($conn, $krj));
}

if ($aksi === 'tambah' || $aksi === 'ubah') {
    if (!barang_bisa_dipesan($b, $b['status_trip'])) {
        json_out(400, $b['is_temuan'] ? 'Barang Live Jastip hanya bisa dipesan saat trip Berangkat.' : 'PO trip ini sudah ditutup.');
    }
    $qty_baru = $aksi === 'tambah' ? ($krj['items'][$barang_id] ?? 0) + $qty : $qty;
    if ($qty_baru < 1) json_out(400, 'Jumlah minimal 1.');

    // kuota dihitung per trip: hanya barang dari trip yang sama yang ikut dihitung
    $lain = qty_reguler_sekeranjang($conn, $krj['items'], $b);
    $m = maks_qty($conn, $b, (int) $user['id'], $lain);
    if ($qty_baru > $m['maks']) {
        json_out(400, $m['maks'] > 0 ? 'Maksimal ' . $m['maks'] . ' pcs untuk barang ini (kuota/batas per pembeli).' : 'Kuota/stok habis atau kamu sudah mencapai batas pembelian.', ['maks' => $m['maks']]);
    }
    $krj['items'][$barang_id] = $qty_baru;
    $keranjangModel->simpan($user['id'], $krj['items']);
    json_out(200, $aksi === 'tambah' ? $b['nama'] . ' ditambahkan ke keranjang.' : 'Jumlah diperbarui.', isi_keranjang($conn, $krj));
}

json_out(400, 'Aksi tidak dikenal.');
