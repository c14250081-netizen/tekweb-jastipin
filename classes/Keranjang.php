<?php
// =========================================================
// classes/Keranjang.php — keranjang pembeli disimpan di database
// (turunan dari Model) supaya isinya tidak hilang saat logout.
// Selama login, isi keranjang juga disalin ke $_SESSION['keranjang']
// agar halaman lain cukup membaca session.
// =========================================================

class Keranjang extends Model
{
    protected $tabel = 'keranjang';

    // READ: isi keranjang user → [barang_id => qty]
    public function ambil($userId)
    {
        $items = [];
        $rows = $this->db->all("SELECT barang_id, qty FROM keranjang WHERE user_id = ? ORDER BY created_at, barang_id", 'i', [(int) $userId]);
        foreach ($rows as $r) {
            $items[(int) $r['barang_id']] = (int) $r['qty'];
        }
        return $items;
    }

    // CREATE / UPDATE / DELETE: samakan isi tabel dengan isi keranjang terbaru
    public function simpan($userId, array $items)
    {
        $userId = (int) $userId;
        $lama = $this->ambil($userId);
        foreach ($lama as $bid => $qty) {
            if (!isset($items[$bid])) {
                $this->db->delete($this->tabel, ['user_id' => $userId, 'barang_id' => (int) $bid]);
            }
        }
        foreach ($items as $bid => $qty) {
            if (!isset($lama[$bid])) {
                $this->db->insert($this->tabel, ['user_id' => $userId, 'barang_id' => (int) $bid, 'qty' => (int) $qty]);
            } elseif ($lama[$bid] !== (int) $qty) {
                $this->db->update($this->tabel, ['qty' => (int) $qty], ['user_id' => $userId, 'barang_id' => (int) $bid]);
            }
        }
    }

    // Catatan per barang (warna/ukuran/varian cadangan) → [barang_id => catatan]
    public function daftarCatatan($userId)
    {
        $hasil = [];
        foreach ($this->db->all("SELECT barang_id, catatan FROM keranjang WHERE user_id = ? AND catatan IS NOT NULL AND catatan <> ''", 'i', [(int) $userId]) as $r) {
            $hasil[(int) $r['barang_id']] = $r['catatan'];
        }
        return $hasil;
    }

    public function simpanCatatan($userId, $barangId, $catatan)
    {
        $catatan = mb_substr(trim((string) $catatan), 0, 200);
        $this->db->update($this->tabel, ['catatan' => $catatan], ['user_id' => (int) $userId, 'barang_id' => (int) $barangId]);
        return $catatan;
    }

    public function kosongkan($userId)
    {
        $this->db->delete($this->tabel, ['user_id' => (int) $userId]);
    }
}
