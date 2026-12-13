<?php
// BAGIAN: Anggota 1 (tab Barang: Anggota 2)
// FUNGSI: pusat pengelolaan satu trip: barang, daftar belanja, pesanan, ongkir
// ALUR: ambil semua data trip → tampilkan dalam 4 tab → ubah status trip pakai AJAX
// PENJELASAN:
// Halaman ini pusat kerja jastiper untuk satu trip. Ada 4 tab: Barang, Daftar Belanja, Pesanan, dan Ongkir.
// Yang paling berguna adalah Daftar Belanja. Biasanya jastiper membaca chat satu per satu lalu menghitung manual.
// Di sini sistem menjumlahkannya otomatis: 10 pembeli memesan barang yang sama, jastiper cukup melihat "Tokyo Banana: beli 14".
// Tombol status di atas (Tutup PO, Berangkat, Selesai) memakai AJAX ke api/trip_status.php.
require_once __DIR__ . '/../config/koneksi.php';
$user = cek_login($conn, ['jastiper']);

$id = (int) ($_GET['id'] ?? 0);
// "AND jastiper_id = ?" = hanya pemilik trip yang bisa membuka halaman ini
$t = db_one($conn, "SELECT * FROM trips WHERE id = ? AND jastiper_id = ?", 'ii', [$id, $user['id']]);
if (!$t) {
    set_flash('error', 'Trip tidak ditemukan.');
    redirect('jastiper/trip.php');
}

