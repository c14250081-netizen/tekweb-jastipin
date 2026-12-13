<?php
// BAGIAN: Anggota 2
// FUNGSI: jastiper upload struk belanja dan rinciannya
// ALUR: isi struk + rincian barang → proses/pembelian.php → barang dibagi otomatis ke order (FIFO)
// PENJELASAN:
// Di halaman ini jastiper mencatat belanjaannya: foto struk, total struk, lalu rincian barang titipan yang ada di struk itu.
// Satu struk bisa berisi barang untuk banyak pembeli, jadi jastiper tidak perlu membagi sendiri. Sistem yang membagi ke tiap order
// dengan cara FIFO, yaitu yang memesan lebih dulu mendapat barang lebih dulu. Hasil pembagiannya langsung terlihat di halaman ini.
// Baris rincian bisa ditambah sebanyak yang dibutuhkan dengan jQuery.
require_once __DIR__ . '/../config/koneksi.php';
$user = cek_login($conn, ['jastiper']);

// pilihan trip yang bisa dibuatkan struk
$trips = db_all($conn, "SELECT id, judul, status FROM trips WHERE jastiper_id = ? AND status IN ('closed','berangkat','selesai') ORDER BY created_at DESC", 'i', [$user['id']]);
$trip_id = (int) ($_GET['trip'] ?? ($trips[0]['id'] ?? 0));
$t = $trip_id ? db_one($conn, "SELECT * FROM trips WHERE id = ? AND jastiper_id = ?", 'ii', [$trip_id, $user['id']]) : null;

