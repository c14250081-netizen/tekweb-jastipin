<?php
// BAGIAN: Anggota 4
// FUNGSI: laporan pendapatan jastiper per trip
// ALUR: satu query GROUP BY trip → hitung total → tampilkan tabel, bisa dicetak
// PENJELASAN:
// Halaman ini laporan pendapatan jastiper yang dikelompokkan per trip, jadi terlihat trip mana yang paling menguntungkan.
// Pendapatan = tahap 1 + tahap 2 + kompensasi. Biaya layanan 3% ditampilkan terpisah karena sudah dipotong platform.
// Hitungannya selalu dari data order, jadi tidak perlu dicatat manual. Laporannya juga bisa dicetak.
require_once __DIR__ . '/../config/koneksi.php';
$user = cek_login($conn, ['jastiper']);

// Laporan pendapatan per trip
// SUM(CASE WHEN ...) = menghitung order selesai dan batal dalam satu query
// LEFT JOIN dipakai supaya trip yang belum punya order tetap muncul dengan angka 0. Dengan JOIN biasa, trip itu akan hilang dari daftar.
$rekap = db_all($conn, "SELECT t.id, t.judul, t.tujuan, t.status, t.tgl_berangkat,
        COUNT(o.id) AS jml_order,
        SUM(CASE WHEN o.status = 'selesai' THEN 1 ELSE 0 END) AS order_selesai,
        SUM(CASE WHEN o.status = 'dibatalkan' THEN 1 ELSE 0 END) AS order_batal,
        COALESCE(SUM(CASE WHEN o.status <> 'dibatalkan' THEN o.subtotal ELSE 0 END),0) AS nilai_pesanan,
        COALESCE(SUM(o.tahap1),0) AS tahap1, COALESCE(SUM(o.tahap2),0) AS tahap2,
        COALESCE(SUM(o.kompensasi),0) AS kompensasi, COALESCE(SUM(o.biaya_layanan),0) AS biaya
    FROM trips t LEFT JOIN orders o ON o.trip_id = t.id
    WHERE t.jastiper_id = ? GROUP BY t.id, t.judul, t.tujuan, t.status, t.tgl_berangkat ORDER BY t.tgl_berangkat DESC", 'i', [$user['id']]);

$total = ['pendapatan' => 0, 'biaya' => 0, 'order' => 0, 'nilai' => 0];
// pendapatan jastiper = tahap 1 + tahap 2 + kompensasi pembatalan
foreach ($rekap as &$r) {
    $r['pendapatan'] = $r['tahap1'] + $r['tahap2'] + $r['kompensasi'];
    $total['pendapatan'] += $r['pendapatan'];
    $total['biaya'] += $r['biaya'];
    $total['order'] += $r['jml_order'];
    $total['nilai'] += $r['nilai_pesanan'];
}
unset($r);
// pendapatan terbesar dipakai sebagai 100% untuk lebar grafik batang
$maks = max(1, ...array_map(fn($r) => $r['pendapatan'], $rekap ?: [['pendapatan' => 1]]));

$judul = 'Laporan Pendapatan';
$layout = 'dashboard';
$aktif = 'laporan';
include __DIR__ . '/../includes/header.php';
?>
<div class="flex flex-wrap justify-between items-end gap-3">
    <div>
        <h1 class="text-2xl font-bold">Laporan Pendapatan per Trip</h1>
        <p class="text-sm text-slate-500">Pendapatan = pencairan tahap 1 + tahap 2 + kompensasi DP hangus.</p>
    </div>
    <button onclick="window.print()" class="btn-outline btn-sm"><i data-lucide="printer" class="w-4 h-4"></i> Cetak</button>
</div>

<div class="mt-6 grid sm:grid-cols-2 xl:grid-cols-4 gap-4">
    <div class="stat"><p class="text-sm text-slate-500">Total pendapatan cair</p><p class="text-2xl font-bold text-teal-600 mt-1"><?= rupiah($total['pendapatan']) ?></p></div>
    <div class="stat"><p class="text-sm text-slate-500">Nilai seluruh pesanan</p><p class="text-2xl font-bold mt-1"><?= rupiah($total['nilai']) ?></p></div>
    <div class="stat"><p class="text-sm text-slate-500">Biaya layanan platform</p><p class="text-2xl font-bold mt-1"><?= rupiah($total['biaya']) ?></p></div>
    <div class="stat"><p class="text-sm text-slate-500">Jumlah order</p><p class="text-2xl font-bold mt-1"><?= $total['order'] ?></p></div>
</div>

<div class="mt-6 card overflow-hidden">
    <div class="p-4 border-b border-slate-100"><input class="input sm:w-72" placeholder="Cari trip..." data-cari="#tabel-rekap"></div>
    <div class="scroll-x">
        <table class="tabel" id="tabel-rekap">
            <thead><tr><th>Trip</th><th>Order</th><th>Nilai pesanan</th><th>Tahap 1</th><th>Tahap 2</th><th>Kompensasi</th><th>Biaya layanan</th><th class="min-w-[180px]">Pendapatan</th></tr></thead>
            <tbody>
                <?php foreach ($rekap as $r): ?>
                    <tr data-baris>
                        <td><p class="font-semibold"><?= e($r['judul']) ?></p><p class="text-xs text-slate-500"><?= e($r['tujuan']) ?> · <?= tgl($r['tgl_berangkat']) ?></p><div class="mt-1"><?= badge($r['status']) ?></div></td>
                        <td class="text-xs"><?= $r['jml_order'] ?> total<br><span class="text-teal-600"><?= $r['order_selesai'] ?> selesai</span><br><span class="text-rose-500"><?= $r['order_batal'] ?> batal</span></td>
                        <td><?= rupiah($r['nilai_pesanan']) ?></td>
                        <td><?= rupiah($r['tahap1']) ?></td>
                        <td><?= rupiah($r['tahap2']) ?></td>
                        <td><?= rupiah($r['kompensasi']) ?></td>
                        <td class="text-rose-500">-<?= rupiah($r['biaya']) ?></td>
                        <td>
                            <p class="font-bold"><?= rupiah($r['pendapatan']) ?></p>
                            <div class="mt-1 h-1.5 rounded-full bg-slate-100 overflow-hidden"><div class="h-full bg-brand-500" style="width: <?= round($r['pendapatan'] / $maks * 100) ?>%"></div></div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="baris-kosong <?= $rekap ? 'hidden' : '' ?>"><td colspan="8" class="text-center text-slate-500 py-10">Belum ada data.</td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
