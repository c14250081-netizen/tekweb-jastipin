<?php
// BAGIAN: Anggota 2 (bagian input resi: Anggota 4)
// FUNGSI: jastiper melihat pesanan masuk, upload foto bukti, dan input resi
// ALUR: kolom Tindakan berubah sesuai status order → foto lewat form biasa, resi lewat AJAX
// PENJELASAN:
// Halaman ini daftar semua pesanan yang masuk ke jastiper, dari semua trip-nya.
// Kolom Tindakan memberi tahu apa yang harus dikerjakan sekarang: upload struk, upload foto barang, menunggu pelunasan, atau mengisi resi.
// Jadi jastiper tidak perlu menghafal urutannya, cukup mengikuti tombol yang muncul.
// Foto barang dikirim dengan form biasa, sedangkan nomor resi memakai AJAX supaya statusnya langsung berubah di tabel.
require_once __DIR__ . '/../config/koneksi.php';
$user = cek_login($conn, ['jastiper']);

// Semua query difilter jastiper_id dari session → jastiper A tidak bisa melihat order jastiper B
// GROUP_CONCAT = semua barang dalam satu order digabung jadi satu teks
$orders = db_all($conn, "SELECT o.*, u.nama AS pembeli, t.judul,
        (SELECT GROUP_CONCAT(CONCAT(oi.qty_dibeli, '/', oi.qty, '× ', oi.nama) SEPARATOR ', ') FROM order_items oi WHERE oi.order_id = o.id) AS ringkas,
        (SELECT GROUP_CONCAT(CONCAT(oi.nama, ': ', oi.catatan) SEPARATOR ' | ') FROM order_items oi WHERE oi.order_id = o.id AND oi.catatan <> '') AS catatan_item,
        (SELECT COALESCE(SUM(oi.qty_dibeli),0) FROM order_items oi WHERE oi.order_id = o.id) AS jml_dibeli
    FROM orders o JOIN users u ON u.id = o.pembeli_id JOIN trips t ON t.id = o.trip_id
    WHERE o.jastiper_id = ? ORDER BY o.created_at DESC", 'i', [$_SESSION['user_id']]);
$trips = db_all($conn, "SELECT id, judul FROM trips WHERE jastiper_id = ? ORDER BY created_at DESC", 'i', [$_SESSION['user_id']]);

// menentukan order mana yang menunggu tindakan jastiper
// Hasilnya 'foto', 'kirim', atau kosong. Nilai ini dipakai filter "Perlu foto bukti" dan "Perlu input resi" di atas tabel.
function perlu_aksi($o)
{
    if ($o['status'] === 'dana_ditahan' && $o['belanja_final'] && in_array($o['foto_status'], ['belum', 'ditolak']) && $o['jml_dibeli'] > 0) return 'foto';
    if ($o['status'] === 'siap_kirim') return 'kirim';
    return '';
}

$judul = 'Pesanan Masuk';
$layout = 'dashboard';
$aktif = 'pesanan';
include __DIR__ . '/../includes/header.php';
?>
<h1 class="text-2xl font-bold">Pesanan Masuk</h1>
<p class="text-sm text-slate-500">Upload foto bukti per order, input resi pengiriman, dan pantau status pembayaran.</p>

<div class="mt-6 card overflow-hidden">
    <div class="p-4 flex flex-col lg:flex-row gap-2 border-b border-slate-100">
        <input class="input lg:w-64" placeholder="Cari kode / pembeli / barang..." data-cari="#tabel-pesanan">
        <select class="input lg:w-64" data-saring="#tabel-pesanan" data-kolom="trip">
            <option value="">Semua trip</option>
            <?php foreach ($trips as $tr): ?><option value="<?= $tr['id'] ?>"><?= e($tr['judul']) ?></option><?php endforeach; ?>
        </select>
        <select class="input lg:w-52" data-saring="#tabel-pesanan" data-kolom="status">
            <option value="">Semua status</option>
            <?php foreach (['menunggu_bayar', 'dana_ditahan', 'barang_dibeli', 'siap_kirim', 'dikirim', 'selesai', 'komplain', 'dibatalkan'] as $s): ?><option value="<?= $s ?>"><?= info_status($s)[0] ?></option><?php endforeach; ?>
        </select>
        <select class="input lg:w-52" data-saring="#tabel-pesanan" data-kolom="aksi" id="filter-aksi">
            <option value="">Semua</option>
            <option value="foto" <?= ($_GET['filter'] ?? '') === 'foto' ? 'selected' : '' ?>>Perlu foto bukti</option>
            <option value="kirim">Perlu input resi</option>
        </select>
    </div>
    <div class="scroll-x">
        <table class="tabel" id="tabel-pesanan">
            <thead><tr><th>Order</th><th>Pembeli & alamat</th><th>Barang</th><th>Nilai</th><th>Status</th><th class="min-w-[240px]">Tindakan</th></tr></thead>
            <tbody>
                <?php // isi kolom Tindakan mengikuti status: struk → foto bukti → tunggu pelunasan → input resi ?>
                <?php foreach ($orders as $o): $aksi_o = perlu_aksi($o); ?>
                    <tr data-baris data-status="<?= $o['status'] ?>" data-trip="<?= $o['trip_id'] ?>" data-aksi="<?= $aksi_o ?>" id="order-<?= $o['id'] ?>">
                        <td>
                            <p class="font-mono text-xs font-bold"><?= e($o['kode']) ?></p>
                            <p class="text-xs text-slate-500"><?= e($o['judul']) ?></p>
                            <p class="text-[11px] text-slate-400"><?= tgl($o['created_at'], true) ?></p>
                            <?php if ($o['is_temuan']): ?><span class="text-[10px] font-bold text-sky-600">LIVE JASTIP</span><?php endif; ?>
                        </td>
                        <td class="text-xs max-w-[220px]"><p class="font-semibold text-sm"><?= e($o['pembeli']) ?></p><?= e($o['nama_penerima']) ?> · <?= e($o['hp_penerima']) ?><br><span class="text-slate-500"><?= e($o['alamat']) ?></span><br><span class="text-brand-600"><?= e($o['nama_zona']) ?></span></td>
                        <td class="text-xs max-w-[200px]"><?= e($o['ringkas']) ?><?php if ($o['catatan_item']): ?><p class="mt-1 text-slate-600"><span class="text-slate-400">Catatan pembeli:</span> <?= e($o['catatan_item']) ?></p><?php endif; ?><?php if ($o['catatan']): ?><p class="text-slate-400 mt-1">“<?= e($o['catatan']) ?>”</p><?php endif; ?></td>
                        <td class="text-xs whitespace-nowrap">Total <b><?= rupiah($o['total']) ?></b><br>Dibayar <?= rupiah($o['dibayar']) ?><?php if ($o['tahap1'] + $o['tahap2'] > 0): ?><br><span class="text-teal-600">Cair <?= rupiah($o['tahap1'] + $o['tahap2']) ?></span><?php endif; ?></td>
                        <td class="sel-status"><?= badge($o['status']) ?></td>
                        <td class="text-xs">
                            <?php if ($o['status'] === 'dana_ditahan' && !$o['belanja_final']): ?>
                                <a href="<?= url('jastiper/pembelian.php?trip=' . $o['trip_id']) ?>" class="text-brand-600 font-semibold">Upload struk belanja →</a>
                            <?php elseif ($o['status'] === 'dana_ditahan' && $o['belanja_final']): ?>
                                <?php if ($o['jml_dibeli'] == 0): ?>
                                    <p class="text-slate-500">Semua item gagal dibeli. Menunggu admin (refund penuh).</p>
                                <?php else: ?>
                                    <div class="flex items-center gap-2">
                                        <?php if ($o['foto_bukti']): ?><a href="<?= e(foto_url($o['foto_bukti'])) ?>" target="_blank"><img src="<?= e(foto_url($o['foto_bukti'])) ?>" class="w-12 h-12 rounded-lg object-cover ring-1 ring-slate-200"></a><?php endif; ?>
                                        <div>
                                            <p>Foto bukti: <?= badge($o['foto_status']) ?></p>
                                            <form method="POST" action="<?= url('proses/pembelian.php') ?>" enctype="multipart/form-data" class="mt-1 flex gap-1 items-center">
                                                <input type="hidden" name="aksi" value="foto_upload"><input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                                                <label class="btn-outline btn-sm cursor-pointer"><i data-lucide="camera" class="w-3.5 h-3.5"></i> <?= $o['foto_bukti'] ? 'Ganti' : 'Upload' ?>
                                                    <input type="file" name="foto" accept="image/*" class="hidden" onchange="this.form.submit()">
                                                </label>
                                            </form>
                                            <?php if ($o['foto_bukti']): ?>
                                                <form method="POST" action="<?= url('proses/pembelian.php') ?>" data-confirm="Hapus foto bukti ini?" class="mt-1">
                                                    <input type="hidden" name="aksi" value="foto_hapus"><input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                                                    <button class="text-rose-600 hover:underline">Hapus foto</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <p class="text-[11px] text-slate-400 mt-1">Foto barang dengan label kode order.</p>
                                <?php endif; ?>
                            <?php elseif (in_array($o['status'], ['siap_kirim', 'dikirim'])): ?>
                                <form class="form-resi flex flex-col gap-1" data-id="<?= $o['id'] ?>">
                                    <div class="flex gap-1">
                                        <select name="kurir" class="input py-1.5 px-2 text-xs w-24">
                                            <?php foreach (['JNE', 'J&T', 'SiCepat', 'AnterAja', 'Pos', 'GoSend'] as $k): ?><option <?= $o['kurir'] === $k ? 'selected' : '' ?>><?= $k ?></option><?php endforeach; ?>
                                        </select>
                                        <input name="resi" class="input py-1.5 px-2 text-xs font-mono uppercase" placeholder="No. resi" value="<?= e($o['resi']) ?>">
                                        <button class="btn-primary btn-sm"><?= $o['resi'] ? 'Koreksi' : 'Kirim' ?></button>
                                    </div>
                                    <?php if ($o['dikirim_at']): ?><p class="text-[11px] text-slate-400">Dikirim <?= tgl($o['dikirim_at'], true) ?></p><?php endif; ?>
                                </form>
                            <?php elseif ($o['status'] === 'barang_dibeli'): ?>
                                <p class="text-slate-500">Menunggu pelunasan pembeli (<?= rupiah($o['pelunasan']) ?>)</p>
                            <?php elseif ($o['status'] === 'menunggu_bayar'): ?>
                                <p class="text-slate-500">Menunggu pembayaran</p>
                            <?php elseif ($o['status'] === 'komplain'): ?>
                                <p class="text-orange-600">Komplain sedang ditinjau admin</p>
                            <?php else: ?>
                                <span class="text-slate-400">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="baris-kosong <?= $orders ? 'hidden' : '' ?>"><td colspan="6" class="text-center text-slate-500 py-10">Tidak ada pesanan.</td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php
$script_halaman = <<<'JS'
<script>
$(function () {
    if ($('#filter-aksi').val()) $('#filter-aksi').trigger('change');

    // Input resi via AJAX → status berubah tanpa reload
    // [Anggota 4] submit dicegat, lalu dikirim lewat AJAX ke api/resi.php
    $('.form-resi').on('submit', function (e) {
        e.preventDefault();
        var $f = $(this), id = $f.data('id');
        if (!confirm('Simpan nomor resi ' + $f.find('[name=resi]').val().toUpperCase() + '?')) return;
        $.ajax({
            url: BASE_URL + 'api/resi.php', type: 'POST', dataType: 'json',
            data: { order_id: id, kurir: $f.find('[name=kurir]').val(), resi: $f.find('[name=resi]').val() },
            success: function (res) {
                if (res.status !== 200) { toast(res.message, 'error'); return; }
                toast(res.message);
                var $tr = $('#order-' + id);
                // badge status di baris itu langsung diganti, tanpa reload halaman
                $tr.find('.sel-status').html(res.data.badge);
                $tr.attr('data-status', 'dikirim').data('status', 'dikirim').attr('data-aksi', '').data('aksi', '');
                $f.find('button').text('Koreksi');
                $tr.addClass('bg-teal-50'); setTimeout(function () { $tr.removeClass('bg-teal-50'); }, 1500);
            },
            error: function () { toast('Gagal terhubung ke server.', 'error'); }
        });
    });
});
</script>
JS;
include __DIR__ . '/../includes/footer.php';
