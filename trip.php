<?php
// BAGIAN: Anggota 2 (bagian AJAX keranjang: Anggota 3)
// FUNGSI: halaman detail trip dan katalog barang
// ALUR: id trip dari URL → ambil barang → cari/filter/urutkan pakai jQuery → tambah ke keranjang pakai AJAX
// PENJELASAN:
// Halaman ini etalase satu trip. Pembeli melihat tanggal tutup PO, sisa kuota, profil jastiper, ongkir, dan semua barang yang bisa dititip.
// Ada dua jenis barang. Barang biasa dipesan sebelum jastiper berangkat. Barang Live Jastip ditambahkan saat jastiper sudah di lokasi.
// Barang bisa dicari, disaring, dan diurutkan berdasarkan harga dengan jQuery tanpa memuat ulang halaman.
// Tombol tambah ke keranjang memakai AJAX, jadi pembeli bisa terus memilih barang dan kotak keranjang di samping langsung berubah.
require_once 'config/koneksi.php';

$id = (int) ($_GET['id'] ?? 0);
// JOIN users untuk mengambil nama, foto, dan kota jastiper sekaligus
$trip = db_one($conn, "SELECT t.*, u.nama AS jastiper, u.foto AS jastiper_foto, u.kota, u.sosmed, u.status AS status_jastiper FROM trips t JOIN users u ON u.id = t.jastiper_id WHERE t.id = ?", 'i', [$id]);
if (!$trip) {
    set_flash('error', 'Trip tidak ditemukan.');
    redirect('index.php');
}

// hanya barang aktif, barang Live Jastip (is_temuan = 1) ditampilkan paling atas
$barang = db_all($conn, "SELECT * FROM barang WHERE trip_id = ? AND aktif = 1 ORDER BY is_temuan DESC, id ASC", 'i', [$id]);
$zona   = db_all($conn, "SELECT * FROM zona_ongkir WHERE trip_id = ? ORDER BY tarif", 'i', [$id]);
$stat   = statistik_jastiper($conn, $trip['jastiper_id']);
// sisa kuota dihitung langsung dari order yang ada, bukan angka yang disimpan
$sisa   = sisa_kuota($conn, $id);
$pakai  = $trip['kuota'] - $sisa;
// Tombol keranjang hanya untuk pembeli. Jastiper dan admin tetap bisa melihat halaman ini, tapi tidak bisa memesan.
$is_pembeli = sudah_login() && $_SESSION['role'] === 'pembeli';
$pembeli_id = $is_pembeli ? (int) $_SESSION['user_id'] : 0;
$ada_temuan = count(array_filter($barang, fn($b) => $b['is_temuan'])) > 0;

// ingat halaman ini, supaya setelah login pembeli langsung kembali ke trip ini
if (!sudah_login()) {
    $_SESSION['setelah_login'] = 'trip.php?id=' . $id;
}

