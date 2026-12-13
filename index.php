<?php
// BAGIAN: Anggota 3
// FUNGSI: beranda: kolase foto, negara tujuan, daftar trip, barang terlaris, testimoni
// ALUR: ambil data dari database → tampilkan sebagai kartu → pencarian dan filter pakai jQuery tanpa reload
// PENJELASAN:
// Ini halaman pertama yang dilihat pengunjung, bisa dibuka tanpa login. Isinya trip yang sedang buka, negara tujuan,
// barang terlaris, testimoni, dan kotak untuk melacak pesanan.
// Semua isinya diambil dari database, jadi kalau jastiper membuat trip baru, trip itu langsung muncul di sini.
// Pencarian dan filternya memakai jQuery: kartu yang tidak cocok disembunyikan di browser, tanpa memuat ulang halaman.
// Admin dan jastiper tidak memakai beranda, mereka langsung diarahkan ke dashboard masing-masing.
require_once 'config/koneksi.php';

// Admin & jastiper langsung ke dashboard masing-masing
// beranda hanya untuk pembeli dan tamu
if (sudah_login() && $_SESSION['role'] !== 'pembeli') {
    redirect(dashboard_url($_SESSION['role']));
}

// READ memakai GET: daftar trip Open / Berangkat dari jastiper aktif
// JOIN users = menggabungkan tabel trips dengan users untuk mendapat nama jastiper.
// Yang tampil hanya trip open atau berangkat milik jastiper aktif. Trip yang paling cepat tutup ditaruh di depan.
$trips = db_all($conn, "SELECT t.*, u.nama AS jastiper, u.kota,
        (SELECT COUNT(*) FROM barang b WHERE b.trip_id = t.id AND b.aktif = 1) AS jml_barang,
        (SELECT MIN(b.harga) FROM barang b WHERE b.trip_id = t.id AND b.aktif = 1) AS harga_min
    FROM trips t JOIN users u ON u.id = t.jastiper_id
    WHERE t.status IN ('open','berangkat') AND u.status = 'aktif'
    ORDER BY FIELD(t.status,'open','berangkat'), t.tgl_tutup ASC");

// array_column ambil satu kolom, array_unique buang yang sama → isi dropdown tujuan
$tujuan_list = array_values(array_unique(array_column($trips, 'tujuan')));
// Satu jastiper bisa punya banyak trip. Statistiknya cukup dihitung sekali lalu disimpan di $cache_stat, supaya halaman lebih cepat.
$cache_stat = [];
foreach ($trips as &$t) {
    $t['sisa'] = sisa_kuota($conn, $t['id']);
    if (!isset($cache_stat[$t['jastiper_id']])) $cache_stat[$t['jastiper_id']] = statistik_jastiper($conn, $t['jastiper_id']);
    $t['stat'] = $cache_stat[$t['jastiper_id']];
}
unset($t);

// Negara tujuan + foto cover (untuk ubin kategori)
// GROUP BY tujuan = satu kotak per negara
$negara = db_all($conn, "SELECT t.tujuan, MAX(t.cover) AS cover,
        SUM(t.status IN ('open','berangkat')) AS aktif, COUNT(*) AS total
    FROM trips t JOIN users u ON u.id = t.jastiper_id
    WHERE t.status <> 'dibatalkan' AND u.status = 'aktif'
    GROUP BY t.tujuan ORDER BY aktif DESC, total DESC LIMIT 6");

// Barang terlaris dari trip yang masih bisa dipesan
// subquery "terjual" menghitung jumlah pcs yang dipesan, lalu diurutkan dari yang terbanyak
$terlaris = db_all($conn, "SELECT b.*, t.judul AS trip, t.tujuan, t.status AS status_trip,
        (SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.barang_id = b.id AND o.status <> 'dibatalkan') AS terjual
    FROM barang b JOIN trips t ON t.id = b.trip_id JOIN users u ON u.id = t.jastiper_id
    WHERE b.aktif = 1 AND t.status IN ('open','berangkat') AND u.status = 'aktif'
    ORDER BY terjual DESC, b.id ASC LIMIT 8");
// Foto produk untuk kolase melayang di hero (semua barang yang punya foto)
$foto_hero = array_column(db_all($conn, "SELECT foto FROM barang WHERE foto IS NOT NULL ORDER BY id LIMIT 15"), 'foto');

// Testimoni pembeli
// Diambil dari tabel ulasan: 3 ulasan dengan rating tertinggi dari order yang sudah selesai. Jadi tidak ditulis manual di halaman.
$testimoni = db_all($conn, "SELECT ul.rating, ul.komentar, p.nama, p.foto, j.nama AS jastiper, t.tujuan
    FROM ulasan ul JOIN users p ON p.id = ul.pembeli_id JOIN users j ON j.id = ul.jastiper_id
    JOIN orders o ON o.id = ul.order_id JOIN trips t ON t.id = o.trip_id
    WHERE ul.komentar <> '' ORDER BY ul.rating DESC, ul.created_at DESC LIMIT 3");

$total_jastiper = (int) db_val($conn, "SELECT COUNT(*) FROM users WHERE role='jastiper' AND status='aktif'");
$total_selesai  = (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE status='selesai'");

$judul = 'Jelajah Trip Jastip';
$aktif = 'jelajah';
include 'includes/header.php';
?>
<!-- ================= HERO ================= -->
<section class="relative overflow-hidden">
    <div class="max-w-6xl mx-auto px-4 pt-12 pb-12 lg:py-20 lg:min-h-[640px] grid lg:grid-cols-[1.05fr_1fr] gap-12 items-center">
        <div class="relative z-10">
            <p class="eyebrow">Jasa titip</p>
            <h1 class="mt-5 font-serif text-5xl lg:text-[76px] leading-[0.95] text-slate-900">
                Your Wish,<br><em class="text-brand-500">Our Journey.</em>
            </h1>
            <p class="mt-6 text-lg text-slate-600 max-w-lg leading-relaxed">Apa pun yang kamu inginkan, kini lebih mudah untuk didapatkan! Dari produk favorit hingga barang eksklusif, percayakan kebutuhan titip belanjamu melalui layanan yang praktis dan terpercaya.</p>
            <div class="mt-8 flex flex-wrap items-center gap-5">
                <a href="#daftar-trip" class="btn-primary px-7 py-3.5 rounded-full">Lihat trip open PO</a>
                <a href="<?= url('register.php?role=jastiper') ?>" class="text-sm font-medium text-slate-800 underline underline-offset-4 decoration-slate-300 hover:decoration-slate-800">Buka jasa titip →</a>
            </div>
        </div>

    </div>

    <!-- Kolase produk berjalan: 3 kolom foto miring yang bergulir terus (loop).
         Di layar besar memenuhi sisi kanan hero, dari bawah navbar sampai pita coklat. -->
    <?php
    // 20 foto berbeda supaya tidak terlihat kembar
    $kolom_hero = [
        ['snack-jepang', 'kolase/kitkat-matcha', 'kolase/haul-olive-young', 'fashion-korea', 'kolase/royce-nama-chocolate', 'kolase/haul-bangkok', 'kolase/album-2ne1'],
        ['lightstick-kpop', 'kolase/shiseido-collagen', 'fashion-bangkok', 'kolase/haul-jepang-lengkap', 'kolase/anessa-perfect-uv', 'alat-tulis-korea'],
        ['boneka-sanrio', 'skincare-korea', 'kolase/shiroi-koibito-pack', 'kolase/haul-jepang-branded', 'kolase/yakun-kaya', 'kolase/haul-jepang', 'kolase/twg-grand-jasmine'],
    ];
    $arah = ['gulir-naik', 'gulir-turun', 'gulir-naik gulir-lambat'];
    ?>
    <div class="kolase-hero relative h-[460px] sm:h-[560px] overflow-hidden lg:absolute lg:inset-y-0 lg:right-0 lg:h-auto lg:w-[47%]" aria-hidden="true">
            <div class="absolute -inset-x-16 -inset-y-48 flex gap-5 justify-center -rotate-[14deg]">
                <?php foreach ($kolom_hero as $k => $isi): ?>
                    <div class="w-[34%] overflow-hidden">
                        <!-- daftar foto ditulis 2x supaya gulirannya menyambung tanpa jeda -->
                        <div class="<?= $arah[$k] ?>">
                            <?php for ($ulang = 0; $ulang < 2; $ulang++): foreach ($isi as $foto): ?>
                                <div class="mb-5 aspect-square rounded-[22px] overflow-hidden bg-surface shadow-[0_18px_40px_-18px_rgba(0,0,0,0.35)] ring-1 ring-black/5">
                                    <img src="<?= url('uploads/hero/' . $foto . '.webp') ?>" alt="" class="w-full h-full object-cover">
                                </div>
                            <?php endforeach; endfor; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="absolute right-[6%] bottom-[6%] bg-slate-800 text-slate-50 rounded-full px-5 py-2.5 text-xs font-medium shadow-lg">
                <span class="text-green-300">★</span> 4,8 rating jastiper
            </div>
    </div>
</section>

<!-- ================= PITA BERJALAN ================= -->
<div class="bg-brand-500 text-white py-3 marquee" aria-hidden="true">
    <div class="marquee__isi text-sm tracking-wide">
        <?php for ($r = 0; $r < 2; $r++): foreach (['Harga fix sejak checkout', 'Dana ditahan rekening bersama', 'Lacak pesanan kapan saja', 'Jastiper terverifikasi', 'Refund otomatis jika barang habis'] as $teks): ?>
            <span class="inline-flex items-center gap-3"><span class="font-serif italic text-lg text-green-200">✦</span> <?= $teks ?></span>
        <?php endforeach; endfor; ?>
    </div>
</div>

<!-- ================= JELAJAH PER NEGARA ================= -->
<?php if ($negara): ?>
<section class="max-w-6xl mx-auto px-4 pt-20">
    <div class="flex items-end justify-between">
        <div>
            <p class="eyebrow">Destinasi</p>
            <h2 class="mt-2 font-serif text-4xl lg:text-5xl text-slate-900">Titip dari mana hari ini?</h2>
        </div>
    </div>
    <div class="mt-8 grid grid-cols-2 md:grid-cols-3 lg:grid-cols-<?= min(6, count($negara)) ?> gap-4">
        <?php foreach ($negara as $n): ?>
            <button type="button" class="pilih-negara zoom-foto group relative aspect-[3/4] rounded-[22px] overflow-hidden bg-slate-800 text-left <?= $n['aktif'] ? '' : 'opacity-80' ?>" data-negara="<?= e($n['tujuan']) ?>" <?= $n['aktif'] ? '' : 'disabled' ?>>
                <?php if ($n['cover']): ?><img src="<?= e(foto_url($n['cover'])) ?>" alt="<?= e($n['tujuan']) ?>" class="absolute inset-0 w-full h-full object-cover" loading="lazy"><?php endif; ?>
                <span class="absolute inset-0 bg-gradient-to-t from-black/70 via-black/10 to-transparent"></span>
                <span class="absolute left-4 right-4 bottom-4 text-white">
                    <span class="block font-serif text-2xl leading-tight"><?= e($n['tujuan']) ?></span>
                    <span class="block text-xs text-white/80 mt-0.5"><?= $n['aktif'] ? $n['aktif'] . ' trip berjalan' : 'Belum ada trip aktif' ?></span>
                </span>
            </button>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- ================= DAFTAR TRIP + FILTER jQuery ================= -->
<section id="daftar-trip" class="max-w-6xl mx-auto px-4 pt-20 scroll-mt-20">
    <div class="flex flex-col md:flex-row md:items-end gap-5 justify-between">
        <div>
            <p class="eyebrow">Open PO</p>
            <h2 class="mt-2 font-serif text-4xl lg:text-5xl text-slate-900">Available Jastip Trips</h2>
        </div>
        <div class="flex flex-col sm:flex-row gap-2 w-full md:w-auto">
            <input id="cari-trip" class="input rounded-full sm:w-60 px-5" placeholder="Cari trip, negara, jastiper">
            <select id="filter-tujuan" class="input rounded-full sm:w-40 px-4">
                <option value="">Semua tujuan</option>
                <?php foreach ($tujuan_list as $tj): ?><option><?= e($tj) ?></option><?php endforeach; ?>
            </select>
            <select id="filter-status" class="input rounded-full sm:w-40 px-4">
                <option value="">Semua status</option>
                <option value="open">Open PO</option>
                <option value="berangkat">Berangkat</option>
            </select>
        </div>
    </div>

    <div id="grid-trip" class="mt-10 grid sm:grid-cols-2 lg:grid-cols-3 gap-x-7 gap-y-12">
        <?php // satu kartu per trip ?>
        <?php foreach ($trips as $t):
            $pakai = $t['kuota'] - $t['sisa'];
            $persen = $t['kuota'] > 0 ? min(100, round($pakai / $t['kuota'] * 100)) : 100;
            $sisa_hari = (int) floor((strtotime($t['tgl_tutup']) - strtotime(date('Y-m-d'))) / 86400);
        ?>
            <?php // atribut data-tujuan, data-status, dan data-kata di kartu ini yang dibaca jQuery untuk mencari dan menyaring ?>
            <a href="<?= url('trip.php?id=' . $t['id']) ?>" class="kartu-trip zoom-foto group block"
               data-tujuan="<?= e($t['tujuan']) ?>" data-status="<?= e($t['status']) ?>"
               data-kata="<?= e(strtolower($t['judul'] . ' ' . $t['tujuan'] . ' ' . $t['jastiper'])) ?>">
                <div class="relative rounded-[26px] overflow-hidden">
                    <?= cover_trip($t, 'h-64') ?>
                    <div class="absolute top-4 left-4"><?= badge($t['status']) ?></div>
                </div>
                <div class="pt-5 px-1">
                    <h3 class="font-serif text-[28px] leading-tight text-slate-900 group-hover:text-brand-600 transition-colors"><?= e($t['judul']) ?></h3>
                    <p class="mt-1.5 text-sm text-slate-500 flex flex-wrap items-center gap-x-2 gap-y-1">
                        <span>oleh <?= e($t['jastiper']) ?></span>
                        <?php if ($t['stat']['jumlah_ulasan']): ?><span>· ★ <?= $t['stat']['rating'] ?></span><?php endif; ?>
                        <?= badge_level($t['stat']['level']) ?>
                    </p>
                    <?php if ($t['status'] === 'open'): ?>
                        <div class="mt-4">
                            <div class="h-1 rounded-full bg-slate-200 overflow-hidden"><div class="h-full rounded-full bg-brand-500" style="width: <?= $persen ?>%"></div></div>
                            <div class="mt-2 flex justify-between text-xs text-slate-500">
                                <span>Kuota <?= $pakai ?>/<?= $t['kuota'] ?></span>
                                <span class="<?= $sisa_hari <= 2 ? 'text-amber-700 font-medium' : '' ?>"><?= $sisa_hari > 1 ? "Close PO $sisa_hari hari lagi" : ($sisa_hari === 1 ? 'Close PO besok' : 'Close PO hari ini') ?></span>
                            </div>
                        </div>
                    <?php else: ?>
                        <p class="mt-4 text-xs text-slate-600 italic">Jastiper sedang di lokasi, ada Barang Live Jastip yang bisa dipesan.</p>
                    <?php endif; ?>
                    <p class="mt-4 flex items-center justify-between text-sm">
                        <span class="text-slate-500"><?= $t['jml_barang'] ?> barang · dari <b class="text-slate-900 font-semibold"><?= $t['harga_min'] ? rupiah($t['harga_min']) : '-' ?></b></span>
                        <span class="w-9 h-9 rounded-full border border-slate-300 grid place-items-center group-hover:bg-slate-900 group-hover:text-page group-hover:border-slate-900 transition-colors">→</span>
                    </p>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
    <div id="kosong-trip" class="<?= $trips ? 'hidden' : '' ?> mt-8 border border-dashed border-slate-300 rounded-[22px] p-12 text-center text-slate-500">
        <p class="font-serif text-2xl text-slate-700">Trip tidak ditemukan</p>
        <p class="text-sm mt-1">Coba kata kunci atau filter lain.</p>
    </div>
</section>

<!-- ================= BARANG TERLARIS ================= -->
<?php if ($terlaris): ?>
<section class="max-w-6xl mx-auto px-4 pt-24">
    <div class="flex items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Paling banyak dititip</p>
            <h2 class="mt-2 font-serif text-4xl lg:text-5xl text-slate-900">Barang terlaris</h2>
        </div>
        <p class="hidden sm:block text-sm text-slate-500 max-w-xs text-right">Harga sudah termasuk fee jastip. Tidak ada biaya tambahan saat pelunasan.</p>
    </div>
    <div class="mt-8 grid grid-cols-2 lg:grid-cols-4 gap-x-5 gap-y-10">
        <?php foreach ($terlaris as $b): ?>
            <a href="<?= url('trip.php?id=' . $b['trip_id']) ?>" class="zoom-foto group block">
                <div class="relative aspect-[4/5] rounded-[22px] overflow-hidden bg-slate-100">
                    <?= gambar_barang($b, 'h-full absolute inset-0') ?>
                    <?php if ($b['terjual'] > 0): ?><span class="absolute top-3 left-3 px-2.5 py-1 rounded-full bg-surface/90 text-[11px] font-medium text-slate-800"><?= $b['terjual'] ?> dititip</span><?php endif; ?>
                    <?php if ($b['is_temuan']): ?><span class="absolute top-3 right-3 px-2.5 py-1 rounded-full bg-orange-500 text-white text-[11px] font-medium">Live Jastip</span><?php endif; ?>
                </div>
                <p class="mt-3 text-[11px] uppercase tracking-[0.14em] text-slate-500"><?= e($b['tujuan']) ?></p>
                <h3 class="mt-1 font-medium leading-snug text-slate-900 group-hover:text-brand-600 transition-colors"><?= e($b['nama']) ?></h3>
                <p class="mt-1 font-serif text-xl text-slate-900"><?= rupiah($b['harga']) ?></p>
            </a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- ================= PITA GELAP: JAMINAN ================= -->
<section class="mt-24 bg-slate-800 text-slate-50">
    <div class="max-w-6xl mx-auto px-4 py-16 grid lg:grid-cols-[1fr_1.6fr] gap-12 items-center">
        <div>
            <p class="text-[11px] font-semibold uppercase tracking-[0.14em] text-slate-300">Kenapa JastipIn</p>
            <h2 class="mt-3 font-serif text-4xl lg:text-5xl leading-tight">Your Trust,<br><em class="text-green-300">Our Priority.</em></h2>
            <a href="<?= url('tentang.php') ?>" class="mt-6 inline-block text-sm underline underline-offset-4 decoration-slate-500 hover:decoration-slate-100">Cara kerja rekening bersama →</a>
        </div>
        <div class="grid sm:grid-cols-2 gap-x-10 gap-y-8">
            <?php foreach ([
                ['shield-check', 'Dana ditahan rekber', 'Jastiper baru menerima uang bertahap setelah ada struk dan barang diterima.'],
                ['badge-dollar-sign', 'Harga pasti', 'Total dan ongkir flat terkunci saat checkout. Pelunasan tidak pernah naik.'],
                ['rotate-ccw', 'Refund otomatis', 'Barang habis? DP item itu dikembalikan, atau 100% jika sudah lunas.'],
                ['map-pin', 'Lacak kapan saja', 'Cukup kode order untuk melihat status pesanan tanpa tanya jastiper.'],
            ] as [$ik, $jd, $ds]): ?>
                <div class="flex gap-4">
                    <span class="w-11 h-11 shrink-0 rounded-full border border-slate-600 grid place-items-center"><i data-lucide="<?= $ik ?>" class="w-5 h-5 text-brand-300"></i></span>
                    <div>
                        <p class="font-medium"><?= $jd ?></p>
                        <p class="mt-1 text-sm text-slate-300 leading-relaxed"><?= $ds ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ================= BUKTI HAUL JASTIP ================= -->
<section class="max-w-6xl mx-auto px-4 pt-24">
    <div class="grid lg:grid-cols-[0.8fr_1.2fr] gap-10 items-end">
        <div>
            <p class="eyebrow">Bukti nyata</p>
            <h2 class="mt-2 font-serif text-4xl lg:text-5xl text-slate-900 leading-tight">Haul yang sudah <em class="text-brand-500">sampai ke pembeli.</em></h2>
            <p class="mt-4 text-slate-600 leading-relaxed max-w-md">Ratusan titipan dari Bangkok dan Jepang sudah dibelanjakan, difoto, lalu dikirim. Setiap order difoto dengan label kode order dan struknya diverifikasi admin sebelum dana dicairkan.</p>
            <div class="mt-6 flex flex-wrap gap-2 text-sm">
                <span class="rounded-full border border-slate-300 px-4 py-2">Snack &amp; cokelat</span>
                <span class="rounded-full border border-slate-300 px-4 py-2">Skincare</span>
                <span class="rounded-full border border-slate-300 px-4 py-2">Boneka &amp; merchandise</span>
                <span class="rounded-full border border-slate-300 px-4 py-2">Fashion</span>
            </div>
        </div>
        <div class="grid grid-cols-[1fr_1.15fr] gap-4 items-end">
            <a href="<?= url('uploads/haul/haul-bangkok.webp') ?>" target="_blank" class="zoom-foto group relative block rounded-[28px] overflow-hidden aspect-square">
                <img src="<?= url('uploads/haul/haul-bangkok.webp') ?>" alt="Hasil belanja jastip Bangkok: snack, boneka, dan pakaian" class="absolute inset-0 w-full h-full object-cover" loading="lazy">
                <span class="absolute inset-0 bg-gradient-to-t from-black/70 via-transparent to-transparent"></span>
                <span class="absolute left-4 right-4 bottom-4 text-white">
                    <span class="block text-[11px] uppercase tracking-[0.16em] text-white/80">Trip Bangkok</span>
                    <span class="block font-serif text-2xl leading-tight">Snack, boneka &amp; fashion</span>
                </span>
            </a>
            <a href="<?= url('uploads/haul/haul-jepang.webp') ?>" target="_blank" class="zoom-foto group relative block rounded-[28px] overflow-hidden aspect-[4/5]">
                <img src="<?= url('uploads/haul/haul-jepang.webp') ?>" alt="Hasil belanja jastip Jepang: snack, skincare, dan oleh-oleh" class="absolute inset-0 w-full h-full object-cover" loading="lazy">
                <span class="absolute inset-0 bg-gradient-to-t from-black/70 via-transparent to-transparent"></span>
                <span class="absolute top-4 right-4 rounded-full bg-surface/90 text-slate-800 text-[11px] font-medium px-3 py-1">Foto asli jastiper</span>
                <span class="absolute left-4 right-4 bottom-4 text-white">
                    <span class="block text-[11px] uppercase tracking-[0.16em] text-white/80">Trip Jepang</span>
                    <span class="block font-serif text-2xl leading-tight">Snack, skincare &amp; oleh-oleh</span>
                </span>
            </a>
        </div>
    </div>
</section>

<!-- ================= TESTIMONI ================= -->
<?php if ($testimoni): ?>
<section class="max-w-6xl mx-auto px-4 pt-24">
    <div class="text-center">
        <p class="eyebrow">Kata pembeli kami</p>
        <h2 class="mt-2 font-serif text-4xl lg:text-5xl text-slate-900">Your Needs, <em class="text-brand-500">Our Care.</em></h2>
    </div>
    <div class="mt-10 grid md:grid-cols-3 gap-6">
        <?php foreach ($testimoni as $u): ?>
            <figure class="rounded-[26px] bg-slate-50 p-7 flex flex-col">
                <div class="text-amber-600 tracking-widest text-sm"><?= str_repeat('★', (int) $u['rating']) ?></div>
                <blockquote class="mt-4 font-serif text-2xl leading-snug text-slate-900 flex-1">“<?= e($u['komentar']) ?>”</blockquote>
                <figcaption class="mt-6 flex items-center gap-3 text-sm">
                    <?= avatar($u['foto'], $u['nama'], 'w-10 h-10', 'bg-brand-100 text-brand-700 font-semibold') ?>
                    <span><span class="block font-medium text-slate-900"><?= e($u['nama']) ?></span><span class="block text-slate-500 text-xs">Jastip <?= e($u['tujuan']) ?> bersama <?= e($u['jastiper']) ?></span></span>
                </figcaption>
            </figure>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<!-- ================= LACAK PESANAN ================= -->
<section class="max-w-6xl mx-auto px-4 pt-24">
    <div class="rounded-[32px] bg-brand-100 overflow-hidden grid md:grid-cols-[1.2fr_1fr]">
        <div class="p-8 sm:p-12">
            <p class="eyebrow">Lacak pesanan</p>
            <h2 class="mt-2 font-serif text-4xl text-slate-900">Barangmu sudah sampai mana?</h2>
            <p class="mt-3 text-slate-600 max-w-md">Masukkan kode order untuk melihat riwayat status lengkap dengan waktunya, tanpa perlu menghubungi jastiper.</p>
            <form action="<?= url('lacak.php') ?>" method="GET" class="mt-6 flex max-w-md bg-surface rounded-full p-1.5 border border-slate-200">
                <input name="kode" class="flex-1 bg-transparent px-4 text-sm font-mono outline-none placeholder:text-slate-400" placeholder="JST-DEMO-0001">
                <button class="btn-primary rounded-full px-6">Lacak</button>
            </form>
        </div>
        <div class="relative min-h-[220px]">
            <img src="<?= url('uploads/hero/paket-dikirim.webp') ?>" alt="Paket titipan sedang dikemas dan diberi label pengiriman" class="absolute inset-0 w-full h-full object-cover md:rounded-l-[120px]">
        </div>
    </div>
</section>
<?php
$script_halaman = <<<'JS'
<script>
// Pencarian & filter trip dengan jQuery (tanpa reload)
$(function () {
    // kartu tampil hanya kalau cocok dengan semua filter yang dipilih
    // data-kata berisi judul, negara, dan nama jastiper dalam huruf kecil. Jadi mengetik "rina" juga menemukan trip milik Rina.
    function saring() {
        var kata = $('#cari-trip').val().toLowerCase().trim();
        var tujuan = $('#filter-tujuan').val(), status = $('#filter-status').val(), n = 0;
        $('.kartu-trip').each(function () {
            var $k = $(this);
            var ok = $k.data("kata").indexOf(kata) > -1
                && (!tujuan || $k.data('tujuan') === tujuan)
                && (!status || $k.data('status') === status);
            $k.toggle(ok);
            if (ok) n++;
        });
        $('#kosong-trip').toggleClass('hidden', n > 0);
    }
    $('#cari-trip').on('keyup', saring);
    $('#filter-tujuan, #filter-status').on('change', saring);

    // Klik ubin negara → saring trip ke negara itu lalu gulir ke daftar
    $('.pilih-negara').on('click', function () {
        $('#filter-tujuan').val($(this).data('negara')).trigger('change');
        $('html, body').animate({ scrollTop: $('#daftar-trip').offset().top - 70 }, 500);
    });
});
</script>
JS;
include 'includes/footer.php';
