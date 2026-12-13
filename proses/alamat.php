<?php
// BAGIAN: Anggota 3
// ALUR: terima form dari alamat.php → panggil method di class Alamat → kembali dengan pesan
// PENJELASAN:
// File ini tidak punya tampilan. Tugasnya menerima form dari halaman alamat, menyuruh class Alamat bekerja, lalu kembali ke halaman semula.
// Ada 3 aksi: simpan (tambah atau ubah), utama (jadikan alamat utama), dan hapus.
// Ini contoh pembagian tugas yang rapi: halaman untuk tampilan, file proses untuk menerima, class untuk aturan dan penyimpanan.
// =========================================================
// proses/alamat.php — CRUD buku alamat pembeli (POST)
//   simpan (tambah / ubah), hapus, utama
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
wajib_post();
$user = cek_login($conn, ['pembeli']);
$aksi = post('aksi');
$kembali_ke = post('kembali') === 'keranjang' ? 'keranjang.php' : 'alamat.php';

try {
    // id dari form menentukan tambah atau ubah. $user['id'] selalu dari session, jadi alamat tidak bisa disimpan atas nama orang lain.
    if ($aksi === 'simpan') {
        $id = (int) post('id');
        // validasi dan pengecekan kepemilikan ada di dalam class Alamat
        $alamatModel->simpan($user['id'], [
            'label' => post('label'), 'nama_penerima' => post('nama_penerima'),
            'hp_penerima' => post('hp_penerima'), 'alamat' => post('alamat'),
            'is_utama' => post('is_utama') === '1',
        ], $id);
        set_flash('success', $id ? 'Alamat diperbarui.' : 'Alamat baru disimpan.');
        redirect($kembali_ke);
    }

    if ($aksi === 'utama') {
        $alamatModel->jadikanUtama((int) post('id'), $user['id']);
        set_flash('success', 'Alamat utama diganti.');
        redirect($kembali_ke);
    }

    if ($aksi === 'hapus') {
        $alamatModel->hapus((int) post('id'), $user['id']);
        set_flash('success', 'Alamat dihapus.');
        redirect($kembali_ke);
    }

    throw new Exception('Aksi tidak dikenal.');
} catch (Throwable $ex) {
    set_flash('error', $ex->getMessage());
    redirect($kembali_ke);
}
