<?php
// BAGIAN: Anggota 3
// FUNGSI: admin memverifikasi bukti transfer pembeli
// ALUR: daftar payments "menunggu" → admin klik Valid/Tolak → proses/admin.php (aksi bayar_verifikasi)
// PENJELASAN:
// Di halaman ini admin mencocokkan bukti transfer pembeli dengan uang yang benar-benar masuk ke rekening bersama.
// Tiap kartu menampilkan kode order, nominal, nama dan bank pengirim, nomor referensi, dan foto buktinya.
// Kalau cocok, admin menekan Valid dan dana tercatat ditahan platform. Kalau tidak, ditolak dan pembeli bisa mengirim bukti lagi.
// Barang Live Jastip tampil paling atas karena jastiper sedang di toko dan batas bayarnya hanya 2 jam.
require_once __DIR__ . '/../config/koneksi.php';
cek_login($conn, ['admin']);

// barang Live Jastip didahulukan karena batas bayarnya lebih pendek
$pending = db_all($conn, "SELECT p.*, o.kode, o.total, o.is_temuan, o.batas_bayar, o.pilihan_bayar, u.nama AS pembeli, t.judul
    FROM payments p JOIN orders o ON o.id = p.order_id JOIN users u ON u.id = o.pembeli_id JOIN trips t ON t.id = o.trip_id
    WHERE p.status = 'menunggu' ORDER BY o.is_temuan DESC, p.created_at ASC");
$riwayat = db_all($conn, "SELECT p.*, o.kode, u.nama AS pembeli FROM payments p JOIN orders o ON o.id = p.order_id JOIN users u ON u.id = o.pembeli_id
    WHERE p.status <> 'menunggu' ORDER BY p.created_at DESC LIMIT 100");

$judul = 'Verifikasi Pembayaran';
$layout = 'dashboard';
$aktif = 'pembayaran';
include __DIR__ . '/../includes/header.php';
?>
<h1 class="text-2xl font-bold">Verifikasi Pembayaran</h1>
<p class="text-sm text-slate-500">Cek mutasi rekening bersama <?= REK_PLATFORM_BANK ?> <?= REK_PLATFORM_NO ?>. Barang Live Jastip diprioritaskan.</p>

<div class="mt-6 grid md:grid-cols-2 xl:grid-cols-3 gap-4">
    <?php // satu kartu per pembayaran yang menunggu dicek ?>
    <?php foreach ($pending as $p): ?>
        <div class="card overflow-hidden <?= $p['is_temuan'] ? 'ring-2 ring-sky-300' : '' ?>">
            <div class="p-5">
                <div class="flex justify-between items-start">
                    <div>
                        <p class="font-mono font-bold text-sm"><?= e($p['kode']) ?></p>
                        <p class="text-xs text-slate-500"><?= e($p['pembeli']) ?> · <?= e($p['judul']) ?></p>
                    </div>
                    <span class="px-2 py-0.5 rounded text-[11px] font-bold <?= $p['jenis'] === 'pelunasan' ? 'bg-violet-100 text-violet-700' : ($p['jenis'] === 'dp' ? 'bg-brand-100 text-brand-700' : 'bg-amber-100 text-amber-700') ?>"><?= strtoupper($p['jenis']) ?></span>
                </div>
                <?php if ($p['is_temuan']): ?><p class="mt-2 text-[11px] font-bold text-sky-600">PRIORITAS — LIVE JASTIP</p><?php endif; ?>
                <p class="mt-3 text-2xl font-bold"><?= rupiah($p['nominal']) ?></p>
                <dl class="mt-2 text-xs grid grid-cols-[100px_1fr] gap-y-1 text-slate-600">
                    <dt class="text-slate-400">Pengirim</dt><dd><?= e($p['nama_pengirim']) ?> (<?= e($p['bank_pengirim']) ?>)</dd>
                    <dt class="text-slate-400">No. referensi</dt><dd class="font-mono"><?= e($p['no_referensi'] ?: '-') ?></dd>
                    <dt class="text-slate-400">Dikirim</dt><dd><?= tgl($p['created_at'], true) ?></dd>
                    <dt class="text-slate-400">Batas bayar</dt><dd><?= $p['batas_bayar'] ? tgl($p['batas_bayar'], true) : '-' ?></dd>
                </dl>
                <?php if ($p['bukti']): ?>
                    <a href="<?= e(foto_url($p['bukti'])) ?>" target="_blank"><img src="<?= e(foto_url($p['bukti'])) ?>" class="mt-3 h-32 w-full object-cover rounded-md ring-1 ring-slate-200"></a>
                <?php endif; ?>
            </div>
            <?php // yang dikirim: aksi, id pembayaran, hasil (valid atau ditolak), dan catatan admin. Prosesnya ada di proses/admin.php ?>
            <form method="POST" action="<?= url('proses/admin.php') ?>" class="form-verif p-4 bg-slate-50 border-t border-slate-100 space-y-2">
                <input type="hidden" name="aksi" value="bayar_verifikasi"><input type="hidden" name="id" value="<?= $p['id'] ?>"><input type="hidden" name="hasil" value="">
                <input class="input py-2 text-xs" name="catatan" placeholder="Catatan (opsional)">
                <div class="flex gap-2">
                    <button type="submit" data-hasil="valid" class="btn-success btn-sm flex-1"><i data-lucide="check" class="w-4 h-4"></i> Valid</button>
                    <button type="submit" data-hasil="ditolak" class="btn-outline btn-sm flex-1 text-rose-600"><i data-lucide="x" class="w-4 h-4"></i> Tolak</button>
                </div>
            </form>
        </div>
    <?php endforeach; ?>
    <?php if (!$pending): ?>
        <div class="card p-10 text-center text-slate-500 md:col-span-2 xl:col-span-3"><i data-lucide="check-circle-2" class="w-10 h-10 mx-auto text-teal-400"></i><p class="mt-2">Tidak ada pembayaran yang menunggu verifikasi.</p></div>
    <?php endif; ?>
</div>

<div class="mt-8 card overflow-hidden">
    <div class="p-4 flex justify-between items-center border-b border-slate-100">
        <h2 class="font-bold">Riwayat pembayaran</h2>
        <input class="input w-60" placeholder="Cari..." data-cari="#tabel-riwayat">
    </div>
    <div class="scroll-x">
        <table class="tabel" id="tabel-riwayat">
            <thead><tr><th>Tanggal</th><th>Order</th><th>Jenis</th><th>Nominal</th><th>Status</th><th>Catatan</th></tr></thead>
            <tbody>
                <?php foreach ($riwayat as $p): ?>
                    <tr data-baris><td class="text-xs"><?= tgl($p['created_at'], true) ?></td><td><span class="font-mono text-xs font-bold"><?= e($p['kode']) ?></span><p class="text-xs text-slate-500"><?= e($p['pembeli']) ?></p></td><td class="uppercase text-xs"><?= e($p['jenis']) ?></td><td class="font-semibold"><?= rupiah($p['nominal']) ?></td><td><?= badge($p['status']) ?></td><td class="text-xs text-slate-500"><?= e($p['catatan']) ?></td></tr>
                <?php endforeach; ?>
                <tr class="baris-kosong <?= $riwayat ? 'hidden' : '' ?>"><td colspan="6" class="text-center text-slate-500 py-8">Belum ada riwayat.</td></tr>
            </tbody>
        </table>
    </div>
</div>
<?php
$script_halaman = <<<'JS'
<script>
// dua tombol (Valid / Tolak) dalam satu form: nilai tombol yang diklik disalin ke input hidden "hasil"
$('.form-verif button[data-hasil]').on('click', function (e) {
    var hasil = $(this).data('hasil'), $f = $(this).closest('form');
    if (!confirm(hasil === 'valid' ? 'Pembayaran sudah masuk ke rekening bersama dan nominal sesuai?' : 'Tolak pembayaran ini?')) { e.preventDefault(); return; }
    $f.find('[name=hasil]').val(hasil);
});
</script>
JS;
include __DIR__ . '/../includes/footer.php';
