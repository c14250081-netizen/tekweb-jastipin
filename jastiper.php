<?php
// BAGIAN: Anggota 1
// FUNGSI: profil publik jastiper: rekam jejak, badge, trip, ulasan
// ALUR: ambil data jastiper → statistik_jastiper() menghitung rekam jejak → tampilkan
// PENJELASAN:
// Halaman ini profil jastiper yang bisa dilihat siapa saja. Gunanya membantu pembeli menilai apakah jastiper ini bisa dipercaya.
// Angkanya (rating, trip selesai, tingkat berhasil, laporan valid) dihitung sistem dari transaksi nyata,
// jadi jastiper tidak bisa mengarang testimoni atau menaikkan nilainya sendiri.
// Badge Terpercaya muncul kalau sudah minimal 5 trip selesai, rating minimal 4,5, dan tidak ada laporan yang terbukti.
require_once 'config/koneksi.php';

$id = (int) ($_GET['id'] ?? 0);
// hanya akun dengan role jastiper yang punya profil publik
$j = db_one($conn, "SELECT * FROM users WHERE id = ? AND role = 'jastiper'", 'i', [$id]);
if (!$j) {
    set_flash('error', 'Jastiper tidak ditemukan.');
    redirect('index.php');
}
$stat   = statistik_jastiper($conn, $id);
// FIELD(status, ...) = mengurutkan sesuai urutan yang kita tulis: open dulu, selesai belakangan
$trips  = db_all($conn, "SELECT * FROM trips WHERE jastiper_id = ? AND status <> 'dibatalkan' ORDER BY FIELD(status,'open','berangkat','closed','selesai'), tgl_berangkat DESC", 'i', [$id]);
$ulasan = db_all($conn, "SELECT ul.*, u.nama, u.foto AS foto_pembeli, t.judul FROM ulasan ul JOIN users u ON u.id = ul.pembeli_id JOIN orders o ON o.id = ul.order_id JOIN trips t ON t.id = o.trip_id
    WHERE ul.jastiper_id = ? ORDER BY ul.created_at DESC", 'i', [$id]);
// hitung jumlah ulasan tiap bintang (5 sampai 1) untuk grafik batang
$sebaran = [];
for ($i = 5; $i >= 1; $i--) $sebaran[$i] = count(array_filter($ulasan, fn($u) => (int) $u['rating'] === $i));

// kalau jastiper membuka profilnya sendiri, tampilannya memakai layout dashboard
$is_dashboard = sudah_login() && $_SESSION['role'] === 'jastiper' && (int) $_SESSION['user_id'] === $id;
$judul = 'Profil ' . $j['nama'];
$layout = $is_dashboard ? 'dashboard' : 'publik';
$aktif = $is_dashboard ? 'profil' : 'jelajah';
include 'includes/header.php';
?>
<section class="<?= $is_dashboard ? '' : 'max-w-6xl mx-auto px-4 py-10' ?>">
    <div class="card overflow-hidden">
        <div class="h-28 bg-slate-200"></div>
        <div class="px-6 pb-6 -mt-12 flex flex-col md:flex-row md:items-end gap-4">
            <span class="w-24 h-24 rounded-lg bg-surface p-1.5 shadow-sm"><?php if ($j['foto']): ?><img src="<?= e(foto_url($j['foto'])) ?>" alt="Foto profil <?= e($j['nama']) ?>" class="w-full h-full rounded-lg object-cover"><?php else: ?><span class="w-full h-full rounded-lg bg-brand-500 text-white grid place-items-center text-4xl font-bold"><?= e(mb_substr($j['nama'], 0, 1)) ?></span><?php endif; ?></span>
            <div class="flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-bold"><?= e($j['nama']) ?></h1>
                    <?= badge_level($stat['level']) ?>
                    <?php if ($j['status'] !== 'aktif'): ?><?= badge($j['status']) ?><?php endif; ?>
                </div>
                <p class="text-sm text-slate-500 flex flex-wrap gap-x-4">
                    <span class="inline-flex items-center gap-1"><i data-lucide="map-pin" class="w-3.5 h-3.5"></i><?= e($j['kota'] ?: '-') ?></span>
                    <span class="inline-flex items-center gap-1"><i data-lucide="clock" class="w-3.5 h-3.5"></i>Bergabung <?= $stat['lama_gabung'] ?> lalu</span>
                    <?php if ($j['sosmed']): ?><span class="inline-flex items-center gap-1"><i data-lucide="at-sign" class="w-3.5 h-3.5"></i><?= e($j['sosmed']) ?></span><?php endif; ?>
                </p>
            </div>
            <?php if (sudah_login() && $_SESSION['role'] === 'pembeli'): ?>
                <a href="<?= url('laporan_saya.php?terlapor=' . $id) ?>" class="btn-ghost btn-sm text-slate-500"><i data-lucide="flag" class="w-4 h-4"></i> Laporkan</a>
            <?php endif; ?>
        </div>
        <?php if ($j['bio']): ?><p class="px-6 pb-6 text-slate-600 max-w-3xl"><?= nl2br(e($j['bio'])) ?></p><?php endif; ?>
    </div>

    <!-- Rekam jejak otomatis -->
    <div class="mt-6 grid grid-cols-2 md:grid-cols-5 gap-4">
        <?php // kartu rekam jejak, angkanya dari statistik_jastiper() di includes/fungsi.php ?>
        <?php foreach ([
            ['star', 'Rating rata-rata', ($stat['rating'] ?: '-') . ' <span class="text-sm text-slate-400">(' . $stat['jumlah_ulasan'] . ')</span>'],
            ['map', 'Trip selesai', $stat['trip_selesai']],
            ['package-check', 'Order selesai', $stat['order_selesai']],
            ['trending-up', 'Tingkat berhasil', $stat['tingkat_berhasil'] . '%'],
            ['shield-alert', 'Laporan valid', $stat['laporan_valid']],
        ] as [$ik, $lb, $vl]): ?>
            <div class="stat">
                <i data-lucide="<?= $ik ?>" class="w-5 h-5 text-brand-600"></i>
                <p class="mt-2 text-2xl font-bold"><?= $vl ?></p>
                <p class="text-xs text-slate-500"><?= $lb ?></p>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="mt-3 text-xs text-slate-500">Badge <b>Terpercaya</b>: minimal 5 trip selesai, rating ≥ 4,5, dan tanpa laporan valid. Semua angka dihitung otomatis dari database.</p>

    <div class="mt-8 grid lg:grid-cols-[1fr_380px] gap-6 items-start">
        <div>
            <h2 class="text-lg font-bold">Trip</h2>
            <div class="mt-4 grid sm:grid-cols-2 gap-4">
                <?php foreach ($trips as $t): ?>
                    <a href="<?= url('trip.php?id=' . $t['id']) ?>" class="card p-4 flex gap-4 items-center hover:shadow-soft transition">
                        <div class="w-16 h-16 rounded-md overflow-hidden shrink-0"><?= cover_trip($t, 'h-16') ?></div>
                        <div class="min-w-0">
                            <p class="font-bold truncate"><?= e($t['judul']) ?></p>
                            <p class="text-xs text-slate-500"><?= e($t['tujuan']) ?> · <?= tgl($t['tgl_berangkat']) ?></p>
                            <div class="mt-1"><?= badge($t['status']) ?></div>
                        </div>
                    </a>
                <?php endforeach; ?>
                <?php if (!$trips): ?><p class="text-slate-500 text-sm">Belum ada trip.</p><?php endif; ?>
            </div>
        </div>
        <div class="card p-5">
            <h2 class="font-bold">Ulasan pembeli</h2>
            <div class="mt-3 space-y-1.5">
                <?php // lebar batang = persentase ulasan bintang itu dari semua ulasan ?>
                <?php foreach ($sebaran as $bt => $n): $p = $ulasan ? round($n / count($ulasan) * 100) : 0; ?>
                    <div class="flex items-center gap-2 text-xs">
                        <span class="w-6"><?= $bt ?>★</span>
                        <div class="flex-1 h-2 rounded-full bg-slate-100 overflow-hidden"><div class="h-full bg-amber-400" style="width: <?= $p ?>%"></div></div>
                        <span class="w-6 text-right text-slate-500"><?= $n ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="mt-5 space-y-4 max-h-[480px] overflow-y-auto pr-1">
                <?php foreach ($ulasan as $u): ?>
                    <div class="pt-4 border-t border-slate-100">
                        <div class="flex justify-between items-center">
                            <p class="flex items-center gap-2 font-semibold text-sm"><?= avatar($u['foto_pembeli'], $u['nama'], 'w-7 h-7', 'bg-slate-200 text-slate-700 text-xs font-semibold') ?> <?= e($u['nama']) ?></p>
                            <span class="text-sm"><?= bintang($u['rating']) ?></span>
                        </div>
                        <p class="text-xs text-slate-400"><?= e($u['judul']) ?> · <?= tgl($u['created_at']) ?></p>
                        <p class="text-sm text-slate-600 mt-1"><?= e($u['komentar']) ?></p>
                    </div>
                <?php endforeach; ?>
                <?php if (!$ulasan): ?><p class="text-sm text-slate-500">Belum ada ulasan.</p><?php endif; ?>
            </div>
        </div>
    </div>
</section>
<?php include 'includes/footer.php'; ?>
