<?php
// BAGIAN: Anggota 3 (aksi terima dan komplain: Anggota 4)
// ALUR: input "aksi" menentukan bagian mana yang jalan → simpan ke database → redirect dengan pesan
// PENJELASAN:
// File ini adalah inti transaksi pembeli. Ada 6 aksi: checkout, bayar, batal, ubah jumlah, terima barang, dan komplain.
// Semua form pembeli dikirim ke sini, lalu isian tersembunyi bernama "aksi" menentukan bagian mana yang dijalankan.
// Yang paling penting adalah checkout, ada 7 langkah: ambil keranjang, tentukan alamat, kelompokkan per trip, cek kuota,
// batasi jumlah order yang belum dibayar, simpan order, lalu kosongkan barang yang sudah di-checkout dari keranjang.
// Prinsipnya: server tidak percaya angka dari browser. Harga, ongkir, dan total selalu dihitung ulang dari database.
// Kalau ada satu langkah gagal, semuanya dibatalkan dan pembeli melihat pesan kesalahannya.
// =========================================================
// proses/order.php — transaksi pembeli (semua memakai POST)
//   checkout, bayar, batal, ubah_qty, terima, komplain
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
// hanya menerima POST, dan hanya pembeli yang sudah login
wajib_post();
$user = cek_login($conn, ['pembeli']);
// input hidden "aksi" di form menentukan bagian mana yang dijalankan
$aksi = post('aksi');

