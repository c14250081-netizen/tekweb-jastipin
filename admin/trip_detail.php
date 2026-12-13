<?php
// BAGIAN: Anggota 1
// FUNGSI: admin melihat isi satu trip: barang, ongkir, dan ordernya
// ALUR: id trip dari URL → ambil data → tampilkan (hanya baca, tidak mengubah data)
// PENJELASAN:
// Halaman ini memperlihatkan isi satu trip untuk admin: data jastiper, daftar barang, ongkir, dan semua order di dalamnya.
// Dipakai saat admin perlu memeriksa lebih dalam, misalnya ketika ada laporan tentang trip itu.
// Admin hanya bisa melihat, tidak bisa mengubah trip, karena yang bertanggung jawab atas trip adalah jastipernya.
require_once __DIR__ . '/../config/koneksi.php';
cek_login($conn, ['admin']);

$id = (int) ($_GET['id'] ?? 0);
// JOIN users: data trip sekaligus data jastipernya dalam satu query
$t = db_one($conn, "SELECT t.*, u.nama AS jastiper, u.email, u.no_hp, u.status AS status_jastiper FROM trips t JOIN users u ON u.id = t.jastiper_id WHERE t.id = ?", 'i', [$id]);
if (!$t) {
    set_flash('error', 'Trip tidak ditemukan.');
    redirect('admin/trips.php');
}
// dipesan = jumlah pcs yang dipesan dari order yang tidak batal
$barang = db_all($conn, "SELECT b.*,
        (SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.barang_id = b.id AND o.status <> 'dibatalkan') AS dipesan
    FROM barang b WHERE b.trip_id = ? ORDER BY b.is_temuan, b.id", 'i', [$id]);
$zona   = db_all($conn, "SELECT * FROM zona_ongkir WHERE trip_id = ? ORDER BY tarif", 'i', [$id]);
$orders = db_all($conn, "SELECT o.*, u.nama AS pembeli FROM orders o JOIN users u ON u.id = o.pembeli_id WHERE o.trip_id = ? ORDER BY o.created_at DESC", 'i', [$id]);
$stat   = statistik_jastiper($conn, $t['jastiper_id']);
$terpakai = kuota_terpakai($conn, $id);
// array_filter: buang order yang dibatalkan
$aktif_order = array_filter($orders, fn($o) => $o['status'] !== 'dibatalkan');

$judul = 'Trip ' . $t['judul'];
$layout = 'dashboard';
$aktif = 'trips';
include __DIR__ . '/../includes/header.php';
?>
<a href="<?= url('admin/trips.php') ?>" class="text-sm text-slate-500 hover:text-slate-900 inline-flex items-center gap-1"><i data-lucide="arrow-left" class="w-4 h-4"></i> Semua trip</a>

<div class="mt-3 card overflow-hidden">
    <?= cover_trip($t, 'h-40') ?>
    <div class="p-6 flex flex-col lg:flex-row lg:items-start justify-between gap-6">
        <div>
            <div class="flex items-center gap-2"><?= badge($t['status']) ?></div>
            <h1 class="mt-2 text-2xl font-bold"><?= e($t['judul']) ?></h1>
            <p class="text-sm text-slate-500"><?= e($t['tujuan']) ?> · PO <?= tgl($t['tgl_buka']) ?> – <?= tgl($t['tgl_tutup']) ?> · berangkat <?= tgl($t['tgl_berangkat']) ?></p>
            <?php if ($t['deskripsi']): ?><p class="mt-3 text-sm text-slate-600 max-w-2xl"><?= nl2br(e($t['deskripsi'])) ?></p><?php endif; ?>
        </div>
        <div class="rounded-md border border-slate-200 p-4 text-sm min-w-[240px]">
            <p class="eyebrow">Jastiper</p>
            <p class="mt-1 font-semibold flex items-center gap-2"><?= e($t['jastiper']) ?> <?= badge_level($stat['level']) ?></p>
            <p class="text-xs text-slate-500"><?= e($t['email']) ?> · <?= e($t['no_hp']) ?></p>
            <p class="mt-2 text-xs text-slate-600">★ <?= $stat['rating'] ?: '-' ?> · <?= $stat['trip_selesai'] ?> trip selesai · <?= $stat['laporan_valid'] ?> laporan valid</p>
            <div class="mt-3 flex gap-2">
                <a href="<?= url('jastiper.php?id=' . $t['jastiper_id']) ?>" class="btn-outline btn-sm">Profil</a>
                <a href="<?= url('trip.php?id=' . $id) ?>" target="_blank" class="btn-outline btn-sm">Halaman publik</a>
            </div>
        </div>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 border-t border-slate-200 divide-x divide-slate-200 text-center">
        <div class="p-4"><p class="text-xl font-semibold"><?= $terpakai ?>/<?= $t['kuota'] ?></p><p class="text-xs text-slate-500">Kuota terpakai</p></div>
        <div class="p-4"><p class="text-xl font-semibold"><?= count($barang) ?></p><p class="text-xs text-slate-500">Barang</p></div>
        <div class="p-4"><p class="text-xl font-semibold"><?= count($aktif_order) ?></p><p class="text-xs text-slate-500">Order aktif</p></div>
        <div class="p-4"><p class="text-xl font-semibold"><?= rupiah(array_sum(array_column($aktif_order, 'subtotal'))) ?></p><p class="text-xs text-slate-500">Nilai pesanan</p></div>
    </div>
</div>

<div class="mt-6 grid xl:grid-cols-[1fr_300px] gap-6 items-start">
    <!-- Katalog barang -->
    <div class="card overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-200"><h2 class="font-semibold">Katalog barang</h2></div>
        <div class="scroll-x">
            <table class="tabel">
                <thead><tr><th>Barang</th><th>Harga fix</th><th>Skema</th><th>Dipesan</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($barang as $b): ?>
                        <tr>
                            <td>
                                <div class="flex items-center gap-3">
                                    <div class="w-12 h-12 rounded overflow-hidden shrink-0"><?= gambar_barang($b, 'h-12') ?></div>
                                    <div><p class="font-medium"><?= e($b['nama']) ?></p><?php if ($b['is_temuan']): ?><p class="text-[11px] text-sky-600 font-semibold">LIVE JASTIP · stok <?= (int) $b['stok'] ?></p><?php endif; ?></div>
                                </div>
                            </td>
                            <td class="whitespace-nowrap"><?= rupiah($b['harga']) ?></td>
                            <td><?= $b['skema'] === 'dp' ? 'DP 50%' : 'Lunas' ?></td>
                            <td><?= $b['dipesan'] ?> / maks <?= $b['batas_per_pembeli'] ?></td>
                            <td><?= $b['aktif'] ? badge('aktif') : '<span class="text-xs text-slate-500">Nonaktif</span>' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$barang): ?><tr><td colspan="5" class="text-center text-slate-500 py-8">Belum ada barang.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <!-- Zona ongkir -->
    <div class="card p-5">
        <h2 class="font-semibold">Ongkir flat per zona</h2>
        <ul class="mt-3 space-y-2 text-sm">
            <?php foreach ($zona as $z): ?>
                <li class="flex justify-between"><span class="text-slate-600"><?= e($z['nama_zona']) ?></span><span class="font-medium"><?= $z['tarif'] > 0 ? rupiah($z['tarif']) : 'Gratis' ?></span></li>
            <?php endforeach; ?>
        </ul>
    </div>