// dipesan = jumlah pcs di order yang tidak batal. pernah_dipesan menentukan boleh dihapus atau hanya dinonaktifkan
$barang = db_all($conn, "SELECT b.*,
        (SELECT COALESCE(SUM(oi.qty),0) FROM order_items oi JOIN orders o ON o.id = oi.order_id WHERE oi.barang_id = b.id AND o.status <> 'dibatalkan') AS dipesan,
        (SELECT COUNT(*) FROM order_items oi WHERE oi.barang_id = b.id) AS pernah_dipesan
    FROM barang b WHERE b.trip_id = ? ORDER BY b.is_temuan, b.id", 'i', [$id]);
// dipakai = jumlah order yang memakai zona ini. Kalau lebih dari 0, zonanya dikunci
$zona = db_all($conn, "SELECT z.*, (SELECT COUNT(*) FROM orders o WHERE o.zona_id = z.id) AS dipakai FROM zona_ongkir z WHERE z.trip_id = ? ORDER BY tarif", 'i', [$id]);
$orders = db_all($conn, "SELECT o.*, u.nama AS pembeli FROM orders o JOIN users u ON u.id = o.pembeli_id WHERE o.trip_id = ? ORDER BY o.created_at", 'i', [$id]);

// Daftar Belanja otomatis: total jumlah per barang dari semua pesanan
// SUM(CASE WHEN ...) = menjumlahkan qty hanya kalau syaratnya cocok:
// dibayar = harus dibelikan, belum_bayar = jangan dibeli dulu, sudah_dibeli = sudah ada di struk
// GROUP BY barang = pesanan barang yang sama dari banyak pembeli digabung jadi satu baris
// GROUP_CONCAT = semua catatan pembeli (warna, ukuran) digabung jadi satu teks
// Hanya order yang sudah dibayar yang masuk hitungan wajib beli, jadi jastiper tidak membelikan barang untuk orang yang belum membayar.
$belanja = db_all($conn, "SELECT b.id, b.nama, b.harga, b.is_temuan,
        SUM(CASE WHEN o.status NOT IN ('menunggu_bayar','dibatalkan') THEN oi.qty ELSE 0 END) AS dibayar,
        SUM(CASE WHEN o.status = 'menunggu_bayar' THEN oi.qty ELSE 0 END) AS belum_bayar,
        SUM(CASE WHEN o.status <> 'dibatalkan' THEN oi.qty_dibeli ELSE 0 END) AS sudah_dibeli,
        GROUP_CONCAT(CASE WHEN o.status <> 'dibatalkan' AND oi.catatan <> '' THEN CONCAT(oi.qty, ' pcs: ', oi.catatan, ' (', o.kode, ')') END SEPARATOR '||') AS catatan_pembeli
    FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN barang b ON b.id = oi.barang_id
    WHERE o.trip_id = ? GROUP BY b.id, b.nama, b.harga, b.is_temuan HAVING dibayar + belum_bayar > 0 ORDER BY b.nama", 'i', [$id]);

$sisa = sisa_kuota($conn, $id);
// tombol status yang muncul tergantung status sekarang (sama dengan Trip::ALUR)
$langkah_status = ['open' => ['closed'], 'closed' => ['open', 'berangkat'], 'berangkat' => ['selesai']];
$label_tombol = ['closed' => ['Tutup PO', 'lock'], 'open' => ['Buka PO lagi', 'unlock'], 'berangkat' => ['Tandai Berangkat', 'plane-takeoff'], 'selesai' => ['Selesaikan Trip', 'flag']];

$judul = 'Kelola ' . $t['judul'];
$layout = 'dashboard';
$aktif = 'trip';
include __DIR__ . '/../includes/header.php';
?>
<a href="<?= url('jastiper/trip.php') ?>" class="text-sm text-slate-500 hover:text-brand-600 inline-flex items-center gap-1"><i data-lucide="arrow-left" class="w-4 h-4"></i> Trip saya</a>

<div class="mt-3 card overflow-hidden">
    <div class="p-6 flex flex-col lg:flex-row lg:items-center gap-4 justify-between">
        <div>
            <div class="flex items-center gap-2" id="badge-trip"><?= badge($t['status']) ?></div>
            <h1 class="mt-2 text-2xl font-bold"><?= e($t['judul']) ?></h1>
            <p class="text-sm text-slate-500"><?= e($t['tujuan']) ?> · PO <?= tgl($t['tgl_buka']) ?> – <?= tgl($t['tgl_tutup']) ?> · berangkat <?= tgl($t['tgl_berangkat']) ?></p>
        </div>
        <div class="flex flex-wrap gap-2" id="aksi-status">
            <?php foreach ($langkah_status[$t['status']] ?? [] as $st): ?>
                <button class="btn-status btn-outline btn-sm" data-status="<?= $st ?>"><i data-lucide="<?= $label_tombol[$st][1] ?>" class="w-4 h-4"></i> <?= $label_tombol[$st][0] ?></button>
            <?php endforeach; ?>
            <a href="<?= url('trip.php?id=' . $id) ?>" target="_blank" class="btn-ghost btn-sm"><i data-lucide="external-link" class="w-4 h-4"></i> Lihat publik</a>
        </div>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 border-t border-slate-100 divide-x divide-slate-100 text-center">
        <div class="p-4"><p class="text-xl font-bold"><?= $t['kuota'] - $sisa ?>/<?= $t['kuota'] ?></p><p class="text-xs text-slate-500">Kuota terpakai</p></div>
        <div class="p-4"><p class="text-xl font-bold"><?= count($barang) ?></p><p class="text-xs text-slate-500">Barang</p></div>
        <div class="p-4"><p class="text-xl font-bold"><?= count(array_filter($orders, fn($o) => $o['status'] !== 'dibatalkan')) ?></p><p class="text-xs text-slate-500">Order aktif</p></div>
        <div class="p-4"><p class="text-xl font-bold"><?= rupiah(array_sum(array_map(fn($o) => $o['status'] !== 'dibatalkan' ? $o['subtotal'] : 0, $orders))) ?></p><p class="text-xs text-slate-500">Nilai pesanan</p></div>
    </div>
</div>

<!-- Tab -->
<div class="mt-6 inline-flex flex-wrap gap-1 p-1 rounded-lg bg-slate-100">
    <button class="tab-btn tab-aktif" data-grup="kelola" data-tab="tab-barang"><i data-lucide="package" class="w-4 h-4 inline"></i> Barang</button>
    <button class="tab-btn" data-grup="kelola" data-tab="tab-belanja"><i data-lucide="clipboard-list" class="w-4 h-4 inline"></i> Daftar Belanja</button>
    <button class="tab-btn" data-grup="kelola" data-tab="tab-order"><i data-lucide="users" class="w-4 h-4 inline"></i> Pesanan (<?= count($orders) ?>)</button>
    <button class="tab-btn" data-grup="kelola" data-tab="tab-zona"><i data-lucide="truck" class="w-4 h-4 inline"></i> Ongkir</button>
</div>

<!-- TAB BARANG -->
<?php // data-tab dan data-grup dibaca app.js: klik tab = panelnya ditampilkan, panel lain disembunyikan ?>
<?php // [Anggota 2] tab Barang: katalog barang trip ini ?>
<div id="tab-barang" class="kelola-panel mt-4">
    <div class="card overflow-hidden">
        <div class="p-4 flex flex-col sm:flex-row gap-2 justify-between border-b border-slate-100">
            <input class="input sm:w-72" placeholder="Cari barang..." data-cari="#tabel-barang">
            <div class="flex gap-2">
                <?php if (in_array($t['status'], ['open', 'closed'])): ?>
                    <a href="<?= url('jastiper/barang_form.php?trip=' . $id) ?>" class="btn-primary btn-sm"><i data-lucide="plus" class="w-4 h-4"></i> Tambah barang</a>
                <?php endif; ?>
                <?php if ($t['status'] === 'berangkat'): ?>
                    <a href="<?= url('jastiper/barang_form.php?trip=' . $id . '&temuan=1') ?>" class="btn-pink btn-sm"><i data-lucide="sparkles" class="w-4 h-4"></i> Tambah Barang Live Jastip</a>
                <?php endif; ?>
            </div>
        </div>
        <div class="scroll-x">
            <table class="tabel" id="tabel-barang">
                <thead><tr><th>Barang</th><th>Harga fix</th><th>Skema</th><th>Batas/pembeli</th><th>Dipesan</th><th>Status</th><th class="text-right">Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($barang as $b): ?>
                        <tr data-baris>
                            <td>
                                <div class="flex items-center gap-3">
                                    <div class="w-12 h-12 rounded-lg overflow-hidden shrink-0"><?= gambar_barang($b, 'h-12') ?></div>
                                    <div><p class="font-semibold"><?= e($b['nama']) ?></p><?php if ($b['is_temuan']): ?><span class="text-[10px] font-bold text-sky-600">LIVE JASTIP · stok <?= (int) $b['stok'] ?></span><?php endif; ?></div>
                                </div>
                            </td>
                            <td class="font-semibold whitespace-nowrap"><?= rupiah($b['harga']) ?><?php if ($b['pernah_dipesan']): ?> <i data-lucide="lock" class="w-3 h-3 inline text-slate-400" title="Harga dikunci"></i><?php endif; ?></td>
                            <td><?= $b['skema'] === 'dp' ? 'DP 50%' : 'Lunas' ?></td>
                            <td><?= $b['batas_per_pembeli'] ?></td>
                            <td><?= $b['dipesan'] ?></td>
                            <td><?= $b['aktif'] ? badge('aktif') : '<span class="text-xs text-slate-400">Nonaktif</span>' ?></td>
                            <td>
                                <div class="flex justify-end gap-1">
                                    <a href="<?= url('jastiper/barang_form.php?trip=' . $id . '&id=' . $b['id']) ?>" class="btn-outline btn-sm"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></a>
                                    <form method="POST" action="<?= url('proses/barang.php') ?>" data-confirm="<?= $b['pernah_dipesan'] ? ($b['aktif'] ? 'Barang sudah pernah dipesan, jadi hanya bisa DINONAKTIFKAN. Lanjutkan?' : 'Aktifkan kembali barang ini?') : 'Hapus barang ini secara permanen?' ?>">
                                        <input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $b['id'] ?>">
                                        <button class="btn-outline btn-sm <?= $b['aktif'] ? 'text-rose-600' : 'text-teal-600' ?>" title="<?= $b['pernah_dipesan'] ? ($b['aktif'] ? 'Nonaktifkan' : 'Aktifkan') : 'Hapus' ?>">
                                            <i data-lucide="<?= $b['pernah_dipesan'] ? ($b['aktif'] ? 'eye-off' : 'eye') : 'trash-2' ?>" class="w-3.5 h-3.5"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="baris-kosong <?= $barang ? 'hidden' : '' ?>"><td colspan="7" class="text-center text-slate-500 py-10">Belum ada barang. Tambahkan barang pertama!</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- TAB DAFTAR BELANJA -->
<?php // [Anggota 1] tab Daftar Belanja: hasil query $belanja di atas ?>
<div id="tab-belanja" class="kelola-panel mt-4 hidden">
    <div class="card overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex flex-wrap justify-between gap-3 items-center">
            <div>
                <h2 class="font-bold">Daftar Belanja otomatis</h2>
                <p class="text-xs text-slate-500">Total jumlah per barang dari semua pesanan. <?= $t['status'] === 'open' ? 'Daftar final setelah PO ditutup.' : '' ?></p>
            </div>
            <div class="flex gap-2">
                <button onclick="window.print()" class="btn-outline btn-sm"><i data-lucide="printer" class="w-4 h-4"></i> Cetak</button>
                <a href="<?= url('jastiper/pembelian.php?trip=' . $id) ?>" class="btn-primary btn-sm"><i data-lucide="receipt" class="w-4 h-4"></i> Upload struk</a>
            </div>
        </div>
        <div class="scroll-x">
            <table class="tabel">
                <thead><tr><th>Barang</th><th>Perlu dibeli (sudah bayar)</th><th>Menunggu bayar</th><th>Sudah dibeli</th><th>Sisa</th><th>Estimasi modal</th></tr></thead>
                <tbody>
                    <?php // sisa_beli = yang sudah dibayar dikurangi yang sudah dibeli ?>
                    <?php $tot = 0; foreach ($belanja as $bl): $sisa_beli = max(0, $bl['dibayar'] - $bl['sudah_dibeli']); $tot += $sisa_beli * $bl['harga']; ?>
                        <tr>
                            <td class="font-semibold"><?= e($bl['nama']) ?><?= $bl['is_temuan'] ? ' <span class="text-[10px] text-sky-600 font-bold">LIVE JASTIP</span>' : '' ?>
                                <?php if ($bl['catatan_pembeli']): ?>
                                    <ul class="mt-1 space-y-0.5 text-xs font-normal text-slate-500">
                                        <?php foreach (explode('||', $bl['catatan_pembeli']) as $c): ?><li>• <?= e($c) ?></li><?php endforeach; ?>
                                    </ul>
                                <?php endif; ?></td>
                            <td class="text-lg font-bold"><?= (int) $bl['dibayar'] ?></td>
                            <td class="text-amber-600"><?= (int) $bl['belum_bayar'] ?></td>
                            <td class="text-teal-600"><?= (int) $bl['sudah_dibeli'] ?></td>
                            <td><?php if ($sisa_beli): ?>
                                    <span class="font-bold text-rose-600"><?= $sisa_beli ?></span> <span class="text-xs text-slate-500">perlu dibeli</span>
                                <?php elseif ((int) $bl['dibayar'] > 0): ?>
                                    <span class="text-teal-600 font-medium whitespace-nowrap">✓ Lengkap</span>
                                <?php else: ?>
                                    <span class="text-xs text-slate-400 whitespace-nowrap">Menunggu bayar</span>
                                <?php endif; ?></td>
                            <td><?= rupiah($sisa_beli * $bl['harga']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$belanja): ?><tr><td colspan="6" class="text-center text-slate-500 py-10">Belum ada pesanan.</td></tr><?php endif; ?>
                </tbody>
                <?php if ($belanja): ?><tfoot><tr><td colspan="5" class="px-4 py-3 text-right font-semibold">Perkiraan sisa belanja (harga fix)</td><td class="px-4 py-3 font-bold"><?= rupiah($tot) ?></td></tr></tfoot><?php endif; ?>
            </table>
        </div>
    </div>
</div>

<!-- TAB PESANAN -->
<?php // [Anggota 1] tab Pesanan: urut dari order paling awal ?>
<div id="tab-order" class="kelola-panel mt-4 hidden">
    <div class="card overflow-hidden">
        <div class="p-4 border-b border-slate-100 flex gap-2">
            <input class="input sm:w-72" placeholder="Cari kode / pembeli..." data-cari="#tabel-order">
            <select class="input sm:w-48" data-saring="#tabel-order" data-kolom="status">
                <option value="">Semua status</option>
                <?php foreach (['menunggu_bayar', 'dana_ditahan', 'barang_dibeli', 'siap_kirim', 'dikirim', 'selesai', 'komplain', 'dibatalkan'] as $s): ?><option value="<?= $s ?>"><?= info_status($s)[0] ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="scroll-x">
            <table class="tabel" id="tabel-order">
                <thead><tr><th>Urutan</th><th>Kode</th><th>Pembeli</th><th>Subtotal</th><th>Bayar</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($orders as $i => $o): ?>
                        <tr data-baris data-status="<?= $o['status'] ?>">
                            <td class="text-slate-400">#<?= $i + 1 ?><p class="text-[10px]"><?= tgl($o['created_at'], true) ?></p></td>
                            <td class="font-mono text-xs font-bold"><?= e($o['kode']) ?><?= $o['is_temuan'] ? '<br><span class="text-[10px] text-sky-600">LIVE JASTIP</span>' : '' ?></td>
                            <td><?= e($o['pembeli']) ?><p class="text-xs text-slate-500"><?= e($o['nama_zona']) ?></p></td>
                            <td><?= rupiah($o['subtotal']) ?></td>
                            <td class="text-xs"><?= $o['pilihan_bayar'] === 'dp' ? 'DP' : 'Lunas' ?></td>
                            <td><?= badge($o['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="baris-kosong <?= $orders ? 'hidden' : '' ?>"><td colspan="6" class="text-center text-slate-500 py-10">Belum ada pesanan.</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- TAB ZONA ONGKIR -->
<?php // [Anggota 1] tab Ongkir: tarif flat per zona ?>
<div id="tab-zona" class="kelola-panel mt-4 hidden">
    <div class="grid lg:grid-cols-[1fr_320px] gap-6 items-start">
        <div class="card overflow-hidden">
            <table class="tabel">
                <thead><tr><th>Zona</th><th>Tarif flat</th><th>Dipakai</th><th class="text-right">Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($zona as $z): ?>
                        <tr>
                            <td class="font-semibold"><?= e($z['nama_zona']) ?></td>
                            <td><?= $z['tarif'] > 0 ? rupiah($z['tarif']) : 'Gratis' ?></td>
                            <td><?= $z['dipakai'] ?> order</td>
                            <td>
                                <?php if (!$z['dipakai']): ?>
                                    <div class="flex justify-end gap-1">
                                        <button type="button" class="edit-zona btn-outline btn-sm" data-id="<?= $z['id'] ?>" data-nama="<?= e($z['nama_zona']) ?>" data-tarif="<?= (float) $z['tarif'] ?>"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></button>
                                        <form method="POST" action="<?= url('proses/trip.php') ?>" data-confirm="Hapus zona <?= e($z['nama_zona']) ?>?">
                                            <input type="hidden" name="aksi" value="zona_hapus"><input type="hidden" name="trip_id" value="<?= $id ?>"><input type="hidden" name="zona_id" value="<?= $z['id'] ?>">
                                            <button class="btn-outline btn-sm text-rose-600"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
                                        </form>
                                    </div>
                                <?php else: ?><p class="text-right text-xs text-slate-400">Terkunci</p><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <form method="POST" action="<?= url('proses/trip.php') ?>" class="card p-5 space-y-3" id="form-zona">
            <h3 class="font-bold" id="judul-form-zona">Tambah zona</h3>
            <input type="hidden" name="aksi" value="zona_simpan"><input type="hidden" name="trip_id" value="<?= $id ?>"><input type="hidden" name="zona_id" value="">
            <div><label class="label">Nama zona</label><input class="input" name="nama_zona" required></div>
            <div><label class="label">Tarif flat (Rp)</label><input class="input" type="number" min="0" step="1000" name="tarif" value="0" required></div>
            <div class="flex gap-2"><button class="btn-primary flex-1">Simpan</button><button type="button" id="reset-zona" class="btn-outline hidden">Batal</button></div>
        </form>
    </div>
</div>
<?php
$tid = (int) $id;
$script_halaman = <<<JS
<script>var TRIP_ID = $tid;</script>
JS;
$script_halaman .= <<<'JS'
<script>
$(function () {
    // Ubah status trip via AJAX tanpa reload
    // tombol Tutup PO / Berangkat / Selesai memakai class yang sama, bedanya di data-status
    $(document).on('click', '.btn-status', function () {
        var status = $(this).data('status'), label = $.trim($(this).text());
        if (!confirm('Yakin: ' + label + '?')) return;
        $.ajax({
            url: BASE_URL + 'api/trip_status.php', type: 'POST', dataType: 'json',
            data: { trip_id: TRIP_ID, status: status },
            success: function (res) {
                if (res.status !== 200) { toast(res.message, 'error'); return; }
                toast(res.message);
                // badge langsung berubah, lalu halaman dimuat ulang supaya tombol berikutnya muncul
                $('#badge-trip').html(res.data.badge);
                setTimeout(function () { location.reload(); }, 900);
            },
            error: function () { toast('Gagal terhubung ke server.', 'error'); }
        });
    });
    // Edit zona (isi form dengan data awal)
    // form tambah zona dipakai ulang untuk edit, isinya diambil dari atribut data-...
    $('.edit-zona').on('click', function () {
        var $f = $('#form-zona');
        $f.find('[name=zona_id]').val($(this).data('id'));
        $f.find('[name=nama_zona]').val($(this).data('nama')).focus();
        $f.find('[name=tarif]').val($(this).data('tarif'));
        $('#judul-form-zona').text('Edit zona'); $('#reset-zona').removeClass('hidden');
    });
    $('#reset-zona').on('click', function () {
        $('#form-zona')[0].reset(); $('#form-zona [name=zona_id]').val('');
        $('#judul-form-zona').text('Tambah zona'); $(this).addClass('hidden');
    });
});
</script>
JS;
include __DIR__ . '/../includes/footer.php';
