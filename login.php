<?php
// BAGIAN: Anggota 3
// FUNGSI: halaman login (form + prosesnya di file yang sama)
// ALUR: form dikirim (POST) → $auth->login() → berhasil: ke halaman sesuai role, gagal: pesan error tampil
// PENJELASAN:
// Halaman ini dipakai semua role untuk masuk. Formnya satu, tapi setelah login tujuannya berbeda:
// admin ke dashboard admin, jastiper ke dashboard jastiper, pembeli ke beranda.
// Pemeriksaan email dan password tidak ditulis di sini, tapi di class Auth. Halaman ini hanya menerima isian dan menampilkan hasilnya.
// Isian dicek dua kali: di browser dengan JavaScript supaya cepat, lalu di server dengan PHP supaya aman.
require_once 'config/koneksi.php';

// Sudah login → langsung ke halaman awal sesuai role
if ($auth->sudahLogin()) {
    redirect(Auth::halamanAwal($auth->role()));
}

$error = '';
$email = '';
// file yang sama untuk dua hal: GET = tampilkan form, POST = form dikirim
// Saat halaman baru dibuka metodenya GET, jadi bagian ini dilewati dan hanya form yang tampil.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = post('email');
    $password = post('password');

    try {
        // object Auth: cek email + password, lalu membuat $_SESSION
        $user = $auth->login($email, $password);
        set_flash('success', 'Selamat datang, ' . $user['nama'] . '!');
        // pembeli yang tadi diminta login dikembalikan ke halaman sebelumnya, selain itu ke halaman awal role-nya
        // Contoh: tamu membuka sebuah trip lalu diminta login. Setelah login dia langsung kembali ke trip itu, bukan ke beranda.
        $tujuan = ($user['role'] === User::ROLE_PEMBELI && !empty($_SESSION['setelah_login'])) ? $_SESSION['setelah_login'] : Auth::halamanAwal($user['role']);
        unset($_SESSION['setelah_login']);
        redirect($tujuan);
    // pesan dari "throw new Exception" di Auth ditangkap di sini, lalu ditampilkan di form
    } catch (Exception $ex) {
        $error = $ex->getMessage();
    }
}

$judul = 'Masuk';
$tanpa_footer = true;   // halaman login tampil penuh tanpa footer
include 'includes/header.php';

