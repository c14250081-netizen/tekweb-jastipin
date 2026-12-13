<?php
// BAGIAN: Anggota 1
// FUNGSI: daftar trip milik jastiper yang login
// ALUR: ambil trip → tampilkan tabel → tombol Kelola, Edit, Hapus, atau Batalkan
// PENJELASAN:
// Halaman ini daftar semua trip milik jastiper yang login, lengkap dengan status, sisa kuota, jumlah barang, dan jumlah order.
// Dari sini jastiper bisa membuat trip baru, mengelola, mengubah, menghapus, atau membatalkan trip.
// Tombolnya mengikuti keadaan: trip tanpa order bisa dihapus, trip yang sudah punya order hanya bisa dibatalkan.
require_once __DIR__ . '/../config/koneksi.php';
$user = cek_login($conn, ['jastiper']);

// READ: hanya trip milik jastiper yang login (filter jastiper_id dari session)
// 3 subquery COUNT: jumlah order aktif, semua order (termasuk batal), dan jumlah barang per trip
// jastiper_id diambil dari session, jadi jastiper A tidak bisa melihat trip jastiper B
$trips = db_all($conn, "SELECT t.*,
        (SELECT COUNT(*) FROM orders o WHERE o.trip_id = t.id AND o.status <> 'dibatalkan') AS jml_order,
        (SELECT COUNT(*) FROM orders o WHERE o.trip_id = t.id) AS semua_order,
        (SELECT COUNT(*) FROM barang b WHERE b.trip_id = t.id) AS jml_barang
    FROM trips t WHERE t.jastiper_id = ? ORDER BY t.created_at DESC", 'i', [$_SESSION['user_id']]);

$judul = 'Trip Saya';
$layout = 'dashboard';
$aktif = 'trip';
include __DIR__ . '/../includes/header.php';
?>
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-2xl font-bold">Trip Saya</h1>
        <p class="text-sm text-slate-500">Kelola open PO, katalog barang, ongkir, dan status trip.</p>
    </div>
    <?php if ($user['status'] === 'aktif'): ?>
        <a href="<?= url('jastiper/trip_form.php') ?>" class="btn-primary"><i data-lucide="plus" class="w-4 h-4"></i> Buat trip baru</a>
    <?php endif; ?>
</div>

<div class="mt-6 card overflow-hidden">
    <div class="p-4 flex flex-col sm:flex-row gap-2 border-b border-slate-100">
        <?php // data-cari dan data-saring dibaca oleh app.js: tabel disaring di browser tanpa ke server ?>
        <input class="input sm:w-72" placeholder="Cari judul / tujuan..." data-cari="#tabel-trip">
        <select class="input sm:w-48" data-saring="#tabel-trip" data-kolom="status">
            <option value="">Semua status</option>
            <?php foreach (['open', 'closed', 'berangkat', 'selesai', 'dibatalkan'] as $s): ?><option value="<?= $s ?>"><?= info_status($s)[0] ?></option><?php endforeach; ?>
        </select>
    </div>
    <div class="scroll-x">
        <table class="tabel" id="tabel-trip">
            <thead><tr><th>Trip</th><th>Periode PO</th><th>Kuota</th><th>Order</th><th>Status</th><th class="text-right">Aksi</th></tr></thead>
            <tbody>
                <?php // satu baris tabel per trip ?>
                <?php foreach ($trips as $t): $sisa = sisa_kuota($conn, $t['id']); ?>
                    <tr data-baris data-status="<?= $t['status'] ?>">
                        <td>
                            <a href="<?= url('jastiper/trip_kelola.php?id=' . $t['id']) ?>" class="font-bold hover:text-brand-600"><?= e($t['judul']) ?></a>
                            <p class="text-xs text-slate-500"><?= e($t['tujuan']) ?> · berangkat <?= tgl($t['tgl_berangkat']) ?> · <?= $t['jml_barang'] ?> barang</p>
                        </td>
                        <td class="text-xs whitespace-nowrap"><?= tgl($t['tgl_buka']) ?> – <?= tgl($t['tgl_tutup']) ?></td>
                        <td class="whitespace-nowrap"><?= $t['kuota'] - $sisa ?>/<?= $t['kuota'] ?></td>
                        <td><?= $t['jml_order'] ?></td>
                        <td><?= badge($t['status']) ?></td>
                        <td>
                            <div class="flex justify-end gap-1">
                                <a href="<?= url('jastiper/trip_kelola.php?id=' . $t['id']) ?>" class="btn-primary btn-sm">Kelola</a>
                                <?php if (!in_array($t['status'], ['selesai', 'dibatalkan'])): ?>
                                    <a href="<?= url('jastiper/trip_form.php?id=' . $t['id']) ?>" class="btn-outline btn-sm" title="Edit"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></a>
                                <?php endif; ?>
                                <?php // belum pernah ada order: boleh dihapus permanen. Sudah ada order: hanya bisa dibatalkan (di bawah) ?>
                                <?php if ((int) $t['semua_order'] === 0): ?>
                                    <form method="POST" action="<?= url('proses/trip.php') ?>" data-confirm="Hapus trip &quot;<?= e($t['judul']) ?>&quot; beserta barang & zonanya? Tindakan ini permanen.">
                                        <input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $t['id'] ?>">
                                        <button class="btn-outline btn-sm text-rose-600" title="Hapus"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
                                    </form>
                                <?php elseif (in_array($t['status'], ['open', 'closed'])): ?>
                                    <form method="POST" action="<?= url('proses/trip.php') ?>" data-confirm="Batalkan trip ini? Semua order yang belum diproses akan dibatalkan dan dana dikembalikan penuh ke pembeli.">
                                        <input type="hidden" name="aksi" value="batal"><input type="hidden" name="id" value="<?= $t['id'] ?>">
                                        <button class="btn-outline btn-sm text-rose-600" title="Batalkan"><i data-lucide="ban" class="w-3.5 h-3.5"></i></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="baris-kosong <?= $trips ? 'hidden' : '' ?>"><td colspan="6" class="text-center text-slate-500 py-10">Belum ada trip.</td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