$judul = $trip['judul'];
$aktif = 'jelajah';
include 'includes/header.php';
?>
<!-- ================= HERO TRIP ================= -->
<section class="max-w-6xl mx-auto px-4 pt-6">
    <div class="relative rounded-[32px] overflow-hidden bg-slate-800 min-h-[380px] sm:min-h-[440px] flex items-end">
        <?php if (!empty($trip['cover'])): ?><img src="<?= e(foto_url($trip['cover'])) ?>" alt="<?= e($trip['tujuan']) ?>" class="absolute inset-0 w-full h-full object-cover"><?php endif; ?>
        <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/30 to-black/5"></div>
        <div class="relative w-full p-6 sm:p-10 text-white">
            <div class="flex flex-wrap items-center gap-2">
                <?= badge($trip['status']) ?>
                <span class="text-[11px] uppercase tracking-[0.18em] text-white/80"><?= e($trip['tujuan']) ?></span>
            </div>
            <h1 class="mt-3 font-serif text-4xl sm:text-6xl leading-[1.02] max-w-3xl"><?= e($trip['judul']) ?></h1>
            <?php if ($trip['deskripsi']): ?><p class="mt-3 max-w-2xl text-white/85"><?= nl2br(e($trip['deskripsi'])) ?></p><?php endif; ?>
            <div class="mt-6 flex flex-wrap gap-2 text-sm">
                <?php foreach ([['Buka PO', tgl($trip['tgl_buka'])], ['Tutup PO', tgl($trip['tgl_tutup'])], ['Berangkat', tgl($trip['tgl_berangkat'])], ['Sisa kuota', $sisa . ' / ' . $trip['kuota']]] as [$lb, $vl]): ?>
                    <span class="rounded-full bg-white/15 border border-white/25 px-4 py-2 backdrop-blur-sm">
                        <span class="text-white/70"><?= $lb ?></span> <b class="font-medium" <?= $lb === 'Sisa kuota' ? 'id="info-sisa-kuota"' : '' ?>><?= $vl ?></b>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Jastiper -->
    <a href="<?= url('jastiper.php?id=' . $trip['jastiper_id']) ?>" class="mt-5 flex flex-wrap items-center gap-x-6 gap-y-3 rounded-[24px] bg-slate-50 px-6 py-4 hover:bg-slate-100 transition-colors">
        <span class="flex items-center gap-3">
            <?= avatar($trip['jastiper_foto'], $trip['jastiper'], 'w-11 h-11', 'bg-brand-500 text-white font-serif text-xl') ?>
            <span>
                <span class="block text-xs text-slate-500">Dititip lewat</span>
                <span class="flex items-center gap-2 font-medium text-slate-900"><?= e($trip['jastiper']) ?> <?= badge_level($stat['level']) ?></span>
            </span>
        </span>
        <span class="flex gap-6 text-sm text-slate-600">
            <span><b class="font-serif text-xl text-slate-900"><?= $stat['rating'] ?: '-' ?></b> rating</span>
            <span><b class="font-serif text-xl text-slate-900"><?= $stat['trip_selesai'] ?></b> trip selesai</span>
            <span><b class="font-serif text-xl text-slate-900"><?= $stat['tingkat_berhasil'] ?>%</b> berhasil</span>
        </span>
        <span class="ml-auto text-sm text-slate-700 underline underline-offset-4 decoration-slate-300">Lihat rekam jejak →</span>
    </a>
</section>

