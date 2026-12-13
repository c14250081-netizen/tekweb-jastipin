<?php
// BAGIAN: Anggota 3
// FUNGSI: buku alamat pembeli
// ALUR: daftar alamat dari $alamatModel → form tambah/ubah → dikirim ke proses/alamat.php
// PENJELASAN:
// Halaman buku alamat. Di sini pembeli menambah, mengubah, menghapus, dan memilih alamat utama.
// Form tambah dan form ubah adalah form yang sama, yang membedakan hanya id-nya: 0 berarti baru, selain itu berarti mengubah.
// Saat tombol Ubah diklik, jQuery mengambil data alamat dari tombolnya lalu mengisikannya ke form, jadi tidak perlu pindah halaman.
require_once 'config/koneksi.php';
$user = cek_login($conn, ['pembeli']);

// READ: daftar alamat milik pembeli yang login
// mengambil lewat class Alamat (OOP), hanya milik user yang login
$daftar = $alamatModel->daftar($user['id']);

$judul = 'Alamat Saya';
$aktif = 'alamat';
include 'includes/header.php';
?>
<section class="max-w-5xl mx-auto px-4 py-12">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="eyebrow">Buku alamat</p>
            <h1 class="mt-1 font-serif text-4xl lg:text-5xl text-slate-900">Alamat saya</h1>
            <p class="mt-2 text-sm text-slate-500">Simpan alamat sekali, lalu tinggal pilih saat checkout. Maksimal <?= Alamat::MAKS_ALAMAT ?> alamat.</p>
        </div>
        <button type="button" id="btn-tambah" class="btn-primary rounded-full"><i data-lucide="plus" class="w-4 h-4"></i> Tambah alamat</button>
    </div>

    <!-- Form tambah / edit (muncul dengan jQuery) -->
    <form method="POST" action="<?= url('proses/alamat.php') ?>" id="form-alamat" class="hidden mt-8 rounded-[24px] border border-slate-200 p-6 sm:p-8 space-y-5">
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id" value="0">
        <h2 id="judul-form" class="font-serif text-2xl text-slate-900">Alamat baru</h2>
        <div>
            <span class="label">Label</span>
            <div class="flex flex-wrap gap-2">
                <?php foreach (Alamat::LABEL as $i => $lbl): ?>
                    <label class="cursor-pointer rounded-full border border-slate-300 px-4 py-1.5 text-sm has-[:checked]:bg-slate-800 has-[:checked]:text-slate-50 has-[:checked]:border-slate-800">
                        <input type="radio" name="label" value="<?= $lbl ?>" class="sr-only" <?= $i === 0 ? 'checked' : '' ?>> <?= $lbl ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="label" for="f-nama">Nama penerima</label>
                <input class="input" id="f-nama" name="nama_penerima" value="<?= e($user['nama']) ?>" required>
            </div>
            <div>
                <label class="label" for="f-hp">No. HP penerima</label>
                <input class="input" id="f-hp" name="hp_penerima" value="<?= e($user['no_hp']) ?>" placeholder="08xxxxxxxxxx" required>
            </div>
            <div class="sm:col-span-2">
                <label class="label" for="f-alamat">Alamat lengkap</label>
                <textarea class="input" id="f-alamat" name="alamat" rows="3" placeholder="Jalan, nomor rumah, kecamatan, kota, kode pos" required></textarea>
            </div>
        </div>
        <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" name="is_utama" value="1" class="accent-green-600"> Jadikan alamat utama</label>
        <p id="err-alamat" class="hidden text-sm text-rose-600"></p>
        <div class="flex gap-2">
            <button class="btn-primary rounded-full px-6">Simpan alamat</button>
            <button type="button" id="btn-batal" class="btn-outline rounded-full px-6">Batal</button>
        </div>
    </form>

    <!-- Daftar alamat -->
    <div class="mt-8 grid md:grid-cols-2 gap-5">
        <?php // tombol Ubah menyimpan isi alamat di atribut data-..., dibaca jQuery untuk mengisi form ?>
        <?php foreach ($daftar as $a): ?>
            <div class="rounded-[24px] border <?= $a['is_utama'] ? 'border-brand-500 bg-brand-50/50' : 'border-slate-200' ?> p-6 flex flex-col">
                <div class="flex items-center gap-2">
                    <span class="rounded-full bg-slate-800 text-slate-50 text-[11px] font-medium px-3 py-1"><?= e($a['label']) ?></span>
                    <?php if ($a['is_utama']): ?><span class="rounded-full border border-brand-500 text-brand-600 text-[11px] font-medium px-3 py-1">Utama</span><?php endif; ?>
                </div>
                <p class="mt-4 font-medium text-slate-900"><?= e($a['nama_penerima']) ?> <span class="font-normal text-slate-500">· <?= e($a['hp_penerima']) ?></span></p>
                <p class="mt-1 text-sm text-slate-600 leading-relaxed flex-1"><?= nl2br(e($a['alamat'])) ?></p>
                <div class="mt-5 flex flex-wrap gap-x-4 gap-y-2 text-sm">
                    <button type="button" class="edit-alamat text-slate-800 underline underline-offset-4 decoration-slate-300 hover:decoration-slate-800"
                            data-id="<?= $a['id'] ?>" data-label="<?= e($a['label']) ?>" data-nama="<?= e($a['nama_penerima']) ?>"
                            data-hp="<?= e($a['hp_penerima']) ?>" data-alamat="<?= e($a['alamat']) ?>" data-utama="<?= (int) $a['is_utama'] ?>">Ubah</button>
                    <?php if (!$a['is_utama']): ?>
                        <form method="POST" action="<?= url('proses/alamat.php') ?>">
                            <input type="hidden" name="aksi" value="utama"><input type="hidden" name="id" value="<?= $a['id'] ?>">
                            <button class="text-slate-800 underline underline-offset-4 decoration-slate-300 hover:decoration-slate-800">Jadikan utama</button>
                        </form>
                    <?php endif; ?>
                    <form method="POST" action="<?= url('proses/alamat.php') ?>" data-confirm="Hapus alamat &quot;<?= e($a['label']) ?>&quot;?">
                        <input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $a['id'] ?>">
                        <button class="text-rose-600 hover:underline underline-offset-4">Hapus</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
        <?php if (!$daftar): ?>
            <div class="md:col-span-2 rounded-[24px] border border-dashed border-slate-300 p-12 text-center text-slate-500">
                <p class="font-serif text-2xl text-slate-700">Belum ada alamat tersimpan</p>
                <p class="mt-1 text-sm">Tambahkan alamat supaya checkout berikutnya cukup sekali klik.</p>
            </div>
        <?php endif; ?>
    </div>
