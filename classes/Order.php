<?php
// =========================================================
// classes/Order.php — order / transaksi (turunan dari Model)
// =========================================================

class Order extends Model
{
    const STATUS_MENUNGGU_BAYAR = 'menunggu_bayar';
    const STATUS_DANA_DITAHAN   = 'dana_ditahan';
    const STATUS_BARANG_DIBELI  = 'barang_dibeli';
    const STATUS_SIAP_KIRIM     = 'siap_kirim';
    const STATUS_DIKIRIM        = 'dikirim';
    const STATUS_SELESAI        = 'selesai';
    const STATUS_DIBATALKAN     = 'dibatalkan';
    const STATUS_KOMPLAIN       = 'komplain';

    protected $tabel = 'orders';

    public function milikPembeli($id, $pembeliId)
    {
        return $this->db->one("SELECT * FROM orders WHERE id = ? AND pembeli_id = ?", 'ii', [(int) $id, (int) $pembeliId]);
    }

    public function milikJastiper($id, $jastiperId)
    {
        return $this->db->one("SELECT * FROM orders WHERE id = ? AND jastiper_id = ?", 'ii', [(int) $id, (int) $jastiperId]);
    }

    public function items($id)
    {
        return $this->db->select('order_items', ['order_id' => (int) $id]);
    }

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

    public function ubahStatus($id, $status, $keterangan)
    {
        $this->update($id, ['status' => $status]);
        $this->catatStatus($id, $status, $keterangan);
    }

    public function jumlahBelumBayar($pembeliId)
    {
        return $this->count(['pembeli_id' => (int) $pembeliId, 'status' => self::STATUS_MENUNGGU_BAYAR]);
    }

    // Dana yang masih ditahan rekening bersama untuk order ini
    public static function danaDitahan(array $o)
    {
        return (float) $o['dibayar'] - (float) $o['refund'] - (float) $o['kompensasi']
             - (float) $o['tahap1'] - (float) $o['tahap2'] - (float) $o['biaya_layanan'];
    }
}
