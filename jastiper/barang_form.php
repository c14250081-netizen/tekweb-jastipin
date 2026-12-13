<?php
// BAGIAN: Anggota 2
// FUNGSI: form tambah / edit barang, termasuk barang Live Jastip
// ALUR: ?temuan=1 berarti barang Live Jastip, ?id= berarti edit → dikirim ke proses/barang.php
// PENJELASAN:
// Halaman ini berisi form untuk menambah atau mengubah barang di katalog trip: nama, harga, batas per pembeli, cara bayar, dan foto.
// Satu form dipakai untuk barang biasa dan barang Live Jastip. Untuk Live Jastip ada isian stok dan pembayarannya wajib lunas.
// Kalau barang sudah pernah dipesan, harganya dikunci, supaya pembeli yang sudah checkout tidak kaget dengan harga baru.
require_once __DIR__ . '/../config/koneksi.php';
$user = cek_login($conn, ['jastiper']);
wajib_jastiper_aktif($user);

$trip_id = (int) ($_GET['trip'] ?? 0);
// barang selalu menempel ke trip, jadi trip-nya dicek dulu milik siapa
$t = db_one($conn, "SELECT * FROM trips WHERE id = ? AND jastiper_id = ?", 'ii', [$trip_id, $user['id']]);
if (!$t) {
    set_flash('error', 'Trip tidak ditemukan.');
    redirect('jastiper/trip.php');
}
$id = (int) ($_GET['id'] ?? 0);
// nilai awal untuk barang baru
$b = ['id' => 0, 'nama' => '', 'deskripsi' => '', 'foto' => null, 'harga' => '', 'batas_per_pembeli' => 3, 'skema' => 'dp', 'is_temuan' => (int) ($_GET['temuan'] ?? 0), 'stok' => 5];
$terkunci = false;
if ($id) {
    $b = db_one($conn, "SELECT * FROM barang WHERE id = ? AND trip_id = ?", 'ii', [$id, $trip_id]);
    if (!$b) {
        set_flash('error', 'Barang tidak ditemukan.');
        redirect('jastiper/trip_kelola.php?id=' . $trip_id);
    }
    // supaya pembeli yang sudah pesan tidak kaget harganya berubah
    $terkunci = barang_sudah_dipesan($conn, $id); // harga dikunci setelah ada order
}
$temuan = (int) $b['is_temuan'] === 1;
// barang Live Jastip = barang yang ditemukan jastiper saat sudah di lokasi
if (!$id && $temuan && $t['status'] !== 'berangkat') {
    set_flash('error', 'Barang Live Jastip hanya bisa ditambahkan saat trip berstatus Berangkat.');
    redirect('jastiper/trip_kelola.php?id=' . $trip_id);
}

$judul = $id ? 'Edit Barang' : ($temuan ? 'Tambah Barang Live Jastip' : 'Tambah Barang');
$layout = 'dashboard';
$aktif = 'trip';
include __DIR__ . '/../includes/header.php';
?>
<a href="<?= url('jastiper/trip_kelola.php?id=' . $trip_id) ?>" class="text-sm text-slate-500 hover:text-brand-600 inline-flex items-center gap-1"><i data-lucide="arrow-left" class="w-4 h-4"></i> <?= e($t['judul']) ?></a>
<h1 class="mt-2 text-2xl font-bold"><?= $judul ?></h1>
<?php if ($temuan): ?>
    <p class="text-sm text-sky-700 mt-1">Barang Live Jastip: harga & stok sudah pasti, skema otomatis <b>wajib lunas</b> dengan batas bayar <?= BATAS_TEMUAN_JAM ?> jam.</p>
<?php endif; ?>

