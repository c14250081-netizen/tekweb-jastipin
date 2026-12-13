<?php
// BAGIAN: Anggota 4
// ALUR: cek role → hitung angka sesuai role → balas JSON ke dashboard.js
// PENJELASAN:
// File ini menghitung semua angka di dashboard lalu membalasnya dalam bentuk JSON. Satu file melayani admin dan jastiper.
// Admin mendapat angka seluruh platform, jastiper hanya mendapat angka miliknya sendiri karena query-nya disaring dengan id dari session.
// Angka utamanya "Dana ditahan": uang masuk dikurangi refund, kompensasi, tahap 1, tahap 2, dan biaya layanan.
// =========================================================
// api/dashboard.php — data dashboard (GET, JSON) untuk admin & jastiper
// =========================================================
require_once __DIR__ . '/../config/koneksi.php';
// satu API untuk dua role, isi datanya dibedakan di bawah
$user = api_cek_login($conn, ['admin', 'jastiper']);

// 6 bulan terakhir untuk grafik
$bulan = [];
for ($i = 5; $i >= 0; $i--) {
    $bulan[] = date('Y-m', strtotime("first day of -$i month"));
}
$nama_bln = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

// ADMIN: angka dari seluruh platform
if ($user['role'] === 'admin') {
    $data = [
        'kartu' => [
            ['label' => 'Dana ditahan (rekber)', 'nilai' => (float) db_val($conn, "SELECT COALESCE(SUM(dibayar - refund - kompensasi - tahap1 - tahap2 - biaya_layanan),0) FROM orders"), 'uang' => true, 'ikon' => 'lock'],
            ['label' => 'Pendapatan platform', 'nilai' => (float) db_val($conn, "SELECT COALESCE(SUM(biaya_layanan),0) FROM orders"), 'uang' => true, 'ikon' => 'trending-up'],
            ['label' => 'Total transaksi masuk', 'nilai' => (float) db_val($conn, "SELECT COALESCE(SUM(nominal),0) FROM payments WHERE status = 'valid'"), 'uang' => true, 'ikon' => 'wallet'],
            ['label' => 'Saldo jastiper (belum ditarik)', 'nilai' => (float) db_val($conn, "SELECT COALESCE(SUM(saldo),0) FROM users WHERE role = 'jastiper'"), 'uang' => true, 'ikon' => 'banknote'],
        ],
        'mini' => [
            ['label' => 'Pembeli', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM users WHERE role = 'pembeli'")],
            ['label' => 'Jastiper aktif', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM users WHERE role = 'jastiper' AND status = 'aktif'")],
            ['label' => 'Trip berjalan', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM trips WHERE status IN ('open','closed','berangkat')")],
            ['label' => 'Order selesai', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE status = 'selesai'")],
        ],
        'tugas' => [
            ['label' => 'Jastiper menunggu verifikasi', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM users WHERE role='jastiper' AND status='menunggu'"), 'url' => 'admin/users.php'],
            ['label' => 'Pembayaran menunggu verifikasi', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM payments WHERE status='menunggu'"), 'url' => 'admin/pembayaran.php'],
            ['label' => 'Pembelian/struk menunggu verifikasi', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE status='dana_ditahan' AND belanja_final=1") + (int) db_val($conn, "SELECT COUNT(*) FROM pembelian WHERE status='menunggu'"), 'url' => 'admin/pembelian.php'],
            ['label' => 'Penarikan saldo', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM penarikan WHERE status IN ('diajukan','diproses')"), 'url' => 'admin/penarikan.php'],
            ['label' => 'Laporan & komplain', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM laporan WHERE status='menunggu'"), 'url' => 'admin/laporan.php'],
        ],
    ];
    // Grafiknya 6 bulan terakhir. Bulan yang tidak ada transaksinya tetap dikirim dengan nilai 0 supaya grafiknya tidak bolong.
    $grafik = [];
    // satu batang grafik per bulan. DATE_FORMAT mengambil tahun-bulan dari tanggal
    foreach ($bulan as $b) {
        $grafik[] = [
            'label' => $nama_bln[(int) substr($b, 5)],
            'nilai' => (float) db_val($conn, "SELECT COALESCE(SUM(nominal),0) FROM payments WHERE status='valid' AND DATE_FORMAT(created_at,'%Y-%m') = ?", 's', [$b]),
        ];
    }
    $data['grafik'] = ['judul' => 'Transaksi masuk ke rekber', 'data' => $grafik];
    $data['status'] = db_all($conn, "SELECT status, COUNT(*) jml FROM orders GROUP BY status");
} else {
    $jid = (int) $user['id'];
    $data = [
        'kartu' => [
            ['label' => 'Saldo tersedia', 'nilai' => (float) $user['saldo'], 'uang' => true, 'ikon' => 'wallet'],
            ['label' => 'Total pendapatan cair', 'nilai' => (float) db_val($conn, "SELECT COALESCE(SUM(nominal),0) FROM mutasi_saldo WHERE user_id = ? AND jenis IN ('cair_tahap1','cair_tahap2','kompensasi')", 'i', [$jid]), 'uang' => true, 'ikon' => 'trending-up'],
            ['label' => 'Dana masih ditahan', 'nilai' => (float) db_val($conn, "SELECT COALESCE(SUM(dibayar - refund - kompensasi - tahap1 - tahap2 - biaya_layanan),0) FROM orders WHERE jastiper_id = ?", 'i', [$jid]), 'uang' => true, 'ikon' => 'lock'],
            ['label' => 'Order aktif', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE jastiper_id = ? AND status NOT IN ('selesai','dibatalkan')", 'i', [$jid]), 'uang' => false, 'ikon' => 'package'],
        ],
        'tugas' => [
            ['label' => 'Order perlu dibelanjakan (dana ditahan)', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE jastiper_id = ? AND status='dana_ditahan' AND belanja_final=0", 'i', [$jid]), 'url' => 'jastiper/pembelian.php'],
            ['label' => 'Order perlu foto bukti', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE jastiper_id = ? AND status='dana_ditahan' AND belanja_final=1 AND foto_status IN ('belum','ditolak')", 'i', [$jid]), 'url' => 'jastiper/pesanan.php'],
            ['label' => 'Order siap dikirim (input resi)', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE jastiper_id = ? AND status='siap_kirim'", 'i', [$jid]), 'url' => 'jastiper/pesanan.php'],
            ['label' => 'Komplain berjalan', 'nilai' => (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE jastiper_id = ? AND status='komplain'", 'i', [$jid]), 'url' => 'jastiper/pesanan.php'],
        ],
    ];
    $grafik = [];
    foreach ($bulan as $b) {
        $grafik[] = [
            'label' => $nama_bln[(int) substr($b, 5)],
            'nilai' => (float) db_val($conn, "SELECT COALESCE(SUM(nominal),0) FROM mutasi_saldo WHERE user_id = ? AND jenis IN ('cair_tahap1','cair_tahap2','kompensasi') AND DATE_FORMAT(created_at,'%Y-%m') = ?", 'is', [$jid, $b]),
        ];
    }
    $data['grafik'] = ['judul' => 'Pendapatan cair per bulan', 'data' => $grafik];
    $data['status'] = db_all($conn, "SELECT status, COUNT(*) jml FROM orders WHERE jastiper_id = ? GROUP BY status", 'i', [$jid]);
}

// tambahkan label dan warna badge, jadi JavaScript tidak perlu mengatur lagi
foreach ($data['status'] as &$s) {
    [$s['label'], $s['kelas']] = info_status($s['status']);
}
unset($s);

json_out(200, 'Data dashboard', $data);
