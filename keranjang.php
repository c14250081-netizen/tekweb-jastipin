<?php
// BAGIAN: Anggota 3
// FUNGSI: halaman keranjang dan checkout
// ALUR: isi keranjang dikelompokkan per trip → pilih alamat, zona, DP/lunas → kirim ke proses/order.php
// PENJELASAN:
// Halaman ini menggabungkan keranjang dan checkout. Pembeli bisa menitip barang dari beberapa trip sekaligus,
// lalu memilih barang mana yang mau dibayar sekarang dengan mencentangnya.
// Barang dikelompokkan per trip karena tiap trip punya jastiper, ongkir, dan jadwal yang berbeda. Saat checkout, satu trip menjadi satu order.
// Kalau dalam satu trip ada barang DP dan barang wajib lunas, ordernya dipisah menjadi dua, dan ongkirnya tetap dibayar satu kali.
// Total di layar dihitung JavaScript supaya langsung berubah, tapi yang dipakai sungguhan adalah hitungan ulang PHP di proses/order.php.
// Alasannya: angka di browser bisa diubah user, angka di server tidak.
require_once 'config/koneksi.php';
$user = cek_login($conn, ['pembeli']);

// Keranjang campur: barang dikelompokkan per trip. Saat checkout → 1 order per trip.
$krj = $_SESSION['keranjang']['items'] ?? [];
$belum_bayar = (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE pembeli_id = ? AND status = 'menunggu_bayar'", 'i', [$user['id']]);

// susun ulang isi keranjang jadi kelompok per trip, lengkap dengan pilihan zona ongkirnya
// Hasilnya seperti: trip Tokyo berisi 2 barang dan zona ongkirnya, trip Seoul berisi 1 barang dan zona ongkirnya.
$grup = [];
foreach ($krj as $bid => $qty) {
    $b = db_one($conn, "SELECT * FROM barang WHERE id = ?", 'i', [$bid]);
    if (!$b) continue;
    $b['qty'] = $qty;
    $tid = (int) $b['trip_id'];
    if (!isset($grup[$tid])) {
        $grup[$tid] = [
            'trip'  => db_one($conn, "SELECT t.*, u.nama AS jastiper FROM trips t JOIN users u ON u.id = t.jastiper_id WHERE t.id = ?", 'i', [$tid]),
            'zona'  => db_all($conn, "SELECT * FROM zona_ongkir WHERE trip_id = ? ORDER BY tarif", 'i', [$tid]),
            'items' => [],
        ];
    }
    $grup[$tid]['items'][] = $b;
}
$jumlah_trip = count($grup);
$alamat_list = $alamatModel->daftar($user['id']);   // buku alamat pembeli
$catatan_item = $keranjangModel->daftarCatatan($user['id']);   // catatan per barang

$judul = 'Keranjang & Checkout';
include 'includes/header.php';
?>
<section class="max-w-6xl mx-auto px-4 py-12">
    <p class="eyebrow">Keranjang</p>
    <h1 class="mt-1 font-serif text-4xl lg:text-5xl text-slate-900">Keranjang & checkout</h1>
    <p class="mt-2 text-slate-500 text-sm">Harga sudah fix. Centang barang yang mau di-checkout sekarang; yang tidak dicentang tetap tersimpan di keranjang.<?= $jumlah_trip > 1 ? ' Barang dari trip berbeda dibuat menjadi <b class="text-slate-700">order terpisah</b> (satu per jastiper).' : '' ?></p>

    <?php if (!$grup): ?>
        <div class="mt-8 rounded-[24px] bg-slate-50 p-12 text-center">
            <p class="font-serif text-3xl text-slate-900">Keranjangmu masih kosong</p>
            <p class="mt-1 text-sm text-slate-500">Yuk cari trip yang sedang open PO.</p>
            <a href="<?= url('index.php#daftar-trip') ?>" class="btn-primary rounded-full mt-6">Jelajah trip</a>
        </div>
    <?php else: ?>
    <?php if ($belum_bayar >= MAKS_ORDER_BELUM_BAYAR): ?>
        <div class="mt-5 toast toast-error">Kamu punya <?= $belum_bayar ?> order yang belum dibayar. Maksimal <?= MAKS_ORDER_BELUM_BAYAR ?> order belum dibayar, jadi selesaikan pembayaran dulu sebelum checkout lagi.</div>
    <?php endif; ?>

    <?php // seluruh keranjang adalah satu form, jadi barang, alamat, zona, dan pilihan bayar terkirim bersama saat tombol checkout ditekan ?>
    <form method="POST" action="<?= url('proses/order.php') ?>" id="form-checkout" class="mt-8 grid lg:grid-cols-[1fr_380px] gap-8 items-start">
        <input type="hidden" name="aksi" value="checkout">
        <input type="hidden" name="pilih_barang" value="1"><!-- hanya barang yang dicentang yang di-checkout -->
        <div class="space-y-6">
            <div class="flex items-center justify-between gap-3">
                <label class="flex items-center gap-2.5 text-sm text-slate-700 cursor-pointer">
                    <input type="checkbox" id="pilih-semua" class="w-4 h-4 accent-green-600" checked> Pilih semua
                    <span id="info-pilih" class="text-slate-400"></span>
                </label>
                <button type="button" id="btn-kosongkan" class="text-sm text-rose-600 hover:underline">Kosongkan semua</button>
            </div>

            <?php foreach ($grup as $tid => $g): $t = $g['trip']; $ada_dp = count(array_filter($g['items'], fn($x) => $x['skema'] === 'dp')) > 0; ?>
            <!-- ===== Satu trip = satu order ===== -->
            <div class="grup-trip rounded-[24px] border border-slate-200 overflow-hidden" data-trip="<?= $tid ?>" data-judul="<?= e($t['judul']) ?>">
                <div class="px-6 py-4 bg-slate-50 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-4">
                        <input type="checkbox" class="pilih-trip w-4 h-4 accent-green-600 shrink-0" checked aria-label="Pilih semua barang dari trip ini">
                        <div>
                            <p class="text-[11px] uppercase tracking-[0.14em] text-slate-500"><?= e($t['tujuan']) ?> · oleh <?= e($t['jastiper']) ?></p>
                            <a href="<?= url('trip.php?id=' . $tid) ?>" class="font-serif text-2xl text-slate-900 hover:text-brand-600"><?= e($t['judul']) ?></a>
                        </div>
                    </div>
                    <?= badge($t['status']) ?>
                </div>

                <div class="divide-y divide-slate-100">
                    <?php foreach ($g['items'] as $it): ?>
                        <div class="baris-item px-6 py-4 flex gap-4 transition-opacity" data-id="<?= $it['id'] ?>" data-trip="<?= $tid ?>" data-harga="<?= (float) $it['harga'] ?>" data-skema="<?= $it['skema'] ?>" data-temuan="<?= (int) $it['is_temuan'] ?>">
                            <input type="checkbox" name="pilih[]" value="<?= $it['id'] ?>" class="pilih-item w-4 h-4 mt-8 accent-green-600 shrink-0" checked aria-label="Pilih <?= e($it['nama']) ?>">
                            <div class="w-20 h-20 rounded-xl overflow-hidden shrink-0 bg-slate-100"><?= gambar_barang($it, 'h-20') ?></div>
                            <div class="flex-1 min-w-0">
                                <div class="flex justify-between gap-3">
                                    <div>
                                        <p class="font-medium text-slate-900"><?= e($it['nama']) ?></p>
                                        <p class="text-xs mt-0.5">
                                            <span class="font-medium <?= $it['skema'] === 'dp' ? 'text-brand-600' : 'text-teal-600' ?>"><?= $it['is_temuan'] ? 'Barang Live Jastip · wajib lunas' : ($it['skema'] === 'dp' ? 'Skema DP 50%' : 'Ready Stock · wajib lunas') ?></span>
                                            <span class="text-slate-500">· <?= rupiah($it['harga']) ?>/pcs</span>
                                        </p>
                                    </div>
                                    <p class="sub-item font-serif text-xl whitespace-nowrap"><?= rupiah($it['harga'] * $it['qty']) ?></p>
                                </div>
                                <div class="mt-3 flex items-center gap-3">
                                    <div class="flex items-center rounded-full border border-slate-300 px-1">
                                        <button type="button" class="ubah-qty px-2 py-1.5 text-slate-600" data-d="-1" aria-label="Kurangi"><i data-lucide="minus" class="w-4 h-4"></i></button>
                                        <input type="number" class="qty w-9 text-center text-sm font-semibold outline-none bg-transparent" value="<?= $it['qty'] ?>" min="1" readonly aria-label="Jumlah">
                                        <button type="button" class="ubah-qty px-2 py-1.5 text-slate-600" data-d="1" aria-label="Tambah"><i data-lucide="plus" class="w-4 h-4"></i></button>
                                    </div>
                                    <button type="button" class="hapus-item text-xs text-rose-600 hover:underline">Hapus</button>
                                </div>
                                <label class="mt-3 block">
                                    <span class="sr-only">Catatan untuk barang ini</span>
                                    <input type="text" name="catatan_item[<?= $it['id'] ?>]" maxlength="200" value="<?= e($catatan_item[$it['id']] ?? '') ?>"
                                           class="catatan-item w-full rounded-xl border border-slate-200 bg-transparent px-3 py-2 text-sm placeholder:text-slate-400 focus:outline-none focus:border-brand-500"
                                           placeholder="Catatan untuk jastiper (opsional), mis. warna, ukuran, varian cadangan">
                                </label>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Pilihan per trip: zona ongkir & DP/lunas -->
                <div class="opsi-trip px-6 py-5 border-t border-slate-200 grid md:grid-cols-2 gap-5 transition-opacity">
                    <div>
                        <p class="text-[11px] uppercase tracking-[0.14em] text-slate-500 mb-2">Zona ongkir trip ini</p>
                        <div class="space-y-1.5">
                            <?php foreach ($g['zona'] as $i => $z): ?>
                                <label class="cursor-pointer rounded-xl px-3 py-2 border border-slate-200 flex justify-between items-center text-sm has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50">
                                    <span class="flex items-center gap-2"><input type="radio" name="zona_id[<?= $tid ?>]" value="<?= $z['id'] ?>" data-tarif="<?= (float) $z['tarif'] ?>" class="pilih-zona accent-green-600" <?= $i === 0 ? 'checked' : '' ?>> <?= e($z['nama_zona']) ?></span>
                                    <span class="font-medium"><?= $z['tarif'] > 0 ? rupiah($z['tarif']) : 'Gratis' ?></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="<?= $ada_dp ? '' : 'hidden' ?> kotak-pilihan">
                        <p class="text-[11px] uppercase tracking-[0.14em] text-slate-500 mb-2">Pembayaran barang pre-order</p>
                        <div class="space-y-1.5">
                            <label class="cursor-pointer block rounded-xl px-3 py-2 border border-slate-200 text-sm has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50">
                                <input type="radio" name="pilihan_bayar[<?= $tid ?>]" value="dp" class="pilih-bayar accent-green-600" checked> <b class="font-medium">DP 50%</b>
                                <span class="block text-xs text-slate-500 ml-5">Bayar <?= BATAS_DP_JAM ?> jam, pelunasan setelah barang dibeli.</span>
                            </label>
                            <label class="cursor-pointer block rounded-xl px-3 py-2 border border-slate-200 text-sm has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50">
                                <input type="radio" name="pilihan_bayar[<?= $tid ?>]" value="lunas" class="pilih-bayar accent-green-600"> <b class="font-medium">Langsung lunas</b>
                                <span class="block text-xs text-slate-500 ml-5">Tanpa pelunasan, item gagal direfund 100%.</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>

            <!-- Alamat pengiriman (sama untuk semua order): pilih dari buku alamat atau isi baru -->
            <div class="rounded-[24px] border border-slate-200 p-6 space-y-4">
                <div class="flex items-end justify-between gap-3">
                    <h2 class="font-serif text-2xl text-slate-900">Alamat pengiriman</h2>
                    <a href="<?= url('alamat.php') ?>" class="text-sm text-slate-600 underline underline-offset-4 decoration-slate-300 hover:text-slate-900">Kelola alamat</a>
                </div>
                <div class="grid sm:grid-cols-2 gap-3">
                    <?php foreach ($alamat_list as $i => $a): ?>
                        <label class="pilih-alamat cursor-pointer rounded-2xl border border-slate-200 p-4 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 transition-colors">
                            <span class="flex items-center justify-between gap-2">
                                <span class="flex items-center gap-2">
                                    <input type="radio" name="alamat_id" value="<?= $a['id'] ?>" class="accent-green-600" <?= $i === 0 ? 'checked' : '' ?>>
                                    <span class="rounded-full bg-slate-800 text-slate-50 text-[11px] font-medium px-2.5 py-0.5"><?= e($a['label']) ?></span>
                                    <?php if ($a['is_utama']): ?><span class="text-[11px] text-brand-600 font-medium">Utama</span><?php endif; ?>
                                </span>
                            </span>
                            <span class="mt-2 block text-sm font-medium text-slate-900"><?= e($a['nama_penerima']) ?> · <?= e($a['hp_penerima']) ?></span>
                            <span class="mt-0.5 block text-xs text-slate-500 leading-relaxed line-clamp-2"><?= e($a['alamat']) ?></span>
                        </label>
                    <?php endforeach; ?>
                    <label class="pilih-alamat cursor-pointer rounded-2xl border border-dashed border-slate-300 p-4 flex items-center gap-2 text-sm text-slate-700 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 transition-colors">
                        <input type="radio" name="alamat_id" value="baru" class="accent-green-600" <?= $alamat_list ? '' : 'checked' ?>>
                        <span><b class="font-medium">+ Alamat baru</b><span class="block text-xs text-slate-500">Isi alamat lain untuk pengiriman ini</span></span>
                    </label>
                </div>

                <!-- Form alamat baru (muncul jika memilih "+ Alamat baru") -->
                <div id="form-alamat-baru" class="<?= $alamat_list ? 'hidden' : '' ?> grid sm:grid-cols-2 gap-4 pt-2">
                    <div>
                        <label class="label">Nama penerima</label>
                        <input class="input" name="nama_penerima" value="<?= e($user['nama']) ?>">
                    </div>
                    <div>
                        <label class="label">No. HP penerima</label>
                        <input class="input" name="hp_penerima" value="<?= e($user['no_hp']) ?>">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="label">Alamat lengkap</label>
                        <textarea class="input" name="alamat" rows="3" placeholder="Jalan, nomor rumah, kecamatan, kota, kode pos"></textarea>
                    </div>
                    <div class="sm:col-span-2 flex flex-wrap items-center gap-3 text-sm">
                        <label class="flex items-center gap-2 text-slate-700"><input type="checkbox" name="simpan_alamat" value="1" class="accent-green-600" checked> Simpan ke buku alamat sebagai</label>
                        <select name="label_alamat" class="input w-36 py-1.5">
                            <?php foreach (Alamat::LABEL as $lbl): ?><option><?= $lbl ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <!-- Ringkasan (dihitung langsung dengan JavaScript) -->
        <aside class="lg:sticky lg:top-24 space-y-4">
            <div class="rounded-[24px] bg-slate-50 p-6">
                <h2 class="font-serif text-2xl text-slate-900">Ringkasan</h2>
                <div id="ringkasan" class="mt-4 space-y-3 text-sm"></div>
                <div class="mt-4 pt-4 border-t border-dashed border-slate-300 space-y-1">
                    <div class="flex justify-between text-sm"><span class="text-slate-500">Total semua order</span><span id="total-semua" class="font-medium">Rp0</span></div>
                    <div class="flex justify-between items-end"><span class="text-slate-500 text-sm">Bayar sekarang</span><span id="bayar-sekarang" class="font-serif text-3xl text-slate-900">Rp0</span></div>
                </div>
                <button id="btn-checkout" class="btn-primary rounded-full w-full mt-5 py-3" data-terkunci="<?= $belum_bayar >= MAKS_ORDER_BELUM_BAYAR ? 1 : 0 ?>" <?= $belum_bayar >= MAKS_ORDER_BELUM_BAYAR ? 'disabled' : '' ?>><i data-lucide="lock" class="w-4 h-4"></i> <span id="teks-checkout">Checkout</span></button>
                <p class="mt-3 text-[11px] text-slate-500 text-center">Transfer ke rekening bersama <?= REK_PLATFORM_BANK ?> <?= REK_PLATFORM_NO ?> a.n. <?= REK_PLATFORM_NAMA ?>. Setiap order dibayar & diverifikasi terpisah.</p>
            </div>
            <div class="rounded-[24px] p-5 bg-amber-50 text-xs text-amber-900 space-y-1">
                <p class="font-semibold">Aturan pembatalan</p>
                <p>• Gratis selama belum mengirim bukti pembayaran.</p>
                <p>• Saat bukti pembayaran sedang diverifikasi, order tidak bisa dibatalkan.</p>
                <p>• Setelah diverifikasi, DP (50% subtotal) hangus sebagai kompensasi jastiper.</p>
                <p>• Barang Live Jastip tidak bisa dibatalkan setelah dibayar.</p>
            </div>
        </aside>
    </form>
    <?php endif; ?>
</section>
<?php
$persen_dp = PERSEN_DP;
$script_halaman = <<<JS
<script>var PERSEN_DP = $persen_dp;</script>
JS;
$script_halaman .= <<<'JS'
<script>
// Hitung total keranjang secara langsung (JavaScript), per trip
// hitungan ini hanya untuk TAMPILAN. Angka yang dipakai tetap dihitung ulang oleh PHP di proses/order.php
// Dijalankan setiap kali ada yang berubah: centang barang, jumlah, zona ongkir, atau pilihan DP / lunas.
// Contoh: barang 100.000 dengan ongkir 20.000 dan pilihan DP. Bayar sekarang 50.000, sisanya 70.000 dibayar saat pelunasan.
function hitung() {
    var html = '', bayarSemua = 0, totalSemua = 0, nBarang = 0, nTrip = 0;
    $('.grup-trip').each(function () {
        var $g = $(this), tid = $g.data('trip');
        var grup = { dp: { sub: 0, n: 0 }, lunas: { sub: 0, n: 0, temuan: false } };
        // centang trip mengikuti barang di dalamnya; trip tanpa barang dicentang diredupkan
        var $cek = $g.find('.pilih-item'), nCek = $cek.filter(':checked').length;
        $g.find('.pilih-trip').prop('checked', nCek === $cek.length).prop('indeterminate', nCek > 0 && nCek < $cek.length);
        $g.find('.opsi-trip').toggleClass('opacity-40 pointer-events-none', nCek === 0);
        $g.find('.baris-item').each(function () {
            var $r = $(this), qty = parseInt($r.find('.qty').val()) || 0, sub = $r.data('harga') * qty;
            $r.find('.sub-item').text(rupiah(sub));
            var dipilih = $r.find('.pilih-item').is(':checked');
            $r.toggleClass('opacity-50', !dipilih);
            if (!dipilih) return;     // barang yang tidak dicentang tidak ikut dihitung
            nBarang++;
            var k = $r.data('skema') === 'dp' ? 'dp' : 'lunas';
            grup[k].sub += sub; grup[k].n += qty;
            if ($r.data('temuan') == 1) grup.lunas.temuan = true;
        });
        if (!nCek) return;            // trip ini tidak ikut checkout
        nTrip++;
        var ongkir = parseFloat($g.find('.pilih-zona:checked').data('tarif')) || 0;
        var pilihan = $g.find('.pilih-bayar:checked').val() || 'dp';
        $g.find('.kotak-pilihan').toggleClass('hidden', grup.dp.n === 0);

        var bayarTrip = 0, totalTrip = 0, ongkirDipakai = false, baris = '';
        $.each(['dp', 'lunas'], function (i, k) {
            if (!grup[k].n) return;
            var o = ongkirDipakai ? 0 : ongkir; ongkirDipakai = true;
            // rumusnya sama dengan PHP: DP = 50% subtotal, ongkir dibayar sekali per trip
            var total = grup[k].sub + o, dp = k === 'dp' ? Math.round(grup[k].sub * PERSEN_DP) : total;
            var sekarang = (k === 'dp' && pilihan === 'dp') ? dp : total;
            bayarTrip += sekarang; totalTrip += total;
            if (grup.dp.n && grup.lunas.n) baris += '<p class="text-[11px] text-slate-500 mt-1">' + (k === 'dp' ? 'Order pre-order (DP)' : (grup.lunas.temuan ? 'Order Live Jastip' : 'Order wajib lunas')) + '</p>';
            baris += rincian('Subtotal (' + grup[k].n + ' pcs)', grup[k].sub) + rincian('Ongkir', o);
            if (k === 'dp' && pilihan === 'dp') baris += rincian('DP 50% sekarang', dp) + rincian('Pelunasan (maks.)', total - dp);
        });
        bayarSemua += bayarTrip; totalSemua += totalTrip;
        html += '<div class="rounded-2xl bg-surface border border-slate-200 p-3.5 space-y-1">'
            + '<p class="font-medium text-slate-900 truncate">' + esc($g.data('judul')) + '</p>' + baris
            + '<div class="flex justify-between pt-1 mt-1 border-t border-slate-100"><span class="text-slate-500">Bayar sekarang</span><b>' + rupiah(bayarTrip) + '</b></div></div>';
    });
    var semua = $('.pilih-item').length, dicentang = $('.pilih-item:checked').length;
    $('#pilih-semua').prop('checked', dicentang === semua).prop('indeterminate', dicentang > 0 && dicentang < semua);
    $('#info-pilih').text('(' + dicentang + ' dari ' + semua + ' barang)');
    $('#teks-checkout').text(dicentang ? 'Checkout ' + nBarang + ' barang' + (nTrip > 1 ? ' · ' + nTrip + ' order' : '') : 'Pilih barang dulu');
    $('#btn-checkout').prop('disabled', !dicentang || $('#btn-checkout').data('terkunci') == 1);
    $('#ringkasan').html(html || '<p class="text-slate-500">Belum ada barang yang dipilih.</p>');
    $('#total-semua').text(rupiah(totalSemua));
    $('#bayar-sekarang').text(rupiah(bayarSemua));
}
function rincian(label, nilai) {
    return '<div class="flex justify-between"><span class="text-slate-500">' + label + '</span><span>' + rupiah(nilai) + '</span></div>';
}

// Ubah / hapus item via AJAX (session keranjang)
// satu fungsi untuk ubah dan hapus, yang berbeda hanya isi "data"
// AJAX = JavaScript mengirim permintaan ke server di belakang layar, jadi halaman tidak perlu dimuat ulang.
// Alurnya: kirim data ke api/keranjang.php, server mengecek kuota, balasan JSON datang, lalu angka di halaman diperbarui.
function kirim(data, $baris) {
    $.ajax({
        url: BASE_URL + 'api/keranjang.php', type: 'POST', dataType: 'json', data: data,
        success: function (res) {
            // ditolak server (misal kuota habis) → tampilkan pesan, angka di halaman tidak berubah
            if (res.status !== 200) { toast(res.message, 'error'); return; }
            setBadgeKeranjang(res.data.jumlah);
            if (data.aksi === 'hapus') {
                var $grup = $baris.closest('.grup-trip');
                // kalau satu trip jadi kosong, muat ulang supaya pilihan zona trip itu ikut hilang
                if ($grup.find('.baris-item').length <= 1) { location.reload(); return; }
                $baris.slideUp(200, function () { $(this).remove(); hitung(); });
            } else { $baris.find('.qty').val(data.qty); hitung(); }
        }
    });
}

$(function () {
    hitung();
    $(document).on('change', '.pilih-zona, .pilih-bayar, .pilih-item', hitung);
    // Centang trip → semua barang trip itu ikut (tidak) dicentang
    $('.pilih-trip').on('change', function () {
        $(this).closest('.grup-trip').find('.pilih-item').prop('checked', this.checked); hitung();
    });
    $('#pilih-semua').on('change', function () { $('.pilih-item').prop('checked', this.checked); hitung(); });
    // tampilkan form alamat baru hanya jika "+ Alamat baru" dipilih
    $('input[name=alamat_id]').on('change', function () {
        $('#form-alamat-baru').toggleClass('hidden', $(this).val() !== 'baru');
    });
    $('.ubah-qty').on('click', function () {
        var $b = $(this).closest('.baris-item'), q = parseInt($b.find('.qty').val()) + parseInt($(this).data('d'));
        if (q < 1) return;
        kirim({ aksi: 'ubah', barang_id: $b.data('id'), qty: q }, $b);
    });
    $('.hapus-item').on('click', function () {
        if (!confirm('Hapus barang ini dari keranjang?')) return;
        var $b = $(this).closest('.baris-item');
        kirim({ aksi: 'hapus', barang_id: $b.data('id') }, $b);
    });
    // Catatan per barang disimpan otomatis (AJAX) supaya tidak hilang walau halaman ditutup
    $('.catatan-item').on('change', function () {
        var $b = $(this).closest('.baris-item');
        $.post(BASE_URL + 'api/keranjang.php', { aksi: 'catatan', barang_id: $b.data('id'), catatan: $(this).val() }, function (res) {
            if (res.status === 200) toast('Catatan disimpan.'); else toast(res.message, 'error');
        }, 'json');
    });
    $('#btn-kosongkan').on('click', function () {
        if (!confirm('Kosongkan seluruh keranjang?')) return;
        $.post(BASE_URL + 'api/keranjang.php', { aksi: 'kosongkan' }, function () { location.reload(); }, 'json');
    });
    // Validasi sebelum checkout
    // Pemeriksaan terakhir di browser sebelum dikirim: nomor HP, panjang alamat, dan minimal satu barang dicentang.
    $('#form-checkout').on('submit', function (e) {
        if ($('input[name=alamat_id]:checked').val() === 'baru') {
            if (!/^08[0-9]{8,12}$/.test($('input[name=hp_penerima]').val())) { e.preventDefault(); toast('Nomor HP penerima harus diawali 08.', 'error'); return; }
            if ($('textarea[name=alamat]').val().trim().length < 10) { e.preventDefault(); toast('Alamat terlalu singkat, lengkapi alamat pengiriman.', 'error'); return; }
        }
        // preventDefault() = form batal dikirim
        var nPilih = $('.pilih-item:checked').length;
        if (!nPilih) { e.preventDefault(); toast('Centang minimal satu barang untuk di-checkout.', 'error'); return; }
        var n = $('.grup-trip').filter(function () { return $(this).find('.pilih-item:checked').length > 0; }).length;
        var sisa = $('.pilih-item').length - nPilih;
        var info = sisa ? ' ' + sisa + ' barang yang tidak dicentang tetap di keranjang.' : '';
        if (!confirm((n > 1 ? 'Buat ' + n + ' order (satu per trip)? Total & DP tiap order akan dikunci sesuai ringkasan.' : 'Buat order sekarang? Total & DP akan dikunci sesuai ringkasan.') + info)) e.preventDefault();
    });
});
</script>
JS;
include 'includes/footer.php';
