<?php
// BAGIAN: Anggota 3
// FUNGSI: edit profil, foto profil, dan ganti password (semua role)
// ALUR: form dikirim (POST) → validasi → upload foto kalau ada → update tabel users
// PENJELASAN:
// Halaman ini untuk mengubah data diri: nama, nomor HP, kota, bio, foto profil, dan password. Dipakai oleh semua role.
// User hanya bisa mengubah profilnya sendiri, karena id-nya diambil dari session, bukan dari alamat browser atau isian form.
// Untuk mengganti password, password lama wajib diisi dulu. Jadi kalau laptop ditinggal terbuka, orang lain tidak bisa mengganti password.
require_once 'config/koneksi.php';
// tanpa daftar role = semua role boleh, asal sudah login
$user = cek_login($conn);
$errors = [];

// UPDATE profil (POST)
// Semua kesalahan dikumpulkan di $errors. Data baru disimpan hanya kalau $errors kosong.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = post('nama');
    $no_hp = post('no_hp');
    $kota = post('kota');
    $bio = post('bio');
    $sosmed = post('sosmed');
    $pw_lama = post('pw_lama');
    $pw_baru = post('pw_baru');

    if (strlen($nama) < 3) $errors[] = 'Nama minimal 3 karakter.';
    if (!preg_match('/^08[0-9]{8,12}$/', $no_hp)) $errors[] = 'Nomor HP tidak valid.';
    // id sendiri dikecualikan, kalau tidak nomor HP sendiri dianggap sudah dipakai
    if ($userModel->sudahDipakai('no_hp', $no_hp, $user['id'])) $errors[] = 'Nomor HP sudah dipakai akun lain.';
    // ganti password bersifat opsional, tapi harus tahu password lama
    if ($pw_baru !== '') {
        if (!$userModel->cekPassword($user, $pw_lama)) $errors[] = 'Password lama salah.';
        if (strlen($pw_baru) < 6) $errors[] = 'Password baru minimal 6 karakter.';
    }

    // Foto profil: upload baru, hapus, atau biarkan
    // Ada 3 kemungkinan: memilih foto baru, mencentang hapus foto, atau tidak mengubah apa-apa (foto lama dipakai lagi).
    $foto = $user['foto'];
    // foto hanya di-upload kalau isian lain sudah benar
    if (!$errors) {
        try {
            $baru = upload_gambar('foto', 'profil');      // null kalau tidak memilih file
            if ($baru) {
                $foto = $baru;
            } elseif (post('hapus_foto') === '1') {
                $foto = null;
            }
        } catch (Exception $ex) {
            $errors[] = $ex->getMessage();
        }
    }

    if (!$errors) {
        // object User → method update() warisan dari class Model
        $userModel->update($user['id'], [
            'nama' => $nama, 'no_hp' => $no_hp, 'kota' => $kota, 'bio' => $bio, 'foto' => $foto,
            'sosmed' => $user['role'] === User::ROLE_JASTIPER ? $sosmed : $user['sosmed'],
        ]);
        if ($foto !== $user['foto']) hapus_file($user['foto']);   // file foto lama dibuang
        if ($pw_baru !== '') {
            $userModel->gantiPassword($user['id'], $pw_baru);
        }
        // session ikut diperbarui supaya nama di navbar langsung berubah
        $_SESSION['nama'] = $nama;
        set_flash('success', 'Profil berhasil diperbarui.');
        redirect('profil.php');
    }
    // kalau ada error, isian yang baru diketik tetap muncul di form
    $user = array_merge($user, compact('nama', 'no_hp', 'kota', 'bio', 'sosmed'));
}

