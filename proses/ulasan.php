<?php
// =========================================================
// proses/ulasan.php — rating & ulasan
//   simpan (pembeli: create/update), hapus (admin)
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
wajib_post();
$aksi = post('aksi');

if ($aksi === 'simpan') {
    $user = cek_login($conn, ['pembeli']);
    $o = db_one($conn, "SELECT * FROM orders WHERE id = ? AND pembeli_id = ?", 'ii', [(int) post('order_id'), $user['id']]);
    if (!$o || $o['status'] !== 'selesai') {
        set_flash('error', 'Rating hanya bisa diberikan untuk order yang sudah Selesai.');
        kembali('pesanan.php');
    }
    $rating = max(1, min(5, (int) post('rating')));
    $komentar = post('komentar');
    $ada = $db->select('ulasan', ['order_id' => (int) $o['id']]);
    if ($ada) {
        $db->update('ulasan', ['rating' => $rating, 'komentar' => $komentar], ['id' => (int) $ada[0]['id']]);
        set_flash('success', 'Ulasan diperbarui.');
    } else {
        $db->insert('ulasan', [
            'order_id' => (int) $o['id'], 'pembeli_id' => (int) $user['id'], 'jastiper_id' => (int) $o['jastiper_id'],
            'rating' => $rating, 'komentar' => $komentar, 'created_at' => sekarang(),
        ]);
        set_flash('success', 'Terima kasih atas ulasanmu!');
    }
    redirect('pesanan_detail.php?id=' . $o['id']);
}

if ($aksi === 'hapus') {
    cek_login($conn, ['admin']);
    $db->delete('ulasan', ['id' => (int) post('id')]);
    set_flash('success', 'Ulasan yang melanggar aturan telah dihapus.');
    redirect('admin/ulasan.php');
}

kembali();
