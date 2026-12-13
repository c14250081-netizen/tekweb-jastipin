<?php
// BAGIAN: Anggota 4
// FUNGSI: admin memutuskan laporan dan komplain
// ALUR: daftar laporan → admin pilih keputusan → proses/laporan.php (aksi putuskan)
// PENJELASAN:
// Di halaman ini admin menjadi penengah kalau pembeli dan jastiper berselisih.
// Untuk komplain, admin melihat kronologi, foto barang, nomor resi, dan jumlah dana yang sedang dibekukan, lalu memilih refund atau cairkan.
// Untuk laporan biasa, admin memilih valid atau tidak valid. Komplain yang belum diputuskan tampil paling atas karena ada uang yang tertahan.
require_once __DIR__ . '/../config/koneksi.php';
cek_login($conn, ['admin']);

// tabel users di-JOIN dua kali: p = pelapor, t = terlapor
// yang menunggu tampil paling atas, komplain didahulukan
$data = db_all($conn, "SELECT l.*, p.nama AS pelapor, p.role AS role_pelapor, t.nama AS terlapor, t.role AS role_terlapor, t.status AS status_terlapor, o.kode,
        o.dibayar, o.refund, o.kompensasi, o.tahap1, o.tahap2, o.foto_bukti, o.resi, o.kurir
    FROM laporan l JOIN users p ON p.id = l.pelapor_id JOIN users t ON t.id = l.terlapor_id LEFT JOIN orders o ON o.id = l.order_id
    ORDER BY FIELD(l.status,'menunggu') DESC, l.jenis = 'komplain' DESC, l.created_at DESC");

$judul = 'Laporan & Komplain';
$layout = 'dashboard';
$aktif = 'laporan';
include __DIR__ . '/../includes/header.php';
?>
<h1 class="text-2xl font-bold">Laporan & Komplain</h1>
<p class="text-sm text-slate-500">Validasi laporan antar pengguna dan putuskan komplain (refund ke pembeli atau cair ke jastiper).</p>

<div class="mt-6 flex flex-col sm:flex-row gap-2">
    <input class="input sm:w-72" placeholder="Cari..." id="cari-lap">
    <select class="input sm:w-48" id="filter-jenis"><option value="">Semua jenis</option><option value="komplain">Komplain</option><option value="laporan">Laporan</option></select>
    <select class="input sm:w-48" id="filter-st"><option value="">Semua status</option><option value="menunggu">Menunggu</option><option value="valid">Valid</option><option value="tidak_valid">Tidak valid</option><option value="ditarik">Ditarik</option></select>
</div>

<div class="mt-4 grid lg:grid-cols-2 gap-4" id="daftar-lap">
    <?php foreach ($data as $l): ?>
        <div class="kartu-lap card p-5 <?= $l['jenis'] === 'komplain' && $l['status'] === 'menunggu' ? 'ring-2 ring-orange-300' : '' ?>" data-jenis="<?= $l['jenis'] ?>" data-st="<?= $l['status'] ?>">
            <div class="flex justify-between items-start gap-2">
                <div>
                    <span class="text-[10px] font-bold uppercase <?= $l['jenis'] === 'komplain' ? 'text-orange-600' : 'text-slate-500' ?>"><?= $l['jenis'] ?></span>
                    <p class="font-bold"><?= e($l['judul']) ?></p>
                    <p class="text-xs text-slate-500"><?= e($l['pelapor']) ?> (<?= $l['role_pelapor'] ?>) → <?= e($l['terlapor']) ?> (<?= $l['role_terlapor'] ?>) <?= badge($l['status_terlapor']) ?></p>
                    <p class="text-[11px] text-slate-400"><?= tgl($l['created_at'], true) ?><?= $l['kode'] ? ' · ' . e($l['kode']) : '' ?></p>
                </div>
                <?= badge($l['status']) ?>
            </div>
            <p class="mt-3 text-sm text-slate-700 bg-slate-50 rounded-md p-3"><?= nl2br(e($l['isi'])) ?></p>
            <?php // $beku = dana order yang sedang dibekukan karena komplain ?>
            <?php if ($l['jenis'] === 'komplain' && $l['kode']):
                $beku = $l['dibayar'] - $l['refund'] - $l['kompensasi'] - $l['tahap1'] - $l['tahap2']; ?>
                <div class="mt-3 text-xs grid grid-cols-2 gap-2">
                    <div class="rounded-lg bg-orange-50 p-2">Dana dibekukan<br><b class="text-sm"><?= rupiah(max(0, $beku)) ?></b></div>
                    <div class="rounded-lg bg-slate-50 p-2">Resi<br><b><?= e(trim($l['kurir'] . ' ' . $l['resi']) ?: '-') ?></b></div>
                </div>
                <?php if ($l['foto_bukti']): ?><a href="<?= e(foto_url($l['foto_bukti'])) ?>" target="_blank" class="text-xs text-brand-600 mt-2 inline-block">Lihat foto bukti jastiper</a><?php endif; ?>
            <?php endif; ?>
            <?php if ($l['catatan_admin']): ?><p class="mt-3 text-xs text-brand-700">Keputusan: <?= e($l['catatan_admin']) ?></p><?php endif; ?>

            <?php if ($l['status'] === 'menunggu'): ?>
                <?php // isi tombolnya berbeda: komplain → refund / cair, laporan biasa → valid / tidak valid ?>
                <form method="POST" action="<?= url('proses/laporan.php') ?>" class="form-putus mt-4 pt-4 border-t border-slate-100 space-y-2">
                    <input type="hidden" name="aksi" value="putuskan"><input type="hidden" name="id" value="<?= $l['id'] ?>">
                    <textarea name="catatan_admin" class="input text-sm" rows="2" placeholder="Catatan keputusan admin" required></textarea>
                    <?php if ($l['jenis'] === 'komplain'): ?>
                        <input type="hidden" name="keputusan" value="">
                        <div class="flex gap-2">
                            <button data-v="refund" class="btn-pink btn-sm flex-1">Refund ke pembeli</button>
                            <button data-v="cair" class="btn-success btn-sm flex-1">Cair ke jastiper</button>
                        </div>
                    <?php else: ?>
                        <input type="hidden" name="status" value="">
                        <div class="flex gap-2">
                            <button data-v="valid" class="btn-danger btn-sm flex-1">Laporan valid</button>
                            <button data-v="tidak_valid" class="btn-outline btn-sm flex-1">Tidak valid</button>
                        </div>
                        <p class="text-[11px] text-slate-500">Laporan valid membuat jastiper kehilangan badge Terpercaya. Bekukan/blokir akun lewat menu Pengguna bila perlu.</p>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <div id="kosong-lap" class="<?= $data ? 'hidden' : '' ?> card p-10 text-center text-slate-500 lg:col-span-2">Tidak ada laporan.</div>
</div>
<?php
$script_halaman = <<<'JS'
<script>
$(function () {
    function saring() {
        var kata = $('#cari-lap').val().toLowerCase(), j = $('#filter-jenis').val(), s = $('#filter-st').val(), n = 0;
        // cari teks, filter jenis, dan filter status digabung jadi satu pengecekan
        $('.kartu-lap').each(function () {
            var ok = $(this).text().toLowerCase().indexOf(kata) > -1 && (!j || $(this).data('jenis') === j) && (!s || $(this).data('st') === s);
            $(this).toggle(ok); if (ok) n++;
        });
        $('#kosong-lap').toggleClass('hidden', n > 0);
    }
    $('#cari-lap').on('keyup', saring);
    $('#filter-jenis, #filter-st').on('change', saring);

    // nilai tombol yang diklik disalin ke input hidden sebelum form dikirim
    $('.form-putus button[data-v]').on('click', function (e) {
        var v = $(this).data('v'), $f = $(this).closest('form');
        var tanya = { refund: 'Kembalikan dana yang dibekukan ke pembeli?', cair: 'Tolak komplain dan cairkan dana tahap 2 ke jastiper?', valid: 'Tandai laporan ini VALID?', tidak_valid: 'Tandai laporan ini tidak valid?' }[v];
        if (!confirm(tanya)) { e.preventDefault(); return; }
        $f.find('[name=keputusan], [name=status]').val(v);
    });
});
</script>
JS;
include __DIR__ . '/../includes/footer.php';
