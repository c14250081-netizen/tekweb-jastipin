<?php
// BAGIAN: Anggota 1
// FUNGSI: form buat trip baru dan edit trip (satu form untuk dua fungsi)
// ALUR: ada ?id= di URL berarti edit, tidak ada berarti baru → dikirim ke proses/trip.php
// PENJELASAN:
// Halaman ini berisi form untuk membuka trip baru atau mengubah trip yang sudah ada. Isinya judul, negara tujuan, tanggal, kuota, dan foto sampul.
// Satu file dipakai untuk dua keperluan. Kalau alamatnya memakai ?id=5 berarti mengubah trip nomor 5, kalau tidak berarti membuat baru.
// Urutan tanggalnya harus masuk akal: PO dibuka, PO ditutup, baru berangkat. Dicek di browser dan dicek lagi di server.
// Saat trip baru disimpan, 4 zona ongkir dibuatkan otomatis supaya jastiper tidak mengisi dari nol.
require_once __DIR__ . '/../config/koneksi.php';
$user = cek_login($conn, ['jastiper']);
// jastiper yang belum diverifikasi admin ditolak di sini
wajib_jastiper_aktif($user);

// ada id di URL berarti mode EDIT, tidak ada berarti mode BUAT BARU
$id = (int) ($_GET['id'] ?? 0);
// nilai awal form untuk trip baru
$t = ['id' => 0, 'judul' => '', 'tujuan' => '', 'deskripsi' => '', 'tgl_buka' => date('Y-m-d'), 'tgl_tutup' => date('Y-m-d', strtotime('+7 days')), 'tgl_berangkat' => date('Y-m-d', strtotime('+10 days')), 'kuota' => 30, 'status' => 'open'];
if ($id) {
    // Form edit membawa data awal (termasuk id)
    $t = db_one($conn, "SELECT * FROM trips WHERE id = ? AND jastiper_id = ?", 'ii', [$id, $user['id']]);
    if (!$t) {
        set_flash('error', 'Trip tidak ditemukan.');
        redirect('jastiper/trip.php');
    }
}

$judul = $id ? 'Edit Trip' : 'Buat Trip';
$layout = 'dashboard';
$aktif = 'trip';
include __DIR__ . '/../includes/header.php';
?>
<a href="<?= url('jastiper/trip.php') ?>" class="text-sm text-slate-500 hover:text-brand-600 inline-flex items-center gap-1"><i data-lucide="arrow-left" class="w-4 h-4"></i> Trip saya</a>
<h1 class="mt-2 text-2xl font-bold"><?= $id ? 'Edit trip' : 'Buat trip baru (Open PO)' ?></h1>

<?php // input hidden di dalam form memberi tahu proses/trip.php aksi apa yang dijalankan dan trip mana yang diubah ?>
<form method="POST" action="<?= url('proses/trip.php') ?>" id="form-trip" enctype="multipart/form-data" class="mt-6 max-w-3xl card p-6 space-y-5">
    <input type="hidden" name="aksi" value="simpan">
    <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
    <div class="grid sm:grid-cols-2 gap-4">
        <div class="sm:col-span-2">
            <label class="label">Judul trip</label>
            <input class="input" name="judul" value="<?= e($t['judul']) ?>" placeholder="Mis. Tokyo Snack & Beauty Haul" required>
        </div>
        <div>
            <label class="label">Negara / kota tujuan</label>
            <input class="input" name="tujuan" value="<?= e($t['tujuan']) ?>" list="daftar-tujuan" required>
            <datalist id="daftar-tujuan"><option>Jepang</option><option>Korea Selatan</option><option>Thailand</option><option>Singapura</option><option>Malaysia</option><option>Hong Kong</option></datalist>
        </div>
        <div>
            <label class="label">Kuota (total pcs barang)</label>
            <input class="input" type="number" min="1" name="kuota" value="<?= (int) $t['kuota'] ?>" required>
        </div>
        <div>
            <label class="label">Tanggal buka PO</label>
            <input class="input" type="date" name="tgl_buka" value="<?= e($t['tgl_buka']) ?>" required>
        </div>
        <div>
            <label class="label">Tanggal tutup PO</label>
            <input class="input" type="date" name="tgl_tutup" value="<?= e($t['tgl_tutup']) ?>" required>
        </div>
        <div>
            <label class="label">Tanggal berangkat</label>
            <input class="input" type="date" name="tgl_berangkat" value="<?= e($t['tgl_berangkat']) ?>" required>
        </div>
        <div class="sm:col-span-2">
            <label class="label">Deskripsi</label>
            <textarea class="input" name="deskripsi" rows="4" placeholder="Toko yang dikunjungi, ketentuan, dll."><?= e($t['deskripsi']) ?></textarea>
        </div>
        <div class="sm:col-span-2">
            <label class="label">Foto cover trip <span class="font-normal text-slate-400">(opsional, mis. foto kota tujuan)</span></label>
            <div class="flex items-center gap-4">
                <img id="prev-cover" src="<?= !empty($t['cover']) ? e(foto_url($t['cover'])) : '' ?>" class="<?= !empty($t['cover']) ? '' : 'hidden' ?> w-40 h-24 object-cover rounded-md border border-slate-200">
                <input type="file" name="cover" accept="image/*" data-preview="#prev-cover" class="text-sm">
            </div>
        </div>
    </div>
    <?php if (!$id): ?>
        <div class="rounded-md bg-brand-50 ring-1 ring-brand-100 p-4 text-sm text-brand-900">
            <p class="font-semibold">Zona ongkir default akan dibuat otomatis</p>
            <p class="text-brand-800/80">Jabodetabek Rp15.000 · Pulau Jawa Rp20.000 · Luar Jawa Rp35.000 · Ambil Sendiri gratis. Bisa diubah di halaman Kelola.</p>
        </div>
    <?php endif; ?>
    <p id="err-trip" class="hidden text-sm text-rose-600"></p>
    <div class="flex gap-2">
        <button class="btn-primary"><?= $id ? 'Simpan perubahan' : 'Buat trip' ?></button>
        <a href="<?= url('jastiper/trip.php') ?>" class="btn-outline">Batal</a>
    </div>
</form>
<?php
$script_halaman = <<<'JS'
<script>
// Validasi tanggal dengan JavaScript
// urutan yang benar: buka, lalu tutup, lalu berangkat. Kalau salah, form tidak dikirim
// pengecekan yang sama diulang di proses/trip.php, karena JavaScript bisa dimatikan user
$('#form-trip').on('submit', function (e) {
    var buka = $('[name=tgl_buka]').val(), tutup = $('[name=tgl_tutup]').val(), berangkat = $('[name=tgl_berangkat]').val();
    var pesan = '';
    if (tutup < buka) pesan = 'Tanggal tutup PO tidak boleh sebelum tanggal buka.';
    else if (berangkat < tutup) pesan = 'Tanggal berangkat harus setelah PO ditutup.';
    else if (parseInt($('[name=kuota]').val()) < 1) pesan = 'Kuota minimal 1.';
    if (pesan) { e.preventDefault(); $('#err-trip').text(pesan).removeClass('hidden'); }
});
</script>
JS;
include __DIR__ . '/../includes/footer.php';
