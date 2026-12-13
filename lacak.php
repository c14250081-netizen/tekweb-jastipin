<?php
// BAGIAN: Anggota 4
// FUNGSI: halaman publik Lacak Order (tanpa login)
// ALUR: ketik kode order → $.ajax ke api/lacak.php → hasil digambar tanpa reload
// PENJELASAN:
// Halaman ini untuk melihat perjalanan pesanan cukup dengan kode order, tanpa perlu login. Mirip cek resi di ekspedisi.
// Masalah yang diselesaikan: pembeli jastip biasanya terus bertanya "barangku sudah sampai mana?" lewat chat.
// Hasilnya diambil dengan AJAX dari api/lacak.php lalu digambar di halaman yang sama tanpa reload.
require_once 'config/koneksi.php';
// kode bisa datang dari URL (misal dari beranda), jadi langsung dicari
$kode = $_GET['kode'] ?? '';

$judul = 'Lacak Order';
$aktif = 'lacak';
include 'includes/header.php';
?>
<section class="max-w-3xl mx-auto px-4 py-12">
    <div class="text-center">
        <span class="inline-grid place-items-center w-14 h-14 rounded-lg bg-brand-50 text-brand-600"><i data-lucide="radar" class="w-7 h-7"></i></span>
        <h1 class="mt-4 text-3xl font-bold">Lacak Order</h1>
        <p class="text-slate-500 mt-1">Masukkan kode order untuk melihat status terbaru — tanpa perlu tanya jastiper.</p>
    </div>

    <form id="form-lacak" class="mt-8 card p-2 flex gap-2">
        <input id="kode" name="kode" class="input ring-0 focus:ring-0 font-mono uppercase" placeholder="JST-XXXXXX-XXXXX" value="<?= e($kode) ?>" autocomplete="off">
        <button class="btn-primary shrink-0 px-6"><i data-lucide="search" class="w-4 h-4"></i> Lacak</button>
    </form>

    <div id="hasil" class="mt-8"></div>
</section>
<?php
$script_halaman = <<<'JS'
<script>
// Ambil data lacak order via AJAX (tanpa reload halaman)
// tampilkan animasi loading dulu, baru kirim AJAX GET
// Ada 3 kemungkinan hasil: kode ditemukan, kode tidak ditemukan, atau server tidak bisa dihubungi. Ketiganya punya tampilan sendiri.
function lacak(kode) {
    $('#hasil').html('<div class="card p-10 text-center text-slate-400"><div class="w-8 h-8 mx-auto rounded-full border-4 border-brand-200 border-t-brand-600 animate-spin"></div><p class="mt-3 text-sm">Mencari order...</p></div>');
    $.ajax({
        url: BASE_URL + 'api/lacak.php', type: 'GET', dataType: 'json', data: { kode: kode },
        success: function (res) {
            // kode tidak ditemukan → tampilkan pesan dari server
            if (res.status !== 200) {
                $('#hasil').html('<div class="card p-10 text-center fade-in"><p class="mt-2 font-bold">' + esc(res.message) + '</p><p class="text-sm text-slate-500">Periksa kembali kode order kamu.</p></div>');
                return;
            }
            // HTML hasil dirangkai dari data JSON. esc() mencegah isi berbahaya (XSS)
            var d = res.data, html = '';
            html += '<div class="card overflow-hidden fade-in">';
            html += '<div class="p-6 bg-slate-800 text-slate-50 flex flex-wrap justify-between gap-3">';
            html += '<div><p class="text-sm opacity-80">Kode order</p><p class="text-2xl font-bold font-mono">' + esc(d.kode) + '</p><p class="text-sm opacity-90">' + esc(d.trip) + ' · ' + esc(d.jastiper) + '</p></div>';
            html += '<div class="text-right"><p class="text-sm opacity-80">Status</p><p class="text-xl font-bold">' + esc(d.label_status) + '</p><p class="text-xs opacity-80">Dipesan ' + esc(d.tanggal) + '</p></div></div>';
            html += '<div class="p-6 grid sm:grid-cols-3 gap-4 text-sm border-b border-slate-100">';
            html += '<div><p class="text-slate-500 text-xs">Pembeli</p><p class="font-semibold">' + esc(d.pembeli) + '</p></div>';
            html += '<div><p class="text-slate-500 text-xs">Skema</p><p class="font-semibold">' + (d.is_temuan == 1 ? 'Live Jastip (lunas)' : (d.pilihan_bayar === 'dp' ? 'DP 50%' : 'Lunas')) + '</p></div>';
            html += '<div><p class="text-slate-500 text-xs">Resi</p><p class="font-semibold font-mono">' + (d.resi ? esc(d.kurir) + ' ' + esc(d.resi) : '-') + '</p></div></div>';
            html += '<div class="p-6 border-b border-slate-100"><p class="font-bold text-sm mb-2">Barang</p>';
            $.each(d.items, function (i, it) {
                var st = it.status === 'menunggu' ? '' : ' <span class="text-xs text-slate-500">(' + (it.status === 'gagal' ? 'gagal dibeli' : 'dibeli ' + it.qty_dibeli + '/' + it.qty) + ')</span>';
                html += '<p class="text-sm">' + it.qty + '× ' + esc(it.nama) + st + '</p>';
            });
            html += '</div><div class="p-6"><p class="font-bold text-sm mb-4">Riwayat status</p><ul class="timeline space-y-4">';
            // riwayat paling baru di atas, titiknya diberi warna berbeda
            $.each(d.riwayat, function (i, r) {
                html += '<li><span class="absolute left-0 top-1 w-4 h-4 rounded-full ' + (i === 0 ? 'bg-brand-600 ring-4 ring-brand-100' : 'bg-slate-300') + '"></span>'
                    + '<p class="text-sm font-semibold">' + esc(r.label) + ' <span class="font-normal text-xs text-slate-500">· ' + esc(r.waktu) + '</span></p>'
                    + '<p class="text-sm text-slate-600">' + esc(r.keterangan) + '</p></li>';
            });
            html += '</ul></div></div>';
            $('#hasil').html(html);
        },
        error: function () { $('#hasil').html('<div class="toast toast-error">Gagal terhubung ke server.</div>'); }
    });
}

$(function () {
    // preventDefault = form tidak reload halaman
    $('#form-lacak').on('submit', function (e) {
        e.preventDefault();
        var kode = $('#kode').val().trim().toUpperCase();
        if (!kode) { toast('Masukkan kode order.', 'error'); return; }
        // alamat URL ikut berubah, jadi link hasilnya bisa dibagikan
        history.replaceState(null, '', '?kode=' + encodeURIComponent(kode));
        lacak(kode);
    });
    if ($('#kode').val()) lacak($('#kode').val().trim().toUpperCase());
});
</script>
JS;
include 'includes/footer.php';