$struk = $barang = $orders = [];
$edit = null;
if ($t) {
    // total_rincian = jumlah qty x harga dari semua rincian struk itu
    $struk = db_all($conn, "SELECT p.*, (SELECT COALESCE(SUM(d.qty*d.harga),0) FROM pembelian_detail d WHERE d.pembelian_id = p.id) AS total_rincian
        FROM pembelian p WHERE p.trip_id = ? ORDER BY p.created_at DESC", 'i', [$trip_id]);
    foreach ($struk as &$s) {
        $s['detail'] = db_all($conn, "SELECT d.*, b.nama FROM pembelian_detail d JOIN barang b ON b.id = d.barang_id WHERE d.pembelian_id = ?", 'i', [$s['id']]);
    }
    unset($s);
    $barang = db_all($conn, "SELECT id, nama, harga, is_temuan FROM barang WHERE trip_id = ? ORDER BY is_temuan, nama", 'i', [$trip_id]);
    // order yang menunggu dibelanjakan (dana ditahan, belum final), urut waktu order
    $orders = db_all($conn, "SELECT o.*, u.nama AS pembeli FROM orders o JOIN users u ON u.id = o.pembeli_id
        WHERE o.trip_id = ? AND o.status = 'dana_ditahan' AND o.belanja_final = 0 ORDER BY o.created_at, o.id", 'i', [$trip_id]);
    // ambil barang tiap order untuk menampilkan hasil pembagian FIFO
    foreach ($orders as &$o) {
        $o['items'] = db_all($conn, "SELECT * FROM order_items WHERE order_id = ?", 'i', [$o['id']]);
    }
    unset($o);
    // ada edit= di URL: form diisi data struk itu (hanya yang belum diverifikasi)
    if (!empty($_GET['edit'])) {
        foreach ($struk as $s) if ((int) $s['id'] === (int) $_GET['edit'] && $s['status'] === 'menunggu') $edit = $s;
    }
}

$judul = 'Pembelian (Struk)';
$layout = 'dashboard';
$aktif = 'pembelian';
include __DIR__ . '/../includes/header.php';
?>
<div class="flex flex-wrap items-end justify-between gap-3">
    <div>
        <h1 class="text-2xl font-bold">Pembelian & Struk</h1>
        <p class="text-sm text-slate-500">Upload struk per pembelian, isi rincian barang jastip. Sistem membagi barang ke order sesuai urutan waktu order.</p>
    </div>
    <form method="GET" class="flex gap-2">
        <select name="trip" class="input w-72" onchange="this.form.submit()">
            <?php foreach ($trips as $tr): ?><option value="<?= $tr['id'] ?>" <?= $tr['id'] == $trip_id ? 'selected' : '' ?>><?= e($tr['judul']) ?> (<?= info_status($tr['status'])[0] ?>)</option><?php endforeach; ?>
            <?php if (!$trips): ?><option>Belum ada trip yang ditutup</option><?php endif; ?>
        </select>
    </form>
</div>

<?php if (!$t): ?>
    <div class="mt-6 card p-10 text-center text-slate-500">Struk bisa diupload setelah PO ditutup (status Closed / Berangkat).</div>
<?php else: ?>
<div class="mt-6 grid xl:grid-cols-[1fr_420px] gap-6 items-start">
    <div class="space-y-6">
        <!-- Alokasi order (hasil otomatis) -->
        <div class="card overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-wrap justify-between gap-3 items-center">
                <div>
                    <h2 class="font-bold">Alokasi barang ke order (FIFO)</h2>
                    <p class="text-xs text-slate-500">Order yang dananya sudah ditahan, diurutkan dari yang paling awal. Kekurangan akan ditandai <b>Gagal dibeli</b>.</p>
                </div>
                <?php if ($orders): ?>
                    <form method="POST" action="<?= url('proses/pembelian.php') ?>" data-confirm="Selesaikan belanja untuk <?= count($orders) ?> order ini? Item yang belum teralokasi akan ditandai GAGAL DIBELI dan tidak bisa diubah lagi.">
                        <input type="hidden" name="aksi" value="finalisasi"><input type="hidden" name="trip_id" value="<?= $trip_id ?>">
                        <button class="btn-success btn-sm"><i data-lucide="check-check" class="w-4 h-4"></i> Selesaikan belanja</button>
                    </form>
                <?php endif; ?>
            </div>
            <div class="divide-y divide-slate-100">
                <?php foreach ($orders as $i => $o): ?>
                    <div class="p-4">
                        <div class="flex justify-between text-sm">
                            <p><span class="text-slate-400">#<?= $i + 1 ?></span> <b class="font-mono"><?= e($o['kode']) ?></b> · <?= e($o['pembeli']) ?><?= $o['is_temuan'] ? ' <span class="text-[10px] font-bold text-sky-600">LIVE JASTIP</span>' : '' ?></p>
                            <p class="text-xs text-slate-500"><?= tgl($o['created_at'], true) ?></p>
                        </div>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <?php foreach ($o['items'] as $it): $penuh = $it['qty_dibeli'] >= $it['qty']; ?>
                                <span class="px-2.5 py-1 rounded-lg text-xs font-semibold <?= $penuh ? 'bg-teal-50 text-teal-700' : ($it['qty_dibeli'] > 0 ? 'bg-amber-50 text-amber-700' : 'bg-slate-100 text-slate-600') ?>">
                                    <?= e($it['nama']) ?> <?= $it['qty_dibeli'] ?>/<?= $it['qty'] ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <?php if (!$orders): ?><p class="p-8 text-center text-sm text-slate-500">Tidak ada order yang menunggu dibelanjakan.</p><?php endif; ?>
            </div>
        </div>

        <!-- Tabel struk -->
        <div class="card overflow-hidden">
            <div class="p-5 border-b border-slate-100"><h2 class="font-bold">Struk trip ini</h2></div>
            <div class="scroll-x">
                <table class="tabel">
                    <thead><tr><th>Struk</th><th>Rincian jastip</th><th>Total</th><th>Status</th><th class="text-right">Aksi</th></tr></thead>
                    <tbody>
                        <?php foreach ($struk as $s): ?>
                            <tr>
                                <td>
                                    <div class="flex gap-3 items-center">
                                        <?php if ($s['foto_struk']): ?><a href="<?= e(foto_url($s['foto_struk'])) ?>" target="_blank"><img src="<?= e(foto_url($s['foto_struk'])) ?>" class="w-12 h-12 rounded-lg object-cover"></a><?php endif; ?>
                                        <div><p class="font-semibold"><?= e($s['nama_toko'] ?: 'Struk #' . $s['id']) ?></p><p class="text-xs text-slate-500"><?= tgl($s['created_at'], true) ?></p></div>
                                    </div>
                                </td>
                                <td class="text-xs"><?php foreach ($s['detail'] as $d): ?><p><?= $d['qty'] ?>× <?= e($d['nama']) ?> @<?= rupiah($d['harga']) ?></p><?php endforeach; ?></td>
                                <td class="text-xs whitespace-nowrap">Struk <b><?= rupiah($s['total_struk']) ?></b><br>Rincian <?= rupiah($s['total_rincian']) ?>
                                    <?php if ($s['total_rincian'] > $s['total_struk']): ?><br><span class="text-rose-600 font-semibold">Melebihi struk!</span><?php endif; ?></td>
                                <td><?= badge($s['status']) ?><?php if ($s['catatan']): ?><p class="text-[11px] text-slate-500 mt-1"><?= e($s['catatan']) ?></p><?php endif; ?></td>
                                <td>
                                    <?php if ($s['status'] === 'menunggu'): ?>
                                        <div class="flex justify-end gap-1">
                                            <a href="?trip=<?= $trip_id ?>&edit=<?= $s['id'] ?>" class="btn-outline btn-sm"><i data-lucide="pencil" class="w-3.5 h-3.5"></i></a>
                                            <form method="POST" action="<?= url('proses/pembelian.php') ?>" data-confirm="Hapus struk ini? Alokasi barang akan dihitung ulang.">
                                                <input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" value="<?= $s['id'] ?>">
                                                <button class="btn-outline btn-sm text-rose-600"><i data-lucide="trash-2" class="w-3.5 h-3.5"></i></button>
                                            </form>
                                        </div>
                                    <?php else: ?><p class="text-right text-xs text-slate-400">Terkunci</p><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$struk): ?><tr><td colspan="5" class="text-center text-slate-500 py-8">Belum ada struk.</td></tr><?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Form upload struk + rincian dinamis (jQuery) -->
    <form method="POST" action="<?= url('proses/pembelian.php') ?>" enctype="multipart/form-data" id="form-struk" class="card p-5 space-y-4 xl:sticky xl:top-24">
        <h2 class="font-bold"><?= $edit ? 'Koreksi struk' : 'Upload struk baru' ?></h2>
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="trip_id" value="<?= $trip_id ?>">
        <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
        <div class="grid grid-cols-2 gap-3">
            <div><label class="label">Nama toko</label><input class="input" name="nama_toko" value="<?= e($edit['nama_toko'] ?? '') ?>" placeholder="Don Quijote"></div>
            <div><label class="label">Total struk (Rp)</label><input class="input" type="number" min="0" name="total_struk" id="total-struk" value="<?= e($edit['total_struk'] ?? '') ?>" required></div>
        </div>
        <label class="block rounded-md border-2 border-dashed border-slate-300 p-3 text-center text-sm text-slate-500 cursor-pointer hover:border-brand-400">
            <i data-lucide="camera" class="w-4 h-4 inline"></i> <?= $edit ? 'Ganti foto struk (opsional)' : 'Foto struk' ?>
            <input type="file" name="foto_struk" accept="image/*" class="hidden" data-preview="#prev-struk" <?= $edit ? '' : 'required' ?>>
            <img id="prev-struk" class="hidden mt-2 max-h-40 mx-auto rounded-lg">
        </label>
        <div>
            <div class="flex justify-between items-center mb-2">
                <span class="label mb-0">Rincian barang jastip</span>
                <button type="button" id="tambah-baris" class="btn-ghost btn-sm text-brand-600"><i data-lucide="plus" class="w-4 h-4"></i> Baris</button>
            </div>
            <p class="text-[11px] text-slate-500 mb-2">Barang pribadi tidak perlu diisi.</p>
            <div id="rincian" class="space-y-2"></div>
        </div>
        <div class="rounded-md bg-slate-50 p-3 text-sm flex justify-between">
            <span>Total rincian</span><b id="total-rincian">Rp0</b>
        </div>
        <p id="peringatan-rincian" class="hidden text-xs text-rose-600">Total rincian melebihi total struk!</p>
        <div class="flex gap-2">
            <button class="btn-primary flex-1"><?= $edit ? 'Simpan koreksi' : 'Simpan & alokasikan' ?></button>
            <?php if ($edit): ?><a href="?trip=<?= $trip_id ?>" class="btn-outline">Batal</a><?php endif; ?>
        </div>
    </form>
</div>

<?php // template tidak tampil di layar, hanya cetakan yang disalin jQuery saat tombol tambah baris diklik ?>
<?php // name="barang_id[]" dengan kurung siku: PHP menerimanya sebagai array ?>
<template id="tpl-baris">
    <div class="baris-rincian grid grid-cols-[1fr_64px_100px_32px] gap-2 items-center">
        <select name="barang_id[]" class="input py-2 pilih-barang" required>
            <option value="">Pilih barang</option>
            <?php foreach ($barang as $b): ?><option value="<?= $b['id'] ?>" data-harga="<?= (float) $b['harga'] ?>"><?= e($b['nama']) ?><?= $b['is_temuan'] ? ' (Live Jastip)' : '' ?></option><?php endforeach; ?>
        </select>
        <input type="number" name="qty[]" min="1" value="1" class="input py-2 px-2 qty-rincian" required>
        <input type="number" name="harga[]" min="0" class="input py-2 px-2 harga-rincian" placeholder="Harga" required>
        <button type="button" class="hapus-baris text-slate-400 hover:text-rose-600"><i data-lucide="x" class="w-4 h-4"></i></button>
    </div>
</template>
<?php endif; ?>
<?php
// data PHP diubah jadi JSON supaya bisa dibaca JavaScript (untuk mode edit)
$awal = json_encode($edit ? array_map(fn($d) => ['barang_id' => (int) $d['barang_id'], 'qty' => (int) $d['qty'], 'harga' => (float) $d['harga']], $edit['detail']) : []);
$script_halaman = <<<JS
<script>var RINCIAN_AWAL = $awal;</script>
JS;
$script_halaman .= <<<'JS'
<script>
// Rincian struk dinamis dengan jQuery
// salin isi template, isi nilainya kalau mode edit, lalu tempel ke form
function tambahBaris(data) {
    var $b = $($('#tpl-baris').html());
    if (data) {
        $b.find('.pilih-barang').val(data.barang_id);
        $b.find('.qty-rincian').val(data.qty);
        $b.find('.harga-rincian').val(data.harga);
    }
    $('#rincian').append($b);
    renderIkon();
}
// jumlahkan qty x harga semua baris, beri peringatan kalau melebihi total struk
// Contoh: total struk 300.000 tapi rinciannya 350.000. Itu tidak masuk akal, jadi muncul peringatan dan form tidak bisa dikirim.
function hitungRincian() {
    var total = 0;
    $('.baris-rincian').each(function () {
        total += (parseFloat($(this).find('.qty-rincian').val()) || 0) * (parseFloat($(this).find('.harga-rincian').val()) || 0);
    });
    $('#total-rincian').text(rupiah(total));
    var lebih = total > (parseFloat($('#total-struk').val()) || 0);
    $('#peringatan-rincian').toggleClass('hidden', !lebih);
    return !lebih;
}
$(function () {
    if (!$('#tpl-baris').length) return;
    if (RINCIAN_AWAL.length) $.each(RINCIAN_AWAL, function (i, d) { tambahBaris(d); }); else tambahBaris();
    $('#tambah-baris').on('click', function () { tambahBaris(); });
    $(document).on('click', '.hapus-baris', function () {
        if ($('.baris-rincian').length > 1) { $(this).closest('.baris-rincian').remove(); hitungRincian(); }
    });
    // pilih barang = harga otomatis terisi dari data-harga
    $(document).on('change', '.pilih-barang', function () {
        var h = $(this).find(':selected').data('harga'), $h = $(this).closest('.baris-rincian').find('.harga-rincian');
        if (h && !$h.val()) $h.val(h);
        hitungRincian();
    });
    $(document).on('input', '.qty-rincian, .harga-rincian, #total-struk', hitungRincian);
    hitungRincian();
    $('#form-struk').on('submit', function (e) {
        if (!hitungRincian()) { e.preventDefault(); toast('Total rincian tidak boleh melebihi total struk.', 'error'); }
    });
});
</script>
JS;
include __DIR__ . '/../includes/footer.php';
