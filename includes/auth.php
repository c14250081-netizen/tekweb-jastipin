<?php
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
function cek_login($conn = null, $roles = [])
{
    return $GLOBALS['auth']->wajibLogin($roles);
}

// Versi API (balasan JSON, tidak redirect)
function api_cek_login($conn = null, $roles = [])
{
    $auth = $GLOBALS['auth'];
    if (!$auth->sudahLogin()) {
        json_out(401, 'Silakan login terlebih dahulu.');
    }
    $user = $auth->user();
    if (!$user || !$GLOBALS['userModel']->bisaLogin($user)) {
        json_out(403, 'Akun tidak aktif.');
    }
    if ($roles && !in_array($auth->role(), $roles, true)) {
        json_out(403, 'Akses ditolak.');
    }
    return $user;
}

// Jastiper yang belum diverifikasi tidak boleh membuat trip
function wajib_jastiper_aktif($user)
{
    if ($user['role'] === User::ROLE_JASTIPER && $user['status'] !== User::STATUS_AKTIF) {
        set_flash('error', 'Akun jastiper Anda belum diverifikasi admin, jadi belum bisa membuat/mengelola trip.');
        redirect('jastiper/dashboard.php');
    }
}
