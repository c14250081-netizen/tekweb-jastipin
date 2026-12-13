<?php
// BAGIAN: Anggota 4
// FUNGSI: admin memproses penarikan saldo jastiper
// ALUR: daftar pengajuan → pilih diproses/selesai/ditolak → proses/saldo.php (aksi proses)
// PENJELASAN:
// Di halaman ini admin melihat pengajuan tarik saldo, lengkap dengan bank dan nomor rekening jastiper.
// Admin mentransfer manual lewat bank, lalu mengubah statusnya dan mengunggah bukti transfer. Tanpa bukti, status Selesai ditolak.
// Pengajuan yang belum selesai ditaruh paling atas supaya tidak terlewat.
require_once __DIR__ . '/../config/koneksi.php';
cek_login($conn, ['admin']);

// JOIN users untuk menampilkan bank dan nomor rekening tujuan transfer
$data = db_all($conn, "SELECT p.*, u.nama, u.bank, u.no_rekening, u.nama_rekening, u.saldo FROM penarikan p JOIN users u ON u.id = p.jastiper_id
    ORDER BY FIELD(p.status,'diajukan','diproses') DESC, p.created_at DESC");

$judul = 'Penarikan Saldo';
$layout = 'dashboard';
$aktif = 'penarikan';
include __DIR__ . '/../includes/header.php';
?>
<h1 class="text-2xl font-bold">Penarikan Saldo Jastiper</h1>
<p class="text-sm text-slate-500">Transfer manual ke rekening jastiper, upload bukti, lalu tandai Selesai.</p>

<div class="mt-6 card overflow-hidden">
    <div class="p-4 flex gap-2 border-b border-slate-100">
        <input class="input sm:w-72" placeholder="Cari jastiper..." data-cari="#tabel-tarik">
        <select class="input sm:w-48" data-saring="#tabel-tarik" data-kolom="status">
            <option value="">Semua status</option>
            <?php foreach (['diajukan', 'diproses', 'selesai', 'ditolak', 'dibatalkan'] as $s): ?><option value="<?= $s ?>"><?= info_status($s)[0] ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="scroll-x">
        <table class="tabel" id="tabel-tarik">
            <thead><tr><th>Jastiper</th><th>Rekening tujuan</th><th>Nominal</th><th>Status</th><th class="min-w-[300px]">Proses</th></tr></thead>
            <tbody>
                <?php foreach ($data as $p): ?>
                    <tr data-baris data-status="<?= $p['status'] ?>">
                        <td><p class="font-semibold"><?= e($p['nama']) ?></p><p class="text-xs text-slate-500"><?= tgl($p['created_at'], true) ?></p></td>
                        <td class="text-xs"><?= e($p['bank']) ?> <b class="font-mono"><?= e($p['no_rekening']) ?></b><br>a.n. <?= e($p['nama_rekening']) ?></td>
                        <td class="font-bold"><?= rupiah($p['nominal']) ?></td>
                        <td><?= badge($p['status']) ?><?php if ($p['catatan']): ?><p class="text-[11px] text-slate-500 mt-1"><?= e($p['catatan']) ?></p><?php endif; ?><?php if ($p['bukti']): ?><a class="text-xs text-brand-600 block" target="_blank" href="<?= e(foto_url($p['bukti'])) ?>">Bukti transfer</a><?php endif; ?></td>
                        <td>
                            <?php if (in_array($p['status'], ['diajukan', 'diproses'])): ?>
                                <form method="POST" action="<?= url('proses/saldo.php') ?>" enctype="multipart/form-data" class="form-tarik space-y-1">
                                    <input type="hidden" name="aksi" value="proses"><input type="hidden" name="id" value="<?= $p['id'] ?>">
                                    <div class="flex gap-1">
                                        <select name="status" class="input py-1.5 text-xs pilih-status">
                                            <?php if ($p['status'] === 'diajukan'): ?><option value="diproses">Diproses</option><?php endif; ?>
                                            <option value="selesai">Selesai (sudah transfer)</option>
                                            <option value="ditolak">Ditolak</option>
                                        </select>
                                        <button class="btn-primary btn-sm">Simpan</button>
                                    </div>
                                    <input name="catatan" class="input py-1.5 text-xs" placeholder="Catatan">
                                    <input type="file" name="bukti" accept="image/*" class="input-bukti text-xs <?= $p['status'] === 'diajukan' ? 'hidden' : '' ?>">
                                </form>
                            <?php else: ?><span class="text-xs text-slate-400">-</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="baris-kosong <?= $data ? 'hidden' : '' ?>"><td colspan="5" class="text-center text-slate-500 py-10">Belum ada penarikan.</td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php
$script_halaman = <<<'JS'
<script>
// tampilkan input bukti hanya saat status Selesai
$('.pilih-status').on('change', function () {
    $(this).closest('form').find('.input-bukti').toggleClass('hidden', $(this).val() !== 'selesai');
});
// return false = form batal dikirim
$('.form-tarik').on('submit', function () {
    var st = $(this).find('.pilih-status').val();
    if (st === 'selesai' && !$(this).find('.input-bukti').val()) { toast('Upload bukti transfer terlebih dahulu.', 'error'); return false; }
    return confirm(st === 'ditolak' ? 'Tolak penarikan? Saldo akan dikembalikan ke jastiper.' : 'Simpan status penarikan?');
});
</script>
JS;
include __DIR__ . '/../includes/footer.php';
