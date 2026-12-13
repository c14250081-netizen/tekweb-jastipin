<?php
// BAGIAN: Anggota 3
// ALUR: cek email → cek password → cek status akun → simpan ke session
// =========================================================
// classes/Auth.php — login, logout, dan cek session (OOP)
//
// Alur sesuai materi "Session untuk Login":
//   login.php        → $auth->login($email, $password)  : membuat $_SESSION
//   cek_login        → $auth->wajibLogin([...role])     : dipanggil di atas tiap halaman
//   logout.php       → $auth->logout()                  : session_destroy()
// =========================================================

class Auth
{
    const HALAMAN_LOGIN = 'login.php';

    // Auth MEMAKAI object User, bukan mewarisinya (komposisi)
    private $user;          // object User
    private $dataLogin;     // cache data user yang sedang login

    public function __construct(User $user)
    {
        $this->user = $user;
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    // Membuat session login. Mengembalikan data user, atau melempar Exception berisi pesan error.
    public function login($email, $password)
    {
        // langkah 1: cari akun berdasarkan email
        $data = $this->user->findByEmail($email);
        // langkah 2: cek password. Pesannya sengaja digabung supaya orang tidak bisa menebak email mana yang terdaftar
        if (!$data || !$this->user->cekPassword($data, $password)) {
            throw new Exception('Email atau password salah.');
        }
        // langkah 3: akun dibekukan / diblokir ditolak walaupun password-nya benar
        if (!$this->user->bisaLogin($data)) {
            throw new Exception('Akun Anda ' . $data['status'] . '. Hubungi admin JastipIn.');
        }
        // langkah 4: semua lolos → catat di session
        $this->simpanSession($data);
        return $data;
    }

    // Dipakai juga setelah register supaya langsung masuk
    public function simpanSession(array $data)
    {
        // id session diganti setiap login, jadi id lama tidak bisa dipakai orang lain (anti session fixation)
        session_regenerate_id(true);
        // yang disimpan hanya id, nama, role. Password tidak pernah masuk session
        $_SESSION['user_id'] = (int) $data['id'];
        $_SESSION['nama']    = $data['nama'];
        $_SESSION['role']    = $data['role'];
        $this->dataLogin = null;
    }

    public function logout()
    {
        // session_unset = kosongkan isi session, session_destroy = hapus session-nya
        session_unset();
        session_destroy();
        session_start();    // session baru hanya untuk pesan "berhasil logout"
    }

    public function sudahLogin()
    {
        // dianggap login kalau ada user_id di session
        return !empty($_SESSION['user_id']);
    }

    public function id()
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    public function role()
    {
        return $_SESSION['role'] ?? '';
    }

    // Data user terbaru dari database (status bisa berubah, misal diblokir admin)
    public function user()
    {
        if (!$this->sudahLogin()) return null;
        // cache: database cukup ditanya sekali per request, panggilan berikutnya pakai hasil ini
        if ($this->dataLogin === null) {
            $this->dataLogin = $this->user->find($this->id());
        }
        return $this->dataLogin;
    }

    // Cek session: belum login / role salah / akun diblokir → dialihkan
    // Mengembalikan data user kalau lolos.
    // penjaga pintu setiap halaman, ada 3 pemeriksaan:
    public function wajibLogin(array $roles = [])
    {
        // 1) belum login → ke halaman login
        if (!$this->sudahLogin()) {
            $this->alihkan(self::HALAMAN_LOGIN, 'Silakan login terlebih dahulu.');
        }
        $data = $this->user();
        // 2) akun diblokir admin saat masih login → langsung dikeluarkan
        if (!$data || !$this->user->bisaLogin($data)) {
            session_unset();
            $this->alihkan(self::HALAMAN_LOGIN, 'Akun Anda ' . ($data['status'] ?? 'tidak ditemukan') . '. Hubungi admin JastipIn.');
        }
        // 3) role tidak sesuai, misal pembeli membuka halaman admin → dikembalikan ke halamannya sendiri
        if ($roles && !in_array($this->role(), $roles, true)) {
            $this->alihkan(self::halamanAwal($this->role()), 'Anda tidak punya akses ke halaman tersebut.');
        }
        return $data;
    }

    // static: bisa dipanggil tanpa object → Auth::halamanAwal('admin')
    public static function halamanAwal($role)
    {
        // tiap role punya halaman awal yang berbeda
        switch ($role) {
            case User::ROLE_ADMIN:    return 'admin/dashboard.php';
            case User::ROLE_JASTIPER: return 'jastiper/dashboard.php';
            default:                  return 'index.php';
        }
    }

    private function alihkan($halaman, $pesan)
    {
        // simpan pesan, lalu pindah halaman. redirect() berisi exit, jadi kode di bawahnya tidak jalan
        set_flash('error', $pesan);
        redirect($halaman);
    }
}
