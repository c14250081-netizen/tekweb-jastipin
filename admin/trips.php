<?php
// BAGIAN: Anggota 1
// FUNGSI: admin melihat semua trip dari semua jastiper
// ALUR: ambil semua trip → rekap per negara dan status → filter pakai jQuery
// PENJELASAN:
// Di halaman ini admin memantau semua trip dari semua jastiper di satu tabel.
// Di atasnya ada ringkasan jumlah trip per status dan per negara. Kartu ringkasan itu bisa diklik untuk menyaring tabel di bawahnya.
// Penyaringannya dikerjakan jQuery di browser, jadi langsung tampil tanpa memuat ulang halaman.
require_once __DIR__ . '/../config/koneksi.php';
cek_login($conn, ['admin']);

// READ: semua trip dari semua jastiper
// Subquery = SELECT di dalam SELECT, dipakai untuk menghitung jumlah barang, jumlah order, dan nilai uang tiap trip.
$trips = db_all($conn, "SELECT t.*, u.nama AS jastiper, u.status AS status_jastiper,
        (SELECT COUNT(*) FROM barang b WHERE b.trip_id = t.id) AS jml_barang,
        (SELECT COUNT(*) FROM orders o WHERE o.trip_id = t.id AND o.status <> 'dibatalkan') AS jml_order,
        (SELECT COALESCE(SUM(o.subtotal),0) FROM orders o WHERE o.trip_id = t.id AND o.status <> 'dibatalkan') AS nilai,
        (SELECT COALESCE(SUM(o.biaya_layanan),0) FROM orders o WHERE o.trip_id = t.id) AS biaya
    FROM trips t JOIN users u ON u.id = t.jastiper_id
    ORDER BY FIELD(t.status,'open','berangkat','closed','selesai','dibatalkan'), t.tgl_berangkat DESC");
// tanda & = mengubah data aslinya di dalam array, di sini menambah kolom "terpakai"
foreach ($trips as &$t) {
    $t['terpakai'] = kuota_terpakai($conn, $t['id']);
}
unset($t);

// Rekap per negara tujuan
$per_negara = [];
foreach ($trips as $t) {
    // kelompokkan trip per negara sambil menghitung jumlah trip, trip aktif, dan order
    $n = &$per_negara[$t['tujuan']];
    $n['trip'] = ($n['trip'] ?? 0) + 1;
    $n['aktif'] = ($n['aktif'] ?? 0) + (in_array($t['status'], ['open', 'closed', 'berangkat']) ? 1 : 0);
    $n['order'] = ($n['order'] ?? 0) + $t['jml_order'];
    unset($n);
}
uasort($per_negara, fn($a, $b) => $b['trip'] <=> $a['trip']);

$jastiper = array_values(array_unique(array_column($trips, 'jastiper')));
sort($jastiper);
$status_list = ['open', 'closed', 'berangkat', 'selesai', 'dibatalkan'];
// menghitung jumlah trip tiap status, misal open = 5, selesai = 5
$jml_status = array_count_values(array_column($trips, 'status'));

$judul = 'Semua Trip';
$layout = 'dashboard';
$aktif = 'trips';
include __DIR__ . '/../includes/header.php';
?>
<h1 class="text-2xl font-bold">Semua Trip</h1>
<p class="text-sm text-slate-500">Semua open PO dari seluruh jastiper, termasuk yang sudah selesai atau dibatalkan.</p>

<!-- Ringkasan status -->
<div class="mt-6 grid grid-cols-2 md:grid-cols-5 gap-3">
    <?php foreach ($status_list as $s): ?>
        <button type="button" class="pilih-status stat text-left hover:border-slate-400 transition-colors" data-status="<?= $s ?>">
            <p class="eyebrow"><?= info_status($s)[0] ?></p>
            <p class="mt-2 text-2xl font-semibold"><?= $jml_status[$s] ?? 0 ?></p>
        </button>
    <?php endforeach; ?>
</div>

<!-- Rekap per negara -->
<div class="mt-6 card p-5">
    <h2 class="font-semibold">Trip per negara tujuan</h2>
    <div class="mt-4 flex flex-wrap gap-2">
        <?php foreach ($per_negara as $negara => $n): ?>
            <button type="button" class="pilih-negara px-3 py-2 rounded-md border border-slate-200 hover:border-slate-500 text-left transition-colors" data-negara="<?= e($negara) ?>">
                <span class="block text-sm font-semibold"><?= e($negara) ?></span>
                <span class="block text-xs text-slate-500"><?= $n['trip'] ?> trip · <?= $n['aktif'] ?> aktif · <?= $n['order'] ?> order</span>
            </button>
        <?php endforeach; ?>
    </div>
</div>

<!-- Tabel semua trip + filter jQuery -->
<div class="mt-6 card overflow-hidden">
    <div class="p-4 flex flex-col lg:flex-row gap-2 border-b border-slate-100">
        <input class="input lg:w-64" placeholder="Cari judul / jastiper..." data-cari="#tabel-trip">
        <select id="f-tujuan" class="input lg:w-48" data-saring="#tabel-trip" data-kolom="tujuan">
            <option value="">Semua negara</option>
            <?php foreach (array_keys($per_negara) as $negara): ?><option value="<?= e($negara) ?>"><?= e($negara) ?></option><?php endforeach; ?>
        </select>
        <select id="f-status" class="input lg:w-44" data-saring="#tabel-trip" data-kolom="status">
            <option value="">Semua status</option>
            <?php foreach ($status_list as $s): ?><option value="<?= $s ?>"><?= info_status($s)[0] ?></option><?php endforeach; ?>
        </select>
        <select class="input lg:w-48" data-saring="#tabel-trip" data-kolom="jastiper">
            <option value="">Semua jastiper</option>
            <?php foreach ($jastiper as $j): ?><option value="<?= e($j) ?>"><?= e($j) ?></option><?php endforeach; ?>
        </select>
        <button type="button" id="reset-filter" class="btn-ghost btn-sm lg:ml-auto">Reset filter</button>
    </div>
    <div class="scroll-x">
        <table class="tabel" id="tabel-trip">
            <thead><tr><th>Trip</th><th>Jastiper</th><th>Periode</th><th>Kuota</th><th>Order</th><th>Nilai pesanan</th><th>Status</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($trips as $t): $persen = $t['kuota'] ? min(100, round($t['terpakai'] / $t['kuota'] * 100)) : 0; ?>
                    <tr data-baris data-status="<?= $t['status'] ?>" data-tujuan="<?= e($t['tujuan']) ?>" data-jastiper="<?= e($t['jastiper']) ?>">
                        <td>
                            <div class="flex items-center gap-3">
                                <div class="w-14 h-10 rounded overflow-hidden shrink-0"><?= cover_trip($t, 'h-10') ?></div>
                                <div>
                                    <a href="<?= url('admin/trip_detail.php?id=' . $t['id']) ?>" class="font-semibold hover:underline underline-offset-2"><?= e($t['judul']) ?></a>
                                    <p class="text-xs text-slate-500"><?= e($t['tujuan']) ?> · <?= $t['jml_barang'] ?> barang</p>
                                </div>
                            </div>
                        </td>
                        <td>
                            <a href="<?= url('jastiper.php?id=' . $t['jastiper_id']) ?>" class="hover:underline underline-offset-2"><?= e($t['jastiper']) ?></a>
                            <?php if ($t['status_jastiper'] !== 'aktif'): ?><div class="mt-1"><?= badge($t['status_jastiper']) ?></div><?php endif; ?>
                        </td>
                        <td class="text-xs whitespace-nowrap">PO <?= tgl($t['tgl_buka']) ?> – <?= tgl($t['tgl_tutup']) ?><br><span class="text-slate-500">Berangkat <?= tgl($t['tgl_berangkat']) ?></span></td>
                        <td class="whitespace-nowrap">
                            <span class="text-sm"><?= $t['terpakai'] ?>/<?= $t['kuota'] ?></span>
                            <div class="mt-1 w-20 h-1 bg-slate-200"><div class="h-full bg-brand-500" style="width: <?= $persen ?>%"></div></div>
                        </td>
                        <td><?= $t['jml_order'] ?></td>
                        <td class="whitespace-nowrap"><?= rupiah($t['nilai']) ?><?php if ($t['biaya'] > 0): ?><p class="text-xs text-slate-500">Biaya layanan <?= rupiah($t['biaya']) ?></p><?php endif; ?></td>
                        <td><?= badge($t['status']) ?></td>
                        <td><a href="<?= url('admin/trip_detail.php?id=' . $t['id']) ?>" class="btn-outline btn-sm">Detail</a></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="baris-kosong <?= $trips ? 'hidden' : '' ?>"><td colspan="8" class="text-center text-slate-500 py-10">Tidak ada trip yang cocok.</td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php
$script_halaman = <<<'JS'
<script>
// Klik kartu status / negara → isi filter tabel (jQuery)
// memilih kartu = mengisi dropdown filter, lalu app.js yang menyaring tabelnya
$(function () {
    $('.pilih-status').on('click', function () { $('#f-status').val($(this).data('status')).trigger('change'); });
    $('.pilih-negara').on('click', function () { $('#f-tujuan').val($(this).data('negara')).trigger('change'); });
    $('#reset-filter').on('click', function () {
        $('[data-saring="#tabel-trip"]').val('');
        $('[data-cari="#tabel-trip"]').val('').trigger('input');
    });
});
</script>
JS;
include __DIR__ . '/../includes/footer.php';