// Foto slide di panel kanan (bukti haul jastip)
$slide = [
    ['login/haul-jepang-branded.webp', 'Trip Jepang', 'Dari Chanel sampai Doraemon.', 'Barang branded dan oleh-oleh lucu dibelanjakan langsung di toko resminya.'],
    ['login/haul-olive-young.webp', 'Trip Seoul', 'Olive Young, satu keranjang penuh.', 'Skincare dan haircare favorit, harganya sudah pasti sejak checkout.'],
    ['login/haul-jepang-lengkap.webp', 'Trip Jepang', 'Snack, sepatu, sampai Uniqlo.', 'Ratusan titipan dicatat rapi, difoto dengan label kode order.'],
];
?>
<section class="relative min-h-[calc(100vh-4rem)] flex items-center py-10 lg:py-14 overflow-hidden">
    <!-- Foto latar penuh (gaya editorial) -->
    <img src="<?= url('uploads/login/myeongdong.webp') ?>" alt="" class="absolute inset-0 w-full h-full object-cover">
    <div class="absolute inset-0 bg-slate-900/55 dark:bg-black/70"></div>

    <div class="relative w-full max-w-6xl mx-auto px-4">
        <div class="grid lg:grid-cols-[1fr_1.05fr] bg-surface rounded-[30px] shadow-[0_40px_80px_-30px_rgba(0,0,0,0.6)] overflow-hidden">

            <!-- ===== Kiri: form login ===== -->
            <div class="p-8 sm:p-12 lg:p-14 flex flex-col">
                <div class="flex items-center justify-between text-sm">
                    <a href="<?= url('index.php') ?>" class="font-serif text-3xl leading-none text-slate-900">jastip<span class="text-brand-500">in</span><span class="text-orange-500">.</span></a>
                    <a href="<?= url('index.php') ?>" class="text-slate-500 hover:text-slate-900">← Kembali</a>
                </div>
                <p class="mt-2 text-[11px] uppercase tracking-[0.18em] text-slate-500">Est. 2026</p>

                <div class="mt-12 lg:mt-16">
                    <h1 class="font-serif text-5xl lg:text-6xl leading-[0.95] text-slate-900">Selamat<br><em class="text-brand-500">datang kembali.</em></h1>
                    <p class="mt-4 text-slate-500">Masuk untuk melanjutkan titipanmu. Belum punya akun? <a href="<?= url('register.php') ?>" class="text-slate-900 font-medium underline underline-offset-4 decoration-slate-300 hover:decoration-slate-900">Daftar gratis</a></p>
                </div>

                <?php if ($error): ?>
                    <div class="mt-6 toast toast-error"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="POST" id="form-login" class="mt-8 space-y-7" novalidate>
                    <div>
                        <label class="text-[11px] uppercase tracking-[0.16em] text-slate-500" for="email">Email</label>
                        <input class="mt-1 w-full bg-transparent border-0 border-b border-slate-300 focus:border-slate-900 px-0 py-2.5 text-base text-slate-900 outline-none placeholder:text-slate-400 transition-colors" type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="nama@email.com" autocomplete="email" required>
                    </div>
                    <div>
                        <label class="text-[11px] uppercase tracking-[0.16em] text-slate-500" for="password">Password</label>
                        <div class="relative">
                            <input class="mt-1 w-full bg-transparent border-0 border-b border-slate-300 focus:border-slate-900 px-0 pr-9 py-2.5 text-base text-slate-900 outline-none placeholder:text-slate-400 transition-colors" type="password" id="password" name="password" placeholder="••••••••" autocomplete="current-password" required>
                            <button type="button" id="lihat-pw" class="absolute right-0 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700" aria-label="Tampilkan password"><i data-lucide="eye" class="w-4 h-4"></i></button>
                        </div>
                    </div>
                    <p id="err-login" class="hidden text-sm text-rose-600"></p>
                    <div class="flex items-center gap-4 pt-1">
                        <button class="group w-14 h-14 shrink-0 rounded-full bg-brand-500 text-white grid place-items-center hover:bg-brand-700 transition-colors" aria-label="Masuk">
                            <i data-lucide="arrow-up-right" class="w-6 h-6 transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5"></i>
                        </button>
                        <span class="text-sm text-slate-600">Masuk ke JastipIn</span>
                    </div>
                </form>

                <!-- Akun demo -->
                <div class="mt-10 pt-6 border-t border-slate-200">
                    <p class="text-[11px] uppercase tracking-[0.16em] text-slate-500">Coba akun demo · password <span class="font-mono normal-case tracking-normal text-slate-700">password123</span></p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <?php foreach (['admin@jastipin.id' => 'Admin', 'rina@jastipin.id' => 'Jastiper Rina', 'kevin@jastipin.id' => 'Jastiper Kevin', 'budi@jastipin.id' => 'Pembeli Budi'] as $em => $lbl): ?>
                            <button type="button" class="isi-demo rounded-full border border-slate-300 px-4 py-2 text-xs text-slate-700 hover:border-slate-900 hover:text-slate-900 transition-colors" data-email="<?= $em ?>" title="<?= $em ?>"><?= $lbl ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <p class="mt-auto pt-10 text-[11px] text-slate-500 leading-relaxed">Dengan masuk, kamu menyetujui aturan rekening bersama JastipIn: dana ditahan platform sampai barang diterima.</p>
            </div>

            <!-- ===== Kanan: slide foto haul (berganti otomatis) ===== -->
            <div class="relative hidden lg:block min-h-[640px] bg-black text-white overflow-hidden">
                <?php // foto bergantian di samping form ?>
                <?php foreach ($slide as $i => [$foto, $label, $judul_slide, $isi]): ?>
                    <div class="slide-login absolute inset-0 transition-opacity duration-1000 <?= $i ? 'opacity-0' : 'opacity-100' ?>" data-i="<?= $i ?>">
                        <img src="<?= url('uploads/' . $foto) ?>" alt="<?= e($judul_slide) ?>" class="absolute inset-0 w-full h-full object-cover">
                        <div class="absolute inset-0 bg-gradient-to-b from-black/45 via-black/10 to-black/75"></div>
                    </div>
                <?php endforeach; ?>

                <!-- Bar atas: label & nomor slide -->
                <div class="absolute top-0 inset-x-0 px-10 pt-8 pb-4 flex justify-between text-sm border-b border-white/20">
                    <span class="text-white/90">Bukti jastip asli</span>
                    <span class="tabular-nums"><span id="nomor-slide">01</span> — <?= sprintf('%02d', count($slide)) ?></span>
                </div>
                <!-- Bar bawah: slogan & garis progres -->
                <div class="absolute bottom-0 inset-x-0 px-10 pb-8 pt-4 border-t border-white/20 flex items-center justify-between gap-6">
                    <span class="font-serif italic text-lg">Your Wish, Our Journey.</span>
                    <div class="flex gap-2">
                        <?php foreach ($slide as $i => $s_): ?>
                            <button type="button" class="titik-slide relative w-10 h-[3px] rounded-full bg-white/30 overflow-hidden" data-i="<?= $i ?>" aria-label="Slide <?= $i + 1 ?>"><span class="isi absolute inset-y-0 left-0 bg-white" style="width: <?= $i ? '0' : '100' ?>%"></span></button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