<section class="max-w-6xl mx-auto px-4 py-14 grid lg:grid-cols-[1fr_320px] gap-10 items-start">
    <div>
        <div class="flex flex-col sm:flex-row gap-4 sm:items-end justify-between">
            <div>
                <p class="eyebrow">Katalog · <?= count($barang) ?> barang</p>
                <h2 class="mt-1 font-serif text-4xl text-slate-900">Pilih barang titipanmu</h2>
            </div>
            <div class="flex flex-wrap gap-2">
                <input id="cari-barang" class="input rounded-full px-5 sm:w-48" placeholder="Cari barang">
                <select id="filter-jenis" class="input rounded-full w-36 px-4">
                    <option value="">Semua</option>
                    <option value="dp">Skema DP</option>
                    <option value="lunas">Wajib lunas</option>
                    <?php if ($ada_temuan): ?><option value="temuan">Live Jastip</option><?php endif; ?>
                </select>
                <select id="urut-barang" class="input rounded-full w-32 px-4">
                    <option value="">Urutkan</option>
                    <option value="murah">Termurah</option>
                    <option value="mahal">Termahal</option>
                </select>
            </div>
        </div>

        <?php if ($trip['status'] === 'berangkat'): ?>
            <p class="mt-6 rounded-[20px] bg-orange-50 px-5 py-4 text-sm text-orange-900"><b class="font-medium">Jastiper sedang di lokasi.</b> Barang Live Jastip wajib lunas dan dibayar maksimal <?= BATAS_TEMUAN_JAM ?> jam setelah checkout. Barang pre-order biasa sudah tidak bisa dipesan.</p>
        <?php elseif ($trip['status'] !== 'open'): ?>
            <p class="mt-6 rounded-[20px] bg-slate-100 px-5 py-4 text-sm text-slate-700">PO trip ini sudah ditutup.</p>
        <?php endif; ?>

        <div id="grid-barang" class="mt-8 grid sm:grid-cols-2 xl:grid-cols-3 gap-x-6 gap-y-10">
            <?php // satu kartu per barang. data-nama, data-jenis, data-harga dipakai jQuery untuk cari, filter, dan urutkan ?>
            <?php foreach ($barang as $b):
                $bisa = barang_bisa_dipesan($b, $trip['status']);
                $m = maks_qty($conn, $b, $pembeli_id);
                $jenis = $b['is_temuan'] ? 'temuan' : $b['skema'];
            ?>
                <div class="kartu-barang zoom-foto flex flex-col" data-nama="<?= e(strtolower($b['nama'] . ' ' . $b['deskripsi'])) ?>"
                     data-jenis="<?= $jenis ?>" data-skema="<?= $b['skema'] ?>" data-harga="<?= (float) $b['harga'] ?>">
                    <div class="relative aspect-[4/5] rounded-[22px] overflow-hidden bg-slate-100">
                        <?= gambar_barang($b, 'h-full absolute inset-0') ?>
                        <div class="absolute top-3 left-3 flex flex-wrap gap-1.5">
                            <?php if ($b['is_temuan']): ?>
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-medium bg-orange-500 text-white">Live Jastip</span>
                            <?php endif; ?>
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-medium <?= $b['skema'] === 'dp' ? 'bg-surface/90 text-slate-800' : 'bg-teal-600 text-white' ?>"><?= $b['skema'] === 'dp' ? 'DP 50%' : ($b['is_temuan'] ? 'Wajib lunas' : 'Ready Stock') ?></span>
                        </div>
                    </div>
                    <div class="pt-4 px-1 flex-1 flex flex-col">
                        <h3 class="font-medium leading-snug text-slate-900"><?= e($b['nama']) ?></h3>
                        <p class="text-xs text-slate-500 mt-1 line-clamp-2"><?= e($b['deskripsi']) ?></p>
                        <div class="mt-2 flex items-baseline justify-between gap-2">
                            <p class="font-serif text-2xl text-slate-900"><?= rupiah($b['harga']) ?></p>
                            <p class="text-[11px] text-slate-500 text-right">maks <?= $b['batas_per_pembeli'] ?>/pembeli<?php if ($b['is_temuan']): ?><br>stok <?= sisa_stok_temuan($conn, $b['id']) ?><?php endif; ?></p>
                        </div>
                        <div class="mt-auto pt-4">
                            <?php // 3 kemungkinan tombol: tidak tersedia, harus login sebagai pembeli, atau bisa ditambah ke keranjang ?>
                            <?php if (!$bisa): ?>
                                <button class="btn-outline w-full rounded-full" disabled>Tidak tersedia</button>
                            <?php elseif (sudah_login() && !$is_pembeli): ?>
                                <p class="text-xs text-center text-slate-400">Login sebagai pembeli untuk memesan</p>
                            <?php else: ?>
                                <div class="space-y-2">
                                    <div class="flex w-max items-center rounded-full border border-slate-300 px-1">
                                        <button type="button" class="btn-kurang px-2 py-2 text-slate-500 hover:text-slate-900" aria-label="Kurangi"><i data-lucide="minus" class="w-4 h-4"></i></button>
                                        <input type="number" class="qty w-8 text-center text-sm font-semibold outline-none bg-transparent" value="1" min="1" aria-label="Jumlah">
                                        <button type="button" class="btn-tambah-qty px-2 py-2 text-slate-500 hover:text-slate-900" aria-label="Tambah"><i data-lucide="plus" class="w-4 h-4"></i></button>
                                    </div>
                                    <button type="button" class="btn-keranjang btn-primary rounded-full w-full px-3" data-id="<?= $b['id'] ?>"><i data-lucide="shopping-bag" class="w-4 h-4"></i> Tambah ke keranjang</button>
                                </div>
                                <p class="info-kuota mt-2 text-[11px] text-slate-500 min-h-[1rem]"><?= $is_pembeli ? 'Bisa dipesan maks ' . $m['maks'] . ' pcs' : '' ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <div id="kosong-barang" class="<?= $barang ? 'hidden' : '' ?> mt-6 rounded-[22px] border border-dashed border-slate-300 p-10 text-center text-slate-500">Barang tidak ditemukan.</div>
    </div>

    <!-- Ringkasan keranjang (live via AJAX) -->
    <aside class="lg:sticky lg:top-24 space-y-4">
        <div class="rounded-[24px] bg-slate-50 p-6">
            <div class="flex items-center justify-between">
                <h3 class="font-serif text-2xl flex items-center gap-2 text-slate-900">Keranjang <span id="mini-jumlah" class="text-xs font-normal text-slate-500"></span></h3>
                <button type="button" id="mini-kosongkan" class="hidden text-xs text-rose-600 hover:underline">Kosongkan</button>
            </div>
            <?php // isinya digambar oleh JavaScript di bagian script bawah ?>
            <div id="mini-keranjang" class="mt-3 space-y-2 text-sm"><p class="text-slate-500 text-sm">Memuat...</p></div>
            <div class="mt-4 pt-4 border-t border-slate-100 flex justify-between text-sm">
                <span class="text-slate-500">Subtotal</span><span id="mini-subtotal" class="font-bold">Rp0</span>
            </div>
            <a href="<?= url('keranjang.php') ?>" id="mini-checkout" class="btn-primary rounded-full w-full mt-4 py-3">Lanjut checkout</a>
        </div>
        <div class="rounded-[24px] border border-slate-200 p-6">
            <h3 class="font-serif text-xl text-slate-900">Ongkir flat per zona</h3>
            <ul class="mt-3 space-y-2 text-sm">
                <?php foreach ($zona as $z): ?>
                    <li class="flex justify-between"><span class="text-slate-600"><?= e($z['nama_zona']) ?></span><span class="font-semibold"><?= $z['tarif'] > 0 ? rupiah($z['tarif']) : 'Gratis' ?></span></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="rounded-[24px] p-6 bg-slate-800 text-sm text-slate-100">
            <p class="font-bold flex items-center gap-2"><i data-lucide="shield-check" class="w-4 h-4"></i> Dilindungi rekening bersama</p>
            <p class="mt-1 text-slate-300">Pelunasan bisa berkurang, tapi tidak akan pernah bertambah.</p>
        </div>
    </aside>
