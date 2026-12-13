<?php
// BAGIAN: Anggota 4
// ALUR: pengguna membuat laporan → admin memutuskan → untuk komplain, dana direfund atau dicairkan
// PENJELASAN:
// File ini mengurus laporan dan keputusan admin. Ada 3 aksi: buat laporan, tarik laporan, dan putuskan (khusus admin).
// Untuk komplain, keputusan admin langsung menggerakkan uang. Komplain diterima = sisa dana kembali ke pembeli,
// komplain ditolak = tahap 2 cair ke jastiper.
// Untuk laporan biasa, yang dicatat hanya valid atau tidak. Laporan valid membuat jastiper kehilangan badge Terpercaya.
// =========================================================
// proses/laporan.php — laporan antar pengguna
//   buat, tarik (pelapor) · putuskan (admin)
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
wajib_post();
$aksi = post('aksi');

try {
    // AKSI BUAT: oleh pembeli atau jastiper
    if ($aksi === 'buat') {
        $user = cek_login($conn, ['pembeli', 'jastiper']);
        $terlapor = (int) post('terlapor_id');
        $order_id = (int) post('order_id') ?: null;
        $judul = post('judul');
        $isi = post('isi');
        if (!$terlapor || $terlapor === (int) $user['id']) throw new Exception('Pilih pihak yang dilaporkan.');
        if ($judul === '' || strlen($isi) < 10) throw new Exception('Lengkapi judul dan kronologi (min. 10 karakter).');
        // order yang dilampirkan harus memang milik pelapor, kalau bukan diabaikan
        if ($order_id && !db_val($conn, "SELECT COUNT(*) FROM orders WHERE id = ? AND (pembeli_id = ? OR jastiper_id = ?)", 'iii', [$order_id, $user['id'], $user['id']])) {
            $order_id = null;
        }
        // OOP: $db->insert('tabel', [kolom => nilai]) seperti contoh di materi
        $db->insert('laporan', [
            'pelapor_id' => (int) $user['id'], 'terlapor_id' => $terlapor, 'order_id' => $order_id,
            'jenis' => 'laporan', 'judul' => $judul, 'isi' => $isi, 'status' => 'menunggu', 'created_at' => sekarang(),
        ]);
        set_flash('success', 'Laporan terkirim. Admin akan memvalidasinya.');
        redirect('laporan_saya.php');
    }

    // AKSI TARIK: membatalkan laporan sendiri, hanya selama masih menunggu
    if ($aksi === 'tarik') {
        $user = cek_login($conn, ['pembeli', 'jastiper']);
        $n = db_exec($conn, "UPDATE laporan SET status = 'ditarik' WHERE id = ? AND pelapor_id = ? AND status = 'menunggu' AND jenis = 'laporan'", 'ii', [(int) post('id'), $user['id']]);
        set_flash($n ? 'success' : 'error', $n ? 'Laporan ditarik.' : 'Laporan tidak bisa ditarik.');
        redirect('laporan_saya.php');
    }

    // ADMIN: putuskan laporan / komplain
    if ($aksi === 'putuskan') {
        cek_login($conn, ['admin']);
        $l = db_one($conn, "SELECT * FROM laporan WHERE id = ?", 'i', [(int) post('id')]);
        if (!$l || $l['status'] !== 'menunggu') throw new Exception('Laporan tidak ditemukan atau sudah diputuskan.');
        $catatan = post('catatan_admin');
        $conn->begin_transaction();

        // KOMPLAIN = menyangkut uang satu order, jadi dananya ikut diputuskan
        if ($l['jenis'] === 'komplain') {
            $keputusan = post('keputusan') === 'refund' ? 'refund' : 'cair';
            $o = ambil_order($conn, $l['order_id']);
            if ($o && $o['status'] === 'komplain') {
                // refund = sisa dana kembali ke pembeli, cair = dana tahap 2 ke jastiper
                if ($keputusan === 'refund') {
                    batalkan_order($conn, $o, 'Komplain diterima admin: dana yang ditahan dikembalikan ke pembeli.');
                } else {
                    cair_tahap2($conn, $o['id'], 'Komplain ditolak admin, dana dicairkan ke jastiper.');
                }
            }
            $status = $keputusan === 'refund' ? 'valid' : 'tidak_valid';
            db_exec($conn, "UPDATE laporan SET status = ?, keputusan = ?, catatan_admin = ? WHERE id = ?", 'sssi', [$status, $keputusan, $catatan, $l['id']]);
        } else {
            $status = post('status') === 'valid' ? 'valid' : 'tidak_valid';
            db_exec($conn, "UPDATE laporan SET status = ?, catatan_admin = ? WHERE id = ?", 'ssi', [$status, $catatan, $l['id']]);
        }
        $conn->commit();
        set_flash('success', 'Keputusan laporan disimpan.');
        redirect('admin/laporan.php');
    }

    throw new Exception('Aksi tidak dikenal.');
} catch (Throwable $ex) {
    try { $conn->rollback(); } catch (Throwable $t) {}
    set_flash('error', $ex->getMessage());
    kembali();
}
