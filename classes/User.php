<?php
// =========================================================
// classes/User.php — data pengguna (turunan dari Model)
// =========================================================

class User extends Model
{
    // Constant: nilai tetap yang tidak bisa diubah
    const ROLE_ADMIN    = 'admin';
    const ROLE_JASTIPER = 'jastiper';
    const ROLE_PEMBELI  = 'pembeli';

    const STATUS_AKTIF     = 'aktif';
    const STATUS_MENUNGGU  = 'menunggu';
    const STATUS_DITOLAK   = 'ditolak';
    const STATUS_DIBEKUKAN = 'dibekukan';
    const STATUS_DIBLOKIR  = 'diblokir';

    protected $tabel = 'users';

    public function findByEmail($email)
    {
        return $this->db->one("SELECT * FROM users WHERE email = ?", 's', [$email]);
    }

    // Email, nomor HP, dan rekening harus unik (anti akun ganda)
    public function sudahDipakai($kolom, $nilai, $kecualiId = 0)
    {
        if (!in_array($kolom, ['email', 'no_hp', 'no_rekening'], true)) return false;
        return $this->db->val("SELECT COUNT(*) FROM users WHERE `$kolom` = ? AND id <> ?", 'si', [$nilai, (int) $kecualiId]) > 0;
    }

    // Daftar akun baru: password di-hash sebelum disimpan
    public function register(array $data)
    {
        $data['password'] = $this->hashPassword($data['password']);
        $data['status'] = $data['role'] === self::ROLE_JASTIPER ? self::STATUS_MENUNGGU : self::STATUS_AKTIF;
        $data['created_at'] = date('Y-m-d H:i:s');
        return $this->create($data);
    }

    public function cekPassword(array $user, $password)
    {
        return password_verify($password, $user['password']);
    }

    public function gantiPassword($id, $passwordBaru)
    {
        return $this->update($id, ['password' => $this->hashPassword($passwordBaru)]);
    }

    public function ubahStatus($id, $status)
    {
        $boleh = [self::STATUS_AKTIF, self::STATUS_DITOLAK, self::STATUS_DIBEKUKAN, self::STATUS_DIBLOKIR];
        if (!in_array($status, $boleh, true)) throw new InvalidArgumentException('Status tidak valid.');
        return $this->update($id, ['status' => $status]);
    }

    public function bisaLogin(array $user)
    {
        return !in_array($user['status'], [self::STATUS_DIBEKUKAN, self::STATUS_DIBLOKIR], true);
    }

    // private: hanya dipakai di dalam class User
    private function hashPassword($password)
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }
}
