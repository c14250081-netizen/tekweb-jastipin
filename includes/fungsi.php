<?php
// BAGIAN: Anggota 3 (file bersama, fungsi milik anggota lain diberi label di atasnya)
// ALUR: dimuat lewat config/koneksi.php, jadi semua fungsi di sini bisa dipakai di semua halaman
// PENJELASAN:
// File ini adalah kotak perkakas bersama. Fungsi yang dipakai berkali-kali dikumpulkan di sini supaya tidak ditulis ulang di tiap halaman.
// Isinya 8 kelompok: helper umum, helper database, upload gambar, label status, kuota dan stok, order dan saldo,
// pembagian barang FIFO, dan proses otomatis.
// Dua fungsi pertama menjelaskan gunanya: rupiah(150000) menjadi Rp150.000, dan e() mencegah kode berbahaya tampil di halaman.
// Karena dipakai bersama, di atas fungsi ada label Anggota yang menjelaskannya. Yang tanpa label milik Anggota 3.
// =========================================================
// includes/fungsi.php — fungsi bantu & logika bisnis JastipIn
// =========================================================

require_once __DIR__ . '/auth.php';

// ---------------------------------------------------------
// 1. Helper umum
// ---------------------------------------------------------
// e() dipakai setiap kali menampilkan data dari user. Tag seperti <script> diubah jadi teks biasa (anti XSS)
// XSS = orang mengisi nama atau ulasan dengan kode JavaScript supaya jalan di browser orang lain.
// Dengan e(), tanda < diubah jadi &lt; sehingga browser menampilkannya sebagai tulisan biasa, bukan menjalankannya.
function e($teks)
{
    return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
}

// [Anggota 3] 150000 → Rp150.000
// number_format(angka, 0, ',', '.') = tanpa angka di belakang koma, dan titik sebagai pemisah ribuan.
function rupiah($angka)
{
    $angka = (float) $angka;
    return ($angka < 0 ? '-' : '') . 'Rp' . number_format(abs($angka), 0, ',', '.');
}

// [Anggota 3] membuat alamat lengkap dari BASE_URL, jadi link tetap benar di folder mana pun
function url($path = '')
{
    return BASE_URL . ltrim($path, '/');
}

// pindah halaman. exit wajib supaya kode setelah redirect tidak ikut jalan
// header('Location: ...') = menyuruh browser membuka halaman lain.
// Setelah form diproses, user selalu dipindah halaman, jadi menekan refresh tidak mengirim form dua kali.
function redirect($path)
{
    if (!preg_match('#^(https?:)?/#', $path)) {
        $path = url($path);
    }
    header('Location: ' . $path);
    exit;
}

// [Anggota 3] kembali ke halaman sebelumnya
// HTTP_REFERER = alamat halaman asal. Dicek dulu host-nya sama, supaya user tidak dilempar ke web lain.
function kembali($fallback = 'index.php')
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    if ($ref !== '' && parse_url($ref, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? '')) {
        header('Location: ' . $ref);
        exit;
    }
    redirect($fallback);
}

// [Anggota 3] waktu sekarang dalam format yang dipakai MySQL
function sekarang()
{
    return date('Y-m-d H:i:s');
}

// [Anggota 3] tanggal database diubah jadi tanggal Indonesia
function tgl($tanggal, $jam = false)
{
    if (!$tanggal) return '-';
    $bulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $t = strtotime($tanggal);
    $hasil = date('j', $t) . ' ' . $bulan[(int) date('n', $t)] . ' ' . date('Y', $t);
    return $jam ? $hasil . ', ' . date('H:i', $t) : $hasil;
}

// flash = pesan sekali tampil. Disimpan di session supaya tetap ada setelah pindah halaman
// Contoh: set_flash('success', 'Profil diperbarui') lalu redirect. Pesannya muncul di halaman tujuan sebagai kotak kecil di pojok.
function set_flash($tipe, $pesan)
{
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

// [Anggota 3] dipanggil di header.php untuk menampilkan pesan
function ambil_flash()
{
    $f = $_SESSION['flash'] ?? null;
    // langsung dihapus setelah diambil, jadi tidak muncul lagi saat di-refresh
    unset($_SESSION['flash']);
    return $f;
}

// Response API: {status, message, data}
// Semua file di folder api memakai bentuk balasan yang sama, jadi JavaScript cukup mengecek res.status lalu membaca res.data.
function json_out($status, $message, $data = null)
{
    header('Content-Type: application/json; charset=utf-8');
    // array PHP diubah jadi teks JSON supaya bisa dibaca JavaScript
    echo json_encode(['status' => $status, 'message' => $message, 'data' => $data]);
    exit;
}

// CREATE / UPDATE / DELETE wajib memakai POST
// GET = mengambil data dan isinya terlihat di alamat browser. POST = mengirim perubahan, isinya di dalam badan permintaan.
function wajib_post()
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        // kalau file proses dibuka langsung lewat URL (GET), ditolak
        http_response_code(405);
        die('Metode tidak diizinkan. Gunakan POST.');
    }
}

// ambil isian form dengan aman: kalau tidak ada, pakai $default. trim() menghapus spasi di ujung
// Contoh: post('nama') sama dengan membaca $_POST['nama'], tapi tidak error kalau isiannya tidak dikirim.
function post($key, $default = '')
{
    return isset($_POST[$key]) ? trim((string) $_POST[$key]) : $default;
}

