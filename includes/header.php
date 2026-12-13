<?php
// BAGIAN: Anggota 3
// ALUR: halaman mengisi $judul, $layout, $aktif → include file ini → navbar dan tema tampil
// PENJELASAN:
// File ini adalah bagian atas semua halaman: pengaturan <head>, warna, navbar, dan kotak pesan.
// Karena disatukan di sini, mengubah navbar cukup sekali dan semua halaman ikut berubah.
// Ada dua tampilan. Layout "publik" memakai navbar atas untuk pembeli dan tamu, layout "dashboard" memakai menu samping untuk admin dan jastiper.
// Tampilannya dibuat dengan Tailwind CSS, yaitu class siap pakai yang langsung ditulis di HTML, misalnya px-4 untuk jarak kiri-kanan.
// Mode gelap juga diatur di sini: class "dark" dipasang di tag <html>, lalu semua warna berganti sendiri.
// =========================================================
// includes/header.php — <head>, navbar, dan pembuka layout
// Variabel yang bisa diset sebelum include:
//   $judul  : judul halaman
//   $layout : 'publik' (navbar atas) | 'dashboard' (sidebar admin/jastiper)
//   $aktif  : key menu yang sedang aktif
// =========================================================
// ?? artinya: kalau halaman tidak mengisi variabel ini, pakai nilai bawaan di kanan
$judul  = $judul ?? 'JastipIn';
$layout = $layout ?? 'publik';
$aktif  = $aktif ?? '';
// $u = data user yang login, dipakai untuk menentukan menu navbar yang tampil
$u      = sudah_login() ? user_login($conn) : null;
$flash  = ambil_flash();
// angka di ikon keranjang = jumlah semua qty
$jml_keranjang = array_sum($_SESSION['keranjang']['items'] ?? []);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judul) ?> · JastipIn</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,600;1,500&family=DM+Sans:opsz,wght@9..40,400..700&display=swap" rel="stylesheet">
    <!-- Tailwind CSS (CDN) -->
    <script src="https://cdn.tailwindcss.com/3.4.16"></script>
    <script>
        // Pasang class "dark" secepatnya (sebelum halaman tampil) supaya tidak berkedip.
        // Pilihan tersimpan di localStorage; kalau belum pernah memilih, ikut pengaturan perangkat.
        (function () {
            var tema = null;
            try { tema = localStorage.getItem('tema'); } catch (e) {}
            // ada pilihan tersimpan → dipakai. Belum pernah memilih → ikut pengaturan HP / laptop
            if (tema === 'gelap' || (!tema && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>
    <script>
        // =====================================================
        // Palet JastipIn
        //   Latar        Putih #FFFFFF (page), kartu putih (surface)
        //   Netral       abu hangat (slate) untuk teks, garis, hover
        //   Mocha        #956747 → brand-500 (tombol utama)
        //   Sand         #C6A889 → brand-300 (aksen lembut)
        //   Terracotta   #C0704F → orange-500 (aksen kecil)
        //   Hijau daun   #3F7F51 → green-600 (aksen segar: label kecil, garis menu aktif)
        //   Status       teal = sage (sukses), amber = honey, rose = bata, sky = abu biru
        //
        // Setiap warna dibuat sebagai variabel CSS. Mode gelap cukup
        // mengganti nilai variabelnya, jadi semua halaman ikut berubah.
        // =====================================================
        // Tiap warna punya 10 tingkat, dari paling muda (50) sampai paling tua (900). Contoh: bg-brand-500 adalah warna coklat tombol utama.
        var PALET = {
            slate:  ['#F7F6F4','#F0EEEB','#E5E1DC','#D2CCC5','#A0978E','#766E67','#5A534D','#443E39','#2D2926','#1C1917'],
            brand:  ['#F5EDE5','#EBDCCD','#D9BEA4','#C6A889','#AD8563','#956747','#7F5639','#68452D','#543724','#432C1D'],
            orange: ['#FBF1EC','#F6E1D6','#EDC3AE','#E0A285','#D08665','#C0704F','#A55C3F','#874A33','#6D3D2C','#5A3427'],
            teal:   ['#F1F3EC','#E2E8D8','#C9D3BA','#AAB998','#8C9E79','#74875F','#5F7350','#4C5D40','#3E4B35','#33402D'],
            amber:  ['#FBF4E6','#F5E6C6','#EBD09A','#DFB76D','#D19F4C','#BF8A34','#A0712A','#7F5824','#644620','#533A1C'],
            rose:   ['#FBEFEB','#F5DCD3','#EBBBAB','#DD957E','#CC735A','#B85B42','#9F4A35','#833C2C','#6B3226','#592B22'],
            sky:    ['#EEF1F3','#DCE3E8','#BFCBD4','#9CAEBB','#7D93A3','#657B8C','#536676','#445361','#39454F','#303A42'],
            green:  ['#EEF5EF','#D6E8DA','#AED1B6','#82B58E','#5C9A6B','#4A8A5C','#3F7F51','#326645','#284F37','#1F3F2C'],
            indigo: ['#F4EFE9','#EAE1D6','#DACBB9','#C4AE97','#A88F76','#8E765F','#75604D','#5F4D3F','#4E4035','#41362D']
        };
        PALET.cyan = PALET.sky;
        // Mode gelap: netral dibuat khusus, warna lain cukup dibalik urutannya (50 ↔ 900)
        // slice() menyalin array, reverse() membalik urutannya. Jadi warna paling muda menjadi paling tua, cocok untuk latar gelap.
        var GELAP = { slate: ['#22201D','#2A2724','#36322E','#4A4540','#7A726A','#A0978E','#C2BAB2','#D8D2CB','#ECE7E1','#F7F4F0'] };
        Object.keys(PALET).forEach(function (k) { if (!GELAP[k]) GELAP[k] = PALET[k].slice().reverse(); });
        var LATAR = { terang: { page: '#FFFFFF', surface: '#FFFFFF' }, gelap: { page: '#121110', surface: '#1A1816' } };

        var TINGKAT = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900];
        // mengubah #956747 menjadi "149 103 71", format yang dibutuhkan variabel CSS
        function rgb(hex) { var n = parseInt(hex.slice(1), 16); return (n >> 16) + ' ' + ((n >> 8) & 255) + ' ' + (n & 255); }
        // membuat daftar variabel CSS, misal --c-brand-500:149 103 71;
        function blokVar(palet, latar) {
            var css = '--c-page:' + rgb(latar.page) + ';--c-surface:' + rgb(latar.surface) + ';';
            Object.keys(palet).forEach(function (k) { palet[k].forEach(function (hex, i) { css += '--c-' + k + '-' + TINGKAT[i] + ':' + rgb(hex) + ';'; }); });
            return css;
        }
        // :root = warna mode terang, .dark = warna mode gelap. Nama variabelnya sama, nilainya berbeda
        document.head.insertAdjacentHTML('beforeend', '<style>:root{' + blokVar(PALET, LATAR.terang) + 'color-scheme:light}.dark{' + blokVar(GELAP, LATAR.gelap) + 'color-scheme:dark}</style>');

        function warna(k) { var o = {}; TINGKAT.forEach(function (t) { o[t] = 'rgb(var(--c-' + k + '-' + t + ') / <alpha-value>)'; }); return o; }
        var warnaTema = { page: 'rgb(var(--c-page) / <alpha-value>)', surface: 'rgb(var(--c-surface) / <alpha-value>)' };
        Object.keys(PALET).forEach(function (k) { warnaTema[k] = warna(k); });

        // mendaftarkan warna dan font kita ke Tailwind, jadi class seperti bg-brand-500 bisa dipakai
        tailwind.config = {
            // mode gelap aktif kalau <html> punya class "dark" (dipasang tombol di app.js)
            darkMode: 'class',
            theme: {
                extend: {
                    fontFamily: { sans: ['"DM Sans"', 'ui-sans-serif', 'system-ui', 'sans-serif'], serif: ['"Cormorant Garamond"', 'Georgia', 'serif'] },
                    colors: warnaTema,
                    boxShadow: { soft: '0 1px 2px rgba(0, 0, 0, 0.06)' }
                }
            }
        }
    </script>
    <!-- Komponen Tailwind yang dipakai ulang (@apply) -->
    <style type="text/tailwindcss">
        @layer components {
            /* Gaya minimalis: sudut kecil, garis tipis, tanpa glow/gradien */
            /* @apply menggabungkan banyak class Tailwind menjadi satu nama, jadi di HTML cukup ditulis class="btn-primary". */
            .btn { @apply inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-md text-sm font-medium transition-colors disabled:opacity-50 disabled:cursor-not-allowed; }
            .btn-primary { @apply btn bg-brand-500 text-white hover:bg-brand-700; }
            .btn-pink { @apply btn bg-orange-500 text-white hover:bg-orange-600; }
            .btn-success { @apply btn bg-teal-600 text-white hover:bg-teal-700; }
            .btn-danger { @apply btn bg-rose-600 text-white hover:bg-rose-700; }
            .btn-outline { @apply btn bg-transparent text-slate-800 border border-slate-300 hover:border-slate-800; }
            .btn-ghost { @apply btn text-slate-600 hover:text-slate-900 hover:bg-slate-100; }
            .btn-sm { @apply px-3 py-1.5 text-xs; }
            .card { @apply bg-surface rounded-lg border border-slate-200; }
            .input { @apply w-full rounded-md border border-slate-300 bg-surface px-3.5 py-2.5 text-sm placeholder:text-slate-400 focus:border-brand-500 focus:ring-1 focus:ring-brand-500 outline-none transition-colors; }
            .label { @apply block text-sm font-medium text-slate-700 mb-1.5; }
            .nav-link { @apply px-1 py-5 border-b-2 border-transparent text-slate-600 hover:text-slate-900 transition-colors; }
            .nav-aktif { @apply text-slate-900 border-green-600; }
            .menu-item { @apply flex items-center gap-2 px-3 py-2 rounded hover:bg-slate-100; }
            .side-link { @apply flex items-center gap-3 px-3 py-2 rounded-md text-sm text-slate-600 hover:text-slate-900 hover:bg-slate-100 transition-colors; }
            .side-aktif { @apply bg-slate-100 text-slate-900 font-semibold; }
            .tabel { @apply w-full text-sm; }
            .tabel thead th { @apply text-left text-[11px] font-semibold uppercase tracking-wider text-slate-500 px-4 py-3 border-b border-slate-200; }
            .tabel tbody td { @apply px-4 py-3 border-t border-slate-100 align-top; }
            .tabel tbody tr:hover { @apply bg-slate-50; }
            .toast { @apply px-4 py-3 rounded-md shadow-sm text-sm border; }
            .toast-success { @apply bg-teal-50 text-teal-800 border-teal-200; }
            .toast-error { @apply bg-rose-50 text-rose-800 border-rose-200; }
            .toast-info { @apply bg-sky-50 text-sky-800 border-sky-200; }
            .stat { @apply card p-5; }
            .tab-btn { @apply px-3 py-2 text-sm font-medium text-slate-500 border-b-2 border-transparent hover:text-slate-900; }
            .tab-aktif { @apply text-slate-900 border-slate-800; }
            .eyebrow { @apply text-[11px] font-semibold uppercase tracking-[0.14em] text-green-600; }
        }
    </style>
    <style>
        /* ===== Kontras mode gelap =====
           Di mode gelap warna isi (tombol, badge) berubah lebih terang,
           jadi tulisan putih di atasnya diganti gelap supaya tetap terbaca. */
        .dark .btn-primary, .dark .btn-pink, .dark .btn-success, .dark .btn-danger,
        .dark .text-white:is([class*="bg-brand-"], [class*="bg-teal-"], [class*="bg-rose-"], [class*="bg-orange-"], [class*="bg-amber-"], [class*="bg-sky-"]) {
            color: rgb(var(--c-slate-50));
        }
        .dark ::placeholder { color: rgb(var(--c-slate-400)); }
        .dark img { opacity: .95; }
    </style>
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <!-- Ikon -->
    <script src="https://unpkg.com/lucide@0.460.0/dist/umd/lucide.min.js"></script>
    <link rel="stylesheet" href="<?= url('assets/css/style.css') . '?v=' . filemtime(ROOT_PATH . '/assets/css/style.css') ?>">
    <script>const BASE_URL = '<?= BASE_URL ?>';</script>
</head>
<body class="bg-page text-slate-800 font-sans antialiased min-h-screen flex flex-col">

<!-- ================= NAVBAR ================= -->
<?php // sticky top-0 membuat navbar tetap terlihat di atas walaupun halaman digulir ?>
<header class="sticky top-0 z-40 bg-page/95 border-b border-slate-200">
    <div class="<?= $layout === 'dashboard' ? 'px-4 lg:px-6' : 'max-w-6xl mx-auto px-4' ?> h-16 flex items-center gap-4">
        <?php if ($layout === 'dashboard'): ?>
            <button id="btn-sidebar" class="lg:hidden p-2 -ml-2 rounded-lg hover:bg-slate-100" aria-label="Menu">
                <i data-lucide="menu" class="w-5 h-5"></i>
            </button>
        <?php endif; ?>
        <a href="<?= url('index.php') ?>" class="shrink-0 text-[22px] font-bold tracking-tight text-slate-900 leading-none">
            jastip<span class="text-brand-500">in</span><span class="text-green-600">.</span>
        </a>

        <?php if ($layout === 'publik'): ?>
        <nav id="nav-publik" class="hidden md:flex items-center gap-6 ml-10 text-sm">
            <a href="<?= url('index.php') ?>" class="nav-link <?= $aktif === 'jelajah' ? 'nav-aktif' : '' ?>">Jelajah Trip</a>
            <a href="<?= url('lacak.php') ?>" class="nav-link <?= $aktif === 'lacak' ? 'nav-aktif' : '' ?>">Lacak Order</a>
            <?php if ($u && $u['role'] === 'pembeli'): ?>
                <a href="<?= url('pesanan.php') ?>" class="nav-link <?= $aktif === 'pesanan' ? 'nav-aktif' : '' ?>">Pesanan Saya</a>
            <?php endif; ?>
            <a href="<?= url('tentang.php') ?>" class="nav-link <?= $aktif === 'tentang' ? 'nav-aktif' : '' ?>">Cara Kerja</a>
        </nav>
        <?php endif; ?>

        <div class="ml-auto flex items-center gap-2">
            <button type="button" id="btn-tema" class="p-2 rounded-md text-slate-600 hover:text-slate-900 hover:bg-slate-100" title="Ganti tema terang / gelap" aria-label="Ganti tema">
                <i data-lucide="moon" class="w-5 h-5 ikon-gelap dark:hidden"></i>
                <i data-lucide="sun" class="w-5 h-5 ikon-terang hidden dark:block"></i>
            </button>
            <?php // isi navbar mengikuti siapa yang membuka: tamu dan pembeli melihat ikon keranjang, admin dan jastiper tidak ?>
            <?php if (!$u || $u['role'] === 'pembeli'): ?>
                <a href="<?= url('keranjang.php') ?>" class="relative p-2 rounded-md hover:bg-slate-100" title="Keranjang">
                    <i data-lucide="shopping-bag" class="w-5 h-5"></i>
                    <span id="badge-keranjang" class="<?= $jml_keranjang ? '' : 'hidden' ?> absolute top-0.5 right-0 min-w-[17px] h-[17px] px-1 rounded-full bg-orange-500 text-white text-[10px] font-semibold grid place-items-center"><?= $jml_keranjang ?></span>
                </a>
            <?php endif; ?>

            <?php // sudah login: tampil foto, nama, dan menu akun. Belum login: tampil tombol Masuk dan Daftar ?>
            <?php if ($u): ?>
                <div class="relative">
                    <button id="btn-user" class="flex items-center gap-2 pl-1 pr-2 py-1 rounded-md hover:bg-slate-100">
                        <?= avatar($u['foto'], $u['nama'], 'w-8 h-8') ?>
                        <span class="hidden sm:block text-left leading-tight">
                            <span class="block text-sm font-semibold"><?= e($u['nama']) ?></span>
                            <span class="block text-[11px] text-slate-500 capitalize"><?= e($u['role']) ?></span>
                        </span>
                        <i data-lucide="chevron-down" class="w-4 h-4 text-slate-400"></i>
                    </button>
                    <div id="menu-user" class="hidden absolute right-0 mt-2 w-56 bg-surface rounded-md shadow-md border border-slate-200 p-1.5 text-sm">
                        <a href="<?= url(dashboard_url($u['role'])) ?>" class="menu-item"><i data-lucide="layout-dashboard" class="w-4 h-4"></i> <?= $u['role'] === 'pembeli' ? 'Beranda' : 'Dashboard' ?></a>
                        <?php if ($u['role'] === 'pembeli'): ?>
                            <a href="<?= url('pesanan.php') ?>" class="menu-item"><i data-lucide="package" class="w-4 h-4"></i> Pesanan Saya</a> 
                            <a href="<?= url('alamat.php') ?>" class="menu-item"><i data-lucide="map-pin" class="w-4 h-4"></i> Alamat Saya</a>
                        <?php endif; ?>
                        <?php if ($u['role'] !== 'admin'): ?>
                            <a href="<?= url('laporan_saya.php') ?>" class="menu-item"><i data-lucide="flag" class="w-4 h-4"></i> Laporan Saya</a>
                        <?php endif; ?>
                        <a href="<?= url('profil.php') ?>" class="menu-item"><i data-lucide="user-cog" class="w-4 h-4"></i> Edit Profil</a>
                        <div class="my-1 border-t border-slate-100"></div>
                        <a href="<?= url('logout.php') ?>" class="menu-item text-rose-600" onclick="return confirm('Yakin ingin logout?')"><i data-lucide="log-out" class="w-4 h-4"></i> Logout</a>
                    </div>
                </div>
            <?php else: ?>
                <a href="<?= url('login.php') ?>" class="hidden sm:inline-flex btn-ghost">Masuk</a>
                <a href="<?= url('register.php') ?>" class="btn-primary">Daftar</a>
            <?php endif; ?>

            <?php if ($layout === 'publik'): ?>
                <button id="btn-nav-mobile" class="md:hidden p-2 rounded-md hover:bg-slate-100" aria-label="Menu"><i data-lucide="menu" class="w-5 h-5"></i></button>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($layout === 'publik'): ?>
    <nav id="nav-mobile" class="hidden md:hidden border-t border-slate-100 px-4 py-2 text-sm font-medium bg-surface">
        <a href="<?= url('index.php') ?>" class="block py-2">Jelajah Trip</a>
        <a href="<?= url('lacak.php') ?>" class="block py-2">Lacak Order</a>
        <?php if ($u && $u['role'] === 'pembeli'): ?><a href="<?= url('pesanan.php') ?>" class="block py-2">Pesanan Saya</a><?php endif; ?>
        <a href="<?= url('tentang.php') ?>" class="block py-2">Cara Kerja</a>
    </nav>
    <?php endif; ?>
</header>

<!-- Toast flash message -->
<?php // pesan dari set_flash() tampil di sini sekali, lalu hilang sendiri setelah beberapa detik lewat app.js ?>
<div id="toast-wrap" class="fixed top-20 right-4 z-50 space-y-2 w-[calc(100%-2rem)] max-w-sm">
    <?php if ($flash): ?>
        <div class="toast toast-<?= e($flash['tipe']) ?>"><?= e($flash['pesan']) ?></div>
    <?php endif; ?>
</div>

<?php if ($layout === 'dashboard'): ?>
<div class="flex-1 flex">
    <?php include __DIR__ . '/menu.php'; ?>
    <main class="flex-1 min-w-0 p-4 lg:p-8">
<?php else: ?>
<main class="flex-1">
<?php endif; ?>
