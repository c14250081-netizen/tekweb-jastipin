<?php
// BAGIAN: Anggota 2
// ALUR: form dari barang_form.php → validasi → simpan barang dan fotonya
// PENJELASAN:
// File ini menyimpan barang dari form. Ada 2 aksi: simpan (tambah atau ubah) dan hapus.
// Saat mengubah, harga dan cara bayar barang yang sudah dipesan diambil dari data lama, walaupun form-nya diutak-atik.
// Saat menghapus, barang yang belum pernah dipesan benar-benar dihapus. Yang sudah pernah dipesan hanya disembunyikan,
// karena datanya masih dibutuhkan oleh order lama.
// =========================================================
// proses/barang.php — CRUD barang & Barang Live Jastip (POST)
//   simpan (create/update), hapus (hapus permanen / nonaktifkan)
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
wajib_post();
$user = cek_login($conn, ['jastiper']);
wajib_jastiper_aktif($user);
$aksi = post('aksi');

try {
    // AKSI SIMPAN: id = 0 berarti barang baru, id > 0 berarti edit
    if ($aksi === 'simpan') {
        $trip_id = (int) post('trip_id');
        // pastikan trip-nya milik jastiper yang login
        $t = db_one($conn, "SELECT * FROM trips WHERE id = ? AND jastiper_id = ?", 'ii', [$trip_id, $user['id']]);
        if (!$t) throw new Exception('Trip tidak ditemukan.');

        $id = (int) post('id');
        $nama = post('nama');
        $deskripsi = post('deskripsi');
        $harga = (float) post('harga');
        $batas = max(1, (int) post('batas_per_pembeli'));
        $is_temuan = post('is_temuan') === '1' ? 1 : 0;
        $skema = $is_temuan ? 'lunas' : (post('skema') === 'lunas' ? 'lunas' : 'dp');   // Barang Live Jastip otomatis wajib lunas
        $stok = $is_temuan ? max(1, (int) post('stok')) : null;
        // validasi dasar sebelum menyentuh database
        if ($nama === '' || $harga < 1000) throw new Exception('Nama wajib diisi dan harga minimal Rp1.000.');

        if ($id) {
            $lama = db_one($conn, "SELECT * FROM barang WHERE id = ? AND trip_id = ?", 'ii', [$id, $trip_id]);
            if (!$lama) throw new Exception('Barang tidak ditemukan.');
            $is_temuan = (int) $lama['is_temuan'];
            if (barang_sudah_dipesan($conn, $id)) {      // harga & skema dikunci setelah ada order
                $harga = (float) $lama['harga'];
                $skema = $lama['skema'];
            }
            if ($is_temuan) {
                $skema = 'lunas';
                $stok = max(1, (int) post('stok'));
                $dipesan = (int) $lama['stok'] - sisa_stok_temuan($conn, $id);
                if ($stok < $dipesan) throw new Exception("Stok tidak boleh lebih kecil dari jumlah yang sudah dipesan ($dipesan).");
            } else {
                $stok = null;
            }
            // foto boleh kosong. Kalau ada foto baru, file lama dihapus
            $foto = upload_gambar('foto', 'barang');
            if ($foto) hapus_file($lama['foto']);
            // COALESCE(?, foto) = kalau tidak ada foto baru (null), foto lama tetap dipakai
            db_exec($conn, "UPDATE barang SET nama=?, deskripsi=?, harga=?, batas_per_pembeli=?, skema=?, stok=?, foto=COALESCE(?, foto) WHERE id=?",
                'ssdisisi', [$nama, $deskripsi, $harga, $batas, $skema, $stok, $foto, $id]);
            set_flash('success', 'Barang diperbarui.');
        } else {
            // Live Jastip hanya saat trip berangkat, barang biasa hanya sebelum berangkat
            if ($is_temuan && $t['status'] !== 'berangkat') throw new Exception('Barang Live Jastip hanya bisa ditambahkan saat trip Berangkat.');
            if (!$is_temuan && !in_array($t['status'], ['open', 'closed'])) throw new Exception('Barang pre-order hanya bisa ditambah sebelum berangkat.');
            $foto = upload_gambar('foto', 'barang');
            db_exec($conn, "INSERT INTO barang (trip_id, nama, deskripsi, foto, harga, batas_per_pembeli, skema, is_temuan, stok, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)",
                'isssdisiis', [$trip_id, $nama, $deskripsi, $foto, $harga, $batas, $skema, $is_temuan, $stok, sekarang()]);
            set_flash('success', $is_temuan ? 'Barang Live Jastip ditambahkan! Pembeli wajib lunas dalam ' . BATAS_TEMUAN_JAM . ' jam.' : 'Barang ditambahkan ke katalog.');
        }
        redirect('jastiper/trip_kelola.php?id=' . $trip_id);
    }

    // AKSI HAPUS: JOIN trips memastikan barang itu milik jastiper yang login
    if ($aksi === 'hapus') {
        $b = db_one($conn, "SELECT b.* FROM barang b JOIN trips t ON t.id = b.trip_id WHERE b.id = ? AND t.jastiper_id = ?", 'ii', [(int) post('id'), $user['id']]);
        if (!$b) throw new Exception('Barang tidak ditemukan.');
        if (barang_sudah_dipesan($conn, $b['id'])) {
            // sudah dipesan → hanya dinonaktifkan / diaktifkan
            // 1 - aktif = saklar: kalau 1 jadi 0, kalau 0 jadi 1
            db_exec($conn, "UPDATE barang SET aktif = 1 - aktif WHERE id = ?", 'i', [$b['id']]);
            set_flash('success', $b['aktif'] ? 'Barang dinonaktifkan (tidak tampil di katalog).' : 'Barang diaktifkan kembali.');
        } else {
            db_exec($conn, "DELETE FROM barang WHERE id = ?", 'i', [$b['id']]);
            hapus_file($b['foto']);
            set_flash('success', 'Barang dihapus permanen.');
        }
        redirect('jastiper/trip_kelola.php?id=' . $b['trip_id']);
    }

    throw new Exception('Aksi tidak dikenal.');
} catch (Throwable $ex) {
    set_flash('error', $ex->getMessage());
    kembali('jastiper/trip.php');
}
