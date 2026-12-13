<?php
// BAGIAN: Anggota 4
// FUNGSI: halaman utama jastiper: ringkasan, grafik, tugas
// ALUR: PHP menampilkan kerangka kosong → dashboard.js mengisinya lewat AJAX dari api/dashboard.php
// PENJELASAN:
// Ini halaman pertama yang dilihat jastiper setelah login: saldo, dana ditahan, grafik pendapatan, pekerjaan yang menunggu, dan pesanan terbaru.
// Kerangka halamannya tampil dulu, lalu angkanya menyusul lewat AJAX. Jadi halaman terasa cepat walaupun hitungannya banyak.
// Jastiper yang belum disetujui admin tetap bisa masuk ke sini, tapi melihat pemberitahuan dan belum bisa membuat trip.
require_once __DIR__ . '/../config/koneksi.php';
$user = cek_login($conn, ['jastiper']);

// pesanan terbaru untuk tabel di bawah
$pesanan = db_all($conn, "SELECT o.*, u.nama AS pembeli, t.judul FROM orders o JOIN users u ON u.id = o.pembeli_id JOIN trips t ON t.id = o.trip_id
    WHERE o.jastiper_id = ? ORDER BY o.created_at DESC LIMIT 6", 'i', [$user['id']]);
$stat = statistik_jastiper($conn, $user['id']);

$judul = 'Dashboard Jastiper';
$layout = 'dashboard';
$aktif = 'dashboard';
include __DIR__ . '/../includes/header.php';
?>
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <p class="text-sm text-slate-500">Halo, <?= e($user['nama']) ?></p>
        <h1 class="text-2xl font-bold flex items-center gap-2">Dashboard Jastiper <?= badge_level($stat['level']) ?></h1>
    </div>
    <div class="flex gap-2">
        <button id="btn-refresh" class="btn-outline btn-sm"><i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> <span id="waktu-muat">Muat ulang</span></button>
        <?php if ($user['status'] === 'aktif'): ?><a href="<?= url('jastiper/trip_form.php') ?>" class="btn-primary btn-sm"><i data-lucide="plus" class="w-4 h-4"></i> Buat trip</a><?php endif; ?>
    </div>
</div>

<?php // pemberitahuan untuk jastiper yang belum diverifikasi atau ditolak admin ?>
<?php if ($user['status'] === 'menunggu'): ?>
    <div class="mt-6 rounded-lg p-5 bg-amber-50 ring-1 ring-amber-200 flex gap-4">
        <i data-lucide="hourglass" class="w-6 h-6 text-amber-600 shrink-0"></i>
        <div>
            <p class="font-bold text-amber-900">Akun menunggu verifikasi admin</p>
            <p class="text-sm text-amber-800">Admin sedang mengecek data kontak, rekening, dan media sosial Anda. Selama belum disetujui, Anda belum bisa membuat trip.</p>
        </div>
    </div>
<?php elseif ($user['status'] === 'ditolak'): ?>
    <div class="mt-6 rounded-lg p-5 bg-rose-50 ring-1 ring-rose-200 text-rose-800 text-sm"><b>Pendaftaran jastiper ditolak.</b> Hubungi admin untuk informasi lebih lanjut.</div>
<?php endif; ?>

<?php // kotak abu-abu sementara, diganti oleh dashboard.js setelah data datang ?>
<div id="kartu-stat" class="mt-6 grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <?php for ($i = 0; $i < 4; $i++): ?><div class="stat h-28 animate-pulse bg-slate-100"></div><?php endfor; ?>
</div>

<div class="mt-6 grid xl:grid-cols-3 gap-6">
    <div class="card p-5 xl:col-span-2">
        <h2 id="judul-grafik" class="font-bold">Pendapatan</h2>
        <div id="grafik" class="mt-4 flex items-end gap-3"></div>
    </div>
    <div class="card p-3">
        <h2 class="font-bold px-2 pt-2 pb-1">Perlu ditindaklanjuti</h2>
        <div id="daftar-tugas"></div>
    </div>
</div>

<div class="mt-6 grid xl:grid-cols-3 gap-6">
    <div class="card xl:col-span-2 overflow-hidden">
        <div class="px-5 py-4 flex justify-between items-center border-b border-slate-100">
            <h2 class="font-bold">Pesanan terbaru</h2>
            <a href="<?= url('jastiper/pesanan.php') ?>" class="text-sm text-brand-600 font-semibold">Lihat semua</a>
        </div>
        <div class="scroll-x">
            <table class="tabel">
                <thead><tr><th>Kode</th><th>Pembeli</th><th>Trip</th><th>Total</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($pesanan as $p): ?>
                        <tr><td class="font-mono text-xs font-bold"><?= e($p['kode']) ?></td><td><?= e($p['pembeli']) ?></td><td class="text-slate-500"><?= e($p['judul']) ?></td><td><?= rupiah($p['total']) ?></td><td><?= badge($p['status']) ?></td></tr>
                    <?php endforeach; ?>
                    <?php if (!$pesanan): ?><tr><td colspan="5" class="text-center text-slate-500 py-8">Belum ada pesanan.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card p-5">
        <h2 class="font-bold">Komposisi status order</h2>
        <div id="status-order" class="mt-4 space-y-3"></div>
    </div>
</div>
<?php
// angka v= diambil dari waktu file diubah: kalau file JS berubah, browser mengambil versi baru (bukan dari cache)
$script_halaman = '<script src="' . url('assets/js/dashboard.js') . '?v=' . filemtime(ROOT_PATH . '/assets/js/dashboard.js') . '"></script>';
include __DIR__ . '/../includes/footer.php';
