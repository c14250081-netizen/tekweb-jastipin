<?php
// BAGIAN: Anggota 3
// FUNGSI: keluar dari akun
// ALUR: hapus session → kembali ke halaman login
// PENJELASAN:
// File ini mengeluarkan user dari akunnya. Isi session dihapus, jadi server tidak lagi mengenali siapa yang membuka halaman.
// Setelah itu user dipindah ke halaman login. Isi keranjang pembeli tetap aman karena disimpan di database, bukan hanya di session.
require_once 'config/koneksi.php';

// object Auth: session_unset() + session_destroy()
$auth->logout();

// pesan ini muncul sekali di halaman login
set_flash('success', 'Anda berhasil logout.');
redirect('login.php');
