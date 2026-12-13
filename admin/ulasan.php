<?php
// BAGIAN: Anggota 1
// FUNGSI: admin memoderasi ulasan
// ALUR: daftar ulasan → hapus yang melanggar lewat proses/ulasan.php
// PENJELASAN:
// Halaman ini untuk menjaga isi ulasan. Admin melihat semua ulasan dan bisa menghapus yang melanggar, misalnya berisi kata kasar atau iklan.
// Admin tidak bisa mengubah isi atau menambah ulasan, jadi penilaian pembeli tetap apa adanya.
// Setelah dihapus, rata-rata rating jastiper langsung ikut berubah karena selalu dihitung ulang dari database.
require_once __DIR__ . '/../config/koneksi.php';
cek_login($conn, ['admin']);

// JOIN untuk menampilkan nama pembeli, nama jastiper, dan kode order
$ulasan = db_all($conn, "SELECT ul.*, p.nama AS pembeli, j.nama AS jastiper, o.kode FROM ulasan ul
    JOIN users p ON p.id = ul.pembeli_id JOIN users j ON j.id = ul.jastiper_id JOIN orders o ON o.id = ul.order_id
    ORDER BY ul.created_at DESC");

$judul = 'Ulasan';
$layout = 'dashboard';
$aktif = 'ulasan';
include __DIR__ . '/../includes/header.php';
?>
<h1 class="text-2xl font-bold">Moderasi Ulasan</h1>
<p class="text-sm text-slate-500">Hapus ulasan yang melanggar aturan (SARA, spam, data pribadi).</p>

<div class="mt-6 card overflow-hidden">
    <div class="p-4 flex gap-2 border-b border-slate-100">
        <input class="input sm:w-72" placeholder="Cari..." data-cari="#tabel-ulasan">
        <select class="input sm:w-40" data-saring="#tabel-ulasan" data-kolom="rating">
            <option value="">Semua rating</option><?php for ($i = 5; $i >= 1; $i--): ?><option value="<?= $i ?>"><?= $i ?> bintang</option><?php endfor; ?>
        </select>
    </div>
    <div class="scroll-x">
        <table class="tabel" id="tabel-ulasan">
            <thead><tr><th>Ulasan</th><th>Pembeli → Jastiper</th><th>Rating</th><th class="text-right">Aksi</th></tr></thead>
            <tbody>
                <?php foreach ($ulasan as $u): ?>
                    <tr data-baris data-rating="<?= $u['rating'] ?>">
                        <td class="max-w-md"><p class="text-sm"><?= e($u['komentar'] ?: '(tanpa komentar)') ?></p><p class="text-xs text-slate-400"><?= e($u['kode']) ?> · <?= tgl($u['created_at']) ?></p></td>
                        <td class="text-sm"><?= e($u['pembeli']) ?> → <?= e($u['jastiper']) ?></td>
                        <td class="whitespace-nowrap"><?= bintang($u['rating']) ?></td>
                        <td>
                            <?php // data-confirm: app.js menampilkan konfirmasi sebelum ulasan dihapus ?>
                            <form method="POST" action="<?= url('proses/ulasan.php') ?>" data-confirm="Hapus ulasan ini karena melanggar aturan?" class="flex justify-end">
                                <input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $u['id'] ?>">
                                <button class="btn-outline btn-sm text-rose-600"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i> Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="baris-kosong <?= $ulasan ? 'hidden' : '' ?>"><td colspan="4" class="text-center text-slate-500 py-10">Belum ada ulasan.</td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
