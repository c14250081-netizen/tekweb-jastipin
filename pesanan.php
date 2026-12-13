<?php
// BAGIAN: Anggota 3
// FUNGSI: daftar pesanan milik pembeli
// ALUR: ambil order pembeli yang login → tampilkan sebagai kartu → tab status dan pencarian pakai jQuery
// PENJELASAN:
// Halaman ini daftar semua pesanan milik pembeli yang sedang login, dari yang terbaru.
// Pesanan dikelompokkan menjadi tab: perlu dibayar, diproses, dikirim, selesai, dan dibatalkan, supaya mudah dicari.
// Untuk pesanan yang belum dibayar ada hitung mundur batas waktunya. Kalau habis, pesanan dibatalkan otomatis oleh sistem.
// Pembeli hanya melihat pesanannya sendiri, karena query-nya disaring dengan id dari session.
require_once 'config/koneksi.php';
$user = cek_login($conn, ['pembeli']);

// subquery di dalam SELECT: cek bukti bayar yang belum dicek admin, dan gabungkan nama barang jadi satu teks
// JOIN ke trips dan users untuk menampilkan judul trip dan nama jastiper di kartu pesanan.
$orders = db_all($conn, "SELECT o.*, t.judul, t.tujuan, u.nama AS jastiper,
        (SELECT COUNT(*) FROM payments p WHERE p.order_id = o.id AND p.status = 'menunggu') AS bayar_pending,
        (SELECT GROUP_CONCAT(CONCAT(oi.qty, '× ', oi.nama) SEPARATOR ', ') FROM order_items oi WHERE oi.order_id = o.id) AS ringkas
    FROM orders o JOIN trips t ON t.id = o.trip_id JOIN users u ON u.id = o.jastiper_id
    WHERE o.pembeli_id = ? ORDER BY o.created_at DESC", 'i', [$user['id']]);

// 8 status order disederhanakan jadi beberapa tab
$grup = [
    'semua'   => ['Semua', null],
    'bayar'   => ['Perlu dibayar', ['menunggu_bayar', 'barang_dibeli']],
    'proses'  => ['Diproses', ['dana_ditahan', 'siap_kirim', 'komplain']],
    'dikirim' => ['Dikirim', ['dikirim']],
    'selesai' => ['Selesai', ['selesai']],
    'batal'   => ['Dibatalkan', ['dibatalkan']],
];
// mencari tab mana yang cocok untuk status order ini
function grup_order($status, $grup)
{
    foreach ($grup as $k => [$l, $st]) if ($st && in_array($status, $st)) return $k;
    return 'semua';
}

$judul = 'Pesanan Saya';
$aktif = 'pesanan';
include 'includes/header.php';
?>
<section class="max-w-5xl mx-auto px-4 py-10">
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">Pesanan Saya</h1>
            <p class="text-slate-500 text-sm">Pantau status, bayar, dan konfirmasi pesananmu di sini.</p>
        </div>
        <input id="cari-order" class="input sm:w-64" placeholder="Cari kode / barang...">
    </div>

    <div class="mt-6 flex gap-1 p-1 rounded-lg bg-slate-100 overflow-x-auto">
        <?php foreach ($grup as $k => [$l, $st]):
            $n = $st ? count(array_filter($orders, fn($o) => in_array($o['status'], $st))) : count($orders); ?>
            <button class="tab-order tab-btn whitespace-nowrap <?= $k === 'semua' ? 'tab-aktif' : '' ?>" data-g="<?= $k ?>"><?= $l ?> <span class="text-xs opacity-60">(<?= $n ?>)</span></button>
        <?php endforeach; ?>
    </div>

    <div class="mt-6 space-y-4">
        <?php // satu kartu per order ?>
        <?php foreach ($orders as $o): ?>
            <a href="<?= url('pesanan_detail.php?id=' . $o['id']) ?>" class="kartu-order block card p-5 hover:shadow-soft transition"
               data-g="<?= grup_order($o['status'], $grup) ?>" data-kata="<?= e(strtolower($o['kode'] . ' ' . $o['ringkas'] . ' ' . $o['judul'])) ?>">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <span class="font-mono font-bold text-sm"><?= e($o['kode']) ?></span>
                        <?php if ($o['is_temuan']): ?><span class="px-2 py-0.5 rounded text-[10px] font-bold bg-teal-600 text-white">Live Jastip</span><?php endif; ?>
                    </div>
                    <?= badge($o['status']) ?>
                </div>
                <p class="mt-2 font-semibold"><?= e($o['judul']) ?> <span class="text-slate-400 font-normal text-sm">· <?= e($o['jastiper']) ?></span></p>
                <p class="text-sm text-slate-500 truncate"><?= e($o['ringkas']) ?></p>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span class="text-slate-500"><?= tgl($o['created_at'], true) ?></span>
                    <span>Total <b><?= rupiah($o['total']) ?></b></span>
                </div>
                <?php if (in_array($o['status'], ['menunggu_bayar', 'barang_dibeli'])): ?>
                    <div class="mt-3 rounded-md px-3 py-2 text-xs font-semibold <?= $o['bayar_pending'] ? 'bg-sky-50 text-sky-700' : 'bg-amber-50 text-amber-800' ?>">
                        <?php if ($o['bayar_pending']): ?>
                            Pembayaran sedang diverifikasi admin.
                        <?php else: ?>
                            <?= $o['status'] === 'barang_dibeli' ? 'Bayar pelunasan ' . rupiah($o['pelunasan']) : 'Bayar ' . rupiah($o['pilihan_bayar'] === 'dp' ? $o['dp'] : $o['total']) ?>
                            sebelum <span class="hitung-mundur" data-batas="<?= e(date('c', strtotime($o['batas_bayar']))) ?>"><?= tgl($o['batas_bayar'], true) ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
        <div id="kosong-order" class="<?= $orders ? 'hidden' : '' ?> card p-12 text-center text-slate-500">
            <i data-lucide="package-open" class="w-10 h-10 mx-auto text-slate-300"></i>
            <p class="mt-2">Belum ada pesanan di sini.</p>
        </div>
    </div>
</section>
<?php
$script_halaman = <<<'JS'
<script>
$(function () {
    var grupAktif = 'semua';
    // kartu tampil kalau cocok dengan tab aktif DAN kata pencarian
    function saring() {
        var kata = $('#cari-order').val().toLowerCase(), n = 0;
        $('.kartu-order').each(function () {
            var ok = (grupAktif === 'semua' || $(this).data('g') === grupAktif) && $(this).data('kata').indexOf(kata) > -1;
            $(this).toggle(ok); if (ok) n++;
        });
        $('#kosong-order').toggleClass('hidden', n > 0);
    }
    $('.tab-order').on('click', function () {
        $('.tab-order').removeClass('tab-aktif'); $(this).addClass('tab-aktif');
        grupAktif = $(this).data('g'); saring();
    });
    $('#cari-order').on('keyup', saring);

    // hitung mundur batas bayar
    // Angka waktunya: 1 jam = 3.600.000 milidetik, 1 menit = 60.000 milidetik. Hitungan ini hanya tampilan, batas sebenarnya dicek di PHP.
    function tick() {
        $('.hitung-mundur').each(function () {
            var sisa = new Date($(this).data('batas')) - new Date();
            if (sisa <= 0) { $(this).text('waktu habis'); return; }
            var j = Math.floor(sisa / 3600000), m = Math.floor(sisa % 3600000 / 60000), d = Math.floor(sisa % 60000 / 1000);
            $(this).text(j + ' jam ' + m + ' menit ' + d + ' detik lagi');
        });
    }
    // hitung mundur diperbarui setiap 1 detik
    tick(); setInterval(tick, 1000);
});
</script>
JS;
include 'includes/footer.php';
