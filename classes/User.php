<?php
// BAGIAN: Anggota 3
// ALUR: dipakai oleh login.php, register.php, profil.php, dan proses/admin.php
// PENJELASAN:
// Class ini mengurus data akun: mencari akun dari email, mendaftarkan akun baru, mengecek password, dan mengubah status akun.
// Perbuatan dasar seperti tambah dan ubah data tidak ditulis di sini karena sudah diwarisi dari class Model.
// Bagian terpentingnya adalah password. Password asli tidak pernah disimpan, yang disimpan hanya hasil acaknya (hash).
// Jadi kalau isi database bocor pun, password asli pengguna tetap tidak terbaca.
// =========================================================
// classes/User.php — data pengguna (turunan dari Model)
// =========================================================

// extends Model = User mewarisi find(), all(), create(), update(), delete()
class User extends Model
{
    // Constant: nilai tetap yang tidak bisa diubah
    // dipanggil dengan User::ROLE_ADMIN. Kalau salah ketik PHP langsung error, lebih aman dari tulis 'admin'
    const ROLE_ADMIN    = 'admin';
    const ROLE_JASTIPER = 'jastiper';
    const ROLE_PEMBELI  = 'pembeli';

    const STATUS_AKTIF     = 'aktif';
    const STATUS_MENUNGGU  = 'menunggu';
    const STATUS_DITOLAK   = 'ditolak';
    const STATUS_DIBEKUKAN = 'dibekukan';
    const STATUS_DIBLOKIR  = 'diblokir';

    // cukup menyebut nama tabel, sisanya sudah diurus class Model
    protected $tabel = 'users';

    // dipakai saat login untuk mencari akun
    // Email dibuat UNIQUE di database, jadi hasilnya pasti satu akun atau tidak ada sama sekali.
    public function findByEmail($email)
    {
        return $this->db->one("SELECT * FROM users WHERE email = ?", 's', [$email]);
    }

    // Email, nomor HP, dan rekening harus unik (anti akun ganda)
    public function sudahDipakai($kolom, $nilai, $kecualiId = 0)
    {
        // nama kolom tidak bisa memakai tanda ?, jadi hanya 3 kolom ini yang diizinkan
        if (!in_array($kolom, ['email', 'no_hp', 'no_rekening'], true)) return false;
        // "id <> ?" = abaikan akun sendiri, supaya edit profil tidak dianggap duplikat
        return $this->db->val("SELECT COUNT(*) FROM users WHERE `$kolom` = ? AND id <> ?", 'si', [$nilai, (int) $kecualiId]) > 0;
    }

    // Daftar akun baru: password di-hash sebelum disimpan
    // Urutannya: acak password, tentukan status awal, catat waktu daftar, lalu simpan dengan create() warisan dari Model.
    public function register(array $data)
    {
        // password asli tidak pernah disimpan, yang masuk database hanya hash-nya
        $data['password'] = $this->hashPassword($data['password']);
        // jastiper harus menunggu verifikasi admin, pembeli langsung aktif
        $data['status'] = $data['role'] === self::ROLE_JASTIPER ? self::STATUS_MENUNGGU : self::STATUS_AKTIF;
        $data['created_at'] = date('Y-m-d H:i:s');
        return $this->create($data);
    }

    // Cara kerja password_verify: ketikan user diacak dengan cara yang sama, lalu hasilnya dibandingkan dengan yang tersimpan.
    public function cekPassword(array $user, $password)
    {
        // mencocokkan password ketikan dengan hash di database. Hash tidak bisa dikembalikan ke password asli
        return password_verify($password, $user['password']);
    }

    public function gantiPassword($id, $passwordBaru)
    {
        return $this->update($id, ['password' => $this->hashPassword($passwordBaru)]);
    }

    // Dipakai admin untuk menyetujui jastiper, menolak, membekukan sementara, atau memblokir akun.
    public function ubahStatus($id, $status)
    {
        $boleh = [self::STATUS_AKTIF, self::STATUS_DITOLAK, self::STATUS_DIBEKUKAN, self::STATUS_DIBLOKIR];
        // status di luar daftar ditolak, walaupun form-nya diutak-atik lewat DevTools
        if (!in_array($status, $boleh, true)) throw new InvalidArgumentException('Status tidak valid.');
        return $this->update($id, ['status' => $status]);
    }

    // hanya akun dibekukan / diblokir yang ditolak. Jastiper "menunggu" tetap bisa login,
    // tapi belum bisa membuat trip (dicek di wajib_jastiper_aktif)
    public function bisaLogin(array $user)
    {
        return !in_array($user['status'], [self::STATUS_DIBEKUKAN, self::STATUS_DIBLOKIR], true);
    }

    // private: hanya dipakai di dalam class User
    // Salt = teks acak yang ditambahkan ke password sebelum diacak. PASSWORD_DEFAULT memakai cara pengacakan bawaan PHP (bcrypt).
    private function hashPassword($password)
    {
        // hash dibuat satu arah dan diberi salt acak, jadi password sama pun hasil hash-nya berbeda
        return password_hash($password, PASSWORD_DEFAULT);
    }
}
