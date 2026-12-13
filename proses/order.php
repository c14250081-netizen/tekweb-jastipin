<?php
// =========================================================
// proses/order.php — transaksi pembeli (semua memakai POST)
//   checkout, bayar, batal, ubah_qty, terima, komplain
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
wajib_post();
$user = cek_login($conn, ['pembeli']);
$aksi = post('aksi');

// Ambil order milik pembeli yang sedang login
function order_saya($conn, $user)
{
    $o = db_one($conn, "SELECT * FROM orders WHERE id = ? AND pembeli_id = ?", 'ii', [(int) post('order_id'), $user['id']]);
    if (!$o) {
        set_flash('error', 'Order tidak ditemukan.');
        redirect('pesanan.php');
    }
    return $o;
}

try {
    // -----------------------------------------------------
    // CHECKOUT: keranjang → order (kode unik, total, DP, pelunasan)
    // -----------------------------------------------------
    if ($aksi === 'checkout') {
        // Keranjang campur: barang dari beberapa trip → satu order per trip (per jastiper)
        $isi_keranjang = $_SESSION['keranjang']['items'] ?? [];
        if (!$isi_keranjang) throw new Exception('Keranjang masih kosong.');
        // Hanya barang yang dicentang yang di-checkout; sisanya tetap di keranjang
        $krj = $isi_keranjang;
        if (post('pilih_barang') === '1') {
            $dipilih = array_map('intval', (array) ($_POST['pilih'] ?? []));
            $krj = array_intersect_key($isi_keranjang, array_flip($dipilih));
            if (!$krj) throw new Exception('Centang minimal satu barang untuk di-checkout.');
        }
        if ($user['status'] !== 'aktif') throw new Exception('Akun Anda tidak aktif.');

        // Alamat pengiriman: pilih dari buku alamat, atau isi alamat baru (bisa langsung disimpan)
        // Catatan per barang (warna/ukuran/varian): dari form, cadangan dari keranjang tersimpan
        $catatan_item = $keranjangModel->daftarCatatan($user['id']);
        foreach ((array) ($_POST['catatan_item'] ?? []) as $bid => $teks) {
            $catatan_item[(int) $bid] = mb_substr(trim((string) $teks), 0, 200);
        }
        $alamat_dipilih = post('alamat_id');
        if ($alamat_dipilih !== '' && $alamat_dipilih !== 'baru') {
            $alm = $alamatModel->milik((int) $alamat_dipilih, $user['id']);
            if (!$alm) throw new Exception('Alamat yang dipilih tidak ditemukan.');
            [$nama_penerima, $hp_penerima, $alamat] = [$alm['nama_penerima'], $alm['hp_penerima'], $alm['alamat']];
        } else {
            $nama_penerima = post('nama_penerima');
            $hp_penerima = post('hp_penerima');
            $alamat = post('alamat');
            if ($nama_penerima === '' || $hp_penerima === '' || strlen($alamat) < 10) throw new Exception('Lengkapi data penerima dan alamat pengiriman.');
            if (post('simpan_alamat') === '1') {
                // simpan ke buku alamat supaya checkout berikutnya tinggal klik
                $alamatModel->simpan($user['id'], ['label' => post('label_alamat'), 'nama_penerima' => $nama_penerima, 'hp_penerima' => $hp_penerima, 'alamat' => $alamat]);
            }
        }
        $zona_post = (array) ($_POST['zona_id'] ?? []);
        $pilihan_post = (array) ($_POST['pilihan_bayar'] ?? []);

        // Kelompokkan isi keranjang per trip
        $per_trip = [];
        foreach ($krj as $bid => $qty) {
            $tid = (int) db_val($conn, "SELECT trip_id FROM barang WHERE id = ?", 'i', [$bid]);
            if (!$tid) throw new Exception('Ada barang di keranjang yang sudah tidak tersedia.');
            $per_trip[$tid][$bid] = (int) $qty;
        }
        ksort($per_trip);   // urutan kunci tetap → mencegah deadlock antar checkout

        $conn->begin_transaction();
        $rencana = [];      // [trip, zona, pilihan, grup skema]
        $jumlah_order = 0;
        foreach ($per_trip as $tid => $items_trip) {
            // kunci baris trip agar pengecekan kuota tidak bentrok dengan checkout lain
            $trip = db_one($conn, "SELECT * FROM trips WHERE id = ? FOR UPDATE", 'i', [$tid]);
            $zona = db_one($conn, "SELECT * FROM zona_ongkir WHERE id = ? AND trip_id = ?", 'ii', [(int) ($zona_post[$tid] ?? 0), $tid]);
            if (!$zona) throw new Exception('Pilih zona ongkir untuk trip "' . $trip['judul'] . '".');
            $pilihan = ($pilihan_post[$tid] ?? 'dp') === 'lunas' ? 'lunas' : 'dp';

            // Dalam satu trip: skema DP dan skema lunas (Barang Live Jastip selalu lunas) → order terpisah
            $grup = ['dp' => [], 'lunas' => []];
            $total_reguler = 0;
            foreach ($items_trip as $bid => $qty) {
                $b = db_one($conn, "SELECT * FROM barang WHERE id = ? AND trip_id = ?", 'ii', [$bid, $tid]);
                if (!$b || !barang_bisa_dipesan($b, $trip['status'])) throw new Exception('Barang "' . ($b['nama'] ?? '#' . $bid) . '" sudah tidak bisa dipesan.');
                $lain = $b['is_temuan'] ? 0 : $total_reguler;     // kuota dihitung per trip
                $m = maks_qty($conn, $b, $user['id'], $lain);
                if ($qty > $m['maks']) throw new Exception('Jumlah "' . $b['nama'] . '" melebihi sisa kuota/batas (maks ' . $m['maks'] . ').');
                if (!$b['is_temuan']) $total_reguler += $qty;
                $b['qty'] = $qty;
                $grup[$b['skema'] === 'dp' ? 'dp' : 'lunas'][] = $b;
            }
            $grup = array_filter($grup);
            $jumlah_order += count($grup);
            $rencana[] = [$trip, $zona, $pilihan, $grup];
        }

        // Batas maksimal 3 order belum dibayar (dihitung dari semua order yang akan dibuat)
        $belum = (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE pembeli_id = ? AND status = 'menunggu_bayar'", 'i', [$user['id']]);
        if ($belum + $jumlah_order > MAKS_ORDER_BELUM_BAYAR) {
            throw new Exception('Checkout ini akan membuat ' . $jumlah_order . ' order, sedangkan maksimal ' . MAKS_ORDER_BELUM_BAYAR . ' order belum dibayar (sekarang ada ' . $belum . '). Centang barang dari lebih sedikit trip, atau bayar order sebelumnya dulu.');
        }

        $kode_list = [];
        $id_list = [];
        foreach ($rencana as [$trip, $zona, $pilihan, $grup]) {
            $kode_pertama_trip = '';
            foreach ($grup as $skema => $items) {
                $subtotal = 0;
                $is_temuan = 0;
                foreach ($items as $b) {
                    $subtotal += $b['harga'] * $b['qty'];
                    if ($b['is_temuan']) $is_temuan = 1;
                }
                // ongkir flat per zona dibayar sekali per trip
                $ongkir = $kode_pertama_trip ? 0 : (float) $zona['tarif'];
                $total = $subtotal + $ongkir;
                $pilih = $skema === 'dp' ? $pilihan : 'lunas';
                $dp = $skema === 'dp' ? round($subtotal * PERSEN_DP) : $total;
                $pelunasan = $skema === 'dp' ? $total - $dp : 0;
                $jam = $is_temuan ? BATAS_TEMUAN_JAM : BATAS_DP_JAM;
                $batas = date('Y-m-d H:i:s', strtotime("+$jam hours"));
                $kode = buat_kode_order($conn);
                $cat = $kode_pertama_trip ? 'Ongkir sudah dibayar di order ' . $kode_pertama_trip . '.' : '';

                $order_id = db_insert($conn, "INSERT INTO orders (kode, pembeli_id, trip_id, jastiper_id, zona_id, nama_zona, ongkir, subtotal, total, dp, pelunasan,
                        skema, pilihan_bayar, is_temuan, status, batas_bayar, nama_penerima, hp_penerima, alamat, catatan, created_at)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'menunggu_bayar', ?,?,?,?,?,?)",
                    'siiiisdddddssissssss', [
                        $kode, $user['id'], $trip['id'], $trip['jastiper_id'], $zona['id'], $zona['nama_zona'], $ongkir, $subtotal, $total, $dp, $pelunasan,
                        $skema, $pilih, $is_temuan, $batas, $nama_penerima, $hp_penerima, $alamat, trim($cat), sekarang(),
                    ]);
                foreach ($items as $b) {
                    $cat_item = ($catatan_item[(int) $b['id']] ?? '') ?: null;
                    db_exec($conn, "INSERT INTO order_items (order_id, barang_id, nama, harga, qty, catatan) VALUES (?,?,?,?,?,?)",
                        'iisdis', [$order_id, $b['id'], $b['nama'], $b['harga'], $b['qty'], $cat_item]);
                }
                $harus = $pilih === 'dp' ? $dp : $total;
                log_status($conn, $order_id, 'menunggu_bayar', 'Order dibuat. Bayar ' . rupiah($harus) . ' (' . ($pilih === 'dp' ? 'DP 50%' : 'lunas') . ') sebelum ' . tgl($batas, true) . '.');
                if (!$kode_pertama_trip) $kode_pertama_trip = $kode;
                $kode_list[] = $kode;
                $id_list[] = $order_id;
            }
        }
        $conn->commit();

        // Barang yang sudah jadi order dikeluarkan dari keranjang; yang tidak dicentang tetap ada
        $sisa_keranjang = array_diff_key($isi_keranjang, $krj);
        $_SESSION['keranjang'] = ['items' => $sisa_keranjang];
        $keranjangModel->simpan($user['id'], $sisa_keranjang);   // database ikut diperbarui
        if (count($id_list) === 1) {
            set_flash('success', 'Checkout berhasil! Kode order: ' . $kode_list[0] . '. Segera lakukan pembayaran.');
            redirect('pesanan_detail.php?id=' . $id_list[0]);
        }
        set_flash('success', 'Checkout berhasil! ' . count($id_list) . ' order dibuat: ' . implode(', ', $kode_list) . '. Bayar masing-masing order dari halaman ini.');
        redirect('pesanan.php');
    }

    // -----------------------------------------------------
    // BAYAR: kirim bukti / nomor referensi transfer ke rekber
    // -----------------------------------------------------
    if ($aksi === 'bayar') {
        $o = order_saya($conn, $user);
        if (!in_array($o['status'], ['menunggu_bayar', 'barang_dibeli'])) throw new Exception('Order ini tidak sedang menunggu pembayaran.');
        if (db_val($conn, "SELECT COUNT(*) FROM payments WHERE order_id = ? AND status = 'menunggu'", 'i', [$o['id']])) throw new Exception('Masih ada pembayaran yang menunggu verifikasi admin.');
        if ($o['batas_bayar'] && strtotime($o['batas_bayar']) < time()) throw new Exception('Batas waktu pembayaran sudah lewat.');

        if ($o['status'] === 'menunggu_bayar') {
            $jenis = $o['pilihan_bayar'] === 'dp' ? 'dp' : 'lunas';
            $nominal = $jenis === 'dp' ? $o['dp'] : $o['total'];
        } else {
            $jenis = 'pelunasan';
            $nominal = $o['pelunasan'];
        }
        $no_ref = post('no_referensi');
        $bukti = upload_gambar('bukti', 'bukti_bayar');
        if (!$bukti && $no_ref === '') throw new Exception('Isi nomor referensi atau upload bukti transfer.');

        db_exec($conn, "INSERT INTO payments (order_id, jenis, nominal, bank_pengirim, nama_pengirim, no_referensi, bukti, status, created_at) VALUES (?,?,?,?,?,?,?, 'menunggu', ?)",
            'isdsssss', [$o['id'], $jenis, $nominal, post('bank_pengirim'), post('nama_pengirim'), $no_ref, $bukti, sekarang()]);
        log_status($conn, $o['id'], $o['status'], 'Pembeli mengirim bukti pembayaran ' . ($jenis === 'pelunasan' ? 'pelunasan' : strtoupper($jenis)) . ' ' . rupiah($nominal) . '. Menunggu verifikasi admin.');
        set_flash('success', 'Bukti pembayaran terkirim. Admin akan segera memverifikasi.');
        redirect('pesanan_detail.php?id=' . $o['id']);
    }

    // -----------------------------------------------------
    // BATAL SEPIHAK oleh pembeli
    // -----------------------------------------------------
    if ($aksi === 'batal') {
        $o = order_saya($conn, $user);
        // Sudah kirim bukti bayar & sedang dicek admin → tidak bisa dibatalkan
        if ($o['status'] === 'menunggu_bayar' && db_val($conn, "SELECT COUNT(*) FROM payments WHERE order_id = ? AND status = 'menunggu'", 'i', [$o['id']])) {
            throw new Exception('Bukti pembayaran sedang diverifikasi admin, order tidak bisa dibatalkan.');
        }
        $conn->begin_transaction();
        if ($o['status'] === 'menunggu_bayar') {
            batalkan_order($conn, $o, 'Dibatalkan pembeli sebelum membayar (gratis).');
        } elseif ($o['status'] === 'dana_ditahan' && !$o['is_temuan'] && !$o['belanja_final']) {
            $kompensasi = round($o['subtotal'] * PERSEN_DP);
            batalkan_order($conn, $o, 'Dibatalkan pembeli setelah pembayaran diverifikasi.', $kompensasi);
        } else {
            throw new Exception($o['is_temuan'] ? 'Order Live Jastip tidak bisa dibatalkan setelah dibayar.' : 'Order sudah diproses dan tidak bisa dibatalkan.');
        }
        $conn->commit();
        set_flash('success', 'Order ' . $o['kode'] . ' dibatalkan.');
        redirect('pesanan_detail.php?id=' . $o['id']);
    }

    // -----------------------------------------------------
    // UBAH JUMLAH sebelum bayar (hanya boleh dikurangi)
    // -----------------------------------------------------
    if ($aksi === 'ubah_qty') {
        $o = order_saya($conn, $user);
        if ($o['status'] !== 'menunggu_bayar' || db_val($conn, "SELECT COUNT(*) FROM payments WHERE order_id = ? AND status = 'menunggu'", 'i', [$o['id']])) {
            throw new Exception('Jumlah hanya bisa diubah sebelum pembayaran dikirim.');
        }
        $conn->begin_transaction();
        foreach ((array) ($_POST['qty'] ?? []) as $item_id => $qty_baru) {
            $it = db_one($conn, "SELECT * FROM order_items WHERE id = ? AND order_id = ?", 'ii', [(int) $item_id, $o['id']]);
            $qty_baru = (int) $qty_baru;
            if (!$it || $qty_baru === (int) $it['qty']) continue;
            if ($qty_baru > $it['qty'] || $qty_baru < 0) throw new Exception('Jumlah hanya bisa dikurangi.');
            if ($qty_baru === 0) db_exec($conn, "DELETE FROM order_items WHERE id = ?", 'i', [$it['id']]);
            else db_exec($conn, "UPDATE order_items SET qty = ? WHERE id = ?", 'ii', [$qty_baru, $it['id']]);
        }
        $subtotal = (float) db_val($conn, "SELECT COALESCE(SUM(harga*qty),0) FROM order_items WHERE order_id = ?", 'i', [$o['id']]);
        if ($subtotal <= 0) {
            batalkan_order($conn, $o, 'Semua item dihapus pembeli.');
        } else {
            $total = $subtotal + $o['ongkir'];
            $dp = $o['skema'] === 'dp' ? round($subtotal * PERSEN_DP) : $total;
            $pel = $o['skema'] === 'dp' ? $total - $dp : 0;
            db_exec($conn, "UPDATE orders SET subtotal = ?, total = ?, dp = ?, pelunasan = ? WHERE id = ?", 'ddddi', [$subtotal, $total, $dp, $pel, $o['id']]);
            log_status($conn, $o['id'], 'menunggu_bayar', 'Pembeli mengubah jumlah barang. Total baru ' . rupiah($total) . '.');
        }
        $conn->commit();
        set_flash('success', 'Jumlah barang diperbarui.');
        redirect('pesanan_detail.php?id=' . $o['id']);
    }

    // -----------------------------------------------------
    // KONFIRMASI DITERIMA → pencairan tahap 2
    // -----------------------------------------------------
    if ($aksi === 'terima') {
        $o = order_saya($conn, $user);
        if ($o['status'] !== 'dikirim') throw new Exception('Order belum berstatus Dikirim.');
        $conn->begin_transaction();
        cair_tahap2($conn, $o['id'], 'Pembeli mengonfirmasi barang diterima.');
        $conn->commit();
        set_flash('success', 'Terima kasih! Pesanan selesai. Jangan lupa beri rating untuk jastiper.');
        redirect('pesanan_detail.php?id=' . $o['id'] . '#ulasan');
    }

    // -----------------------------------------------------
    // KOMPLAIN sebelum dana cair → dana dibekukan
    // -----------------------------------------------------
    if ($aksi === 'komplain') {
        $o = order_saya($conn, $user);
        if ($o['status'] !== 'dikirim') throw new Exception('Komplain hanya bisa diajukan saat pesanan Dikirim (sebelum dana tahap 2 cair).');
        $judul_k = post('judul');
        $isi = post('isi');
        if ($judul_k === '' || strlen($isi) < 10) throw new Exception('Isi judul dan detail komplain (min. 10 karakter).');
        $conn->begin_transaction();
        $db->insert('laporan', [
            'pelapor_id' => (int) $user['id'], 'terlapor_id' => (int) $o['jastiper_id'], 'order_id' => (int) $o['id'],
            'jenis' => 'komplain', 'judul' => $judul_k, 'isi' => $isi, 'status' => 'menunggu', 'created_at' => sekarang(),
        ]);
        $orderModel->ubahStatus($o['id'], Order::STATUS_KOMPLAIN, 'Pembeli mengajukan komplain: ' . $judul_k . '. Dana dibekukan sampai admin memutuskan.');
        $conn->commit();
        set_flash('success', 'Komplain terkirim. Dana dibekukan sampai admin memutuskan.');
        redirect('pesanan_detail.php?id=' . $o['id']);
    }

    throw new Exception('Aksi tidak dikenal.');
} catch (Throwable $ex) {
    try { $conn->rollback(); } catch (Throwable $t) {}
    set_flash('error', $ex->getMessage());
    kembali('pesanan.php');
}
