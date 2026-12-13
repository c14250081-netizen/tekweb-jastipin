<?php
// BAGIAN: Anggota 3
// FUNGSI: keluar dari akun
// ALUR: hapus session → kembali ke halaman login
require_once 'config/koneksi.php';

// object Auth: session_unset() + session_destroy()
$auth->logout();

// pesan ini muncul sekali di halaman login
set_flash('success', 'Anda berhasil logout.');
redirect('login.php');
