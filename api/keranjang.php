<?php
// BAGIAN: Anggota 3
// ALUR: $.ajax dari trip.php / keranjang.php → cek kuota → simpan → balas JSON
// PENJELASAN:
// File ini melayani keranjang lewat AJAX. Yang memanggilnya adalah JavaScript di trip.php dan keranjang.php, dan balasannya JSON, bukan halaman.
// JSON adalah format teks untuk bertukar data, bentuknya seperti {"status":200,"message":"...","data":{...}}.
// Satu file melayani 6 pekerjaan: lihat isi, tambah, ubah jumlah, simpan catatan, hapus barang, dan kosongkan.
// Sebelum barang masuk, server mengecek 2 hal: apakah trip-nya masih bisa dipesan, dan apakah jumlahnya masih dalam batas kuota.
// Hasilnya disimpan ke session dan database sekaligus, jadi keranjang tidak hilang saat logout.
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
// tanda & = referensi: mengubah $krj berarti langsung mengubah $_SESSION['keranjang']
$krj = &$_SESSION['keranjang'];

// menyusun data keranjang lengkap (nama, harga, subtotal) untuk dikirim ke JavaScript
// Dipanggil setiap kali keranjang berubah, supaya tampilan di browser selalu sama dengan data di server.
function isi_keranjang($conn, $krj)
{
    $grup = [];      // per trip
    $items = [];     // daftar datar (untuk kotak keranjang ringkas)
    $subtotal = 0;
    foreach ($krj['items'] as $bid => $qty) {
        // nama dan harga selalu diambil dari database, bukan dari browser, jadi harga tidak bisa dimanipulasi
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
        // barang dikelompokkan per trip, karena nanti 1 trip = 1 order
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
    // json_out() mengirim {status, message, data} lalu exit, jadi kode di bawahnya tidak jalan
    json_out(200, 'Isi keranjang', isi_keranjang($conn, $krj));
}

// ---------- CREATE / UPDATE / DELETE (POST) ----------
// mulai dari sini wajib login sebagai pembeli. Kalau belum, dibalas JSON status 401
$user = api_cek_login($conn, ['pembeli']);
// data kiriman $.ajax dari trip.php / keranjang.php
$aksi = post('aksi');
$barang_id = (int) post('barang_id', 0);
$qty = (int) post('qty', 1);

// session dan tabel keranjang dikosongkan bersamaan
if ($aksi === 'kosongkan') {
    $krj = ['items' => []];
    $keranjangModel->kosongkan($user['id']);
    json_out(200, 'Keranjang dikosongkan.', isi_keranjang($conn, $krj));
}

// pastikan barangnya benar-benar ada, sekaligus ambil status trip-nya
$b = db_one($conn, "SELECT b.*, t.status AS status_trip FROM barang b JOIN trips t ON t.id = b.trip_id WHERE b.id = ?", 'i', [$barang_id]);
if (!$b) json_out(404, 'Barang tidak ditemukan.');

// Catatan per barang (mis. warna/ukuran/varian cadangan) → disimpan otomatis
if ($aksi === 'catatan') {
    if (!isset($krj['items'][$barang_id])) json_out(404, 'Barang tidak ada di keranjang.');
    $keranjangModel->simpanCatatan($user['id'], $barang_id, post('catatan'));
    json_out(200, 'Catatan disimpan.');
}

if ($aksi === 'hapus') {
    // hapus dari session, lalu simpan() menyamakan isi tabelnya
    unset($krj['items'][$barang_id]);
    $keranjangModel->simpan($user['id'], $krj['items']);
    json_out(200, 'Barang dihapus dari keranjang.', isi_keranjang($conn, $krj));
}

// Contoh: di keranjang ada 2, lalu pembeli menambah 1, hasilnya 3. Kalau batasnya 2, server menolak dan isi keranjang tidak berubah.
if ($aksi === 'tambah' || $aksi === 'ubah') {
    // cek 1: PO masih buka? (barang Live Jastip kebalikannya: hanya saat trip "berangkat")
    if (!barang_bisa_dipesan($b, $b['status_trip'])) {
        json_out(400, $b['is_temuan'] ? 'Barang Live Jastip hanya bisa dipesan saat trip Berangkat.' : 'PO trip ini sudah ditutup.');
    }
    // tambah = jumlah lama + jumlah baru, ubah = langsung diganti angka baru
    $qty_baru = $aksi === 'tambah' ? ($krj['items'][$barang_id] ?? 0) + $qty : $qty;
    if ($qty_baru < 1) json_out(400, 'Jumlah minimal 1.');

    // kuota dihitung per trip: hanya barang dari trip yang sama yang ikut dihitung
    $lain = qty_reguler_sekeranjang($conn, $krj['items'], $b);
    // cek 2: tidak melebihi sisa kuota trip dan batas per pembeli
    $m = maks_qty($conn, $b, (int) $user['id'], $lain);
    if ($qty_baru > $m['maks']) {
        json_out(400, $m['maks'] > 0 ? 'Maksimal ' . $m['maks'] . ' pcs untuk barang ini (kuota/batas per pembeli).' : 'Kuota/stok habis atau kamu sudah mencapai batas pembelian.', ['maks' => $m['maks']]);
    }
    // lolos semua → simpan ke session dan ke tabel keranjang
    $krj['items'][$barang_id] = $qty_baru;
    $keranjangModel->simpan($user['id'], $krj['items']);
    // isi keranjang terbaru ikut dikirim, jadi tampilan diperbarui tanpa reload halaman
    json_out(200, $aksi === 'tambah' ? $b['nama'] . ' ditambahkan ke keranjang.' : 'Jumlah diperbarui.', isi_keranjang($conn, $krj));
}

json_out(400, 'Aksi tidak dikenal.');
