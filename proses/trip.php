<?php
// BAGIAN: Anggota 1
// ALUR: form dari trip_form.php / trip_kelola.php → cek trip milik sendiri → simpan → redirect
// PENJELASAN:
// File ini menyimpan semua perubahan trip dari jastiper. Ada 5 aksi: simpan trip, hapus trip, batalkan trip, simpan zona, dan hapus zona.
// Hapus dan batal itu berbeda. Hapus hanya untuk trip yang belum pernah punya order, datanya benar-benar hilang.
// Batal untuk trip yang sudah punya order: datanya tetap ada, statusnya dibatalkan, dan uang semua pembeli dikembalikan penuh.
// Setiap aksi memanggil trip_saya() dulu untuk memastikan trip itu memang milik jastiper yang login.
// =========================================================
// proses/trip.php — CRUD trip & zona ongkir (POST)
//   simpan, hapus, batal, zona_simpan, zona_hapus
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
wajib_post();
$user = cek_login($conn, ['jastiper']);
// 3 penjaga: harus POST, harus jastiper, dan harus sudah diverifikasi admin
wajib_jastiper_aktif($user);
$aksi = post('aksi');

// pastikan trip milik jastiper yang login
// dipanggil supaya jastiper tidak bisa mengubah trip orang lain lewat id
function trip_saya($conn, $id, $user)
{
    $t = db_one($conn, "SELECT * FROM trips WHERE id = ? AND jastiper_id = ?", 'ii', [$id, $user['id']]);
    if (!$t) throw new Exception('Trip tidak ditemukan.');
    return $t;
}

