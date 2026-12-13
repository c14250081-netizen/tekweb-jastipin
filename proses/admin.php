<?php
// BAGIAN: Anggota 3 (aksi struk & foto: Anggota 2, aksi order_verifikasi: Anggota 4)
// ALUR: admin menekan tombol → input "aksi" menentukan prosesnya → status diperbarui
// =========================================================
// proses/admin.php — aksi admin platform (POST)
//   user_status, bayar_verifikasi, struk_verifikasi,
//   order_verifikasi (pencairan tahap 1), foto_tolak
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
wajib_post();
// hanya admin yang boleh menjalankan file ini
cek_login($conn, ['admin']);
$aksi = post('aksi');

try {
    // ---------- Verifikasi jastiper, bekukan, blokir ----------
    // [Anggota 3]
    if ($aksi === 'user_status') {
        $u = db_one($conn, "SELECT * FROM users WHERE id = ? AND role <> 'admin'", 'i', [(int) post('id')]);
        if (!$u) throw new Exception('Pengguna tidak ditemukan.');
        $status = post('status');
        $userModel->ubahStatus($u['id'], $status);   // validasi status ada di class User
        $pesan = [
            'aktif' => $u['status'] === 'menunggu' ? 'Jastiper disetujui dengan badge Baru.' : 'Akun diaktifkan.',
            'ditolak' => 'Pendaftaran jastiper ditolak.',
            'dibekukan' => 'Akun dibekukan sementara.',
            'diblokir' => 'Akun diblokir. Email, HP, dan rekening tidak bisa dipakai daftar ulang.',
        ][$status];
        set_flash('success', $u['nama'] . ': ' . $pesan);
        kembali('admin/users.php');
    }

    // ---------- Verifikasi pembayaran (rekening bersama) ----------
    // [Anggota 3]
    if ($aksi === 'bayar_verifikasi') {
        // hanya pembayaran "menunggu", jadi satu pembayaran tidak bisa diverifikasi dua kali
        $p = db_one($conn, "SELECT * FROM payments WHERE id = ? AND status = 'menunggu'", 'i', [(int) post('id')]);
        if (!$p) throw new Exception('Pembayaran tidak ditemukan / sudah diverifikasi.');
        $o = ambil_order($conn, $p['order_id']);
        $hasil = post('hasil');
        $catatan = post('catatan');
        // payments dan orders harus berubah bersamaan, maka dibungkus transaksi
        $conn->begin_transaction();
        // VALID: uang masuk ke kolom "dibayar" dan ditahan platform (rekening bersama)
        if ($hasil === 'valid') {
            db_exec($conn, "UPDATE payments SET status = 'valid', catatan = ?, verified_at = ? WHERE id = ?", 'ssi', [$catatan, sekarang(), $p['id']]);
            // pelunasan → order siap dikirim
            if ($p['jenis'] === 'pelunasan') {
                db_exec($conn, "UPDATE orders SET dibayar = dibayar + ?, pelunasan = 0, batas_bayar = NULL WHERE id = ?", 'di', [$p['nominal'], $o['id']]);
                ubah_status_order($conn, $o['id'], 'siap_kirim', 'Pelunasan ' . rupiah($p['nominal']) . ' diverifikasi admin. Dana pelunasan ditahan, siap dikirim.');
            // pembayaran pertama (DP / lunas) → status jadi dana_ditahan
            } else {
                $pelunasan = $p['jenis'] === 'lunas' ? 0 : $o['pelunasan'];
                db_exec($conn, "UPDATE orders SET dibayar = dibayar + ?, pelunasan = ?, batas_bayar = NULL WHERE id = ?", 'ddi', [$p['nominal'], $pelunasan, $o['id']]);
                ubah_status_order($conn, $o['id'], 'dana_ditahan', 'Pembayaran ' . ($p['jenis'] === 'dp' ? 'DP' : 'lunas') . ' ' . rupiah($p['nominal']) . ' diverifikasi. Dana ditahan platform & kuota terkunci.');
            }
            $msg = 'Pembayaran ' . $o['kode'] . ' valid.';
        // DITOLAK: status order tetap, pembeli boleh kirim bukti lagi sebelum batas waktu
        } else {
            db_exec($conn, "UPDATE payments SET status = 'ditolak', catatan = ?, verified_at = ? WHERE id = ?", 'ssi', [$catatan ?: 'Transfer tidak ditemukan', sekarang(), $p['id']]);
            log_status($conn, $o['id'], $o['status'], 'Pembayaran ditolak admin: ' . ($catatan ?: 'transfer tidak ditemukan') . '. Silakan kirim ulang sebelum batas waktu.');
            $msg = 'Pembayaran ' . $o['kode'] . ' ditolak.';
        }
        $conn->commit();
        set_flash('success', $msg);
        redirect('admin/pembayaran.php');
    }

    // ---------- Verifikasi struk ----------
    // [Anggota 2] struk ditolak → barang dari struk itu tidak dihitung, pembagian FIFO diulang
    if ($aksi === 'struk_verifikasi') {
        $s = db_one($conn, "SELECT * FROM pembelian WHERE id = ? AND status = 'menunggu'", 'i', [(int) post('id')]);
        if (!$s) throw new Exception('Struk tidak ditemukan.');
        $hasil = post('hasil') === 'valid' ? 'valid' : 'ditolak';
        $conn->begin_transaction();
        db_exec($conn, "UPDATE pembelian SET status = ?, catatan = ? WHERE id = ?", 'ssi', [$hasil, post('catatan'), $s['id']]);
        if ($hasil === 'ditolak') realokasi_trip($conn, $s['trip_id']); // barang dari struk ditolak tidak dihitung
        $conn->commit();
        set_flash('success', 'Struk ' . ($hasil === 'valid' ? 'valid.' : 'ditolak, alokasi dihitung ulang.'));
        redirect('admin/pembelian.php');
    }

    // ---------- Verifikasi pembelian per order → pencairan tahap 1 ----------
    // [Anggota 4] proses_tahap1() mencairkan 50% ke jastiper
    if ($aksi === 'order_verifikasi') {
        $o = ambil_order($conn, (int) post('order_id'));
        if (!$o) throw new Exception('Order tidak ditemukan.');
        if (subtotal_berhasil($conn, $o['id']) > 0 && !$o['foto_bukti']) throw new Exception('Foto barang berlabel kode order belum diupload jastiper.');
        $conn->begin_transaction();
        $ket = proses_tahap1($conn, $o['id']);
        $conn->commit();
        set_flash('success', $o['kode'] . ': ' . $ket);
        redirect('admin/pembelian.php');
    }

    // [Anggota 2] foto tidak sesuai → jastiper harus upload ulang, dana belum cair
    if ($aksi === 'foto_tolak') {
        $o = ambil_order($conn, (int) post('order_id'));
        if (!$o) throw new Exception('Order tidak ditemukan.');
        db_exec($conn, "UPDATE orders SET foto_status = 'ditolak' WHERE id = ?", 'i', [$o['id']]);
        log_status($conn, $o['id'], $o['status'], 'Foto bukti ditolak admin: ' . (post('catatan') ?: 'tidak sesuai') . '. Jastiper perlu upload ulang.');
        set_flash('success', 'Foto bukti ' . $o['kode'] . ' ditolak.');
        redirect('admin/pembelian.php');
    }

    throw new Exception('Aksi tidak dikenal.');
} catch (Throwable $ex) {
    try { $conn->rollback(); } catch (Throwable $t) {}
    set_flash('error', $ex->getMessage());
    kembali('admin/dashboard.php');
}