$judul = 'Edit Profil';
$layout = $user['role'] === 'pembeli' ? 'publik' : 'dashboard';
include 'includes/header.php';
?>
<section class="<?= $layout === 'publik' ? 'max-w-3xl mx-auto px-4 py-10' : 'max-w-3xl' ?>">
    <h1 class="text-2xl font-bold">Edit Profil</h1>
    <form method="POST" enctype="multipart/form-data" class="mt-6 card p-6 space-y-5">
        <?php if ($errors): ?><div class="toast toast-error"><?= implode('<br>', array_map('e', $errors)) ?></div><?php endif; ?>

        <!-- Foto profil -->
        <div class="flex flex-wrap items-center gap-5 pb-5 border-b border-slate-100">
            <div class="relative">
                <img id="prev-foto" src="<?= $user['foto'] ? e(foto_url($user['foto'])) : '' ?>" alt="Foto profil"
                     class="<?= $user['foto'] ? '' : 'hidden' ?> w-24 h-24 rounded-full object-cover ring-1 ring-slate-200">
                <span id="inisial-foto" class="<?= $user['foto'] ? 'hidden' : '' ?> w-24 h-24 rounded-full bg-slate-200 text-slate-700 grid place-items-center font-serif text-4xl"><?= e(strtoupper(mb_substr($user['nama'], 0, 1))) ?></span>
            </div>
            <div class="space-y-2">
                <p class="font-semibold text-sm">Foto profil</p>
                <p class="text-xs text-slate-500">JPG, PNG, atau WEBP, maksimal 3 MB. Foto persegi tampil paling rapi.</p>
                <div class="flex flex-wrap items-center gap-3">
                    <label class="btn-outline btn-sm cursor-pointer">
                        <i data-lucide="camera" class="w-4 h-4"></i> <?= $user['foto'] ? 'Ganti foto' : 'Pilih foto' ?>
                        <input type="file" name="foto" id="input-foto" accept="image/*" class="hidden" data-preview="#prev-foto">
                    </label>
                    <?php if ($user['foto']): ?>
                        <label class="flex items-center gap-2 text-sm text-rose-600 cursor-pointer">
                            <input type="checkbox" name="hapus_foto" value="1" id="hapus-foto" class="accent-rose-600"> Hapus foto
                        </label>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div><label class="label">Nama</label><input class="input" name="nama" value="<?= e($user['nama']) ?>" required></div>
            <div><label class="label">Email <span class="font-normal text-slate-400">(tidak bisa diubah)</span></label><input class="input bg-slate-50" value="<?= e($user['email']) ?>" disabled></div>
            <div><label class="label">Nomor HP</label><input class="input" name="no_hp" value="<?= e($user['no_hp']) ?>" required></div>
            <div><label class="label">Kota</label><input class="input" name="kota" value="<?= e($user['kota']) ?>"></div>
            <?php if ($user['role'] === 'jastiper'): ?>
                <div class="sm:col-span-2"><label class="label">Link media sosial</label><input class="input" name="sosmed" value="<?= e($user['sosmed']) ?>"></div>
                <div class="sm:col-span-2"><label class="label">Bio</label><textarea class="input" name="bio" rows="3"><?= e($user['bio']) ?></textarea></div>
                <div class="sm:col-span-2 rounded-md bg-slate-50 p-4 text-sm ring-1 ring-slate-200">
                    <p class="font-semibold">Rekening pencairan</p>
                    <p class="text-slate-600"><?= e($user['bank']) ?> · <?= e($user['no_rekening']) ?> a.n. <?= e($user['nama_rekening']) ?></p>
                    <p class="text-xs text-slate-400 mt-1">Untuk keamanan, perubahan rekening hanya lewat admin.</p>
                </div>
            <?php endif; ?>
        </div>
        <div class="pt-5 border-t border-slate-100">
            <p class="font-semibold text-sm mb-3">Ganti password <span class="font-normal text-slate-400">(kosongkan jika tidak diganti)</span></p>
            <div class="grid sm:grid-cols-2 gap-4">
                <input class="input" type="password" name="pw_lama" placeholder="Password lama">
                <input class="input" type="password" name="pw_baru" placeholder="Password baru">
            </div>
        </div>
        <button class="btn-primary">Simpan perubahan</button>
    </form>
</section>
<?php
$script_halaman = <<<'JS'
<script>
$(function () {
    // Pratinjau foto profil sebelum disimpan (gambar diisi oleh app.js lewat data-preview)
    $('#input-foto').on('change', function () {
        if (!this.files || !this.files[0]) return;
        if (this.files[0].size > 3 * 1024 * 1024) { toast('Ukuran foto maksimal 3 MB.', 'error'); this.value = ''; return; }
        $('#prev-foto').removeClass('hidden'); $('#inisial-foto').addClass('hidden');
        $('#hapus-foto').prop('checked', false);
    });
    // Centang "Hapus foto" → tampilkan inisial sebagai pratinjau
    $('#hapus-foto').on('change', function () {
        $('#prev-foto').toggleClass('hidden', this.checked); $('#inisial-foto').toggleClass('hidden', !this.checked);
    });
});
</script>
JS;
include 'includes/footer.php';
