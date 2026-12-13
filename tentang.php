<?php
// BAGIAN: Anggota 3
// FUNGSI: halaman Cara Kerja: alur pesanan, rekening bersama, contoh perhitungan
// ALUR: isinya tetap (tidak memakai query sendiri), angka biaya diambil dari konstanta di config/koneksi.php
// PENJELASAN:
// Halaman ini menjelaskan cara kerja JastipIn ke pengunjung: masalah jasa titip saat ini, alur pesanan, dan contoh perhitungan uangnya.
// Masalah utamanya: jastip biasa dicatat manual lewat chat dan uangnya ditransfer langsung ke rekening pribadi, jadi rawan salah catat dan penipuan.
// Solusinya rekening bersama: uang pembeli ditahan platform dulu, lalu cair ke jastiper dalam dua tahap setelah ada bukti.
require_once 'config/koneksi.php';
$judul = 'Cara Kerja JastipIn';
$aktif = 'tentang';
include 'includes/header.php';
?>
<section class="bg-slate-800 text-slate-50">
    <div class="max-w-5xl mx-auto px-4 py-14 text-center">
        <h1 class="text-3xl lg:text-4xl font-bold">Kenapa JastipIn?</h1>
        <p class="mt-3 text-slate-200 max-w-2xl mx-auto">Jastip masih banyak dikelola lewat DM dan spreadsheet. JastipIn merapikan proses dari open PO sampai barang diterima, sekaligus melindungi uang pembeli dengan rekening bersama.</p>
    </div>
</section>