// Ambil order milik pembeli yang sedang login
function order_saya($conn, $user)
{
    // "AND pembeli_id = ?" = pembeli tidak bisa mengutak-atik order orang lain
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
    // Dijalankan saat pembeli menekan tombol Checkout di keranjang.php.
    if ($aksi === 'checkout') {
        // Keranjang campur: barang dari beberapa trip → satu order per trip (per jastiper)
        // LANGKAH 1: ambil isi keranjang dari session, bukan dari form
        $isi_keranjang = $_SESSION['keranjang']['items'] ?? [];
        if (!$isi_keranjang) throw new Exception('Keranjang masih kosong.');
        // Hanya barang yang dicentang yang di-checkout; sisanya tetap di keranjang
        // Pembeli boleh checkout sebagian saja. Barang yang tidak dicentang tetap ada di keranjang untuk nanti.
        $krj = $isi_keranjang;
        if (post('pilih_barang') === '1') {
            // dari semua isi keranjang, ambil hanya barang yang dicentang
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
        // LANGKAH 2: tentukan alamat pengiriman
        $alamat_dipilih = post('alamat_id');
        if ($alamat_dipilih !== '' && $alamat_dipilih !== 'baru') {
            // milik() memastikan alamat itu memang punya user ini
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
        // LANGKAH 3: hasilnya misal [trip 1 => [barang 12 => 2], trip 3 => [barang 20 => 1]]
        // Dikelompokkan per trip karena tiap trip punya jastiper dan ongkir sendiri, jadi satu trip menjadi satu order.
        $per_trip = [];
        foreach ($krj as $bid => $qty) {
            $tid = (int) db_val($conn, "SELECT trip_id FROM barang WHERE id = ?", 'i', [$bid]);
            if (!$tid) throw new Exception('Ada barang di keranjang yang sudah tidak tersedia.');
            $per_trip[$tid][$bid] = (int) $qty;
        }
        ksort($per_trip);   // urutan kunci tetap → mencegah deadlock antar checkout

        // LANGKAH 4: mulai transaksi. Kalau ada satu yang gagal, semuanya dibatalkan (tidak ada order setengah jadi)
        // Perumpamaannya transfer bank: uang keluar dan uang masuk harus berhasil dua-duanya, kalau tidak, dianggap tidak pernah terjadi.
        $conn->begin_transaction();
        // kunci baris SEMUA trip dulu, baru kuotanya dicek satu per satu di bawah
        // FOR UPDATE = baris trip dikunci. Kalau 2 orang checkout bersamaan dan kuota tinggal 1,
        // orang kedua menunggu sampai yang pertama selesai, jadi kuota tidak jebol
        // Kenapa dikunci semua di awal? Data yang dibaca di tengah transaksi bisa data lama. Dengan mengunci dulu, sisa kuota yang dibaca pasti yang terbaru.
        $trip_terkunci = [];
        foreach (array_keys($per_trip) as $tid) {
            $trip_terkunci[$tid] = db_one($conn, "SELECT * FROM trips WHERE id = ? FOR UPDATE", 'i', [$tid]);
        }
        $rencana = [];      // [trip, zona, pilihan, grup skema]
        $jumlah_order = 0;
        foreach ($per_trip as $tid => $items_trip) {
            $trip = $trip_terkunci[$tid];
            // "AND trip_id = ?" memastikan zona ongkirnya memang milik trip ini
            $zona = db_one($conn, "SELECT * FROM zona_ongkir WHERE id = ? AND trip_id = ?", 'ii', [(int) ($zona_post[$tid] ?? 0), $tid]);
            if (!$zona) throw new Exception('Pilih zona ongkir untuk trip "' . $trip['judul'] . '".');
            $pilihan = ($pilihan_post[$tid] ?? 'dp') === 'lunas' ? 'lunas' : 'dp';

            // Dalam satu trip: skema DP dan skema lunas (Barang Live Jastip selalu lunas) → order terpisah
            // Barang biasa boleh DP 50%. Barang Live Jastip wajib lunas karena jastiper sedang berdiri di toko dan harus langsung membelinya.
            $grup = ['dp' => [], 'lunas' => []];
            $total_reguler = 0;
            foreach ($items_trip as $bid => $qty) {
                // harga diambil ulang dari database, bukan dari form
                $b = db_one($conn, "SELECT * FROM barang WHERE id = ? AND trip_id = ?", 'ii', [$bid, $tid]);
                if (!$b || !barang_bisa_dipesan($b, $trip['status'])) throw new Exception('Barang "' . ($b['nama'] ?? '#' . $bid) . '" sudah tidak bisa dipesan.');
                $lain = $b['is_temuan'] ? 0 : $total_reguler;     // kuota dihitung per trip
                // kuota dicek LAGI di sini, karena bisa saja sudah berubah sejak barang masuk keranjang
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
        // LANGKAH 5: cegah pembeli menumpuk order tanpa membayar
        // Tanpa batas ini, orang bisa membuat banyak order palsu dan menghabiskan kuota trip tanpa pernah membayar.
        $belum = (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE pembeli_id = ? AND status = 'menunggu_bayar'", 'i', [$user['id']]);
        if ($belum + $jumlah_order > MAKS_ORDER_BELUM_BAYAR) {
            throw new Exception('Checkout ini akan membuat ' . $jumlah_order . ' order, sedangkan maksimal ' . MAKS_ORDER_BELUM_BAYAR . ' order belum dibayar (sekarang ada ' . $belum . '). Centang barang dari lebih sedikit trip, atau bayar order sebelumnya dulu.');
        }

        $kode_list = [];
        $id_list = [];
        // LANGKAH 6: semua pengecekan lolos, baru order dibuat satu per satu
        foreach ($rencana as [$trip, $zona, $pilihan, $grup]) {
            $kode_pertama_trip = '';
            foreach ($grup as $skema => $items) {
                // Contoh: 2 barang seharga 50.000 = subtotal 100.000. Ongkir 20.000, total 120.000. DP 50.000, pelunasan 70.000.
                $subtotal = 0;
                $is_temuan = 0;
                foreach ($items as $b) {
                    // subtotal = harga x jumlah
                    $subtotal += $b['harga'] * $b['qty'];
                    if ($b['is_temuan']) $is_temuan = 1;
                }
                // ongkir flat per zona dibayar sekali per trip
                $ongkir = $kode_pertama_trip ? 0 : (float) $zona['tarif'];
                $total = $subtotal + $ongkir;
                $pilih = $skema === 'dp' ? $pilihan : 'lunas';
                // skema dp: bayar 50% subtotal dulu. Ongkir tidak masuk DP, ditagih saat pelunasan
                $dp = $skema === 'dp' ? round($subtotal * PERSEN_DP) : $total;
                // sisanya = total - DP. Skema lunas: 0
                $pelunasan = $skema === 'dp' ? $total - $dp : 0;
                // batas bayar: Live Jastip 2 jam, barang biasa 24 jam
                $jam = $is_temuan ? BATAS_TEMUAN_JAM : BATAS_DP_JAM;
                $batas = date('Y-m-d H:i:s', strtotime("+$jam hours"));
                $kode = buat_kode_order($conn);
                $cat = $kode_pertama_trip ? 'Ongkir sudah dibayar di order ' . $kode_pertama_trip . '.' : '';

                // simpan ke tabel orders, id barunya dipakai untuk order_items di bawah
                // Status awalnya menunggu_bayar. Alamat dan ongkir ikut disalin ke order, jadi tetap sama walaupun nanti alamatnya diubah atau dihapus.
                $order_id = db_insert($conn, "INSERT INTO orders (kode, pembeli_id, trip_id, jastiper_id, zona_id, nama_zona, ongkir, subtotal, total, dp, pelunasan,
                        skema, pilihan_bayar, is_temuan, status, batas_bayar, nama_penerima, hp_penerima, alamat, catatan, created_at)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?, 'menunggu_bayar', ?,?,?,?,?,?)",
                    'siiiisdddddssissssss', [
                        $kode, $user['id'], $trip['id'], $trip['jastiper_id'], $zona['id'], $zona['nama_zona'], $ongkir, $subtotal, $total, $dp, $pelunasan,
                        $skema, $pilih, $is_temuan, $batas, $nama_penerima, $hp_penerima, $alamat, trim($cat), sekarang(),
                    ]);
                foreach ($items as $b) {
                    $cat_item = ($catatan_item[(int) $b['id']] ?? '') ?: null;
                    // nama dan harga disalin ke order_items, jadi kalau jastiper mengubah harga, order lama tidak ikut berubah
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
        // LANGKAH 7: semua berhasil → simpan permanen
        $conn->commit();

        // Barang yang sudah jadi order dikeluarkan dari keranjang; yang tidak dicentang tetap ada
        $sisa_keranjang = array_diff_key($isi_keranjang, $krj);
        $_SESSION['keranjang'] = ['items' => $sisa_keranjang];
        $keranjangModel->simpan($user['id'], $sisa_keranjang);   // database ikut diperbarui
        // 1 order → langsung ke detailnya, lebih dari 1 → ke daftar pesanan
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
    // Pembeli mengirim bukti transfer. Uangnya masuk ke rekening bersama milik platform, bukan ke jastiper.
    if ($aksi === 'bayar') {
        $o = order_saya($conn, $user);
        // 3 syarat bayar: statusnya tepat, tidak ada bukti yang masih dicek admin, belum lewat batas waktu
        if (!in_array($o['status'], ['menunggu_bayar', 'barang_dibeli'])) throw new Exception('Order ini tidak sedang menunggu pembayaran.');
        if (db_val($conn, "SELECT COUNT(*) FROM payments WHERE order_id = ? AND status = 'menunggu'", 'i', [$o['id']])) throw new Exception('Masih ada pembayaran yang menunggu verifikasi admin.');
        if ($o['batas_bayar'] && strtotime($o['batas_bayar']) < time()) throw new Exception('Batas waktu pembayaran sudah lewat.');

        // nominal ditentukan sistem dari data order, bukan diketik pembeli
        if ($o['status'] === 'menunggu_bayar') {
            $jenis = $o['pilihan_bayar'] === 'dp' ? 'dp' : 'lunas';
            $nominal = $jenis === 'dp' ? $o['dp'] : $o['total'];
        } else {
            $jenis = 'pelunasan';
            $nominal = $o['pelunasan'];
        }
        $no_ref = post('no_referensi');
        // cukup salah satu: nomor referensi atau foto bukti transfer
        $bukti = upload_gambar('bukti', 'bukti_bayar');
        if (!$bukti && $no_ref === '') throw new Exception('Isi nomor referensi atau upload bukti transfer.');

        // pembayaran disimpan "menunggu". Status order BELUM berubah sampai admin memverifikasi
        db_exec($conn, "INSERT INTO payments (order_id, jenis, nominal, bank_pengirim, nama_pengirim, no_referensi, bukti, status, created_at) VALUES (?,?,?,?,?,?,?, 'menunggu', ?)",
            'isdsssss', [$o['id'], $jenis, $nominal, post('bank_pengirim'), post('nama_pengirim'), $no_ref, $bukti, sekarang()]);
        log_status($conn, $o['id'], $o['status'], 'Pembeli mengirim bukti pembayaran ' . ($jenis === 'pelunasan' ? 'pelunasan' : strtoupper($jenis)) . ' ' . rupiah($nominal) . '. Menunggu verifikasi admin.');
        set_flash('success', 'Bukti pembayaran terkirim. Admin akan segera memverifikasi.');
        redirect('pesanan_detail.php?id=' . $o['id']);
    }

    // -----------------------------------------------------
    // BATAL SEPIHAK oleh pembeli
    // -----------------------------------------------------
    // Aturan batal dibuat adil untuk dua pihak. Belum bayar = gratis. Sudah bayar = setengah harga barang untuk jastiper
    // karena kuotanya sudah terpakai. Sudah dibelikan = tidak bisa batal, karena barangnya sudah ada.
    if ($aksi === 'batal') {
        $o = order_saya($conn, $user);
        // Sudah kirim bukti bayar & sedang dicek admin → tidak bisa dibatalkan
        if ($o['status'] === 'menunggu_bayar' && db_val($conn, "SELECT COUNT(*) FROM payments WHERE order_id = ? AND status = 'menunggu'", 'i', [$o['id']])) {
            throw new Exception('Bukti pembayaran sedang diverifikasi admin, order tidak bisa dibatalkan.');
        }
        $conn->begin_transaction();
        // kasus 1: belum bayar → batal gratis
        if ($o['status'] === 'menunggu_bayar') {
            batalkan_order($conn, $o, 'Dibatalkan pembeli sebelum membayar (gratis).');
        // kasus 2: sudah bayar tapi belanja belum selesai → 50% subtotal jadi kompensasi jastiper, sisanya refund
        } elseif ($o['status'] === 'dana_ditahan' && !$o['is_temuan'] && !$o['belanja_final']) {
            $kompensasi = round($o['subtotal'] * PERSEN_DP);
            batalkan_order($conn, $o, 'Dibatalkan pembeli setelah pembayaran diverifikasi.', $kompensasi);
        // kasus 3: Live Jastip yang sudah dibayar, atau barang sudah dibeli → tidak bisa batal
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
    // Jumlah hanya boleh dikurangi dan hanya sebelum membayar. Kalau mau menambah, pembeli membuat order baru supaya kuotanya dicek lagi.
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
            // tidak boleh ditambah di sini, karena kuota hanya dicek saat checkout
            if ($qty_baru > $it['qty'] || $qty_baru < 0) throw new Exception('Jumlah hanya bisa dikurangi.');
            // jumlah 0 = barang dihapus dari order
            if ($qty_baru === 0) db_exec($conn, "DELETE FROM order_items WHERE id = ?", 'i', [$it['id']]);
            else db_exec($conn, "UPDATE order_items SET qty = ? WHERE id = ?", 'ii', [$qty_baru, $it['id']]);
        }
        // jumlah berubah, jadi subtotal, total, DP, dan pelunasan dihitung ulang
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
    // [Anggota 4]
    // Tombol "Barang diterima" adalah tanda pembeli puas, jadi sisa uang boleh diserahkan ke jastiper dan order selesai.
    if ($aksi === 'terima') {
        $o = order_saya($conn, $user);
        if ($o['status'] !== 'dikirim') throw new Exception('Order belum berstatus Dikirim.');
        $conn->begin_transaction();
        // pembeli konfirmasi barang sampai → sisa uang dicairkan ke jastiper
        cair_tahap2($conn, $o['id'], 'Pembeli mengonfirmasi barang diterima.');
        $conn->commit();
        set_flash('success', 'Terima kasih! Pesanan selesai. Jangan lupa beri rating untuk jastiper.');
        redirect('pesanan_detail.php?id=' . $o['id'] . '#ulasan');
    }

    // -----------------------------------------------------
    // KOMPLAIN sebelum dana cair → dana dibekukan
    // -----------------------------------------------------
    // [Anggota 4]
    // Komplain hanya bisa saat barang sedang dikirim, yaitu sebelum sisa uang cair. Uangnya ditahan sampai admin memutuskan.
    if ($aksi === 'komplain') {
        $o = order_saya($conn, $user);
        if ($o['status'] !== 'dikirim') throw new Exception('Komplain hanya bisa diajukan saat pesanan Dikirim (sebelum dana tahap 2 cair).');
        $judul_k = post('judul');
        $isi = post('isi');
        if ($judul_k === '' || strlen($isi) < 10) throw new Exception('Isi judul dan detail komplain (min. 10 karakter).');
        $conn->begin_transaction();
        // memakai CRUD generik dari class Database (tanpa menulis SQL)
        $db->insert('laporan', [
            'pelapor_id' => (int) $user['id'], 'terlapor_id' => (int) $o['jastiper_id'], 'order_id' => (int) $o['id'],
            'jenis' => 'komplain', 'judul' => $judul_k, 'isi' => $isi, 'status' => 'menunggu', 'created_at' => sekarang(),
        ]);
        // status "komplain" membuat dana tidak bisa cair sampai admin memutuskan
        $orderModel->ubahStatus($o['id'], Order::STATUS_KOMPLAIN, 'Pembeli mengajukan komplain: ' . $judul_k . '. Dana dibekukan sampai admin memutuskan.');
        $conn->commit();
        set_flash('success', 'Komplain terkirim. Dana dibekukan sampai admin memutuskan.');
        redirect('pesanan_detail.php?id=' . $o['id']);
    }

    throw new Exception('Aksi tidak dikenal.');
// semua "throw new Exception" di atas berakhir di sini: perubahan dibatalkan, pesannya ditampilkan ke user
} catch (Throwable $ex) {
    try { $conn->rollback(); } catch (Throwable $t) {}
    set_flash('error', $ex->getMessage());
    kembali('pesanan.php');
}