</section>
<?php
$login = sudah_login() ? 'true' : 'false';
$script_halaman = <<<JS
<script>
var SUDAH_LOGIN = $login;
JS;
$script_halaman .= <<<'JS'

// Tampilkan ringkasan keranjang (AJAX GET)
// menggambar ulang kotak keranjang dari data JSON, tanpa reload halaman
// [Anggota 3] dari sini sampai sebelum pencarian barang: keranjang dan cek kuota lewat AJAX
// Data dari server berbentuk JSON. Fungsi ini mengubahnya menjadi potongan HTML, lalu menaruhnya ke kotak keranjang dengan .html().
function renderMini(data) {
    var html = '';
    if (!data.items.length) {
        html = '<p class="text-slate-500 text-sm">Keranjang masih kosong.</p>';
    } else {
        // keranjang campur: barang dikelompokkan per trip (nanti jadi 1 order per trip)
        $.each(data.grup, function (g, grup) {
        html += '<p class="' + (g ? 'mt-4 ' : '') + 'text-[11px] uppercase tracking-[0.12em] text-slate-500 flex justify-between gap-2">'
            + '<span class="truncate">' + esc(grup.judul) + '</span><span class="shrink-0">' + esc(grup.tujuan) + '</span></p>';
        // tiap barang bisa dikurangi / ditambah / dihapus (hapus dari keranjang) langsung dari sini
        $.each(grup.items, function (i, it) {
            html += '<div class="mini-item py-2 border-t border-slate-100 first:border-t-0" data-id="' + it.barang_id + '" data-qty="' + it.qty + '">'
                + '<div class="flex justify-between gap-2"><span class="text-slate-700 truncate">' + esc(it.nama) + '</span>'
                + '<button type="button" class="mini-hapus shrink-0 text-slate-400 hover:text-rose-600" title="Hapus dari keranjang" aria-label="Hapus ' + esc(it.nama) + '">✕</button></div>'
                + '<div class="mt-1 flex items-center justify-between">'
                + '<div class="flex items-center border border-slate-300 rounded">'
                + '<button type="button" class="mini-qty px-2 text-slate-600 hover:text-slate-900" data-d="-1" aria-label="Kurangi">−</button>'
                + '<span class="w-7 text-center text-xs font-semibold">' + it.qty + '</span>'
                + '<button type="button" class="mini-qty px-2 text-slate-600 hover:text-slate-900" data-d="1" aria-label="Tambah">+</button></div>'
                + '<span class="font-semibold">' + rupiah(it.subtotal) + '</span></div></div>';
        });
        });
        if (data.jumlah_trip > 1) html += '<p class="mt-3 text-[11px] text-slate-500">Barang dari ' + data.jumlah_trip + ' trip, checkout akan membuat ' + data.jumlah_trip + ' order terpisah.</p>';
    }
    $('#mini-keranjang').html(html);
    $('#mini-subtotal').text(rupiah(data.subtotal));
    $('#mini-jumlah').text(data.jumlah ? '(' + data.jumlah + ')' : '');
    $('#mini-kosongkan').toggleClass('hidden', !data.items.length);
    $('#mini-checkout').toggleClass('pointer-events-none opacity-50', !data.items.length);
    setBadgeKeranjang(data.jumlah);
}
// minta isi keranjang ke server (GET) saat halaman baru dibuka
function muatKeranjang() {
    $.ajax({ url: BASE_URL + 'api/keranjang.php', type: 'GET', dataType: 'json',
        success: function (res) { renderMini(res.data); } });
}

