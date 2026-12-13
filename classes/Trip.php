<?php
// BAGIAN: Anggota 1
// ALUR: dipakai oleh proses/trip.php dan api/trip_status.php
// PENJELASAN:
// Class ini mewakili trip, yaitu perjalanan belanja jastiper ke satu negara. Isinya aturan status trip, kuota, dan zona ongkir.
// Status trip berjalan seperti lampu lalu lintas: open (terima pesanan), closed (berhenti terima pesanan),
// berangkat (jastiper sedang belanja), lalu selesai. Urutannya tidak bisa dilompati, dan aturannya ditulis di konstanta ALUR.
// Kuota adalah jumlah barang paling banyak yang sanggup dibawa jastiper di trip itu.
// =========================================================
// classes/Trip.php — trip / open PO (turunan dari Model)
// =========================================================

class Trip extends Model
{
    const STATUS_OPEN       = 'open';
    const STATUS_CLOSED     = 'closed';
    const STATUS_BERANGKAT  = 'berangkat';
    const STATUS_SELESAI    = 'selesai';
    const STATUS_DIBATALKAN = 'dibatalkan';

    // alur status yang boleh: open → closed → berangkat → selesai
    // contoh: trip "open" hanya boleh pindah ke "closed", tidak bisa langsung "selesai"
    const ALUR = [
        self::STATUS_OPEN      => [self::STATUS_CLOSED],
        self::STATUS_CLOSED    => [self::STATUS_OPEN, self::STATUS_BERANGKAT],
        self::STATUS_BERANGKAT => [self::STATUS_SELESAI],
    ];

    protected $tabel = 'trips';

    // Trip milik jastiper tertentu (jastiper A tidak bisa melihat trip jastiper B)
    public function milik($id, $jastiperId)
    {
        return $this->db->one("SELECT * FROM trips WHERE id = ? AND jastiper_id = ?", 'ii', [(int) $id, (int) $jastiperId]);
    }

    // true kalau perpindahan status ada di daftar ALUR
    // Contoh: bolehUbahStatus('open', 'selesai') hasilnya false, karena dari open hanya boleh ke closed.
    public function bolehUbahStatus($dari, $ke)
    {
        return in_array($ke, self::ALUR[$dari] ?? [], true);
    }

    // kuota dihitung dari jumlah barang di order yang tidak batal. Tidak disimpan sebagai angka,
    // jadi saat order dibatalkan kuotanya otomatis kembali
    // is_temuan = 0 → barang Live Jastip tidak ikut memakai kuota trip
    // SUM(oi.qty) = menjumlahkan semua barang yang dipesan. COALESCE(..., 0) = kalau belum ada pesanan, hasilnya 0, bukan kosong.
    public function kuotaTerpakai($id)
    {
        return (int) $this->db->val("SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi
            JOIN orders o ON o.id = oi.order_id JOIN barang b ON b.id = oi.barang_id
            WHERE o.trip_id = ? AND o.status <> 'dibatalkan' AND b.is_temuan = 0", 'i', [(int) $id]);
    }

    public function sisaKuota($id)
    {
        $trip = $this->find($id);
        // max(0, ...) supaya sisa kuota tidak pernah minus
        return $trip ? max(0, (int) $trip['kuota'] - $this->kuotaTerpakai($id)) : 0;
    }

    // dipakai untuk menentukan trip boleh dihapus atau tidak
    public function punyaOrder($id)
    {
        return $this->db->count('orders', ['trip_id' => (int) $id]) > 0;
    }

    // Zona ongkir juga dikelola lewat object Trip
    // id zona 0 → tambah zona baru, selain itu → ubah zona yang ada
    // Zona ongkir = tarif kirim tetap per wilayah, misalnya Jabodetabek 15.000. Pembeli langsung tahu ongkirnya saat checkout.
    public function simpanZona($tripId, $nama, $tarif, $zonaId = 0)
    {
        $data = ['nama_zona' => $nama, 'tarif' => (float) $tarif];
        if ($zonaId) {
            return $this->db->update('zona_ongkir', $data, ['id' => (int) $zonaId, 'trip_id' => (int) $tripId]);
        }
        return $this->db->insert('zona_ongkir', $data + ['trip_id' => (int) $tripId]);
    }

    public function hapusZona($tripId, $zonaId)
    {
        return $this->db->delete('zona_ongkir', ['id' => (int) $zonaId, 'trip_id' => (int) $tripId]);
    }
}
