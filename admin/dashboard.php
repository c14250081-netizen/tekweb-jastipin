<?php
// BAGIAN: Anggota 4
// FUNGSI: halaman utama admin: ringkasan seluruh platform
// ALUR: PHP menampilkan kerangka kosong → dashboard.js mengisinya lewat AJAX dari api/dashboard.php
// PENJELASAN:
// Ini halaman pertama admin setelah login. Isinya dana yang sedang ditahan, pendapatan platform, jumlah pengguna, grafik transaksi,
// dan antrian yang harus diverifikasi.
// File ini hanya kerangkanya. Angkanya diambil oleh dashboard.js dari api/dashboard.php, file yang sama dengan dashboard jastiper.
require_once __DIR__ . '/../config/koneksi.php';
$user = cek_login($conn, ['admin']);

$judul = 'Dashboard Admin';
$layout = 'dashboard';
$aktif = 'dashboard';
include __DIR__ . '/../includes/header.php';
?>
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <p class="text-sm text-slate-500">Rekap seluruh platform</p>
        <h1 class="text-2xl font-bold">Dashboard Admin</h1>
    </div>
    <button id="btn-refresh" class="btn-outline btn-sm"><i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> <span id="waktu-muat">Muat ulang</span></button>
</div>

<?php // kotak abu-abu sementara, diganti oleh dashboard.js setelah data datang ?>
<div id="kartu-stat" class="mt-6 grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <?php for ($i = 0; $i < 4; $i++): ?><div class="stat h-28 animate-pulse bg-slate-100"></div><?php endfor; ?>
</div>

<div class="mt-4 card p-5 hidden"><div id="mini-stat" class="grid grid-cols-2 md:grid-cols-4 gap-4"></div></div>

<div class="mt-6 grid xl:grid-cols-3 gap-6">
    <div class="card p-5 xl:col-span-2">
        <h2 id="judul-grafik" class="font-bold">Transaksi</h2>
        <div id="grafik" class="mt-4 flex items-end gap-3"></div>
    </div>
    <div class="card p-3">
        <h2 class="font-bold px-2 pt-2 pb-1">Antrian verifikasi</h2>
        <?php // daftar hal yang menunggu verifikasi admin, diisi lewat AJAX ?>
        <div id="daftar-tugas"></div>
    </div>
</div>

<div class="mt-6 grid xl:grid-cols-2 gap-6">
    <div class="card p-5">
        <h2 class="font-bold">Komposisi status order</h2>
        <div id="status-order" class="mt-4 space-y-3"></div>
    </div>
    <div class="card p-5">
        <h2 class="font-bold">Aturan rekening bersama</h2>
        <ul class="mt-3 text-sm text-slate-600 space-y-2">
            <li class="flex gap-2"><i data-lucide="check" class="w-4 h-4 text-teal-500 shrink-0"></i> DP = <?= PERSEN_DP * 100 ?>% subtotal, batas bayar <?= BATAS_DP_JAM ?> jam (Barang Live Jastip <?= BATAS_TEMUAN_JAM ?> jam).</li>
            <li class="flex gap-2"><i data-lucide="check" class="w-4 h-4 text-teal-500 shrink-0"></i> Tahap 1 (50% item berhasil dibeli) cair setelah struk & foto valid.</li>
            <li class="flex gap-2"><i data-lucide="check" class="w-4 h-4 text-teal-500 shrink-0"></i> Tahap 2 = sisa + ongkir − biaya layanan <?= BIAYA_LAYANAN * 100 ?>% saat barang diterima.</li>
            <li class="flex gap-2"><i data-lucide="check" class="w-4 h-4 text-teal-500 shrink-0"></i> Pelunasan maks <?= BATAS_PELUNASAN_HARI ?> hari; konfirmasi otomatis <?= AUTO_TERIMA_HARI ?> hari setelah dikirim.</li>
            <li class="flex gap-2"><i data-lucide="check" class="w-4 h-4 text-teal-500 shrink-0"></i> Maksimal <?= MAKS_ORDER_BELUM_BAYAR ?> order belum dibayar per pembeli.</li>
        </ul>
    </div>
</div>
<?php
// angka v= diambil dari waktu file diubah: kalau file JS berubah, browser mengambil versi baru (bukan dari cache)
$script_halaman = '<script src="' . url('assets/js/dashboard.js') . '?v=' . filemtime(ROOT_PATH . '/assets/js/dashboard.js') . '"></script>';
include __DIR__ . '/../includes/footer.php';