// ---------------------------------------------------------
// 2. Helper database
// Fungsi singkat yang meneruskan ke object Database (classes/Database.php).
// Parameter $conn dipertahankan supaya pemanggilan lama tetap jalan.
// ---------------------------------------------------------
// [Anggota 3] versi singkat dari method di class Database
// Contoh: db_all() untuk banyak baris, db_one() satu baris, db_val() satu angka, db_exec() untuk mengubah data.
function db_query($conn, $sql, $types = '', $params = [])
{
    return $GLOBALS['db']->query($sql, $types, $params);
}

function db_all($conn, $sql, $types = '', $params = [])
{
    return $GLOBALS['db']->all($sql, $types, $params);
}

function db_one($conn, $sql, $types = '', $params = [])
{
    return $GLOBALS['db']->one($sql, $types, $params);
}

function db_val($conn, $sql, $types = '', $params = [])
{
    return $GLOBALS['db']->val($sql, $types, $params);
}

function db_exec($conn, $sql, $types = '', $params = [])
{
    return $GLOBALS['db']->exec($sql, $types, $params);
}

function db_insert($conn, $sql, $types = '', $params = [])
{
    $GLOBALS['db']->query($sql, $types, $params);
    return $GLOBALS['db']->getKoneksi()->insert_id;
}

// ---------------------------------------------------------
// 3. Upload gambar
// ---------------------------------------------------------
// dipakai untuk bukti bayar, foto profil, struk, dll.
// [Anggota 2] mengembalikan nama file yang disimpan di database
// Gambarnya disimpan di folder uploads, sedangkan database hanya menyimpan nama file-nya supaya database tetap ringan.
// Tiga pemeriksaan sebelum disimpan: ukuran, ekstensi, dan isi file. Kalau satu saja gagal, upload ditolak.
// Isi file diperiksa karena nama bisa dipalsukan: virus.php bisa diganti nama jadi foto.jpg, tapi isinya tetap bukan gambar.
function upload_gambar($field, $folder, $wajib = false)
{
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        if ($wajib) throw new Exception('Foto/gambar wajib diupload.');
        return null;
    }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) throw new Exception('Upload gagal (kode ' . $f['error'] . ').');
    // cek 1: ukuran maksimal 3 MB
    if ($f['size'] > 3 * 1024 * 1024) throw new Exception('Ukuran gambar maksimal 3 MB.');
    // cek 2: ekstensi file harus gambar
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'])) throw new Exception('Format gambar harus JPG, PNG, WEBP, atau GIF.');
    // cek 3: isinya harus benar-benar gambar, jadi file .php yang diganti nama jadi .jpg tetap ditolak
    if (@getimagesize($f['tmp_name']) === false) throw new Exception('File yang diupload bukan gambar yang valid.');

    // nama file dibuat acak supaya tidak bentrok dan tidak bisa ditebak
    $nama = $folder . '/' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    // pindahkan dari folder sementara PHP ke folder uploads/
    if (!move_uploaded_file($f['tmp_name'], ROOT_PATH . '/uploads/' . $nama)) {
        throw new Exception('Gagal menyimpan file upload.');
    }
    return $nama;
}

// [Anggota 2]
// strpos($path, '..') mencegah path seperti ../config/koneksi.php, jadi yang bisa dihapus hanya file di folder uploads.
function hapus_file($path)
{
    if ($path && strpos($path, '..') === false) {
        $full = ROOT_PATH . '/uploads/' . $path;
        if (is_file($full)) @unlink($full);
    }
}

// [Anggota 2] database hanya menyimpan nama file, di sini dijadikan alamat lengkap
function foto_url($path)
{
    return $path ? url('uploads/' . $path) : '';
}

// Foto profil bulat: foto yang diupload user, atau huruf depan nama jika belum ada foto
//   $ukuran : kelas lebar/tinggi, mis. 'w-10 h-10'
//   $warna  : kelas warna untuk lingkaran inisial
// [Anggota 3]
function avatar($foto, $nama, $ukuran = 'w-10 h-10', $warna = 'bg-slate-200 text-slate-800 text-sm font-semibold')
{
    if ($foto) {
        return '<img src="' . e(foto_url($foto)) . '" alt="Foto profil ' . e($nama) . '" class="' . $ukuran . ' rounded-full object-cover shrink-0">';
    }
    return '<span class="' . $ukuran . ' ' . $warna . ' rounded-full grid place-items-center shrink-0">' . e(strtoupper(mb_substr((string) $nama, 0, 1))) . '</span>';
}

// Gambar barang: foto asli, atau placeholder polos dengan inisial
// [Anggota 2]
function gambar_barang($barang, $kelas = 'h-40')
{
    if (!empty($barang['foto'])) {
        return '<img src="' . e(foto_url($barang['foto'])) . '" alt="' . e($barang['nama']) . '" class="w-full ' . $kelas . ' object-cover">';
    }
    // warna latar polos bergantian dari palet (cream, beige, sand)
    $warna = [['bg-slate-100', 'text-brand-400'], ['bg-slate-200', 'text-brand-500'], ['bg-brand-100', 'text-brand-600'], ['bg-orange-50', 'text-orange-400']];
    [$bg, $tx] = $warna[((int) ($barang['id'] ?? 0)) % count($warna)];
    $kata = preg_split('/\s+/', trim($barang['nama']));
    $inisial = strtoupper(mb_substr($kata[0] ?? '', 0, 1) . mb_substr($kata[1] ?? '', 0, 1));
    return '<div class="w-full ' . $kelas . ' ' . $bg . ' flex items-center justify-center">
              <span class="' . $tx . ' text-3xl font-semibold tracking-widest">' . e($inisial) . '</span></div>';
}

