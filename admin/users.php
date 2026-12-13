<?php
// BAGIAN: Anggota 3
// FUNGSI: admin memverifikasi jastiper, membekukan, dan memblokir akun
// ALUR: daftar user → admin pilih status → dikirim ke proses/admin.php (aksi user_status)
// PENJELASAN:
// Di halaman ini admin memeriksa jastiper baru dan mengatur semua akun.
// Jastiper harus disetujui dulu karena mereka memegang titipan orang. Admin mengecek nomor HP, rekening, dan media sosialnya.
// Kalau nama pemilik rekening berbeda dengan nama akun, muncul peringatan, karena itu salah satu tanda penipuan.
// Akun yang bermasalah bisa dibekukan sementara atau diblokir. Keduanya tidak bisa login.
require_once __DIR__ . '/../config/koneksi.php';
cek_login($conn, ['admin']);

// laporan_valid = jumlah laporan yang terbukti, jadi bahan pertimbangan sebelum memblokir
// FIELD(u.status,'menunggu') DESC = yang menunggu persetujuan ditaruh paling atas, sisanya urut dari yang terbaru daftar.
$users = db_all($conn, "SELECT u.*,
        (SELECT COUNT(*) FROM laporan l WHERE l.terlapor_id = u.id AND l.status = 'valid') AS laporan_valid,
        (SELECT COUNT(*) FROM orders o WHERE o.pembeli_id = u.id OR o.jastiper_id = u.id) AS jml_order
    FROM users u WHERE u.role <> 'admin' ORDER BY FIELD(u.status,'menunggu') DESC, u.created_at DESC");
// jastiper baru yang menunggu verifikasi ditampilkan terpisah di atas
$menunggu = array_filter($users, fn($u) => $u['status'] === 'menunggu');

$judul = 'Pengguna & Verifikasi';
$layout = 'dashboard';
$aktif = 'users';
include __DIR__ . '/../includes/header.php';
?>
<h1 class="text-2xl font-bold">Pengguna & Verifikasi Jastiper</h1>
<p class="text-sm text-slate-500">Akun tidak pernah dihapus — admin membekukan atau memblokir akun.</p>

<?php if ($menunggu): ?>
<div class="mt-6">
    <h2 class="font-bold flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-amber-500"></span> Menunggu verifikasi (<?= count($menunggu) ?>)</h2>
    <div class="mt-3 grid md:grid-cols-2 xl:grid-cols-3 gap-4">
        <?php foreach ($menunggu as $u): ?>
            <div class="card p-5">
                <div class="flex items-center gap-3">
                    <?= avatar($u['foto'], $u['nama'], 'w-11 h-11', 'bg-amber-100 text-amber-700 font-bold') ?>
                    <div><p class="font-bold"><?= e($u['nama']) ?></p><p class="text-xs text-slate-500">Daftar <?= tgl($u['created_at'], true) ?></p></div>
                </div>
                <dl class="mt-4 text-sm grid grid-cols-[90px_1fr] gap-y-1">
                    <dt class="text-slate-500">Email</dt><dd><?= e($u['email']) ?></dd>
                    <dt class="text-slate-500">No. HP</dt><dd><?= e($u['no_hp']) ?></dd>
                    <dt class="text-slate-500">Rekening</dt><dd><?= e($u['bank']) ?> <?= e($u['no_rekening']) ?><br><span class="text-xs text-slate-500">a.n. <?= e($u['nama_rekening']) ?></span></dd>
                    <dt class="text-slate-500">Sosmed</dt><dd class="truncate"><a href="https://<?= e(preg_replace('#^https?://#', '', $u['sosmed'])) ?>" target="_blank" rel="noopener" class="text-brand-600"><?= e($u['sosmed']) ?></a></dd>
                </dl>
                <?php // strcasecmp = membandingkan dua teks tanpa membedakan huruf besar dan kecil. Hasil selain 0 berarti namanya berbeda ?>
                <?php if (strcasecmp(trim($u['nama']), trim($u['nama_rekening'])) !== 0): ?>
                    <p class="mt-2 text-xs text-amber-700 bg-amber-50 rounded-lg px-2 py-1">⚠ Nama rekening berbeda dengan nama akun</p>
                <?php endif; ?>
                <div class="mt-4 flex gap-2">
                    <?php // tombol Setujui mengirim status=aktif, tombol Tolak mengirim status=ditolak ?>
                    <form method="POST" action="<?= url('proses/admin.php') ?>" class="flex-1" data-confirm="Setujui <?= e($u['nama']) ?> sebagai jastiper?">
                        <input type="hidden" name="aksi" value="user_status"><input type="hidden" name="id" value="<?= $u['id'] ?>"><input type="hidden" name="status" value="aktif">
                        <button class="btn-success btn-sm w-full">Setujui</button>
                    </form>
                    <form method="POST" action="<?= url('proses/admin.php') ?>" class="flex-1" data-confirm="Tolak pendaftaran <?= e($u['nama']) ?>?">
                        <input type="hidden" name="aksi" value="user_status"><input type="hidden" name="id" value="<?= $u['id'] ?>"><input type="hidden" name="status" value="ditolak">
                        <button class="btn-outline btn-sm w-full text-rose-600">Tolak</button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="mt-8 card overflow-hidden">
    <div class="p-4 flex flex-col sm:flex-row gap-2 border-b border-slate-100">
        <input class="input sm:w-72" placeholder="Cari nama / email / HP..." data-cari="#tabel-user">
        <select class="input sm:w-44" data-saring="#tabel-user" data-kolom="role">
            <option value="">Semua role</option><option value="pembeli">Pembeli</option><option value="jastiper">Jastiper</option>
        </select>
        <select class="input sm:w-44" data-saring="#tabel-user" data-kolom="status">
            <option value="">Semua status</option>
            <?php foreach (['aktif', 'menunggu', 'ditolak', 'dibekukan', 'diblokir'] as $s): ?><option value="<?= $s ?>"><?= info_status($s)[0] ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="scroll-x">
        <table class="tabel" id="tabel-user">
            <thead><tr><th>Pengguna</th><th>Role</th><th>Kontak</th><th>Saldo / Pelanggaran</th><th>Status</th><th class="text-right">Aksi</th></tr></thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr data-baris data-role="<?= $u['role'] ?>" data-status="<?= $u['status'] ?>">
                        <td>
                            <div class="flex items-center gap-3">
                                <?= avatar($u['foto'], $u['nama'], 'w-9 h-9', 'bg-slate-200 text-slate-700 text-sm font-semibold') ?>
                                <div>
                                    <p class="font-semibold"><?= e($u['nama']) ?></p>
                                    <p class="text-xs text-slate-500">Bergabung <?= tgl($u['created_at']) ?> · <?= $u['jml_order'] ?> order</p>
                                </div>
                            </div>
                        </td>
                        <td class="capitalize"><?= e($u['role']) ?><?php if ($u['role'] === 'jastiper' && $u['status'] === 'aktif'): ?><div class="mt-1"><?= badge_level(statistik_jastiper($conn, $u['id'])['level']) ?></div><?php endif; ?></td>
                        <td class="text-xs"><?= e($u['email']) ?><br><?= e($u['no_hp']) ?><?php if ($u['no_rekening']): ?><br><?= e($u['bank']) ?> <?= e($u['no_rekening']) ?><?php endif; ?></td>
                        <td class="text-xs"><?= $u['role'] === 'jastiper' ? rupiah($u['saldo']) : '-' ?><br>
                            <span class="<?= $u['pelanggaran'] + $u['laporan_valid'] ? 'text-rose-600 font-semibold' : 'text-slate-400' ?>"><?= $u['pelanggaran'] ?> pelanggaran · <?= $u['laporan_valid'] ?> laporan valid</span></td>
                        <td><?= badge($u['status']) ?></td>
                        <td>
                            <form method="POST" action="<?= url('proses/admin.php') ?>" class="flex justify-end gap-1 form-status-user">
                                <input type="hidden" name="aksi" value="user_status"><input type="hidden" name="id" value="<?= $u['id'] ?>">
                                <select name="status" class="input py-1.5 text-xs w-32">
                                    <?php foreach (['aktif' => 'Aktifkan', 'dibekukan' => 'Bekukan', 'diblokir' => 'Blokir'] + ($u['role'] === 'jastiper' ? ['ditolak' => 'Tolak'] : []) as $v => $l): ?>
                                        <option value="<?= $v ?>" <?= $u['status'] === $v ? 'selected' : '' ?>><?= $l ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <button class="btn-outline btn-sm">Simpan</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="baris-kosong hidden"><td colspan="6" class="text-center text-slate-500 py-10">Tidak ada pengguna yang cocok.</td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php
$script_halaman = <<<'JS'
<script>
// return confirm(...) = form hanya terkirim kalau admin menekan OK
$('.form-status-user').on('submit', function () {
    var label = $(this).find('select option:selected').text();
    return confirm('Ubah status akun menjadi "' + label + '"?');
});
</script>
JS;
include __DIR__ . '/../includes/footer.php';