<?php // enctype multipart/form-data wajib ada supaya file foto ikut terkirim ?>
<form method="POST" action="<?= url('proses/barang.php') ?>" enctype="multipart/form-data" class="mt-6 max-w-4xl grid md:grid-cols-[1fr_260px] gap-6">
    <input type="hidden" name="aksi" value="simpan">
    <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
    <input type="hidden" name="trip_id" value="<?= $trip_id ?>">
    <input type="hidden" name="is_temuan" value="<?= $temuan ? 1 : 0 ?>">
    <div class="card p-6 space-y-4">
        <div>
            <label class="label">Nama barang</label>
            <input class="input" name="nama" value="<?= e($b['nama']) ?>" required>
        </div>
        <div>
            <label class="label">Deskripsi</label>
            <textarea class="input" name="deskripsi" rows="3"><?= e($b['deskripsi']) ?></textarea>
        </div>
        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label class="label">Harga fix (sudah termasuk fee jastip)</label>
                <input class="input" type="number" min="1000" step="500" name="harga" value="<?= e($b['harga']) ?>" <?= $terkunci ? 'readonly' : '' ?> required>
                <?php if ($terkunci): ?><p class="text-xs text-amber-600 mt-1 flex items-center gap-1"><i data-lucide="lock" class="w-3 h-3"></i> Harga dikunci karena sudah ada order.</p><?php endif; ?>
            </div>
            <div>
                <label class="label">Batas per pembeli</label>
                <input class="input" type="number" min="1" name="batas_per_pembeli" value="<?= (int) $b['batas_per_pembeli'] ?>" required>
            </div>
            <?php if ($temuan): ?>
                <div>
                    <label class="label">Stok tersedia</label>
                    <input class="input" type="number" min="1" name="stok" value="<?= (int) $b['stok'] ?>" required>
                </div>
            <?php else: ?>
                <div class="sm:col-span-2">
                    <span class="label">Skema pembayaran</span>
                    <div class="grid sm:grid-cols-2 gap-2">
                        <label class="cursor-pointer rounded-md p-3 ring-1 ring-slate-200 has-[:checked]:ring-2 has-[:checked]:ring-brand-600 has-[:checked]:bg-brand-50 <?= $terkunci ? 'opacity-60 pointer-events-none' : '' ?>">
                            <input type="radio" name="skema" value="dp" class="accent-green-600" <?= $b['skema'] === 'dp' ? 'checked' : '' ?>> <b class="text-sm">Sistem DP</b>
                            <span class="block text-xs text-slate-500">Pre-order: pembeli bayar DP 50% atau lunas.</span>
                        </label>
                        <label class="cursor-pointer rounded-md p-3 ring-1 ring-slate-200 has-[:checked]:ring-2 has-[:checked]:ring-brand-600 has-[:checked]:bg-brand-50 <?= $terkunci ? 'opacity-60 pointer-events-none' : '' ?>">
                            <input type="radio" name="skema" value="lunas" class="accent-green-600" <?= $b['skema'] === 'lunas' ? 'checked' : '' ?>> <b class="text-sm">Wajib lunas</b>
                            <span class="block text-xs text-slate-500">Ready stock / flash sale / barang rebutan.</span>
                        </label>
                    </div>
                </div>
            <?php endif; ?>
        </div>
        <div class="flex gap-2 pt-2">
            <button class="btn-primary">Simpan barang</button>
            <a href="<?= url('jastiper/trip_kelola.php?id=' . $trip_id) ?>" class="btn-outline">Batal</a>
        </div>
    </div>
    <div class="card p-5 h-fit">
        <span class="label">Foto barang</span>
        <div class="rounded-md overflow-hidden ring-1 ring-slate-200">
            <?php if ($b['foto']): ?>
                <img id="prev-foto" src="<?= e(foto_url($b['foto'])) ?>" class="w-full h-48 object-cover">
            <?php else: ?>
                <img id="prev-foto" class="hidden w-full h-48 object-cover">
                <div id="ph-foto" class="h-48 bg-slate-50 grid place-items-center text-slate-400"><i data-lucide="image" class="w-8 h-8"></i></div>
            <?php endif; ?>
        </div>
        <label class="mt-3 btn-outline w-full cursor-pointer">
            <i data-lucide="upload" class="w-4 h-4"></i> Pilih foto
            <input type="file" name="foto" accept="image/*" class="hidden" data-preview="#prev-foto" onchange="document.getElementById('ph-foto') && document.getElementById('ph-foto').remove()">
        </label>
        <p class="text-[11px] text-slate-500 mt-2">JPG/PNG/WEBP, maks 3 MB. Tanpa foto akan memakai ilustrasi otomatis.</p>
    </div>
</form>
<?php include __DIR__ . '/../includes/footer.php'; ?>
