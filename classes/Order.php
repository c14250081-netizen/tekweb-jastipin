<?php
// BAGIAN: Anggota 3
// ALUR: status order diubah lewat ubahStatus() → otomatis tercatat di riwayat
// PENJELASAN:
// Class ini mewakili pesanan. Isinya daftar status yang boleh dipakai, cara mengambil order milik sendiri, dan cara mengubah status.
// Status order berjalan berurutan: menunggu bayar, dana ditahan, barang dibeli, siap kirim, dikirim, lalu selesai.
// Aturan utamanya: setiap status berubah, riwayatnya wajib ikut dicatat. Karena itu keduanya disatukan di method ubahStatus().
// Riwayat itulah yang dilihat pembeli di halaman Lacak Order.
// =========================================================
// classes/Order.php — order / transaksi (turunan dari Model)
// =========================================================

class Order extends Model
{
    // alur normal: menunggu_bayar → dana_ditahan → barang_dibeli → siap_kirim → dikirim → selesai
    // order yang dibayar lunas tidak lewat barang_dibeli, tapi langsung ke siap_kirim
    // const = nilai tetap. Dipanggil dengan Order::STATUS_SELESAI, jadi tulisan status di semua file pasti sama.
    const STATUS_MENUNGGU_BAYAR = 'menunggu_bayar';
    const STATUS_DANA_DITAHAN   = 'dana_ditahan';
    const STATUS_BARANG_DIBELI  = 'barang_dibeli';
    const STATUS_SIAP_KIRIM     = 'siap_kirim';
    const STATUS_DIKIRIM        = 'dikirim';
    const STATUS_SELESAI        = 'selesai';
    const STATUS_DIBATALKAN     = 'dibatalkan';
    const STATUS_KOMPLAIN       = 'komplain';

    protected $tabel = 'orders';

    // "AND pembeli_id = ?" penting: ganti id di URL tidak bisa membuka order orang lain
    // Tanpa pengecekan pemilik, orang bisa membuka pesanan siapa saja hanya dengan mengganti angka id di alamat browser.
    public function milikPembeli($id, $pembeliId)
    {
        return $this->db->one("SELECT * FROM orders WHERE id = ? AND pembeli_id = ?", 'ii', [(int) $id, (int) $pembeliId]);
    }

    public function milikJastiper($id, $jastiperId)
    {
        return $this->db->one("SELECT * FROM orders WHERE id = ? AND jastiper_id = ?", 'ii', [(int) $id, (int) $jastiperId]);
    }

    // daftar barang di dalam satu order
    public function items($id)
    {
        return $this->db->select('order_items', ['order_id' => (int) $id]);
    }

    // riwayat status order
    public function riwayat($id)
    {
        return $this->db->all("SELECT * FROM order_status_log WHERE order_id = ? ORDER BY created_at DESC, id DESC", 'i', [(int) $id]);
    }

    // Riwayat status selalu dicatat setiap status berubah
    public function catatStatus($id, $status, $keterangan)
    {
        return $this->db->insert('order_status_log', [
            'order_id'   => (int) $id,
            'status'     => $status,
            'keterangan' => $keterangan,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    // dua langkah dalam satu method, jadi status tidak mungkin berubah tanpa tercatat di riwayat
    // Langkah 1 mengubah kolom status di tabel orders. Langkah 2 menambah satu baris di tabel order_status_log.
    public function ubahStatus($id, $status, $keterangan)
    {
        $this->update($id, ['status' => $status]);
        $this->catatStatus($id, $status, $keterangan);
    }

    // contoh memakai method warisan dari Model
    public function jumlahBelumBayar($pembeliId)
    {
        return $this->count(['pembeli_id' => (int) $pembeliId, 'status' => self::STATUS_MENUNGGU_BAYAR]);
    }

    // Dana yang masih ditahan rekening bersama untuk order ini
    // static = dipanggil tanpa membuat object: Order::danaDitahan($order)
    // uang masuk dikurangi semua yang sudah keluar
    // Contoh: sudah dibayar 120.000, tahap 1 cair 50.000, maka yang masih ditahan platform 70.000.
    public static function danaDitahan(array $o)
    {
        return (float) $o['dibayar'] - (float) $o['refund'] - (float) $o['kompensasi']
             - (float) $o['tahap1'] - (float) $o['tahap2'] - (float) $o['biaya_layanan'];
    }
}
