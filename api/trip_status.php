<?php
// BAGIAN: Anggota 1
// ALUR: tombol di trip_kelola.php → $.ajax ke sini → cek alur status → balas JSON
// PENJELASAN:
// File ini mengubah status trip tanpa memuat ulang halaman. Dipanggil saat jastiper menekan Tutup PO, Tandai Berangkat, atau Selesaikan Trip.
// Ada 4 pemeriksaan sebelum status berubah: pengirimnya jastiper aktif, trip-nya milik dia, urutan statusnya benar,
// dan syarat khususnya terpenuhi. Contoh syarat khusus: trip belum bisa selesai kalau masih ada order yang berjalan.
// Kalau lolos, server membalas JSON berisi label status baru, lalu JavaScript menempelkannya di halaman.
// =========================================================
// api/trip_status.php — ubah status trip tanpa reload (POST, JSON)
//   open → closed → berangkat → selesai
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(405, 'Gunakan metode POST.');
// versi API: kalau gagal dibalas JSON, bukan dialihkan ke halaman login
$user = api_cek_login($conn, ['jastiper']);
if ($user['status'] !== 'aktif') json_out(403, 'Akun belum diverifikasi.');

$id = (int) post('trip_id');
$baru = post('status');
// pastikan trip ini milik jastiper yang login
$t = db_one($conn, "SELECT * FROM trips WHERE id = ? AND jastiper_id = ?", 'ii', [$id, $user['id']]);
if (!$t) json_out(404, 'Trip tidak ditemukan.');

// alur status diatur oleh constant di class Trip (Trip::ALUR)
$boleh = Trip::ALUR;
// tombol bisa dipalsukan lewat DevTools, jadi urutan status dicek lagi di server
if (!$tripModel->bolehUbahStatus($t['status'], $baru)) {
    json_out(400, 'Perubahan status dari ' . info_status($t['status'])[0] . ' ke ' . info_status($baru)[0] . ' tidak diizinkan.');
}
// buka PO lagi hanya boleh kalau tanggal tutup belum lewat dan kuota masih ada
if ($baru === 'open' && ($t['tgl_tutup'] < date('Y-m-d') || sisa_kuota($conn, $id) <= 0)) {
    json_out(400, 'Tidak bisa membuka PO lagi: tanggal tutup sudah lewat atau kuota habis. Edit trip dulu.');
}
// trip tidak bisa selesai kalau masih ada order yang berjalan
if ($baru === 'selesai') {
    $aktif = (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE trip_id = ? AND status NOT IN ('selesai','dibatalkan')", 'i', [$id]);
    if ($aktif > 0) json_out(400, "Masih ada $aktif order yang belum final. Trip bisa diselesaikan setelah semua order Selesai/Dibatalkan.");
}

$tripModel->update($id, ['status' => $baru]);   // method update() dari class Model
$pesan = [
    'closed'    => 'PO ditutup. Daftar Belanja sudah siap.',
    'open'      => 'PO dibuka kembali.',
    'berangkat' => 'Status Berangkat. Sekarang kamu bisa menambah Barang Live Jastip.',
    'selesai'   => 'Trip selesai. Rekam jejak kamu diperbarui.',
][$baru];

// badge dikirim sebagai HTML jadi, JavaScript tinggal menempelkannya
json_out(200, $pesan, ['status' => $baru, 'badge' => badge($baru), 'lanjut' => $boleh[$baru] ?? []]);
