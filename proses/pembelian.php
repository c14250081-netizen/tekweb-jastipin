<?php
// BAGIAN: Anggota 2
// ALUR: simpan struk → realokasi_trip() membagi barang → finalisasi → upload foto bukti per order
// PENJELASAN:
// File ini memproses belanjaan jastiper. Ada 5 aksi: simpan struk, hapus struk, selesai belanja, upload foto barang, dan hapus foto.
// Alurnya: struk disimpan, sistem membagi barang ke order dengan FIFO, jastiper menekan selesai belanja,
// lalu mengunggah foto tiap barang yang sudah ditempel label kode order. Setelah itu giliran admin memeriksa.
// Setiap struk ditambah, dikoreksi, atau dihapus, pembagiannya dihitung ulang dari awal supaya selalu benar.
// =========================================================
// proses/pembelian.php — struk & foto bukti per order (POST)
//   simpan (create/koreksi struk), hapus, finalisasi,
//   foto_upload, foto_hapus
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
wajib_post();
$user = cek_login($conn, ['jastiper']);
$aksi = post('aksi');

try {
    // AKSI SIMPAN: struk baru atau koreksi struk
    if ($aksi === 'simpan') {
        $trip_id = (int) post('trip_id');
        $t = db_one($conn, "SELECT * FROM trips WHERE id = ? AND jastiper_id = ?", 'ii', [$trip_id, $user['id']]);
        if (!$t || !in_array($t['status'], ['closed', 'berangkat', 'selesai'])) throw new Exception('Struk hanya bisa diupload setelah PO ditutup.');
        $id = (int) post('id');
        $total_struk = (float) post('total_struk');

        // rincian barang jastip dari struk
        $detail = [];
        $total_rincian = 0;
        // barang_id[], qty[], dan harga[] adalah 3 array sejajar: indeks yang sama = baris yang sama
        foreach ((array) ($_POST['barang_id'] ?? []) as $i => $bid) {
            $bid = (int) $bid;
            $qty = (int) ($_POST['qty'][$i] ?? 0);
            $harga = (float) ($_POST['harga'][$i] ?? 0);
            if (!$bid || $qty < 1) continue;
            if (!db_val($conn, "SELECT COUNT(*) FROM barang WHERE id = ? AND trip_id = ?", 'ii', [$bid, $trip_id])) throw new Exception('Barang tidak valid.');
            $detail[] = [$bid, $qty, $harga];
            $total_rincian += $qty * $harga;
        }
        if (!$detail) throw new Exception('Isi minimal satu rincian barang jastip.');
        // pengaman: rincian tidak boleh lebih besar dari total di struk
        if ($total_rincian > $total_struk) throw new Exception('Total rincian (' . rupiah($total_rincian) . ') melebihi total struk.');

        // struk, rincian, dan pembagian barang harus berhasil semua
        // Kalau rincian barang gagal disimpan, struknya ikut batal, jadi tidak ada struk tanpa isi.
        $conn->begin_transaction();
        if ($id) {
            $lama = db_one($conn, "SELECT * FROM pembelian WHERE id = ? AND jastiper_id = ? AND status = 'menunggu'", 'ii', [$id, $user['id']]);
            if (!$lama) throw new Exception('Struk tidak bisa dikoreksi (sudah diverifikasi).');
            $foto = upload_gambar('foto_struk', 'struk');
            if ($foto) hapus_file($lama['foto_struk']);
            db_exec($conn, "UPDATE pembelian SET nama_toko = ?, total_struk = ?, foto_struk = COALESCE(?, foto_struk) WHERE id = ?", 'sdsi', [post('nama_toko'), $total_struk, $foto, $id]);
            // koreksi: rincian lama dibuang, lalu diisi ulang dengan yang baru
            db_exec($conn, "DELETE FROM pembelian_detail WHERE pembelian_id = ?", 'i', [$id]);
        } else {
            $foto = upload_gambar('foto_struk', 'struk', true);
            $id = db_insert($conn, "INSERT INTO pembelian (trip_id, jastiper_id, nama_toko, foto_struk, total_struk, status, created_at) VALUES (?,?,?,?,?, 'menunggu', ?)",
                'iissds', [$trip_id, $user['id'], post('nama_toko'), $foto, $total_struk, sekarang()]);
        }
        foreach ($detail as [$bid, $qty, $harga]) {
            db_exec($conn, "INSERT INTO pembelian_detail (pembelian_id, barang_id, qty, harga) VALUES (?,?,?,?)", 'iiid', [$id, $bid, $qty, $harga]);
        }
        realokasi_trip($conn, $trip_id);   // alokasi otomatis FIFO
        $conn->commit();
        set_flash('success', 'Struk disimpan & barang dialokasikan otomatis ke order sesuai urutan waktu order.');
        redirect('jastiper/pembelian.php?trip=' . $trip_id);
    }

    // AKSI HAPUS: hanya struk yang belum diverifikasi admin, lalu pembagian dihitung ulang
    if ($aksi === 'hapus') {
        $s = db_one($conn, "SELECT * FROM pembelian WHERE id = ? AND jastiper_id = ?", 'ii', [(int) post('id'), $user['id']]);
        if (!$s || $s['status'] !== 'menunggu') throw new Exception('Struk yang sudah diverifikasi tidak bisa dihapus.');
        $conn->begin_transaction();
        db_exec($conn, "DELETE FROM pembelian WHERE id = ?", 'i', [$s['id']]);
        realokasi_trip($conn, $s['trip_id']);
        $conn->commit();
        hapus_file($s['foto_struk']);
        set_flash('success', 'Struk dihapus, alokasi dihitung ulang.');
        redirect('jastiper/pembelian.php?trip=' . $s['trip_id']);
    }

    // AKSI FINALISASI: belanja dinyatakan selesai, barang yang kurang ditandai gagal dibeli
    if ($aksi === 'finalisasi') {
        $trip_id = (int) post('trip_id');
        if (!db_val($conn, "SELECT COUNT(*) FROM trips WHERE id = ? AND jastiper_id = ?", 'ii', [$trip_id, $user['id']])) throw new Exception('Trip tidak ditemukan.');
        $conn->begin_transaction();
        realokasi_trip($conn, $trip_id);
        $n = finalisasi_belanja($conn, $trip_id);
        $conn->commit();
        set_flash('success', "$n order selesai dibelanjakan. Upload foto barang berlabel kode order agar admin bisa memverifikasi & mencairkan tahap 1.");
        redirect('jastiper/pesanan.php?filter=foto');
    }

    // ---------- Foto bukti per order ----------
    // foto barang dengan label kode order = bukti untuk admin bahwa barangnya benar-benar dibeli
    if ($aksi === 'foto_upload') {
        $o = db_one($conn, "SELECT * FROM orders WHERE id = ? AND jastiper_id = ?", 'ii', [(int) post('order_id'), $user['id']]);
        if (!$o || $o['status'] !== 'dana_ditahan' || $o['foto_status'] === 'valid') throw new Exception('Foto hanya bisa diupload/diganti sebelum diverifikasi.');
        $foto = upload_gambar('foto', 'foto_order', true);
        hapus_file($o['foto_bukti']);
        db_exec($conn, "UPDATE orders SET foto_bukti = ?, foto_status = 'menunggu' WHERE id = ?", 'si', [$foto, $o['id']]);
        log_status($conn, $o['id'], $o['status'], 'Jastiper mengupload foto barang berlabel kode order.');
        set_flash('success', 'Foto bukti untuk ' . $o['kode'] . ' diupload.');
        kembali('jastiper/pesanan.php');
    }

    if ($aksi === 'foto_hapus') {
        $o = db_one($conn, "SELECT * FROM orders WHERE id = ? AND jastiper_id = ?", 'ii', [(int) post('order_id'), $user['id']]);
        if (!$o || $o['foto_status'] === 'valid') throw new Exception('Foto yang sudah diverifikasi tidak bisa dihapus.');
        hapus_file($o['foto_bukti']);
        db_exec($conn, "UPDATE orders SET foto_bukti = NULL, foto_status = 'belum' WHERE id = ?", 'i', [$o['id']]);
        set_flash('success', 'Foto dihapus.');
        kembali('jastiper/pesanan.php');
    }

    throw new Exception('Aksi tidak dikenal.');
} catch (Throwable $ex) {
    try { $conn->rollback(); } catch (Throwable $t) {}
    set_flash('error', $ex->getMessage());
    kembali('jastiper/pembelian.php');
}