</section>
<?php
$script_halaman = <<<'JS'
<script>
$(function () {
    var $f = $('#form-alamat');
    // form muncul dengan animasi, lalu layar digulir ke form
    function bukaForm() { $f.removeClass('hidden').hide().slideDown(200); $('html, body').animate({ scrollTop: $f.offset().top - 90 }, 300); }
    // Tambah alamat baru
    $('#btn-tambah').on('click', function () {
        $f[0].reset(); $f.find('[name=id]').val(0); $('#judul-form').text('Alamat baru'); bukaForm();
    });
    // Ubah alamat: isi form dengan data awal (termasuk id)
    // satu form untuk tambah dan ubah: bedanya hanya id (0 = baru)
    $('.edit-alamat').on('click', function () {
        var d = $(this).data();
        $f.find('[name=id]').val(d.id);
        $f.find('[name=label][value="' + d.label + '"]').prop('checked', true);
        $('#f-nama').val(d.nama); $('#f-hp').val(d.hp); $('#f-alamat').val(d.alamat);
        $f.find('[name=is_utama]').prop('checked', d.utama == 1);
        $('#judul-form').text('Ubah alamat'); bukaForm();
    });
    $('#btn-batal').on('click', function () { $f.slideUp(200); });
    // Validasi JavaScript
    // Kalau ada isian yang salah, e.preventDefault() menahan form dan pesannya tampil. Aturan yang sama dicek lagi di class Alamat.
    $f.on('submit', function (e) {
        var pesan = '';
        if ($('#f-nama').val().trim().length < 3) pesan = 'Nama penerima minimal 3 karakter.';
        else if (!/^08[0-9]{8,12}$/.test($('#f-hp').val())) pesan = 'Nomor HP harus diawali 08 (10–14 digit).';
        else if ($('#f-alamat').val().trim().length < 10) pesan = 'Alamat terlalu singkat.';
        if (pesan) { e.preventDefault(); $('#err-alamat').text(pesan).removeClass('hidden'); }
    });
});
</script>
JS;
include 'includes/footer.php';
