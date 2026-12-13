<?php
// BAGIAN: Anggota 3
// ALUR: alamat.php → proses/alamat.php → class ini → tabel alamat
// PENJELASAN:
// Class ini mengurus buku alamat pembeli. Alamat cukup diisi sekali, lalu tinggal dipilih saat checkout.
// Satu pembeli boleh punya paling banyak 10 alamat, dan salah satunya menjadi alamat utama yang otomatis terpilih.
// Tambah, ubah, dan hapus alamat selalu mengecek pemiliknya dulu lewat method milik(),
// jadi user A tidak bisa memakai atau menghapus alamat user B.
// =========================================================
// classes/Alamat.php — buku alamat pembeli (turunan dari Model)
// Alamat disimpan sekali, lalu tinggal dipilih saat checkout.
// =========================================================

class Alamat extends Model
{
    const MAKS_ALAMAT = 10;
    const LABEL = ['Rumah', 'Kos', 'Kantor', 'Kampus', 'Lainnya'];

    protected $tabel = 'alamat';

    // Daftar alamat milik user, alamat utama paling atas
    // ORDER BY is_utama DESC = alamat utama (nilai 1) tampil lebih dulu, lalu yang terbaru.
    public function daftar($userId)
    {
        return $this->db->all("SELECT * FROM alamat WHERE user_id = ? ORDER BY is_utama DESC, id DESC", 'i', [(int) $userId]);
    }

    // Ambil alamat hanya jika milik user tersebut (user A tidak bisa memakai alamat user B)
    public function milik($id, $userId)
    {
        return $this->db->one("SELECT * FROM alamat WHERE id = ? AND user_id = ?", 'ii', [(int) $id, (int) $userId]);
    }

    // alamat yang otomatis terpilih saat checkout
    public function utama($userId)
    {
        return $this->db->one("SELECT * FROM alamat WHERE user_id = ? ORDER BY is_utama DESC, id DESC LIMIT 1", 'i', [(int) $userId]);
    }

    // Tambah (id = 0) atau ubah alamat. Mengembalikan id alamat.
    // Satu method untuk dua keperluan. id = 0 berarti alamat baru, id selain 0 berarti mengubah alamat yang sudah ada.
    public function simpan($userId, array $data, $id = 0)
    {
        // data dicek dulu lewat method private di bawah
        $data = $this->validasi($data);
        $utama = !empty($data['is_utama']);
        unset($data['is_utama']);

        if ($id) {
            if (!$this->milik($id, $userId)) throw new Exception('Alamat tidak ditemukan.');
            $this->update($id, $data);
        } else {
            if ($this->count(['user_id' => (int) $userId]) >= self::MAKS_ALAMAT) {
                throw new Exception('Maksimal ' . self::MAKS_ALAMAT . ' alamat tersimpan. Hapus salah satu dulu.');
            }
            // alamat pertama otomatis jadi alamat utama
            if ($this->count(['user_id' => (int) $userId]) === 0) $utama = true;
            $id = $this->create($data + ['user_id' => (int) $userId, 'is_utama' => 0, 'created_at' => date('Y-m-d H:i:s')]);
        }
        if ($utama) $this->jadikanUtama($id, $userId);
        return $id;
    }

    public function jadikanUtama($id, $userId)
    {
        if (!$this->milik($id, $userId)) throw new Exception('Alamat tidak ditemukan.');
        // semua alamat dijadikan bukan utama dulu, baru satu yang dipilih jadi utama
        $this->db->update('alamat', ['is_utama' => 0], ['user_id' => (int) $userId]);
        $this->db->update('alamat', ['is_utama' => 1], ['id' => (int) $id]);
    }

    public function hapus($id, $userId)
    {
        $a = $this->milik($id, $userId);
        if (!$a) throw new Exception('Alamat tidak ditemukan.');
        $this->delete($id);
        // kalau alamat utama dihapus, alamat terbaru jadi utama
        if ($a['is_utama']) {
            $lain = $this->utama($userId);
            if ($lain) $this->jadikanUtama($lain['id'], $userId);
        }
    }

    // private: hanya dipakai di dalam class ini
    // nama, nomor HP, dan panjang alamat dicek sebelum disimpan
    // trim() membuang spasi di awal dan akhir. Kalau ada isian yang salah, throw Exception menghentikan proses dan pesannya tampil ke user.
    private function validasi(array $d)
    {
        $hasil = [
            'label'         => in_array($d['label'] ?? '', self::LABEL, true) ? $d['label'] : 'Lainnya',
            'nama_penerima' => trim($d['nama_penerima'] ?? ''),
            'hp_penerima'   => trim($d['hp_penerima'] ?? ''),
            'alamat'        => trim($d['alamat'] ?? ''),
            'is_utama'      => !empty($d['is_utama']),
        ];
        if (strlen($hasil['nama_penerima']) < 3) throw new Exception('Nama penerima minimal 3 karakter.');
        if (!preg_match('/^08[0-9]{8,12}$/', $hasil['hp_penerima'])) throw new Exception('Nomor HP penerima harus diawali 08 (10–14 digit).');
        if (strlen($hasil['alamat']) < 10) throw new Exception('Alamat terlalu singkat, lengkapi alamatnya.');
        return $hasil;
    }
}