<?php
$script_halaman = <<<'JS'
<script>
$(function () {
    // isi otomatis akun demo
    // tombol akun demo mengisi email dan password otomatis, supaya demo lebih cepat
    $('.isi-demo').on('click', function () {
        $('#email').val($(this).data('email'));
        $('#password').val('password123').focus();
    });
    // tampil / sembunyikan password
    $('#lihat-pw').on('click', function () {
        var $p = $('#password');
        $p.attr('type', $p.attr('type') === 'password' ? 'text' : 'password');
    });
    // validasi form dengan JavaScript
    // validasi di browser supaya user cepat tahu salahnya, server tetap mengecek lagi
    $('#form-login').on('submit', function (e) {
        var email = $('#email').val().trim(), pw = $('#password').val();
        var pesan = '';
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) pesan = 'Format email tidak valid.';
        else if (pw.length < 6) pesan = 'Password minimal 6 karakter.';
        if (pesan) { e.preventDefault(); $('#err-login').text(pesan).removeClass('hidden'); }
    });

    // Slide foto berganti otomatis tiap 5 detik (jQuery)
    var $slide = $('.slide-login'), aktif = 0, total = $slide.length, timer;
    // tampilkan slide ke-i. Tanda % membuat urutan kembali ke awal setelah slide terakhir
    function tampil(i) {
        aktif = (i + total) % total;
        $slide.addClass('opacity-0').removeClass('opacity-100');
        $slide.eq(aktif).removeClass('opacity-0').addClass('opacity-100');
        $('#nomor-slide').text(('0' + (aktif + 1)).slice(-2));
        $('.titik-slide .isi').stop(true).css('width', 0);
        $('.titik-slide').eq(aktif).find('.isi').animate({ width: '100%' }, 5000, 'linear');
    }
    function jalan() { clearInterval(timer); timer = setInterval(function () { tampil(aktif + 1); }, 5000); }
    $('.titik-slide').on('click', function () { tampil($(this).data('i')); jalan(); });
    if (total > 1) { tampil(0); jalan(); }
});
</script>
JS;
include 'includes/footer.php';
