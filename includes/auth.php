<?php
// BAGIAN: Anggota 3
// ALUR: halaman memanggil cek_login() → diteruskan ke $auth->wajibLogin()
// PENJELASAN:
// File ini berisi versi singkat dari class Auth, supaya halaman cukup menulis satu baris: cek_login($conn, ['admin']).
// Ada dua versi penjaga. cek_login() untuk halaman biasa: kalau gagal, user dipindah ke halaman login.
// api_cek_login() untuk file di folder api: kalau gagal, dibalas JSON, karena yang bertanya adalah JavaScript, bukan orang yang membuka halaman.
// Satu lagi, wajib_jastiper_aktif(), menahan jastiper yang belum disetujui admin supaya belum bisa membuat trip.
// =========================================================
// includes/auth.php — fungsi pembungkus untuk object Auth
// Logika login/session ada di classes/Auth.php (OOP).
// Fungsi ini tetap disediakan supaya pemanggilan di halaman singkat:
//   $user = cek_login($conn, ['admin']);
// =========================================================

function sudah_login()
{
    return $GLOBALS['auth']->sudahLogin();
}

function dashboard_url($role)
{
    return Auth::halamanAwal($role);
}

// Data user yang sedang login (terbaru dari database)
function user_login($conn = null)
{
    return $GLOBALS['auth']->user();
}

// Dipanggil di awal setiap halaman yang butuh login (cek session)
// contoh: cek_login($conn, ['admin']) di baris atas halaman = hanya admin yang boleh masuk
// $GLOBALS['auth'] = mengambil object $auth yang dibuat di config/koneksi.php dari dalam fungsi.
// Fungsi ini mengembalikan data user, jadi halaman bisa langsung memakai $user['id'] dan $user['nama'].
function cek_login($conn = null, $roles = [])
{
    return $GLOBALS['auth']->wajibLogin($roles);
}

// Versi API (balasan JSON, tidak redirect)
// Angka status mengikuti kebiasaan HTTP: 200 berhasil, 401 belum login, 403 dilarang, 404 tidak ditemukan.
function api_cek_login($conn = null, $roles = [])
{
    $auth = $GLOBALS['auth'];
    // 401 = belum login. Dibalas JSON karena yang meminta adalah AJAX, bukan browser membuka halaman
    if (!$auth->sudahLogin()) {
        json_out(401, 'Silakan login terlebih dahulu.');
    }
    $user = $auth->user();
    if (!$user || !$GLOBALS['userModel']->bisaLogin($user)) {
        json_out(403, 'Akun tidak aktif.');
    }
    // 403 = sudah login, tapi tidak punya hak akses
    if ($roles && !in_array($auth->role(), $roles, true)) {
        json_out(403, 'Akses ditolak.');
    }
    return $user;
}

// Jastiper yang belum diverifikasi tidak boleh membuat trip
function wajib_jastiper_aktif($user)
{
    // inilah batas jastiper "menunggu": bisa login, tapi tidak bisa mengelola trip
    if ($user['role'] === User::ROLE_JASTIPER && $user['status'] !== User::STATUS_AKTIF) {
        set_flash('error', 'Akun jastiper Anda belum diverifikasi admin, jadi belum bisa membuat/mengelola trip.');
        redirect('jastiper/dashboard.php');
    }
}
