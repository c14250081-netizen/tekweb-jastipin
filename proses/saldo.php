<?php
// BAGIAN: Anggota 4
// ALUR: jastiper mengajukan → saldo langsung dikurangi → admin transfer dan upload bukti, atau menolak (saldo kembali)
// PENJELASAN:
// File ini mengurus penarikan saldo. Ada 3 aksi: tarik (jastiper mengajukan), batal (jastiper membatalkan), dan proses (admin menindaklanjuti).
// Saldo langsung dikurangi saat diajukan, bukan saat ditransfer, supaya uang yang sama tidak bisa diajukan dua kali.
// Kalau dibatalkan jastiper atau ditolak admin, saldonya dikembalikan dan dua-duanya tercatat di mutasi.
// =========================================================
// proses/saldo.php — penarikan saldo (POST)
//   tarik, batal (jastiper) · proses (admin)
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
wajib_post();
$aksi = post('aksi');

try {
    // AKSI TARIK: oleh jastiper
    if ($aksi === 'tarik') {
        $user = cek_login($conn, ['jastiper']);
        $nominal = (float) post('nominal');
        if ($nominal < 10000) throw new Exception('Minimal penarikan Rp10.000.');
        $conn->begin_transaction();
        // FOR UPDATE = saldo dikunci, supaya dua penarikan bersamaan tidak melebihi saldo
        $saldo = (float) db_val($conn, "SELECT saldo FROM users WHERE id = ? FOR UPDATE", 'i', [$user['id']]);
        if ($nominal > $saldo) throw new Exception('Saldo tidak cukup.');
        $id = db_insert($conn, "INSERT INTO penarikan (jastiper_id, nominal, status, created_at) VALUES (?,?, 'diajukan', ?)", 'ids', [$user['id'], $nominal, sekarang()]);
        // nominal minus: saldo langsung berkurang saat diajukan, jadi uang yang sama tidak bisa diajukan dua kali
        tambah_mutasi($conn, $user['id'], null, 'penarikan', -$nominal, 'Penarikan saldo #' . $id);
        $conn->commit();
        set_flash('success', 'Penarikan ' . rupiah($nominal) . ' diajukan. Admin akan mentransfer ke rekening Anda.');
        redirect('jastiper/saldo.php');
    }

    // AKSI BATAL: hanya selama admin belum memproses, saldo dikembalikan
    if ($aksi === 'batal') {
        $user = cek_login($conn, ['jastiper']);
        $p = db_one($conn, "SELECT * FROM penarikan WHERE id = ? AND jastiper_id = ? AND status = 'diajukan'", 'ii', [(int) post('id'), $user['id']]);
        if (!$p) throw new Exception('Penarikan tidak bisa dibatalkan.');
        $conn->begin_transaction();
        db_exec($conn, "UPDATE penarikan SET status = 'dibatalkan' WHERE id = ?", 'i', [$p['id']]);
        tambah_mutasi($conn, $user['id'], null, 'penarikan_batal', $p['nominal'], 'Pembatalan penarikan #' . $p['id']);
        $conn->commit();
        set_flash('success', 'Penarikan dibatalkan, saldo dikembalikan.');
        redirect('jastiper/saldo.php');
    }

    // AKSI PROSES: oleh admin
    // diproses = admin sudah melihat dan sedang mentransfer. selesai = sudah ditransfer, wajib ada foto bukti. ditolak = saldo dikembalikan.
    if ($aksi === 'proses') {
        cek_login($conn, ['admin']);
        $p = db_one($conn, "SELECT * FROM penarikan WHERE id = ?", 'i', [(int) post('id')]);
        if (!$p || !in_array($p['status'], ['diajukan', 'diproses'])) throw new Exception('Penarikan tidak valid.');
        $status = post('status');
        $catatan = post('catatan');
        $conn->begin_transaction();
        if ($status === 'diproses') {
            db_exec($conn, "UPDATE penarikan SET status = 'diproses', catatan = ? WHERE id = ?", 'si', [$catatan, $p['id']]);
        } elseif ($status === 'selesai') {
            $bukti = upload_gambar('bukti', 'penarikan', true);
            db_exec($conn, "UPDATE penarikan SET status = 'selesai', bukti = ?, catatan = ? WHERE id = ?", 'ssi', [$bukti, $catatan ?: 'Sudah ditransfer', $p['id']]);
        } elseif ($status === 'ditolak') {
            db_exec($conn, "UPDATE penarikan SET status = 'ditolak', catatan = ? WHERE id = ?", 'si', [$catatan, $p['id']]);
            tambah_mutasi($conn, $p['jastiper_id'], null, 'penarikan_batal', $p['nominal'], 'Penarikan #' . $p['id'] . ' ditolak admin');
        } else {
            throw new Exception('Status tidak dikenal.');
        }
        $conn->commit();
        set_flash('success', 'Penarikan diperbarui.');
        redirect('admin/penarikan.php');
    }

    throw new Exception('Aksi tidak dikenal.');
} catch (Throwable $ex) {
    try { $conn->rollback(); } catch (Throwable $t) {}
    set_flash('error', $ex->getMessage());
    kembali();
}