// Cover trip: blok warna polos + nama negara (gaya editorial)
// [Anggota 1]
// Kalau trip punya foto, fotonya dipakai. Kalau belum, dibuatkan kotak berwarna dengan nama negara supaya tampilan tidak kosong.
function cover_trip($trip, $kelas = 'h-32')
{
    $warna = [['bg-brand-500', 'text-white'], ['bg-slate-800', 'text-slate-100'], ['bg-slate-200', 'text-slate-800'], ['bg-brand-300', 'text-slate-900']];
    [$bg, $tx] = $warna[((int) $trip['id']) % count($warna)];
    $kecil = (int) preg_replace('/\D/', '', $kelas) <= 20;   // thumbnail kecil (mis. h-16)
    $tgl = !empty($trip['tgl_berangkat']) ? date('d.m.y', strtotime($trip['tgl_berangkat'])) : '';

    // Ada foto cover → tampilkan foto kota dengan nama negara di atasnya
    if (!empty($trip['cover'])) {
        $img = '<img src="' . e(foto_url($trip['cover'])) . '" alt="' . e($trip['tujuan']) . '" class="absolute inset-0 w-full h-full object-cover" loading="lazy">';
        if ($kecil) {
            return '<div class="relative ' . $kelas . ' overflow-hidden bg-slate-200">' . $img . '</div>';
        }
        return '<div class="relative ' . $kelas . ' overflow-hidden bg-slate-800 text-white p-5 flex flex-col justify-end">' . $img . '
              <div class="absolute inset-0 bg-black/35"></div>
              <span class="relative text-[10px] uppercase tracking-[0.2em] opacity-90">Berangkat ' . e($tgl) . '</span>
              <span class="relative text-2xl font-semibold uppercase tracking-[0.12em] leading-tight">' . e($trip['tujuan']) . '</span></div>';
    }

    if ($kecil) {
        return '<div class="' . $kelas . ' ' . $bg . ' ' . $tx . ' grid place-items-center text-sm font-semibold tracking-wider">'
            . e(strtoupper(mb_substr($trip['tujuan'], 0, 3))) . '</div>';
    }
    return '<div class="relative ' . $kelas . ' ' . $bg . ' ' . $tx . ' overflow-hidden p-5 flex flex-col justify-end">
              <span class="text-[10px] uppercase tracking-[0.2em] opacity-70">Berangkat ' . e($tgl) . '</span>
              <span class="text-2xl font-semibold uppercase tracking-[0.12em] leading-tight">' . e($trip['tujuan']) . '</span></div>';
}

// ---------------------------------------------------------
// 4. Label & badge status
// ---------------------------------------------------------
// [Anggota 4] satu tempat untuk nama dan warna semua status, jadi tampilannya sama di semua halaman
// Database menyimpan kata singkat seperti dana_ditahan. Fungsi ini menerjemahkannya jadi "Dana Ditahan" lengkap dengan warnanya.
function info_status($status)
{
    $map = [
        // order
        'menunggu_bayar' => ['Menunggu Bayar', 'bg-amber-50 text-amber-800 border-amber-200'],
        'dana_ditahan'   => ['Dana Ditahan', 'bg-sky-50 text-sky-800 border-sky-200'],
        'barang_dibeli'  => ['Barang Dibeli', 'bg-indigo-50 text-indigo-800 border-indigo-200'],
        'siap_kirim'     => ['Lunas · Siap Kirim', 'bg-brand-50 text-brand-800 border-brand-200'],
        'dikirim'        => ['Dikirim', 'bg-cyan-50 text-cyan-800 border-cyan-200'],
        'selesai'        => ['Selesai', 'bg-teal-50 text-teal-800 border-teal-200'],
        'dibatalkan'     => ['Dibatalkan', 'bg-rose-50 text-rose-800 border-rose-200'],
        'komplain'       => ['Komplain', 'bg-orange-50 text-orange-800 border-orange-200'],
        // trip
        'open'           => ['Open PO', 'bg-teal-50 text-teal-800 border-teal-200'],
        'closed'         => ['PO Ditutup', 'bg-slate-100 text-slate-600 border-slate-300'],
        'berangkat'      => ['Berangkat', 'bg-sky-50 text-sky-800 border-sky-200'],
        // umum
        'aktif'          => ['Aktif', 'bg-teal-50 text-teal-800 border-teal-200'],
        'menunggu'       => ['Menunggu', 'bg-amber-50 text-amber-800 border-amber-200'],
        'valid'          => ['Valid', 'bg-teal-50 text-teal-800 border-teal-200'],
        'ditolak'        => ['Ditolak', 'bg-rose-50 text-rose-800 border-rose-200'],
        'tidak_valid'    => ['Tidak Valid', 'bg-slate-100 text-slate-600 border-slate-300'],
        'ditarik'        => ['Ditarik', 'bg-slate-100 text-slate-600 border-slate-300'],
        'batal'          => ['Batal', 'bg-slate-100 text-slate-600 border-slate-300'],
        'dibekukan'      => ['Dibekukan', 'bg-orange-50 text-orange-800 border-orange-200'],
        'diblokir'       => ['Diblokir', 'bg-rose-50 text-rose-800 border-rose-200'],
        'diajukan'       => ['Diajukan', 'bg-amber-50 text-amber-800 border-amber-200'],
        'diproses'       => ['Diproses', 'bg-sky-50 text-sky-800 border-sky-200'],
        'belum'          => ['Belum Upload', 'bg-slate-100 text-slate-600 border-slate-200'],
        'dibeli'         => ['Dibeli', 'bg-teal-50 text-teal-800 border-teal-200'],
        'sebagian'       => ['Sebagian', 'bg-amber-50 text-amber-800 border-amber-200'],
        'gagal'          => ['Gagal Dibeli', 'bg-rose-50 text-rose-800 border-rose-200'],
    ];
    return $map[$status] ?? [ucwords(str_replace('_', ' ', $status)), 'bg-slate-100 text-slate-600 border-slate-200'];
}

