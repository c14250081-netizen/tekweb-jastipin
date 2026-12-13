<?php
// BAGIAN: Anggota 3
// FUNGSI: halaman daftar akun pembeli / jastiper
// ALUR: validasi isian → cek email/HP/rekening belum dipakai → simpan user → langsung login
// PENJELASAN:
// Halaman ini untuk membuat akun sebagai pembeli atau jastiper. Pembeli langsung aktif,
// sedangkan jastiper harus mengisi data rekening dan media sosial, lalu menunggu persetujuan admin.
// Urutannya: cek format isian, cek apakah email, nomor HP, dan rekening sudah dipakai, simpan akun, lalu langsung login.
// Email, HP, dan rekening harus unik supaya orang yang diblokir tidak bisa mendaftar lagi dengan data yang sama.
require_once 'config/koneksi.php';

// sudah login tidak perlu daftar lagi
if ($auth->sudahLogin()) {
    redirect(Auth::halamanAwal($auth->role()));
}

$errors = [];
// $d menyimpan isian form, supaya kalau ada error user tidak mengetik ulang dari awal
$d = ['role' => $_GET['role'] ?? 'pembeli', 'nama' => '', 'email' => '', 'no_hp' => '', 'kota' => '', 'bank' => '', 'nama_rekening' => '', 'no_rekening' => '', 'sosmed' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ambil semua isian form, post() juga menghapus spasi di ujung
    foreach ($d as $k => $v) $d[$k] = post($k);
    $password = post('password');
    $konfirmasi = post('konfirmasi');

    // role dari form hanya boleh pembeli / jastiper. Jadi orang tidak bisa mendaftar sebagai admin
    // Walaupun pilihan role di form diubah lewat Inspect Element menjadi "admin", nilainya dipaksa kembali menjadi pembeli.
    if (!in_array($d['role'], [User::ROLE_PEMBELI, User::ROLE_JASTIPER])) $d['role'] = User::ROLE_PEMBELI;
    // validasi di server (PHP) wajib ada, karena validasi JavaScript bisa dilewati user
    // semua error dikumpulkan di $errors supaya tampil sekaligus
    if (strlen($d['nama']) < 3) $errors[] = 'Nama minimal 3 karakter.';
    if (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Format email tidak valid.';
    // regex: diawali 08, diikuti 8 sampai 12 angka
    if (!preg_match('/^08[0-9]{8,12}$/', $d['no_hp'])) $errors[] = 'Nomor HP harus diawali 08 dan 10–14 digit.';
    if (strlen($password) < 6) $errors[] = 'Password minimal 6 karakter.';
    if ($password !== $konfirmasi) $errors[] = 'Konfirmasi password tidak sama.';
    if ($d['role'] === 'jastiper') {
        if ($d['bank'] === '' || $d['nama_rekening'] === '' || !preg_match('/^[0-9]{6,20}$/', $d['no_rekening'])) $errors[] = 'Data rekening jastiper wajib diisi lengkap (nomor rekening berupa angka).';
        if ($d['sosmed'] === '') $errors[] = 'Link media sosial wajib diisi untuk jastiper.';
    }

    // Email, nomor HP, dan nomor rekening harus unik (anti akun ganda)
    $is_j = $d['role'] === User::ROLE_JASTIPER;
    // cek ke database hanya dilakukan kalau format isiannya sudah benar
    if (!$errors) {
        if ($userModel->sudahDipakai('email', $d['email'])) $errors[] = 'Email sudah terdaftar.';
        if ($userModel->sudahDipakai('no_hp', $d['no_hp'])) $errors[] = 'Nomor HP sudah terdaftar.';
        if ($is_j && $userModel->sudahDipakai('no_rekening', $d['no_rekening'])) $errors[] = 'Nomor rekening sudah terdaftar.';
    }

    if (!$errors) {
        // object User: password di-hash & status diatur di dalam method register()
        // Di sini terlihat gunanya OOP: halaman cukup memanggil register(), cara mengacak password diurus di dalam class User.
        $id = $userModel->register([
            'nama' => $d['nama'], 'email' => $d['email'], 'no_hp' => $d['no_hp'], 'password' => $password,
            'role' => $d['role'], 'kota' => $d['kota'],
            // data rekening hanya disimpan untuk jastiper, pembeli diisi null
            'bank' => $is_j ? $d['bank'] : null, 'nama_rekening' => $is_j ? $d['nama_rekening'] : null,
            'no_rekening' => $is_j ? $d['no_rekening'] : null, 'sosmed' => $is_j ? $d['sosmed'] : null,
        ]);
        $auth->simpanSession($userModel->find($id));   // langsung login
        set_flash('success', $is_j ? 'Pendaftaran berhasil! Akun jastiper Anda menunggu verifikasi admin.' : 'Pendaftaran berhasil, selamat berbelanja!');
        redirect(Auth::halamanAwal($d['role']));
    }
}

$judul = 'Daftar';
include 'includes/header.php';
?>
<section class="max-w-2xl mx-auto px-4 py-10">
    <div class="text-center mb-8">
        <h1 class="text-3xl font-bold">Buat akun JastipIn</h1>
        <p class="text-slate-500 mt-1">Sudah punya akun? <a href="<?= url('login.php') ?>" class="text-brand-600 font-semibold">Masuk</a></p>
    </div>

    <form method="POST" id="form-daftar" class="card p-6 sm:p-8 space-y-5" novalidate>
        <?php if ($errors): ?>
            <div class="toast toast-error"><ul class="list-disc pl-4 space-y-0.5"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>

        <div>
            <span class="label">Daftar sebagai</span>
            <div class="grid grid-cols-2 gap-3">
                <?php foreach (['pembeli' => ['shopping-bag', 'Pembeli', 'Saya ingin menitip barang'], 'jastiper' => ['plane-takeoff', 'Jastiper', 'Saya membuka jasa titip']] as $val => [$ik, $lb, $ds]): ?>
                    <label class="pilih-role cursor-pointer rounded-lg p-4 ring-1 ring-slate-200 hover:ring-brand-400 transition has-[:checked]:ring-2 has-[:checked]:ring-brand-600 has-[:checked]:bg-brand-50">
                        <input type="radio" name="role" value="<?= $val ?>" class="sr-only" <?= $d['role'] === $val ? 'checked' : '' ?>>
                        <i data-lucide="<?= $ik ?>" class="w-6 h-6 text-brand-600"></i>
                        <span class="block mt-2 font-bold"><?= $lb ?></span>
                        <span class="block text-xs text-slate-500"><?= $ds ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div class="sm:col-span-2">
                <label class="label">Nama lengkap</label>
                <input class="input" name="nama" value="<?= e($d['nama']) ?>" required>
            </div>
            <div>
                <label class="label">Email</label>
                <input class="input" type="email" name="email" value="<?= e($d['email']) ?>" required>
            </div>
            <div>
                <label class="label">Nomor HP</label>
                <input class="input" name="no_hp" value="<?= e($d['no_hp']) ?>" placeholder="08xxxxxxxxxx" required>
            </div>
            <div>
                <label class="label">Password</label>
                <input class="input" type="password" name="password" id="password" required>
                <div class="mt-2 h-1.5 rounded-full bg-slate-100 overflow-hidden"><div id="kekuatan" class="h-full w-0 transition-all"></div></div>
            </div>
            <div>
                <label class="label">Ulangi password</label>
                <input class="input" type="password" name="konfirmasi" id="konfirmasi" required>
            </div>
            <div class="sm:col-span-2">
                <label class="label">Kota</label>
                <input class="input" name="kota" value="<?= e($d['kota']) ?>" placeholder="Surabaya">
            </div>
        </div>

        <div id="data-jastiper" class="<?= $d['role'] === 'jastiper' ? '' : 'hidden' ?> space-y-4 p-5 rounded-lg bg-brand-50/60 ring-1 ring-brand-100">
            <p class="text-sm font-semibold text-brand-800 flex items-center gap-2"><i data-lucide="shield-check" class="w-4 h-4"></i> Data verifikasi jastiper</p>
            <div class="grid sm:grid-cols-3 gap-4">
                <div>
                    <label class="label">Bank</label>
                    <select class="input" name="bank">
                        <option value="">Pilih</option>
                        <?php foreach (['BCA', 'BNI', 'BRI', 'Mandiri', 'BSI', 'CIMB Niaga', 'Jago', 'SeaBank'] as $b): ?>
                            <option <?= $d['bank'] === $b ? 'selected' : '' ?>><?= $b ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="label">Nama rekening</label>
                    <input class="input" name="nama_rekening" value="<?= e($d['nama_rekening']) ?>">
                </div>
                <div>
                    <label class="label">No. rekening</label>
                    <input class="input" name="no_rekening" value="<?= e($d['no_rekening']) ?>">
                </div>
            </div>
            <div>
                <label class="label">Link media sosial</label>
                <input class="input" name="sosmed" value="<?= e($d['sosmed']) ?>" placeholder="instagram.com/jastipkamu">
            </div>
            <p class="text-xs text-slate-500">Akun jastiper akan diverifikasi admin sebelum bisa membuat trip. Email, nomor HP, dan rekening harus unik.</p>
        </div>

        <p id="err-daftar" class="hidden text-sm text-rose-600"></p>
        <button class="btn-primary w-full py-3">Daftar sekarang</button>
    </form>
</section>
<?php
$script_halaman = <<<'JS'
<script>
$(function () {
    // toggle form data jastiper
    // isian rekening hanya muncul kalau memilih jastiper
    $('input[name=role]').on('change', function () {
        $('#data-jastiper').toggleClass('hidden', $(this).val() !== 'jastiper');
    });
    // indikator kekuatan password
    // skor kekuatan password menentukan warna dan lebar garis
    // Skor naik 1 untuk tiap syarat: minimal 6 huruf, ada huruf besar dan kecil, ada angka, ada simbol atau panjangnya minimal 10.
    $('#password').on('input', function () {
        var v = $(this).val(), skor = 0;
        if (v.length >= 6) skor++;
        if (/[A-Z]/.test(v) && /[a-z]/.test(v)) skor++;
        if (/\d/.test(v)) skor++;
        if (/[^A-Za-z0-9]/.test(v) || v.length >= 10) skor++;
        var warna = ['bg-rose-500', 'bg-rose-500', 'bg-amber-400', 'bg-teal-400', 'bg-teal-600'][skor];
        $('#kekuatan').attr('class', 'h-full transition-all ' + warna).css('width', (skor * 25) + '%');
    });
    // validasi JavaScript sebelum submit
    // validasi di browser, server tetap mengecek lagi di bagian PHP di atas
    $('#form-daftar').on('submit', function (e) {
        var pesan = [];
        if ($('[name=nama]').val().trim().length < 3) pesan.push('Nama minimal 3 karakter.');
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test($('[name=email]').val())) pesan.push('Email tidak valid.');
        if (!/^08[0-9]{8,12}$/.test($('[name=no_hp]').val())) pesan.push('Nomor HP harus diawali 08 (10–14 digit).');
        if ($('#password').val().length < 6) pesan.push('Password minimal 6 karakter.');
        if ($('#password').val() !== $('#konfirmasi').val()) pesan.push('Konfirmasi password tidak sama.');
        if ($('input[name=role]:checked').val() === 'jastiper') {
            if (!$('[name=bank]').val() || !$('[name=nama_rekening]').val() || !/^[0-9]{6,20}$/.test($('[name=no_rekening]').val())) pesan.push('Lengkapi data rekening (nomor rekening berupa angka).');
            if (!$('[name=sosmed]').val()) pesan.push('Link media sosial wajib diisi.');
        }
        if (pesan.length) { e.preventDefault(); $('#err-daftar').html(pesan.join('<br>')).removeClass('hidden'); }
    });
});
</script>
JS;
include 'includes/footer.php';