try {
    // AKSI SIMPAN: dipakai untuk buat baru (id = 0) dan edit (id > 0)
    if ($aksi === 'simpan') {
        $id = (int) post('id');
        // Semua isian dikumpulkan di satu array supaya mudah diperiksa. (int) memaksa kuota menjadi angka bulat.
        $d = [
            'judul' => post('judul'), 'tujuan' => post('tujuan'), 'deskripsi' => post('deskripsi'),
            'tgl_buka' => post('tgl_buka'), 'tgl_tutup' => post('tgl_tutup'), 'tgl_berangkat' => post('tgl_berangkat'),
            'kuota' => (int) post('kuota'),
        ];
        if ($d['judul'] === '' || $d['tujuan'] === '') throw new Exception('Judul dan tujuan wajib diisi.');
        // validasi ulang di server: buka, lalu tutup, lalu berangkat
        if ($d['tgl_tutup'] < $d['tgl_buka'] || $d['tgl_berangkat'] < $d['tgl_tutup']) throw new Exception('Urutan tanggal tidak valid (buka ≤ tutup ≤ berangkat).');
        if ($d['kuota'] < 1) throw new Exception('Kuota minimal 1.');

        if ($id) {
            $t = trip_saya($conn, $id, $user);
            $terpakai = kuota_terpakai($conn, $id);
            // kuota tidak boleh diturunkan di bawah jumlah yang sudah dipesan
            if ($d['kuota'] < $terpakai) throw new Exception("Kuota tidak boleh lebih kecil dari yang sudah dipesan ($terpakai).");
            // UPDATE dengan prepared statement: tiap tanda tanya diisi berurutan dari array di bawahnya
            db_exec($conn, "UPDATE trips SET judul=?, tujuan=?, deskripsi=?, tgl_buka=?, tgl_tutup=?, tgl_berangkat=?, kuota=? WHERE id=?", 'ssssssii',
                [$d['judul'], $d['tujuan'], $d['deskripsi'], $d['tgl_buka'], $d['tgl_tutup'], $d['tgl_berangkat'], $d['kuota'], $id]);
            $cover = upload_gambar('cover', 'trip');
            if ($cover) {
                if ($t['cover'] && strpos($t['cover'], 'trip/') === 0 && db_val($conn, "SELECT COUNT(*) FROM trips WHERE cover = ?", 's', [$t['cover']]) <= 1) hapus_file($t['cover']);
                db_exec($conn, "UPDATE trips SET cover = ? WHERE id = ?", 'si', [$cover, $id]);
            }
            // buka lagi PO jika tanggal tutup diperpanjang dan kuota masih ada
            if ($t['status'] === 'closed' && $d['tgl_tutup'] >= date('Y-m-d') && sisa_kuota($conn, $id) > 0) {
                db_exec($conn, "UPDATE trips SET status = 'open' WHERE id = ?", 'i', [$id]);
            }
            set_flash('success', 'Trip diperbarui.');
        } else {
            // trip baru dan 4 zona ongkirnya harus tersimpan bersamaan
            $conn->begin_transaction();
            $cover = upload_gambar('cover', 'trip');
            $id = db_insert($conn, "INSERT INTO trips (jastiper_id, judul, tujuan, deskripsi, cover, tgl_buka, tgl_tutup, tgl_berangkat, kuota, status, created_at) VALUES (?,?,?,?,?,?,?,?,?, 'open', ?)",
                'isssssssis', [$user['id'], $d['judul'], $d['tujuan'], $d['deskripsi'], $cover, $d['tgl_buka'], $d['tgl_tutup'], $d['tgl_berangkat'], $d['kuota'], sekarang()]);
            // zona ongkir bawaan dibuat otomatis, jastiper tinggal mengubah kalau perlu
            foreach (['Jabodetabek' => 15000, 'Pulau Jawa' => 20000, 'Luar Jawa' => 35000, 'Ambil Sendiri' => 0] as $z => $tarif) {
                db_exec($conn, "INSERT INTO zona_ongkir (trip_id, nama_zona, tarif) VALUES (?,?,?)", 'isd', [$id, $z, $tarif]);
            }
            $conn->commit();
            set_flash('success', 'Trip dibuat! Sekarang tambahkan barang ke katalog.');
        }
        redirect('jastiper/trip_kelola.php?id=' . $id);
    }

    // AKSI HAPUS: hanya untuk trip yang belum pernah punya order
    if ($aksi === 'hapus') {
        $t = trip_saya($conn, (int) post('id'), $user);
        if (db_val($conn, "SELECT COUNT(*) FROM orders WHERE trip_id = ?", 'i', [$t['id']])) throw new Exception('Trip sudah memiliki order, tidak bisa dihapus. Gunakan Batalkan.');
        // file foto barang dihapus dulu, karena database hanya menghapus datanya, bukan file-nya
        foreach (db_all($conn, "SELECT foto FROM barang WHERE trip_id = ?", 'i', [$t['id']]) as $b) hapus_file($b['foto']);
        db_exec($conn, "DELETE FROM trips WHERE id = ?", 'i', [$t['id']]); // barang & zona ikut terhapus (ON DELETE CASCADE)
        set_flash('success', 'Trip dihapus.');
        redirect('jastiper/trip.php');
    }

    // AKSI BATAL: untuk trip yang sudah punya order, tapi jastiper belum berangkat
    if ($aksi === 'batal') {
        $t = trip_saya($conn, (int) post('id'), $user);
        if (!in_array($t['status'], ['open', 'closed'])) throw new Exception('Trip yang sudah berangkat tidak bisa dibatalkan.');
        $conn->begin_transaction();
        $orders = db_all($conn, "SELECT * FROM orders WHERE trip_id = ? AND status IN ('menunggu_bayar','dana_ditahan')", 'i', [$t['id']]);
        // setiap order dibatalkan dan direfund penuh. Transaksi menjamin tidak ada order yang terlewat
        // Pembeli tidak dirugikan karena yang membatalkan jastiper, jadi tidak ada potongan sama sekali.
        foreach ($orders as $o) {
            batalkan_order($conn, $o, 'Trip dibatalkan jastiper. Dana dikembalikan penuh.');
        }
        db_exec($conn, "UPDATE trips SET status = 'dibatalkan' WHERE id = ?", 'i', [$t['id']]);
        $conn->commit();
        set_flash('success', 'Trip dibatalkan. ' . count($orders) . ' order dibatalkan & direfund.');
        redirect('jastiper/trip.php');
    }

    // ---------- Zona ongkir ----------
    if ($aksi === 'zona_simpan') {
        $t = trip_saya($conn, (int) post('trip_id'), $user);
        $zid = (int) post('zona_id');
        $nama = post('nama_zona');
        $tarif = max(0, (float) post('tarif'));
        if ($nama === '') throw new Exception('Nama zona wajib diisi.');
        if ($zid) {
            // zona yang sudah dipakai order dikunci, supaya ongkir pembeli tidak berubah
            if ($db->count('orders', ['zona_id' => $zid])) throw new Exception('Tarif zona tidak bisa diubah karena sudah dipakai order.');
            $tripModel->simpanZona($t['id'], $nama, $tarif, $zid);
            set_flash('success', 'Zona diperbarui.');
        } else {
            $tripModel->simpanZona($t['id'], $nama, $tarif);
            set_flash('success', 'Zona ditambahkan.');
        }
        redirect('jastiper/trip_kelola.php?id=' . $t['id'] . '#tab-zona');
    }

    if ($aksi === 'zona_hapus') {
        $t = trip_saya($conn, (int) post('trip_id'), $user);
        $zid = (int) post('zona_id');
        if ($db->count('orders', ['zona_id' => $zid])) throw new Exception('Zona sudah dipakai order, tidak bisa dihapus.');
        $tripModel->hapusZona($t['id'], $zid);
        set_flash('success', 'Zona dihapus.');
        redirect('jastiper/trip_kelola.php?id=' . $t['id'] . '#tab-zona');
    }

    throw new Exception('Aksi tidak dikenal.');
} catch (Throwable $ex) {
    try { $conn->rollback(); } catch (Throwable $t) {}
    set_flash('error', $ex->getMessage());
    kembali('jastiper/trip.php');
}