// inti AJAX keranjang: kirim barang ke api/keranjang.php, lalu tampilkan balasannya
// $.ajax punya beberapa bagian: url = alamat tujuan, type = cara kirim, data = isi yang dikirim, success = yang dilakukan saat balasan datang.
function tambahKeKeranjang($btn, ganti) {
    var $kartu = $btn.closest('.kartu-barang');
    var qty = parseInt($kartu.find('.qty').val()) || 1;
    // tombol dimatikan dulu supaya tidak terkirim dua kali kalau diklik cepat
    $btn.prop('disabled', true);
    $.ajax({
        url: BASE_URL + 'api/keranjang.php', type: 'POST', dataType: 'json',
        // data yang dikirim, di PHP dibaca dengan post('aksi'), post('barang_id'), post('qty')
        data: { aksi: 'tambah', barang_id: $btn.data('id'), qty: qty },
        success: function (res) {
            // 200 = berhasil, 401 = belum login, selain itu tampilkan pesan error dari server
            if (res.status === 200) {
                toast(res.message);
                renderMini(res.data);
                $kartu.find('.qty').val(1);
            } else if (res.status === 401) {
                window.location = BASE_URL + 'login.php';
            } else {
                toast(res.message, 'error');
            }
        },
        // jalan kalau server mati atau internet putus
        error: function () { toast('Gagal terhubung ke server.', 'error'); },
        // selalu jalan, berhasil atau gagal → tombol dinyalakan lagi
        complete: function () { $btn.prop('disabled', false); }
    });
}

// Cek sisa kuota via AJAX saat jumlah diubah
var timerCek;
// Begitu jumlah diubah, sisa kuota ditanyakan ke server. Kalau melebihi batas, tulisannya merah dan tombolnya dimatikan.
function cekKuota($kartu) {
    var id = $kartu.find('.btn-keranjang').data('id'), qty = parseInt($kartu.find('.qty').val()) || 1;
    // tunggu 250 ms setelah ketikan terakhir, jadi server tidak ditanya di setiap ketikan (debounce)
    clearTimeout(timerCek);
    timerCek = setTimeout(function () {
        $.ajax({
            url: BASE_URL + 'api/cek_kuota.php', type: 'GET', dataType: 'json', data: { barang_id: id, qty: qty },
            success: function (res) {
                if (res.status !== 200) return;
                $kartu.find('.info-kuota').text(res.message).toggleClass('text-rose-600', !res.data.ok).toggleClass('text-slate-500', res.data.ok);
                $kartu.find('.btn-keranjang').prop('disabled', !res.data.ok);
                if (res.data.sisa_kuota !== null) $('#info-sisa-kuota').text(res.data.sisa_kuota + ' tersisa');
            }
        });
    }, 250);
}