<section class="max-w-5xl mx-auto px-4 py-12 space-y-12">
    <!-- Latar belakang -->
    <div>
        <h2 class="text-2xl font-bold">Latar belakang</h2>
        <div class="mt-5 grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php // isi kartu ditulis sebagai array, lalu dicetak dengan foreach supaya HTML tidak berulang ?>
            <?php // array berisi ikon, judul, dan isi. Menambah kartu baru cukup menambah satu baris di array ini ?>
            <?php foreach ([
                ['file-spreadsheet', 'Pencatatan berantakan', 'Ratusan titipan, DP, dan pelunasan dicatat manual dari chat — rawan salah catat.'],
                ['message-circle-question', 'Status tidak jelas', 'Pembeli berulang kali bertanya "barangku gimana?" dan jastiper kewalahan.'],
                ['trending-up', 'Harga berubah-ubah', 'Tagihan pelunasan baru diketahui setelah jastiper belanja.'],
                ['alert-triangle', 'Risiko penipuan', 'Uang ditransfer langsung ke rekening pribadi jastiper tanpa perlindungan.'],
                ['user-x', 'Sulit memilih jastiper', 'Testimoni di media sosial bisa dipalsukan, rekam jejak tidak tercatat.'],
            ] as [$ik, $jd, $ds]): ?>
                <div class="card p-5">
                    <i data-lucide="<?= $ik ?>" class="w-6 h-6 text-brand-500"></i>
                    <p class="mt-3 font-bold"><?= $jd ?></p>
                    <p class="text-sm text-slate-500 mt-1"><?= $ds ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- Alur status -->
    <div>
        <h2 class="text-2xl font-bold">Alur pesanan & rekening bersama</h2>
        <div class="mt-5 grid md:grid-cols-[1fr_300px] gap-6 items-start">
            <ol class="space-y-3">
                <?php foreach ([
                    ['menunggu_bayar', 'Checkout, bayar DP 50% (24 jam) atau lunas. Barang Live Jastip wajib lunas dalam 2 jam.'],
                    ['dana_ditahan', 'Admin memverifikasi transfer. Dana ditahan platform, kuota terkunci.'],
                    ['barang_dibeli', 'Jastiper upload struk & foto berlabel kode order. Tahap 1 (50% item berhasil) cair.'],
                    ['siap_kirim', 'Pembeli melunasi dalam 3 hari. Pelunasan bisa berkurang, tidak pernah bertambah.'],
                    ['dikirim', 'Jastiper input nomor resi.'],
                    ['selesai', 'Pembeli klik Diterima (atau otomatis 3 hari). Tahap 2 cair dikurangi biaya layanan ' . (BIAYA_LAYANAN * 100) . '%.'],
                ] as $i => [$st, $ds]): ?>
                    <li class="card p-4 flex gap-4 items-start">
                        <span class="w-8 h-8 rounded-full bg-brand-600 text-white grid place-items-center text-sm font-bold shrink-0"><?= $i + 1 ?></span>
                        <div><?= badge($st) ?><p class="text-sm text-slate-600 mt-1"><?= $ds ?></p></div>
                    </li>
                <?php endforeach; ?>
            </ol>
            <div class="space-y-3">
                <p class="text-sm font-bold text-slate-500 uppercase tracking-wide">Kondisi khusus</p>
                <div class="card p-4 ring-amber-300 bg-amber-50"><p class="font-bold text-sm">Batal otomatis</p><p class="text-xs text-slate-600">Lewat tenggat bayar → kuota kembali ke trip.</p></div>
                <div class="card p-4 ring-amber-300 bg-amber-50"><p class="font-bold text-sm">Refund item gagal</p><p class="text-xs text-slate-600">Barang habis → DP item dikembalikan (atau 100% bila sudah lunas).</p></div>
                <div class="card p-4 ring-amber-300 bg-amber-50"><p class="font-bold text-sm">Komplain</p><p class="text-xs text-slate-600">Dana dibekukan, admin memutuskan refund atau cair.</p></div>
            </div>
        </div>
    </div>

    <!-- Contoh perhitungan -->
    <div class="card p-6">
        <h2 class="text-xl font-bold">Contoh perhitungan</h2>
        <div class="mt-4 grid md:grid-cols-2 gap-6 text-sm">
            <table class="tabel">
                <tbody>
                    <tr><td>Kit Kat Matcha, 2 × Rp60.000</td><td class="text-right">Rp120.000</td></tr>
                    <tr><td>Sunscreen Anessa, 1 × Rp150.000</td><td class="text-right">Rp150.000</td></tr>
                    <tr><td class="font-semibold">Subtotal</td><td class="text-right font-semibold">Rp270.000</td></tr>
                    <tr><td>Ongkir zona Pulau Jawa</td><td class="text-right">Rp20.000</td></tr>
                    <tr><td class="font-bold">Total</td><td class="text-right font-bold">Rp290.000</td></tr>
                    <tr><td>DP (50% × subtotal)</td><td class="text-right">Rp135.000</td></tr>
                    <tr><td>Pelunasan (total − DP)</td><td class="text-right">Rp155.000</td></tr>
                </tbody>
            </table>
            <div class="space-y-3">
                <div class="rounded-md bg-teal-50 p-4 ring-1 ring-teal-200">
                    <p class="font-bold text-teal-800">Uang diterima jastiper</p>
                    <p>Tahap 1: Rp135.000</p>
                    <p>Tahap 2: Rp155.000 − biaya layanan Rp8.100 = Rp146.900</p>
                    <p class="font-semibold">Total Rp281.900 · Platform Rp8.100</p>
                </div>
                <div class="rounded-md bg-sky-50 p-4 ring-1 ring-sky-200">
                    <p class="font-bold text-sky-800">Jika sunscreen habis</p>
                    <p>DP sunscreen Rp75.000 dikembalikan. Pelunasan turun jadi Rp80.000.</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Manfaat -->
    <div>
        <h2 class="text-2xl font-bold">Manfaat</h2>
        <div class="mt-5 grid md:grid-cols-3 gap-4">
            <?php foreach ([
                ['shopping-bag', 'Pembeli', 'Uang aman sampai barang diterima, total diketahui sejak checkout, status bisa dilacak sendiri, pilih jastiper dari rating asli.'],
                ['plane', 'Jastiper', 'Pesanan, pembayaran, dan kuota tercatat otomatis. Daftar Belanja otomatis. Badge & rekam jejak membangun kepercayaan. Modal terbantu tahap 1.'],
                ['building-2', 'Platform', 'Pendapatan dari biaya layanan serta data trip & transaksi untuk menjaga kualitas jastiper.'],
            ] as [$ik, $jd, $ds]): ?>
                <div class="card p-5">
                    <i data-lucide="<?= $ik ?>" class="w-6 h-6 text-brand-600"></i>
                    <p class="mt-3 font-bold"><?= $jd ?></p>
                    <p class="text-sm text-slate-500 mt-1"><?= $ds ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="text-center">
        <a href="<?= url('index.php') ?>" class="btn-primary">Mulai jelajah trip</a>
    </div>
</section>
<?php include 'includes/footer.php'; ?>