// [Anggota 4] mencetak label status berwarna
function badge($status)
{
    [$label, $kelas] = info_status($status);
    return '<span class="badge-status inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium border whitespace-nowrap ' . $kelas . '" data-status="' . e($status) . '">' . e($label) . '</span>';
}

// [Anggota 1]
// Jastiper Terpercaya mendapat label hijau, yang lain berlabel Baru. Levelnya ditentukan di statistik_jastiper().
function badge_level($level)
{
    if ($level === 'Terpercaya') {
        return '<span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium bg-green-600 text-white">Terpercaya</span>';
    }
    return '<span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-medium border border-slate-300 text-slate-600">Baru</span>';
}

// [Anggota 1] rating angka diubah jadi 5 bintang
function bintang($rating)
{
    $html = '';
    for ($i = 1; $i <= 5; $i++) {
        $html .= '<span class="' . ($i <= round($rating) ? 'text-amber-400' : 'text-slate-400') . '">★</span>';
    }
    return $html;
}

// ---------------------------------------------------------
// 5. Kuota, stok, statistik
// ---------------------------------------------------------
// [Anggota 1] meneruskan ke class Trip
function kuota_terpakai($conn, $trip_id)
{
    return $GLOBALS['tripModel']->kuotaTerpakai($trip_id);
}

// [Anggota 1] meneruskan ke class Trip
// Contoh: kuota trip 50, sudah dipesan 30, maka sisanya 20. Kalau sebuah order batal, sisanya otomatis bertambah lagi.
function sisa_kuota($conn, $trip_id)
{
    return $GLOBALS['tripModel']->sisaKuota($trip_id);
}