</div>

<!-- Order di trip ini -->
<div class="mt-6 card overflow-hidden">
    <div class="p-4 flex flex-col sm:flex-row gap-2 sm:items-center justify-between border-b border-slate-200">
        <h2 class="font-semibold">Order di trip ini (<?= count($orders) ?>)</h2>
        <select class="input sm:w-52" data-saring="#tabel-order" data-kolom="status">
            <option value="">Semua status</option>
            <?php foreach (['menunggu_bayar', 'dana_ditahan', 'barang_dibeli', 'siap_kirim', 'dikirim', 'selesai', 'komplain', 'dibatalkan'] as $s): ?><option value="<?= $s ?>"><?= info_status($s)[0] ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="scroll-x">
        <table class="tabel" id="tabel-order">
            <thead><tr><th>Kode</th><th>Pembeli</th><th>Total</th><th>Dibayar</th><th>Bayar</th><th>Status</th></tr></thead>
            <tbody>
                <?php foreach ($orders as $o): ?>
                    <tr data-baris data-status="<?= $o['status'] ?>">
                        <td><a href="<?= url('lacak.php?kode=' . urlencode($o['kode'])) ?>" target="_blank" class="font-mono text-xs font-semibold hover:underline"><?= e($o['kode']) ?></a><p class="text-[11px] text-slate-500"><?= tgl($o['created_at'], true) ?></p></td>
                        <td><?= e($o['pembeli']) ?></td>
                        <td class="whitespace-nowrap"><?= rupiah($o['total']) ?></td>
                        <td class="whitespace-nowrap"><?= rupiah($o['dibayar']) ?></td>
                        <td class="text-xs"><?= $o['pilihan_bayar'] === 'dp' ? 'DP' : 'Lunas' ?><?= $o['is_temuan'] ? ' · Live Jastip' : '' ?></td>
                        <td><?= badge($o['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="baris-kosong <?= $orders ? 'hidden' : '' ?>"><td colspan="6" class="text-center text-slate-500 py-8">Belum ada order.</td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
