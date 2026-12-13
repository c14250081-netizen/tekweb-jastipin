<?php
// BAGIAN: Anggota 2
// FUNGSI: admin memeriksa struk dan foto barang sebelum dana tahap 1 cair
// ALUR: struk dan foto cocok → klik Valid → proses/admin.php → tahap 1 cair
// PENJELASAN:
// Di halaman ini admin memastikan barang benar-benar sudah dibeli sebelum uang dicairkan ke jastiper.
// Ada dua bagian. Bagian atas untuk memeriksa tiap order: foto barang harus memperlihatkan label kode order.
// Bagian bawah untuk memeriksa struk: total rincian tidak boleh lebih besar dari total struk.
// Kalau sesuai, tombol verifikasi mencairkan tahap 1, yaitu 50% dari harga barang yang berhasil dibeli.
require_once __DIR__ . '/../config/koneksi.php';
cek_login($conn, ['admin']);

// Order yang sudah selesai dibelanjakan → siap diverifikasi (Barang Live Jastip diprioritaskan)
$orders = db_all($conn, "SELECT o.*, u.nama AS pembeli, j.nama AS jastiper, t.judul
    FROM orders o JOIN users u ON u.id = o.pembeli_id JOIN users j ON j.id = o.jastiper_id JOIN trips t ON t.id = o.trip_id
    WHERE o.status = 'dana_ditahan' AND o.belanja_final = 1 ORDER BY o.is_temuan DESC, o.created_at ASC");
// lengkapi tiap order dengan daftar barang dan nilai barang yang berhasil dibeli
foreach ($orders as &$o) {
    $o['items'] = db_all($conn, "SELECT * FROM order_items WHERE order_id = ?", 'i', [$o['id']]);
    $o['berhasil'] = subtotal_berhasil($conn, $o['id']);
}
unset($o);

// struk ditampilkan bersama rinciannya supaya admin bisa mencocokkan
$struk = db_all($conn, "SELECT p.*, t.judul, j.nama AS jastiper,
        (SELECT COALESCE(SUM(d.qty*d.harga),0) FROM pembelian_detail d WHERE d.pembelian_id = p.id) AS total_rincian
    FROM pembelian p JOIN trips t ON t.id = p.trip_id JOIN users j ON j.id = p.jastiper_id
    ORDER BY FIELD(p.status,'menunggu') DESC, p.created_at DESC LIMIT 60");
foreach ($struk as &$s) {
    $s['detail'] = db_all($conn, "SELECT d.*, b.nama FROM pembelian_detail d JOIN barang b ON b.id = d.barang_id WHERE d.pembelian_id = ?", 'i', [$s['id']]);
}
unset($s);

$judul = 'Verifikasi Pembelian';
$layout = 'dashboard';
$aktif = 'pembelian';
include __DIR__ . '/../includes/header.php';
?>
<h1 class="text-2xl font-bold">Verifikasi Pembelian</h1>
<p class="text-sm text-slate-500">Cek struk (total rincian ≤ total struk) dan foto barang per order. Valid → dana tahap 1 cair ke jastiper & refund item gagal.</p>

<div class="mt-6 inline-flex gap-1 p-1 rounded-lg bg-slate-100">
    <button class="tab-btn tab-aktif" data-grup="verif" data-tab="tab-order">Order siap diverifikasi (<?= count($orders) ?>)</button>
    <button class="tab-btn" data-grup="verif" data-tab="tab-struk">Struk (<?= count(array_filter($struk, fn($s) => $s['status'] === 'menunggu')) ?> menunggu)</button>
</div>

<div id="tab-order" class="verif-panel mt-4 grid lg:grid-cols-2 gap-4">
    <?php // $gagal = nilai barang yang tidak dapat dibeli ?>
    <?php foreach ($orders as $o): $gagal = $o['subtotal'] - $o['berhasil']; ?>
        <div class="card overflow-hidden <?= $o['is_temuan'] ? 'ring-2 ring-sky-300' : '' ?>">
            <div class="p-5 grid sm:grid-cols-[1fr_160px] gap-4">
                <div>
                    <p class="font-mono font-bold"><?= e($o['kode']) ?> <?= $o['is_temuan'] ? '<span class="text-[10px] text-sky-600">LIVE JASTIP</span>' : '' ?></p>
                    <p class="text-xs text-slate-500"><?= e($o['judul']) ?> · jastiper <?= e($o['jastiper']) ?> · pembeli <?= e($o['pembeli']) ?></p>
                    <div class="mt-3 space-y-1 text-sm">
                        <?php foreach ($o['items'] as $it): ?>
                            <div class="flex justify-between gap-2"><span><?= e($it['nama']) ?> <span class="text-slate-400"><?= $it['qty_dibeli'] ?>/<?= $it['qty'] ?></span></span><?= badge($it['status']) ?></div>
                        <?php endforeach; ?>
                    </div>
                    <div class="mt-3 text-xs rounded-md bg-slate-50 p-3 space-y-1">
                        <div class="flex justify-between"><span>Subtotal berhasil dibeli</span><b><?= rupiah($o['berhasil']) ?></b></div>
                        <div class="flex justify-between text-teal-700"><span>Tahap 1 cair ke jastiper</span><b><?= rupiah(round($o['berhasil'] * PERSEN_DP)) ?></b></div>
                        <?php if ($gagal > 0): ?><div class="flex justify-between text-sky-700"><span>Refund item gagal ke pembeli</span><b><?= rupiah($o['pilihan_bayar'] === 'dp' ? round($gagal * PERSEN_DP) : $gagal) ?></b></div><?php endif; ?>
                    </div>
                </div>
                <div>
                    <?php if ($o['foto_bukti']): ?>
                        <a href="<?= e(foto_url($o['foto_bukti'])) ?>" target="_blank"><img src="<?= e(foto_url($o['foto_bukti'])) ?>" class="h-40 w-full object-cover rounded-md ring-1 ring-slate-200"></a>
                        <div class="mt-1 text-center"><?= badge($o['foto_status']) ?></div>
                    <?php else: ?>
                        <div class="h-40 rounded-md bg-slate-50 ring-1 ring-dashed ring-slate-300 grid place-items-center text-xs text-slate-400 text-center p-3"><?= $o['berhasil'] > 0 ? 'Foto bukti belum diupload jastiper' : 'Tidak perlu foto (semua item gagal)' ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="px-5 py-3 bg-slate-50 border-t border-slate-100 flex flex-wrap gap-2 justify-end">
                <?php if ($o['foto_bukti'] && $o['foto_status'] !== 'ditolak'): ?>
                    <form method="POST" action="<?= url('proses/admin.php') ?>" data-confirm="Tolak foto bukti order ini?" class="flex gap-1">
                        <input type="hidden" name="aksi" value="foto_tolak"><input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                        <input name="catatan" class="input py-1.5 text-xs w-40" placeholder="Alasan">
                        <button class="btn-outline btn-sm text-rose-600">Tolak foto</button>
                    </form>
                <?php endif; ?>
                <?php // tombol ini yang memicu pencairan tahap 1: proses_tahap1() di includes/fungsi.php ?>
                <form method="POST" action="<?= url('proses/admin.php') ?>" data-confirm="Struk & foto barang sudah sesuai? Dana tahap 1 akan dicairkan ke saldo jastiper.">
                    <input type="hidden" name="aksi" value="order_verifikasi"><input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                    <button class="btn-success btn-sm" <?= ($o['berhasil'] > 0 && (!$o['foto_bukti'] || $o['foto_status'] === 'ditolak')) ? 'disabled' : '' ?>><i data-lucide="badge-check" class="w-4 h-4"></i> Valid & cairkan tahap 1</button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$orders): ?><div class="card p-10 text-center text-slate-500 lg:col-span-2">Tidak ada order yang menunggu verifikasi pembelian.</div><?php endif; ?>
</div>

<div id="tab-struk" class="verif-panel mt-4 hidden card overflow-hidden">
    <div class="scroll-x">
        <table class="tabel">
            <thead><tr><th>Struk</th><th>Rincian jastip</th><th>Cek total</th><th>Status</th><th class="text-right">Aksi</th></tr></thead>
            <tbody>
                <?php foreach ($struk as $s): $lebih = $s['total_rincian'] > $s['total_struk']; ?>
                    <tr>
                        <td>
                            <div class="flex gap-3 items-center">
                                <?php if ($s['foto_struk']): ?><a href="<?= e(foto_url($s['foto_struk'])) ?>" target="_blank"><img src="<?= e(foto_url($s['foto_struk'])) ?>" class="w-14 h-14 rounded-lg object-cover ring-1 ring-slate-200"></a><?php endif; ?>
                                <div><p class="font-semibold"><?= e($s['nama_toko'] ?: 'Struk #' . $s['id']) ?></p><p class="text-xs text-slate-500"><?= e($s['judul']) ?> · <?= e($s['jastiper']) ?></p><p class="text-[11px] text-slate-400"><?= tgl($s['created_at'], true) ?></p></div>
                            </div>
                        </td>
                        <td class="text-xs"><?php foreach ($s['detail'] as $d): ?><p><?= $d['qty'] ?>× <?= e($d['nama']) ?> @<?= rupiah($d['harga']) ?></p><?php endforeach; ?></td>
                        <td class="text-xs whitespace-nowrap">Struk <?= rupiah($s['total_struk']) ?><br>Rincian <?= rupiah($s['total_rincian']) ?><br>
                            <?= $lebih ? '<b class="text-rose-600">✗ Melebihi struk</b>' : '<b class="text-teal-600">✓ Sesuai</b>' ?></td>
                        <td><?= badge($s['status']) ?></td>
                        <td>
                            <?php if ($s['status'] === 'menunggu'): ?>
                                <form method="POST" action="<?= url('proses/admin.php') ?>" class="form-struk flex justify-end gap-1">
                                    <input type="hidden" name="aksi" value="struk_verifikasi"><input type="hidden" name="id" value="<?= $s['id'] ?>"><input type="hidden" name="hasil" value="">
                                    <input name="catatan" class="input py-1.5 text-xs w-28" placeholder="Catatan">
                                    <button data-hasil="valid" class="btn-success btn-sm" <?= $lebih ? 'disabled' : '' ?>>Valid</button>
                                    <button data-hasil="ditolak" class="btn-outline btn-sm text-rose-600">Tolak</button>
                                </form>
                            <?php else: ?><p class="text-right text-xs text-slate-400"><?= e($s['catatan']) ?></p><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$struk): ?><tr><td colspan="5" class="text-center text-slate-500 py-8">Belum ada struk.</td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php
$script_halaman = <<<'JS'
<script>
// dua tombol (Valid / Tolak) dalam satu form: nilai tombol yang diklik disalin ke input hidden "hasil"
$('.form-struk button[data-hasil]').on('click', function (e) {
    var h = $(this).data('hasil');
    if (!confirm(h === 'valid' ? 'Tandai struk ini valid?' : 'Tolak struk ini? Barang dari struk ini tidak akan dihitung.')) { e.preventDefault(); return; }
    $(this).closest('form').find('[name=hasil]').val(h);
});
</script>
JS;
include __DIR__ . '/../includes/footer.php';
