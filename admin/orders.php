<?php
// BAGIAN: Anggota 4
// FUNGSI: admin melihat semua order dan rekap aliran uang
// ALUR: ambil semua order → jumlahkan dana masuk, refund, cair, ditahan → tampilkan tabel
// PENJELASAN:
// Halaman ini memperlihatkan semua order beserta perjalanan uangnya: berapa yang masuk, direfund, cair ke jastiper, jadi biaya layanan, dan masih ditahan.
// Gunanya untuk pemeriksaan. Uang masuk harus sama dengan jumlah semua yang keluar ditambah yang masih ditahan, jadi tidak ada uang yang hilang.
// Admin hanya melihat di sini. Tindakannya dilakukan di halaman verifikasi masing-masing.
require_once __DIR__ . '/../config/koneksi.php';
cek_login($conn, ['admin']);

// tabel users di-JOIN dua kali: u = pembeli, j = jastiper
$orders = db_all($conn, "SELECT o.*, u.nama AS pembeli, j.nama AS jastiper, t.judul
    FROM orders o JOIN users u ON u.id = o.pembeli_id JOIN users j ON j.id = o.jastiper_id JOIN trips t ON t.id = o.trip_id
    ORDER BY o.created_at DESC");
$jastiper = db_all($conn, "SELECT id, nama FROM users WHERE role = 'jastiper' ORDER BY nama");
$sum = ['dibayar' => 0, 'refund' => 0, 'cair' => 0, 'biaya' => 0, 'ditahan' => 0];
foreach ($orders as &$o) {
    // uang masuk - refund - kompensasi - tahap 1 - tahap 2 - biaya = yang masih dipegang platform
    $o['ditahan'] = $o['dibayar'] - $o['refund'] - $o['kompensasi'] - $o['tahap1'] - $o['tahap2'] - $o['biaya_layanan'];
    $sum['dibayar'] += $o['dibayar'];
    $sum['refund'] += $o['refund'];
    $sum['cair'] += $o['tahap1'] + $o['tahap2'] + $o['kompensasi'];
    $sum['biaya'] += $o['biaya_layanan'];
    $sum['ditahan'] += $o['ditahan'];
}
unset($o);

$judul = 'Semua Order';
$layout = 'dashboard';
$aktif = 'orders';
include __DIR__ . '/../includes/header.php';
?>
<h1 class="text-2xl font-bold">Semua Order & Alur Dana</h1>
<p class="text-sm text-slate-500">Data transaksi tidak pernah dihapus — hanya berubah status, sehingga alur uang bisa diaudit.</p>

<div class="mt-6 grid grid-cols-2 lg:grid-cols-5 gap-4">
    <?php foreach ([['Dana masuk', $sum['dibayar'], ''], ['Refund ke pembeli', $sum['refund'], 'text-sky-600'], ['Cair ke jastiper', $sum['cair'], 'text-teal-600'], ['Pendapatan platform', $sum['biaya'], 'text-brand-600'], ['Masih ditahan', $sum['ditahan'], 'text-amber-600']] as [$l, $v, $c]): ?>
        <div class="stat"><p class="text-xs text-slate-500"><?= $l ?></p><p class="text-lg font-bold mt-1 <?= $c ?>"><?= rupiah($v) ?></p></div>
    <?php endforeach; ?>
</div>

<div class="mt-6 card overflow-hidden">
    <div class="p-4 flex flex-col lg:flex-row gap-2 border-b border-slate-100">
        <input class="input lg:w-72" placeholder="Cari kode / pembeli / trip..." data-cari="#tabel-order">
        <select class="input lg:w-52" data-saring="#tabel-order" data-kolom="status">
            <option value="">Semua status</option>
            <?php foreach (['menunggu_bayar', 'dana_ditahan', 'barang_dibeli', 'siap_kirim', 'dikirim', 'selesai', 'komplain', 'dibatalkan'] as $s): ?><option value="<?= $s ?>"><?= info_status($s)[0] ?></option><?php endforeach; ?>
        </select>
        <select class="input lg:w-52" data-saring="#tabel-order" data-kolom="jastiper">
            <option value="">Semua jastiper</option>
            <?php foreach ($jastiper as $j): ?><option value="<?= $j['id'] ?>"><?= e($j['nama']) ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="scroll-x">
        <table class="tabel" id="tabel-order">
            <thead><tr><th>Order</th><th>Pembeli → Jastiper</th><th>Total</th><th>Dibayar</th><th>Refund</th><th>Cair</th><th>Ditahan</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($orders as $o): ?>
                    <tr data-baris data-status="<?= $o['status'] ?>" data-jastiper="<?= $o['jastiper_id'] ?>">
                        <td><a href="<?= url('lacak.php?kode=' . urlencode($o['kode'])) ?>" target="_blank" class="font-mono text-xs font-bold hover:text-brand-600"><?= e($o['kode']) ?></a><p class="text-xs text-slate-500"><?= e($o['judul']) ?></p><p class="text-[11px] text-slate-400"><?= tgl($o['created_at'], true) ?></p></td>
                        <td class="text-sm"><?= e($o['pembeli']) ?> <span class="text-slate-400">→</span> <?= e($o['jastiper']) ?><p class="text-xs text-slate-500"><?= $o['pilihan_bayar'] === 'dp' ? 'DP' : 'Lunas' ?><?= $o['is_temuan'] ? ' · Live Jastip' : '' ?></p></td>
                        <td class="whitespace-nowrap"><?= rupiah($o['total']) ?></td>
                        <td class="whitespace-nowrap"><?= rupiah($o['dibayar']) ?></td>
                        <td class="whitespace-nowrap text-sky-600"><?= $o['refund'] > 0 ? rupiah($o['refund']) : '-' ?></td>
                        <td class="whitespace-nowrap text-teal-600 text-xs"><?= $o['tahap1'] > 0 ? 'T1 ' . rupiah($o['tahap1']) : '' ?><?= $o['tahap2'] > 0 ? '<br>T2 ' . rupiah($o['tahap2']) : '' ?><?= $o['kompensasi'] > 0 ? '<br>Komp ' . rupiah($o['kompensasi']) : '' ?><?= $o['tahap1'] + $o['tahap2'] + $o['kompensasi'] == 0 ? '-' : '' ?></td>
                        <td class="whitespace-nowrap font-semibold text-amber-600"><?= $o['ditahan'] > 0 ? rupiah($o['ditahan']) : '-' ?></td>
                        <td><?= badge($o['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="baris-kosong <?= $orders ? 'hidden' : '' ?>"><td colspan="8" class="text-center text-slate-500 py-10">Tidak ada order.</td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
