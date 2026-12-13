<?php
// BAGIAN: Anggota 4
// FUNGSI: pembeli / jastiper melaporkan lawan transaksinya
// ALUR: pilih pihak yang dilaporkan → isi kronologi → proses/laporan.php
// PENJELASAN:
// Halaman ini untuk melaporkan orang yang bermasalah, misalnya jastiper yang tidak membalas atau pembeli yang kasar.
// Pembeli bisa melaporkan jastiper, dan jastiper bisa melaporkan pembeli. Pilihannya orang yang pernah bertransaksi,
// atau jastiper yang profilnya sedang dibuka pembeli.
// Laporan ini berbeda dengan komplain. Laporan tentang perilaku orang, komplain tentang barang di satu order dan menahan uangnya.
require_once 'config/koneksi.php';
$user = cek_login($conn, ['pembeli', 'jastiper']);

// Daftar pihak yang bisa dilaporkan: lawan transaksi
// pilihan yang bisa dilaporkan hanya orang yang pernah bertransaksi dengan user ini
if ($user['role'] === 'pembeli') {
    $pihak = db_all($conn, "SELECT DISTINCT u.id, u.nama FROM orders o JOIN users u ON u.id = o.jastiper_id WHERE o.pembeli_id = ?", 'i', [$user['id']]);
    $extra = (int) ($_GET['terlapor'] ?? 0);
    if ($extra && !in_array($extra, array_column($pihak, 'id'))) {
        $x = db_one($conn, "SELECT id, nama FROM users WHERE id = ? AND role = 'jastiper'", 'i', [$extra]);
        if ($x) $pihak[] = $x;
    }
} else {
    $pihak = db_all($conn, "SELECT DISTINCT u.id, u.nama FROM orders o JOIN users u ON u.id = o.pembeli_id WHERE o.jastiper_id = ?", 'i', [$user['id']]);
}
// nama kolom dipilih dari dua pilihan tetap, bukan dari ketikan user, jadi tetap aman
$orders = db_all($conn, "SELECT id, kode FROM orders WHERE " . ($user['role'] === 'pembeli' ? 'pembeli_id' : 'jastiper_id') . " = ? ORDER BY id DESC", 'i', [$user['id']]);
$laporan = db_all($conn, "SELECT l.*, u.nama AS terlapor, o.kode FROM laporan l JOIN users u ON u.id = l.terlapor_id LEFT JOIN orders o ON o.id = l.order_id
    WHERE l.pelapor_id = ? ORDER BY l.created_at DESC", 'i', [$user['id']]);

$judul = 'Laporan Saya';
$layout = $user['role'] === 'jastiper' ? 'dashboard' : 'publik';
include 'includes/header.php';
?>
<section class="<?= $layout === 'publik' ? 'max-w-5xl mx-auto px-4 py-10' : '' ?>">
    <h1 class="text-2xl font-bold">Laporan Saya</h1>
    <p class="text-slate-500 text-sm">Laporkan <?= $user['role'] === 'pembeli' ? 'jastiper' : 'pembeli' ?> yang melanggar aturan. Admin akan memvalidasi setiap laporan.</p>

    <div class="mt-6 grid lg:grid-cols-[360px_1fr] gap-6 items-start">
        <form method="POST" action="<?= url('proses/laporan.php') ?>" class="card p-5 space-y-3">
            <input type="hidden" name="aksi" value="buat">
            <h2 class="font-bold">Buat laporan baru</h2>
            <div>
                <label class="label">Pihak yang dilaporkan</label>
                <select name="terlapor_id" class="input" required>
                    <option value="">Pilih</option>
                    <?php foreach ($pihak as $p): ?><option value="<?= $p['id'] ?>" <?= (int) ($_GET['terlapor'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['nama']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="label">Terkait order <span class="font-normal text-slate-400">(opsional)</span></label>
                <select name="order_id" class="input">
                    <option value="">-</option>
                    <?php foreach ($orders as $o): ?><option value="<?= $o['id'] ?>" <?= (int) ($_GET['order'] ?? 0) === (int) $o['id'] ? 'selected' : '' ?>><?= e($o['kode']) ?></option><?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="label">Judul</label>
                <input name="judul" class="input" placeholder="Mis. tidak ada kabar setelah bayar" required>
            </div>
            <div>
                <label class="label">Kronologi</label>
                <textarea name="isi" class="input" rows="4" required></textarea>
            </div>
            <button class="btn-primary w-full" onclick="return confirm('Kirim laporan ini ke admin?')">Kirim laporan</button>
        </form>

        <div class="card overflow-hidden">
            <div class="scroll-x">
                <table class="tabel">
                    <thead><tr><th>Laporan</th><th>Terlapor</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($laporan as $l): ?>
                            <tr>
                                <td>
                                    <p class="font-semibold"><?= e($l['judul']) ?> <?php if ($l['jenis'] === 'komplain'): ?><span class="text-[10px] font-bold text-orange-600">KOMPLAIN</span><?php endif; ?></p>
                                    <p class="text-xs text-slate-500"><?= tgl($l['created_at'], true) ?> <?= $l['kode'] ? '· ' . e($l['kode']) : '' ?></p>
                                    <p class="text-xs text-slate-600 mt-1"><?= e($l['isi']) ?></p>
                                    <?php if ($l['catatan_admin']): ?><p class="text-xs mt-1 text-brand-700">Admin: <?= e($l['catatan_admin']) ?></p><?php endif; ?>
                                </td>
                                <td><?= e($l['terlapor']) ?></td>
                                <td><?= badge($l['status']) ?></td>
                                <td>
                                    <?php // laporan hanya bisa ditarik selama belum diputuskan admin ?>
                                    <?php if ($l['status'] === 'menunggu' && $l['jenis'] === 'laporan'): ?>
                                        <form method="POST" action="<?= url('proses/laporan.php') ?>" data-confirm="Tarik laporan ini?">
                                            <input type="hidden" name="aksi" value="tarik"><input type="hidden" name="id" value="<?= $l['id'] ?>">
                                            <button class="btn-outline btn-sm">Tarik</button>
                                        </form>
                                    <?php else: ?><span class="text-xs text-slate-400">-</span><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$laporan): ?><tr><td colspan="4" class="text-center text-slate-500 py-10">Belum ada laporan.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</section>
<?php include 'includes/footer.php'; ?>
