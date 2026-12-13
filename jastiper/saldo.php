<?php
// BAGIAN: Anggota 4
// FUNGSI: saldo jastiper, mutasi, dan pengajuan penarikan
// ALUR: ambil mutasi dan riwayat penarikan → form tarik dikirim ke proses/saldo.php
// PENJELASAN:
// Halaman ini seperti buku tabungan jastiper. Isinya saldo yang bisa ditarik, dana yang masih ditahan, riwayat uang masuk dan keluar, dan form penarikan.
// Saldo tidak bisa diisi atau diubah sendiri. Angkanya hanya bertambah lewat pencairan tahap 1, tahap 2, atau kompensasi pembatalan.
// Saat jastiper menarik saldo, admin yang mentransfer ke rekeningnya lalu mengunggah buktinya.
require_once __DIR__ . '/../config/koneksi.php';
$user = cek_login($conn, ['jastiper']);

$mutasi = db_all($conn, "SELECT m.*, o.kode FROM mutasi_saldo m LEFT JOIN orders o ON o.id = m.order_id WHERE m.user_id = ? ORDER BY m.created_at DESC, m.id DESC", 'i', [$user['id']]);
$tarik  = db_all($conn, "SELECT * FROM penarikan WHERE jastiper_id = ? ORDER BY created_at DESC", 'i', [$user['id']]);
// uang masuk dikurangi semua yang sudah keluar = yang masih dipegang platform
$ditahan = (float) db_val($conn, "SELECT COALESCE(SUM(dibayar - refund - kompensasi - tahap1 - tahap2 - biaya_layanan),0) FROM orders WHERE jastiper_id = ?", 'i', [$user['id']]);
$label_mutasi = ['cair_tahap1' => 'Pencairan tahap 1', 'cair_tahap2' => 'Pencairan tahap 2', 'kompensasi' => 'Kompensasi DP hangus', 'penarikan' => 'Penarikan saldo', 'penarikan_batal' => 'Penarikan dikembalikan', 'refund' => 'Refund'];

$judul = 'Saldo & Penarikan';
$layout = 'dashboard';
$aktif = 'saldo';
include __DIR__ . '/../includes/header.php';
?>
<h1 class="text-2xl font-bold">Saldo & Penarikan</h1>
<div class="mt-6 grid md:grid-cols-3 gap-4">
    <div class="rounded-lg p-6 bg-slate-800 text-slate-50">
        <p class="text-sm opacity-80">Saldo tersedia</p>
        <p class="text-3xl font-bold mt-1"><?= rupiah($user['saldo']) ?></p>
        <p class="text-xs opacity-80 mt-2"><?= e($user['bank']) ?> · <?= e($user['no_rekening']) ?> a.n. <?= e($user['nama_rekening']) ?></p>
    </div>
    <div class="stat"><p class="text-sm text-slate-500">Dana masih ditahan platform</p><p class="text-2xl font-bold mt-1"><?= rupiah($ditahan) ?></p><p class="text-xs text-slate-400 mt-1">Cair bertahap sesuai bukti</p></div>
    <form method="POST" action="<?= url('proses/saldo.php') ?>" class="stat space-y-2" id="form-tarik">
        <input type="hidden" name="aksi" value="tarik">
        <p class="text-sm font-semibold">Ajukan penarikan</p>
        <div class="flex gap-2">
            <input class="input" type="number" name="nominal" id="nominal-tarik" min="10000" max="<?= (float) $user['saldo'] ?>" step="1000" placeholder="Min Rp10.000" required>
            <button class="btn-primary shrink-0" <?= $user['saldo'] < 10000 ? 'disabled' : '' ?>>Tarik</button>
        </div>
        <button type="button" id="tarik-semua" class="text-xs text-brand-600 font-semibold">Tarik semua saldo</button>
    </form>
</div>

<div class="mt-6 grid xl:grid-cols-2 gap-6 items-start">
    <div class="card overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100"><h2 class="font-bold">Mutasi saldo <span class="text-xs font-normal text-slate-400">(otomatis, hanya bisa dibaca)</span></h2></div>
        <div class="scroll-x max-h-[520px] overflow-y-auto">
            <table class="tabel">
                <thead><tr><th>Tanggal</th><th>Keterangan</th><th class="text-right">Nominal</th></tr></thead>
                <tbody>
                    <?php // satu baris per uang masuk atau uang keluar ?>
                    <?php foreach ($mutasi as $m): ?>
                        <tr>
                            <td class="text-xs whitespace-nowrap"><?= tgl($m['created_at'], true) ?></td>
                            <td><p class="font-semibold text-sm"><?= $label_mutasi[$m['jenis']] ?? $m['jenis'] ?></p><p class="text-xs text-slate-500"><?= e($m['keterangan']) ?></p></td>
                            <td class="text-right font-bold whitespace-nowrap <?= $m['nominal'] >= 0 ? 'text-teal-600' : 'text-rose-600' ?>"><?= $m['nominal'] >= 0 ? '+' : '' ?><?= rupiah($m['nominal']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$mutasi): ?><tr><td colspan="3" class="text-center text-slate-500 py-8">Belum ada mutasi.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <div class="card overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100"><h2 class="font-bold">Riwayat penarikan</h2></div>
        <div class="scroll-x">
            <table class="tabel">
                <thead><tr><th>Tanggal</th><th>Nominal</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    <?php foreach ($tarik as $p): ?>
                        <tr>
                            <td class="text-xs"><?= tgl($p['created_at'], true) ?></td>
                            <td class="font-bold"><?= rupiah($p['nominal']) ?><?php if ($p['catatan']): ?><p class="text-xs font-normal text-slate-500"><?= e($p['catatan']) ?></p><?php endif; ?></td>
                            <td><?= badge($p['status']) ?><?php if ($p['bukti']): ?><a href="<?= e(foto_url($p['bukti'])) ?>" target="_blank" class="block text-xs text-brand-600 mt-1">Lihat bukti</a><?php endif; ?></td>
                            <td>
                                <?php if ($p['status'] === 'diajukan'): ?>
                                    <form method="POST" action="<?= url('proses/saldo.php') ?>" data-confirm="Batalkan pengajuan penarikan ini?">
                                        <input type="hidden" name="aksi" value="batal"><input type="hidden" name="id" value="<?= $p['id'] ?>">
                                        <button class="btn-outline btn-sm text-rose-600">Batalkan</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$tarik): ?><tr><td colspan="4" class="text-center text-slate-500 py-8">Belum ada penarikan.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
$saldo = (float) $user['saldo'];
$script_halaman = <<<JS
<script>
// angka saldo dari PHP ditulis langsung ke JavaScript, karena memakai heredoc tanpa tanda kutip
$('#tarik-semua').on('click', function () { $('#nominal-tarik').val($saldo); });
$('#form-tarik').on('submit', function () {
    var n = parseFloat($('#nominal-tarik').val()) || 0;
    if (n > $saldo) { toast('Nominal melebihi saldo.', 'error'); return false; }
    return confirm('Ajukan penarikan ' + rupiah(n) + ' ke rekening Anda?');
});
</script>
JS;
include __DIR__ . '/../includes/footer.php';
