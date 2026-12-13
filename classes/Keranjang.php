<?php
// BAGIAN: Anggota 3
// ALUR: AJAX keranjang → tabel keranjang → disalin ke session
// PENJELASAN:
// Class ini menyimpan isi keranjang di tabel database, bukan hanya di browser.
// Karena itu keranjang tidak hilang walaupun pembeli logout, menutup browser, atau login dari perangkat lain.
// Supaya halaman lain tidak perlu bertanya ke database terus, isinya juga disalin ke session selama pembeli login.
// Jadi database adalah tempat simpan tetapnya, session adalah salinan yang cepat dibaca.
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
    // hasilnya misal [12 => 2, 15 => 1], artinya barang 12 ada 2 pcs, barang 15 ada 1 pcs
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
    // Kenapa tidak dihapus semua lalu diisi ulang? Karena catatan per barang (warna, ukuran) ikut hilang kalau barisnya dihapus.
    public function simpan($userId, array $items)
    {
        $userId = (int) $userId;
        // bandingkan isi lama di database dengan isi baru, lalu ubah yang berbeda saja
        $lama = $this->ambil($userId);
        foreach ($lama as $bid => $qty) {
            // ada di database tapi sudah tidak ada di keranjang → DELETE
            if (!isset($items[$bid])) {
                $this->db->delete($this->tabel, ['user_id' => $userId, 'barang_id' => (int) $bid]);
            }
        }
        foreach ($items as $bid => $qty) {
            // barang baru → INSERT
            if (!isset($lama[$bid])) {
                $this->db->insert($this->tabel, ['user_id' => $userId, 'barang_id' => (int) $bid, 'qty' => (int) $qty]);
            // barang sama tapi jumlahnya berubah → UPDATE
            } elseif ($lama[$bid] !== (int) $qty) {
                $this->db->update($this->tabel, ['qty' => (int) $qty], ['user_id' => $userId, 'barang_id' => (int) $bid]);
            }
        }
    }

    // Catatan per barang (warna/ukuran/varian cadangan) → [barang_id => catatan]
    // Catatan = pesan pembeli ke jastiper, misalnya "warna hitam ukuran M". Nanti muncul di Daftar Belanja jastiper.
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
        // catatan dipotong maksimal 200 karakter
        $catatan = mb_substr(trim((string) $catatan), 0, 200);
        $this->db->update($this->tabel, ['catatan' => $catatan], ['user_id' => (int) $userId, 'barang_id' => (int) $barangId]);
        return $catatan;
    }

    public function kosongkan($userId)
    {
        $this->db->delete($this->tabel, ['user_id' => (int) $userId]);
    }
}