// Ubah / hapus isi keranjang langsung dari kotak keranjang (AJAX POST)
function ubahKeranjang(data) {
    $.ajax({
        url: BASE_URL + 'api/keranjang.php', type: 'POST', dataType: 'json', data: data,
        success: function (res) {
            if (res.status === 200) { renderMini(res.data); toast(res.message, 'info'); }
            else toast(res.message, 'error');
        },
        error: function () { toast('Gagal terhubung ke server.', 'error'); }
    });
}

$(function () {
    muatKeranjang();

    // pakai $(document).on karena tombol ini dibuat belakangan oleh renderMini (event delegation)
    $(document).on('click', '.mini-hapus', function () {
        var $it = $(this).closest('.mini-item');
        if (confirm('Hapus barang ini dari keranjang?')) ubahKeranjang({ aksi: 'hapus', barang_id: $it.data('id') });
    });
    $(document).on('click', '.mini-qty', function () {
        var $it = $(this).closest('.mini-item'), q = parseInt($it.data('qty')) + parseInt($(this).data('d'));
        if (q < 1) {
            if (confirm('Jumlah jadi 0. Hapus barang ini dari keranjang?')) ubahKeranjang({ aksi: 'hapus', barang_id: $it.data('id') });
            return;
        }
        ubahKeranjang({ aksi: 'ubah', barang_id: $it.data('id'), qty: q });
    });
    $('#mini-kosongkan').on('click', function () {
        if (confirm('Kosongkan seluruh keranjang?')) ubahKeranjang({ aksi: 'kosongkan' });
    });

    $('.btn-keranjang').on('click', function () {
        // belum login → diarahkan ke halaman login
        if (!SUDAH_LOGIN) { window.location = BASE_URL + 'login.php'; return; }
        tambahKeKeranjang($(this), false);
    });
    $('.btn-tambah-qty, .btn-kurang').on('click', function () {
        var $kartu = $(this).closest('.kartu-barang'), $q = $kartu.find('.qty');
        var v = (parseInt($q.val()) || 1) + ($(this).hasClass('btn-kurang') ? -1 : 1);
        $q.val(Math.max(1, v));
        if (SUDAH_LOGIN) cekKuota($kartu);
    });
    $('.qty').on('input', function () { if (SUDAH_LOGIN) cekKuota($(this).closest('.kartu-barang')); });

    // Pencarian, filter, dan urutkan barang dengan jQuery
    // [Anggota 2] cocokkan kata pencarian dan jenis barang, lalu tampilkan atau sembunyikan kartunya
    function saring() {
        var kata = $('#cari-barang').val().toLowerCase(), jenis = $('#filter-jenis').val(), n = 0;
        $('.kartu-barang').each(function () {
            var $k = $(this);
            var ok = $k.data('nama').indexOf(kata) > -1 && (!jenis || $k.data('jenis') === jenis || (jenis !== 'temuan' && $k.data('skema') === jenis));
            $k.toggle(ok); if (ok) n++;
        });
        $('#kosong-barang').toggleClass('hidden', n > 0);
    }
    $('#cari-barang').on('keyup', saring);
    $('#filter-jenis').on('change', saring);
    // [Anggota 2] kartu diurutkan berdasarkan harga, lalu dipasang ulang ke grid
    $('#urut-barang').on('change', function () {
        var arah = $(this).val();
        if (!arah) return;
        var kartu = $('.kartu-barang').get().sort(function (a, b) {
            var x = $(a).data('harga'), y = $(b).data('harga');
            return arah === 'murah' ? x - y : y - x;
        });
        $('#grid-barang').append(kartu);
    });
});
</script>
JS;
include 'includes/footer.php';