// [Anggota 2] stok barang Live Jastip dikurangi yang sudah dipesan
// Barang Live Jastip memakai stok sendiri, tidak memakai kuota trip, karena jumlahnya terbatas di toko saat itu.
function sisa_stok_temuan($conn, $barang_id)
{
    $stok = (int) db_val($conn, "SELECT stok FROM barang WHERE id = ?", 'i', [$barang_id]);
    $dipesan = (int) db_val($conn, "SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
        WHERE oi.barang_id = ? AND o.status <> 'dibatalkan'", 'i', [$barang_id]);
    return max(0, $stok - $dipesan);
}

// [Anggota 3] untuk mengecek batas per pembeli
function qty_dipesan_pembeli($conn, $barang_id, $pembeli_id)
{
    return (int) db_val($conn, "SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
        WHERE oi.barang_id = ? AND o.pembeli_id = ? AND o.status <> 'dibatalkan'", 'ii', [$barang_id, $pembeli_id]);
}

// Jumlah maksimal barang yang masih bisa dipesan seorang pembeli
// $qty_reguler_lain = qty barang reguler lain di keranjang (ikut memakai kuota trip)
// diambil angka TERKECIL antara sisa jatah pembeli dan sisa kuota (atau sisa stok Live Jastip)
// [Anggota 3]
// Contoh: batas 3 per pembeli, sudah pesan 1, berarti jatahnya sisa 2. Kuota trip sisa 1. Yang terkecil dipakai, jadi maksimal 1.
// Fungsi ini dipakai di katalog, keranjang, dan checkout, jadi aturannya sama di ketiga tempat.
function maks_qty($conn, $barang, $pembeli_id, $qty_reguler_lain = 0)
{
    $batas = (int) $barang['batas_per_pembeli'] - ($pembeli_id ? qty_dipesan_pembeli($conn, $barang['id'], $pembeli_id) : 0);
    if ($barang['is_temuan']) {
        $sedia = sisa_stok_temuan($conn, $barang['id']);
    } else {
        $sedia = sisa_kuota($conn, $barang['trip_id']) - $qty_reguler_lain;
    }
    return ['maks' => max(0, min($batas, $sedia)), 'batas_sisa' => max(0, $batas), 'sedia' => max(0, $sedia)];
}

// Jumlah barang reguler lain di keranjang yang berasal dari TRIP YANG SAMA
// (barang dari trip lain tidak memakai kuota trip ini)
// [Anggota 3]
function qty_reguler_sekeranjang($conn, array $items, $barang)
{
    if ($barang['is_temuan']) return 0;
    $n = 0;
    foreach ($items as $bid => $q) {
        if ((int) $bid === (int) $barang['id']) continue;
        $b = db_one($conn, "SELECT trip_id, is_temuan FROM barang WHERE id = ?", 'i', [$bid]);
        if ($b && !$b['is_temuan'] && (int) $b['trip_id'] === (int) $barang['trip_id']) $n += $q;
    }
    return $n;
}

// Barang bisa dipesan? (trip open untuk barang biasa, berangkat untuk Barang Live Jastip)
// barang biasa: saat PO open. Barang Live Jastip: saat jastiper sudah berangkat
// [Anggota 2]
// Tanda ? : adalah if singkat. Kalau barang Live Jastip syaratnya "berangkat", kalau barang biasa syaratnya "open".
function barang_bisa_dipesan($barang, $status_trip)
{
    if (!$barang['aktif']) return false;
    return $barang['is_temuan'] ? $status_trip === 'berangkat' : $status_trip === 'open';
}

// [Anggota 2] dipakai untuk mengunci harga dan mencegah barang dihapus
// Harga barang yang sudah dipesan dikunci, supaya pembeli yang sudah checkout tidak dirugikan perubahan harga.
function barang_sudah_dipesan($conn, $barang_id)
{
    return (int) db_val($conn, "SELECT COUNT(*) FROM order_items WHERE barang_id = ?", 'i', [$barang_id]) > 0;
}

// Rekam jejak jastiper dihitung otomatis dari database
// [Anggota 1] semua angka dihitung dari database, jastiper tidak bisa mengisinya sendiri
// Yang dihitung: trip selesai, order selesai, order gagal, rata-rata rating, jumlah ulasan, laporan valid, dan lama bergabung.
// Tingkat berhasil = order selesai dibagi semua order yang sudah final, dikali 100. Contoh 9 dari 10 = 90%.
function statistik_jastiper($conn, $jastiper_id)
{
    $s = [];
    $s['trip_selesai'] = (int) db_val($conn, "SELECT COUNT(*) FROM trips WHERE jastiper_id = ? AND status = 'selesai'", 'i', [$jastiper_id]);
    $s['trip_total'] = (int) db_val($conn, "SELECT COUNT(*) FROM trips WHERE jastiper_id = ? AND status <> 'dibatalkan'", 'i', [$jastiper_id]);
    $s['order_selesai'] = (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE jastiper_id = ? AND status = 'selesai'", 'i', [$jastiper_id]);
    // order gagal karena jastiper = batal setelah dana ditahan (bukan batal karena pembeli tidak bayar)
    $s['order_gagal'] = (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE jastiper_id = ? AND status = 'dibatalkan' AND dibayar > 0 AND kompensasi = 0", 'i', [$jastiper_id]);
    $final = $s['order_selesai'] + $s['order_gagal'];
    $s['tingkat_berhasil'] = $final > 0 ? round($s['order_selesai'] / $final * 100) : 0;
    $r = db_one($conn, "SELECT COALESCE(AVG(rating),0) rata, COUNT(*) jml FROM ulasan WHERE jastiper_id = ?", 'i', [$jastiper_id]);
    $s['rating'] = round((float) $r['rata'], 1);
    $s['jumlah_ulasan'] = (int) $r['jml'];
    $s['laporan_valid'] = (int) db_val($conn, "SELECT COUNT(*) FROM laporan WHERE terlapor_id = ? AND status = 'valid'", 'i', [$jastiper_id]);
    $join = db_val($conn, "SELECT created_at FROM users WHERE id = ?", 'i', [$jastiper_id]);
    $hari = $join ? (int) floor((time() - strtotime($join)) / 86400) : 0;
    $s['lama_gabung'] = $hari >= 365 ? floor($hari / 365) . ' tahun' : ($hari >= 30 ? floor($hari / 30) . ' bulan' : max(1, $hari) . ' hari');
    // Badge Terpercaya butuh 3 syarat sekaligus: minimal 5 trip selesai, rating minimal 4,5, dan tidak ada laporan yang terbukti.
    $s['level'] = ($s['trip_selesai'] >= 5 && $s['rating'] >= 4.5 && $s['laporan_valid'] === 0) ? 'Terpercaya' : 'Baru';
    return $s;
}

// ---------------------------------------------------------
// 6. Order: kode, log status, mutasi saldo
// ---------------------------------------------------------
// contoh hasil: JST-261213-A1B2C
// [Anggota 3]
// JST = JastipIn, 6 angka = tanggal, 5 karakter terakhir acak. Kodenya sulit ditebak karena dipakai di halaman lacak yang terbuka untuk umum.
function buat_kode_order($conn)
{
    do {
        $kode = 'JST-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    // diulang kalau kodenya kebetulan sudah dipakai, jadi pasti unik
    } while (db_val($conn, "SELECT COUNT(*) FROM orders WHERE kode = ?", 's', [$kode]) > 0);
    return $kode;
}

// [Anggota 4] mencatat riwayat tanpa mengubah status
function log_status($conn, $order_id, $status, $keterangan)
{
    $GLOBALS['orderModel']->catatStatus($order_id, $status, $keterangan);
}

// [Anggota 4] mengubah status sekaligus mencatat riwayatnya
function ubah_status_order($conn, $order_id, $status, $keterangan)
{
    $GLOBALS['orderModel']->ubahStatus($order_id, $status, $keterangan);
}

// Mutasi saldo hanya dibuat oleh sistem (read only bagi user)
// [Anggota 4]
// Mutasi itu seperti buku tabungan: tiap baris berisi jenis, jumlah, dan keterangannya.
// Saldo user dan catatannya selalu diubah bersama di fungsi ini, jadi saldo jastiper selalu cocok dengan catatannya.
function tambah_mutasi($conn, $user_id, $order_id, $jenis, $nominal, $keterangan, $ubah_saldo = true)
{
    // setiap uang keluar / masuk dicatat, jadi asal saldo selalu bisa ditelusuri
    db_exec($conn, "INSERT INTO mutasi_saldo (user_id, order_id, jenis, nominal, keterangan, created_at) VALUES (?,?,?,?,?,?)",
        'iisdss', [$user_id, $order_id, $jenis, $nominal, $keterangan, sekarang()]);
    // refund pembeli memakai false: hanya dicatat, saldo user tidak ditambah
    if ($ubah_saldo) {
        db_exec($conn, "UPDATE users SET saldo = saldo + ? WHERE id = ?", 'di', [$nominal, $user_id]);
    }
}

// [Anggota 3] ambil satu order berdasarkan id
function ambil_order($conn, $order_id)
{
    return db_one($conn, "SELECT * FROM orders WHERE id = ?", 'i', [$order_id]);
}

// [Anggota 4] nilai barang yang benar-benar dibeli = harga x qty_dibeli
function subtotal_berhasil($conn, $order_id)
{
    return (float) db_val($conn, "SELECT COALESCE(SUM(harga * qty_dibeli),0) FROM order_items WHERE order_id = ?", 'i', [$order_id]);
}

// Pembatalan order + pengembalian dana sesuai aturan
// $kompensasi = bagian dana yang hangus untuk jastiper
// [Anggota 3]
// Dipakai oleh semua jenis pembatalan: oleh pembeli, oleh jastiper (trip batal), oleh admin (komplain), dan otomatis (lewat batas waktu).
// Contoh: pembeli sudah bayar DP 50.000 lalu membatalkan sendiri. 50.000 menjadi kompensasi jastiper dan refund-nya 0.
// Contoh lain: jastiper yang membatalkan trip. Kompensasinya 0, jadi seluruh uang kembali ke pembeli.
function batalkan_order($conn, $order, $keterangan, $kompensasi = 0)
{
    $id = (int) $order['id'];
    // pembayaran yang masih menunggu ikut dibatalkan
    db_exec($conn, "UPDATE payments SET status = 'batal' WHERE order_id = ? AND status = 'menunggu'", 'i', [$id]);
    // sisa uang order ini yang masih dipegang platform
    $ditahan = (float) $order['dibayar'] - (float) $order['refund'] - (float) $order['tahap1'] - (float) $order['tahap2'] - (float) $order['kompensasi'];
    // kompensasi untuk jastiper tidak boleh melebihi uang yang ada
    $kompensasi = min($kompensasi, max(0, $ditahan));
    // sisanya dikembalikan ke pembeli
    $refund = max(0, $ditahan - $kompensasi);
    if ($kompensasi > 0) {
        tambah_mutasi($conn, $order['jastiper_id'], $id, 'kompensasi', $kompensasi, 'Kompensasi pembatalan ' . $order['kode']);
    }
    if ($refund > 0) {
        tambah_mutasi($conn, $order['pembeli_id'], $id, 'refund', $refund, 'Refund pembatalan ' . $order['kode'], false);
    }
    db_exec($conn, "UPDATE orders SET refund = refund + ?, kompensasi = kompensasi + ? WHERE id = ?", 'ddi', [$refund, $kompensasi, $id]);
    $info = $refund > 0 ? ' Refund ' . rupiah($refund) . ' ke pembeli.' : '';
    $info .= $kompensasi > 0 ? ' ' . rupiah($kompensasi) . ' hangus sebagai kompensasi jastiper.' : '';
    ubah_status_order($conn, $id, 'dibatalkan', $keterangan . $info);
}

// Verifikasi pembelian oleh admin → pencairan tahap 1 + refund item gagal
// [Anggota 4]
// Dijalankan saat admin menyetujui struk dan foto barang. Jastiper mendapat setengah dulu sebagai pengganti uang belanja,
// setengahnya lagi ditahan sampai barang diterima. Jadi jastiper tidak rugi modal, dan pembeli tetap aman.
// Contoh: barang berhasil dibeli 100.000, maka tahap 1 = 50.000 masuk ke saldo jastiper.
function proses_tahap1($conn, $order_id)
{
    $o = ambil_order($conn, $order_id);
    // hanya order yang dananya ditahan dan belanjanya sudah selesai
    if (!$o || $o['status'] !== 'dana_ditahan' || !$o['belanja_final']) {
        throw new Exception('Order belum siap diverifikasi.');
    }
    // pisahkan nilai barang yang berhasil dan yang gagal dibeli
    $berhasil = subtotal_berhasil($conn, $order_id);
    $gagal = (float) $o['subtotal'] - $berhasil;

    // semua barang gagal → order batal
    if ($berhasil <= 0) {
        batalkan_order($conn, $o, 'Semua item gagal dibeli, order batal.');
        return 'Semua item gagal dibeli. Order dibatalkan dan seluruh dana dikembalikan.';
    }

    // tahap 1 = 50% dari barang yang berhasil dibeli
    $tahap1 = round($berhasil * PERSEN_DP);
    tambah_mutasi($conn, $o['jastiper_id'], $order_id, 'cair_tahap1', $tahap1, 'Pencairan tahap 1 ' . $o['kode']);

    if ($o['pilihan_bayar'] === 'dp') {
        $refund = round($gagal * PERSEN_DP);                    // DP item gagal dikembalikan
        // Contoh: barang 100.000 + ongkir 20.000, DP yang sudah dibayar 50.000. Pelunasannya 120.000 - 50.000 = 70.000.
        $pelunasan = $berhasil + (float) $o['ongkir'] - ((float) $o['dibayar'] - $refund);
        $status = 'barang_dibeli';
        $batas = date('Y-m-d H:i:s', strtotime('+' . BATAS_PELUNASAN_HARI . ' days'));
        $ket = 'Struk & foto valid. Tahap 1 cair ' . rupiah($tahap1) . '. Tagihan pelunasan ' . rupiah($pelunasan) . ' (bayar dalam ' . BATAS_PELUNASAN_HARI . ' hari).';
    } else {
        $refund = $gagal;                                       // lunas: refund 100% harga item gagal
        $pelunasan = 0;
        $status = 'siap_kirim';
        $batas = null;
        $ket = 'Struk & foto valid. Tahap 1 cair ' . rupiah($tahap1) . '. Pesanan sudah lunas, siap dikirim.';
    }
    if ($refund > 0) {
        tambah_mutasi($conn, $o['pembeli_id'], $order_id, 'refund', $refund, 'Refund item gagal dibeli ' . $o['kode'], false);
        $ket .= ' Refund item gagal ' . rupiah($refund) . '.';
    }
    db_exec($conn, "UPDATE orders SET tahap1 = ?, refund = refund + ?, pelunasan = ?, batas_bayar = ?, foto_status = 'valid' WHERE id = ?",
        'dddsi', [$tahap1, $refund, $pelunasan, $batas, $order_id]);
    ubah_status_order($conn, $order_id, $status, $ket);
    return $ket;
}

// Barang diterima → pencairan tahap 2 (sisa + ongkir - biaya layanan)
// [Anggota 4] contoh: barang 100.000 + ongkir 20.000 - tahap 1 50.000 - biaya 3.000 = 67.000
// Dijalankan saat pembeli klik Diterima, saat 3 hari lewat tanpa komplain, atau saat admin menolak komplain.
// Biaya layanan 3% adalah pendapatan platform, dan hanya dihitung dari barang yang berhasil dibeli, bukan dari ongkir.
function cair_tahap2($conn, $order_id, $keterangan)
{
    $o = ambil_order($conn, $order_id);
    $berhasil = subtotal_berhasil($conn, $order_id);
    $biaya = round($berhasil * BIAYA_LAYANAN);
    $tahap2 = max(0, $berhasil + (float) $o['ongkir'] - (float) $o['tahap1'] - $biaya);
    tambah_mutasi($conn, $o['jastiper_id'], $order_id, 'cair_tahap2', $tahap2, 'Pencairan tahap 2 ' . $o['kode']);
    db_exec($conn, "UPDATE orders SET tahap2 = ?, biaya_layanan = ?, selesai_at = ? WHERE id = ?", 'ddsi', [$tahap2, $biaya, sekarang(), $order_id]);
    ubah_status_order($conn, $order_id, 'selesai', $keterangan . ' Tahap 2 cair ' . rupiah($tahap2) . ' (biaya layanan ' . rupiah($biaya) . ').');
}

// ---------------------------------------------------------
// 7. Alokasi otomatis barang dari struk ke order (FIFO)
// ---------------------------------------------------------
// Dihitung ulang setiap kali struk ditambah / dikoreksi / dihapus, sehingga hasilnya selalu konsisten.
// Barang dari semua struk (kecuali yang ditolak) dibagi ke order yang belum final sesuai urutan waktu order.
// [Anggota 2] FIFO = First In First Out, yang order duluan dilayani duluan
// Masalah yang diselesaikan: 3 orang pesan barang yang sama, total 5 pcs, tapi di toko hanya ada 4. Siapa yang dapat?
// Jawabannya yang pesan duluan. Contoh: Budi pesan 2, Sari 2, Andi 1. Budi dapat 2, Sari dapat 2, Andi 0 lalu uangnya direfund.
// Jastiper cukup mengisi jumlah barang dari struk, pembagiannya dikerjakan sistem sehingga adil dan tidak bisa pilih kasih.
function realokasi_trip($conn, $trip_id)
{
    // 1. kosongkan alokasi untuk order yang belum final
    db_exec($conn, "UPDATE order_items oi JOIN orders o ON o.id = oi.order_id SET oi.qty_dibeli = 0
        WHERE o.trip_id = ? AND o.status = 'dana_ditahan' AND o.belanja_final = 0", 'i', [$trip_id]);

    $barang = db_all($conn, "SELECT id FROM barang WHERE trip_id = ?", 'i', [$trip_id]);
    foreach ($barang as $b) {
        // 2. stok dari struk dikurangi yang sudah terpakai order final
        $dari_struk = (int) db_val($conn, "SELECT COALESCE(SUM(d.qty),0) FROM pembelian_detail d JOIN pembelian p ON p.id = d.pembelian_id
            WHERE p.trip_id = ? AND p.status <> 'ditolak' AND d.barang_id = ?", 'ii', [$trip_id, $b['id']]);
        $terpakai = (int) db_val($conn, "SELECT COALESCE(SUM(oi.qty_dibeli),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id
            WHERE o.trip_id = ? AND oi.barang_id = ?", 'ii', [$trip_id, $b['id']]);
        $sisa = $dari_struk - $terpakai;

        // 3. bagikan FIFO: yang order duluan dapat duluan
        $items = db_all($conn, "SELECT oi.id, oi.qty FROM order_items oi JOIN orders o ON o.id = oi.order_id
            WHERE o.trip_id = ? AND oi.barang_id = ? AND o.status = 'dana_ditahan' AND o.belanja_final = 0
            ORDER BY o.created_at ASC, o.id ASC", 'ii', [$trip_id, $b['id']]);
        foreach ($items as $it) {
            if ($sisa <= 0) break;
            // ambil sebanyak yang dibutuhkan, atau sebanyak sisa barang kalau tidak cukup
            $ambil = min((int) $it['qty'], $sisa);
            db_exec($conn, "UPDATE order_items SET qty_dibeli = ? WHERE id = ?", 'ii', [$ambil, $it['id']]);
            $sisa -= $ambil;
        }
    }
}

// Tandai hasil belanja final: item kurang = gagal dibeli
// [Anggota 2]
// Dijalankan saat jastiper menekan "selesai belanja". Barang yang jumlahnya kurang ditandai sebagian atau gagal, lalu menunggu admin.
function finalisasi_belanja($conn, $trip_id)
{
    $orders = db_all($conn, "SELECT id, kode FROM orders WHERE trip_id = ? AND status = 'dana_ditahan' AND belanja_final = 0", 'i', [$trip_id]);
    foreach ($orders as $o) {
        db_exec($conn, "UPDATE order_items SET status = CASE
            WHEN qty_dibeli >= qty THEN 'dibeli' WHEN qty_dibeli = 0 THEN 'gagal' ELSE 'sebagian' END WHERE order_id = ?", 'i', [$o['id']]);
        db_exec($conn, "UPDATE orders SET belanja_final = 1 WHERE id = ?", 'i', [$o['id']]);
        $gagal = (int) db_val($conn, "SELECT COUNT(*) FROM order_items WHERE order_id = ? AND status <> 'dibeli'", 'i', [$o['id']]);
        log_status($conn, $o['id'], 'dana_ditahan', 'Belanja selesai' . ($gagal ? ", $gagal item gagal/sebagian dibeli" : ', semua item berhasil dibeli') . '. Menunggu verifikasi admin.');
    }
    return count($orders);
}

// ---------------------------------------------------------
// 8. Proses otomatis (dijalankan setiap halaman dibuka)
// ---------------------------------------------------------
// dipanggil di config/koneksi.php, jadi jalan setiap kali ada halaman yang dibuka (tanpa cron job)
// [Anggota 4]
// Ada 4 pekerjaan otomatis: menutup PO, membatalkan order yang tidak dibayar, membatalkan order yang tidak dilunasi,
// dan menyelesaikan order yang sudah 3 hari dikirim tanpa komplain.
// Biasanya pekerjaan seperti ini memakai cron job (jadwal di server). Di sini cukup dititipkan ke halaman yang dibuka, jadi jalan juga di XAMPP.
function jalankan_otomatis($conn)
{
    // static = nilainya diingat, supaya fungsi ini hanya jalan sekali per request
    static $sudah = false;
    if ($sudah) return;
    $sudah = true;
    $now = sekarang();
    $hari_ini = date('Y-m-d');

    try {
        $conn->begin_transaction();

        // a. Tutup PO: tanggal tutup lewat atau kuota habis
        db_exec($conn, "UPDATE trips SET status = 'closed' WHERE status = 'open' AND tgl_tutup < ?", 's', [$hari_ini]);
        db_exec($conn, "UPDATE trips t SET t.status = 'closed' WHERE t.status = 'open' AND t.kuota <= (
            SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN barang b ON b.id = oi.barang_id
            WHERE o.trip_id = t.id AND o.status <> 'dibatalkan' AND b.is_temuan = 0)");

        // b. Order belum dibayar lewat batas waktu → batal otomatis, kuota kembali
        $telat = db_all($conn, "SELECT * FROM orders o WHERE o.status = 'menunggu_bayar' AND o.batas_bayar < ?
            AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id AND p.status = 'menunggu')", 's', [$now]);
        foreach ($telat as $o) {
            batalkan_order($conn, $o, 'Batal otomatis: lewat batas waktu pembayaran. Kuota dikembalikan ke trip.');
        }

        // c. Pelunasan lewat 3 hari → batal, DP hangus, pembeli dapat catatan pelanggaran
        $telat = db_all($conn, "SELECT * FROM orders o WHERE o.status = 'barang_dibeli' AND o.batas_bayar < ?
            AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id AND p.status = 'menunggu')", 's', [$now]);
        foreach ($telat as $o) {
            $ditahan = (float) $o['dibayar'] - (float) $o['refund'] - (float) $o['tahap1'] - (float) $o['kompensasi'];
            batalkan_order($conn, $o, 'Batal otomatis: pelunasan tidak dibayar dalam ' . BATAS_PELUNASAN_HARI . ' hari. DP hangus.', max(0, $ditahan));
            db_exec($conn, "UPDATE users SET pelanggaran = pelanggaran + 1 WHERE id = ?", 'i', [$o['pembeli_id']]);
        }

        // d. Dikirim lebih dari 3 hari tanpa komplain → selesai otomatis + tahap 2
        $batas_kirim = date('Y-m-d H:i:s', strtotime('-' . AUTO_TERIMA_HARI . ' days'));
        $kirim = db_all($conn, "SELECT id FROM orders WHERE status = 'dikirim' AND dikirim_at < ?", 's', [$batas_kirim]);
        foreach ($kirim as $o) {
            cair_tahap2($conn, $o['id'], 'Konfirmasi otomatis ' . AUTO_TERIMA_HARI . ' hari setelah dikirim.');
        }

        $conn->commit();
    } catch (Throwable $ex) {
        $conn->rollback();
    }
}
