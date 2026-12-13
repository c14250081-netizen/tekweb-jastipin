<?php
// BAGIAN: Anggota 3 (pembayaran), bagian terima barang dan komplain: Anggota 4, ulasan: Anggota 1
// FUNGSI: detail satu pesanan: bayar, ubah jumlah, batal, terima barang, komplain, ulasan
// ALUR: tombol yang muncul tergantung status order → form dikirim ke proses/order.php atau proses/ulasan.php
// PENJELASAN:
// Halaman ini menampilkan satu pesanan secara lengkap: garis status, pembayaran, barang, bukti pembelian, riwayat, dan rincian biaya.
// Isinya berubah mengikuti status. Saat menunggu bayar muncul form bukti transfer, saat dikirim muncul tombol Diterima dan Komplain,
// dan saat selesai muncul form ulasan. Jadi pembeli hanya melihat tombol yang memang boleh dipakai saat itu.
// Tombol yang disembunyikan belum cukup aman, karena itu statusnya dicek lagi di proses/order.php.
require_once 'config/koneksi.php';
$user = cek_login($conn, ['pembeli']);

$id = (int) ($_GET['id'] ?? 0);
// "AND o.pembeli_id = ?" = ganti id di URL tidak bisa membuka order orang lain
$o = db_one($conn, "SELECT o.*, t.judul, t.tujuan, u.nama AS jastiper FROM orders o JOIN trips t ON t.id = o.trip_id JOIN users u ON u.id = o.jastiper_id
    WHERE o.id = ? AND o.pembeli_id = ?", 'ii', [$id, $user['id']]);
if (!$o) {
    set_flash('error', 'Order tidak ditemukan.');
    redirect('pesanan.php');
}
// data lain yang berhubungan dengan order ini: barang, pembayaran, riwayat, ulasan, struk
// Data satu pesanan tersebar di beberapa tabel, jadi diambil satu per satu berdasarkan id order.
$items    = db_all($conn, "SELECT oi.*, b.foto, b.id AS bid FROM order_items oi JOIN barang b ON b.id = oi.barang_id WHERE oi.order_id = ?", 'i', [$id]);
$payments = db_all($conn, "SELECT * FROM payments WHERE order_id = ? ORDER BY created_at DESC", 'i', [$id]);
$logs     = db_all($conn, "SELECT * FROM order_status_log WHERE order_id = ? ORDER BY created_at DESC, id DESC", 'i', [$id]);
$ulasan   = db_one($conn, "SELECT * FROM ulasan WHERE order_id = ?", 'i', [$id]);
$struk    = db_all($conn, "SELECT DISTINCT p.* FROM pembelian p JOIN pembelian_detail d ON d.pembelian_id = p.id
    WHERE p.trip_id = ? AND d.barang_id IN (SELECT barang_id FROM order_items WHERE order_id = ?)", 'ii', [$o['trip_id'], $id]);
$pending  = array_filter($payments, fn($p) => $p['status'] === 'menunggu');
$komplain = db_one($conn, "SELECT * FROM laporan WHERE order_id = ? AND jenis = 'komplain' ORDER BY id DESC LIMIT 1", 'i', [$id]);

// form bayar muncul hanya kalau memang waktunya bayar dan tidak ada bukti yang masih dicek
$perlu_bayar = in_array($o['status'], ['menunggu_bayar', 'barang_dibeli']) && !$pending;
// tagihan sekarang: pelunasan, DP, atau total, tergantung status dan pilihan bayar
$nominal_bayar = $o['status'] === 'barang_dibeli' ? $o['pelunasan'] : ($o['pilihan_bayar'] === 'dp' ? $o['dp'] : $o['total']);
// Bukti bayar sedang dicek admin → tidak bisa dibatalkan
$bisa_batal = ($o['status'] === 'menunggu_bayar' && !$pending) || ($o['status'] === 'dana_ditahan' && !$o['is_temuan'] && !$o['belanja_final']);

// 6 langkah untuk garis status di atas halaman, $idx = posisi sekarang
// array_search mencari urutan status sekarang. Langkah sebelum dan sampai posisi itu diwarnai sebagai tanda sudah dilewati.
$langkah = ['menunggu_bayar' => 'Menunggu Bayar', 'dana_ditahan' => 'Dana Ditahan', 'barang_dibeli' => 'Barang Dibeli', 'siap_kirim' => 'Pelunasan Ditahan', 'dikirim' => 'Dikirim', 'selesai' => 'Selesai'];
$idx = array_search($o['status'], array_keys($langkah));
if ($o['status'] === 'komplain') $idx = 4;

$judul = 'Order ' . $o['kode'];
$aktif = 'pesanan';
include 'includes/header.php';
?>
<section class="max-w-6xl mx-auto px-4 py-8">
    <a href="<?= url('pesanan.php') ?>" class="text-sm text-slate-500 hover:text-brand-600 inline-flex items-center gap-1"><i data-lucide="arrow-left" class="w-4 h-4"></i> Pesanan saya</a>

    <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-2xl font-bold font-mono"><?= e($o['kode']) ?></h1>
                <button type="button" class="salin p-1.5 rounded-lg hover:bg-slate-100" data-teks="<?= e($o['kode']) ?>" title="Salin kode"><i data-lucide="copy" class="w-4 h-4"></i></button>
            </div>
            <p class="text-sm text-slate-500"><?= e($o['judul']) ?> · <a class="text-brand-600" href="<?= url('jastiper.php?id=' . $o['jastiper_id']) ?>"><?= e($o['jastiper']) ?></a> · <?= tgl($o['created_at'], true) ?></p>
        </div>
        <div class="flex items-center gap-2">
            <?= badge($o['status']) ?>
            <?php if ($o['is_temuan']): ?><span class="px-2.5 py-0.5 rounded text-xs font-bold bg-teal-600 text-white">Barang Live Jastip</span><?php endif; ?>
        </div>
    </div>

    <!-- Stepper status -->
    <?php if ($o['status'] !== 'dibatalkan'): ?>
    <div class="mt-6 card p-5 scroll-x">
        <ol class="flex min-w-[640px]">
            <?php $i = 0; foreach ($langkah as $k => $l): $sudah = $idx !== false && $i <= $idx; ?>
                <li class="flex-1 flex flex-col items-center text-center relative">
                    <?php if ($i > 0): ?><span class="absolute top-4 right-1/2 w-full h-0.5 <?= $sudah ? 'bg-brand-500' : 'bg-slate-200' ?>"></span><?php endif; ?>
                    <span class="relative z-10 w-8 h-8 rounded-full grid place-items-center text-xs font-bold <?= $sudah ? 'bg-brand-600 text-white' : 'bg-slate-100 text-slate-400' ?> <?= $i === $idx ? 'ring-4 ring-brand-100' : '' ?>"><?= $sudah && $i < $idx ? '✓' : $i + 1 ?></span>
                    <span class="mt-2 text-xs font-semibold <?= $sudah ? 'text-slate-800' : 'text-slate-400' ?>"><?= $l ?></span>
                </li>
            <?php $i++; endforeach; ?>
        </ol>
        <?php if ($o['status'] === 'komplain'): ?>
            <p class="mt-4 text-sm rounded-md bg-orange-50 text-orange-800 px-4 py-2">Komplain sedang ditinjau admin. Dana pelunasan dibekukan.</p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="mt-6 grid lg:grid-cols-[1fr_360px] gap-6 items-start">
        <div class="space-y-6">
            <!-- Box pembayaran -->
            <?php // [Anggota 3] bagian pembayaran ?>
            <?php // pembeli transfer ke rekening platform (bukan rekening jastiper), lalu mengirim foto bukti atau nomor referensinya di sini ?>
            <?php if ($perlu_bayar): ?>
                <div class="card overflow-hidden ring-2 ring-brand-200">
                    <div class="p-5 bg-slate-800 text-slate-50 flex flex-wrap justify-between gap-3">
                        <div>
                            <p class="text-sm opacity-90"><?= $o['status'] === 'barang_dibeli' ? 'Tagihan pelunasan' : ($o['pilihan_bayar'] === 'dp' ? 'Bayar DP 50%' : 'Bayar lunas') ?></p>
                            <p class="text-3xl font-bold"><?= rupiah($nominal_bayar) ?></p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm opacity-90">Sisa waktu</p>
                            <p class="text-lg font-bold" id="hitung-mundur" data-batas="<?= e(date('c', strtotime($o['batas_bayar']))) ?>">-</p>
                        </div>
                    </div>
                    <div class="p-5 grid md:grid-cols-2 gap-6">
                        <div>
                            <p class="text-sm font-semibold">Transfer ke rekening bersama</p>
                            <div class="mt-2 rounded-md bg-slate-50 ring-1 ring-slate-200 p-4">
                                <p class="text-xs text-slate-500"><?= REK_PLATFORM_BANK ?> a.n. <?= REK_PLATFORM_NAMA ?></p>
                                <div class="flex items-center justify-between">
                                    <p class="text-xl font-bold tracking-wide"><?= REK_PLATFORM_NO ?></p>
                                    <button type="button" class="salin btn-outline btn-sm" data-teks="<?= str_replace(' ', '', REK_PLATFORM_NO) ?>">Salin</button>
                                </div>
                            </div>
                            <p class="mt-3 text-xs text-slate-500">Dana ditahan platform dan baru dicairkan bertahap ke jastiper setelah ada bukti pembelian & barang diterima.</p>
                        </div>
                        <?php // nominal tidak dikirim dari form, proses/order.php mengambilnya sendiri dari database ?>
                        <form method="POST" action="<?= url('proses/order.php') ?>" enctype="multipart/form-data" class="space-y-3">
                            <input type="hidden" name="aksi" value="bayar">
                            <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                            <div class="grid grid-cols-2 gap-2">
                                <input class="input" name="bank_pengirim" placeholder="Bank pengirim" required>
                                <input class="input" name="nama_pengirim" placeholder="Nama pengirim" value="<?= e($user['nama']) ?>" required>
                            </div>
                            <input class="input" name="no_referensi" placeholder="No. referensi transfer">
                            <label class="block rounded-md border-2 border-dashed border-slate-300 p-3 text-center text-sm text-slate-500 cursor-pointer hover:border-brand-400">
                                <i data-lucide="upload" class="w-4 h-4 inline"></i> Upload bukti transfer (opsional)
                                <input type="file" name="bukti" accept="image/*" class="hidden" data-preview="#prev-bukti">
                                <img id="prev-bukti" class="hidden mt-2 max-h-32 mx-auto rounded-lg">
                            </label>
                            <button class="btn-primary w-full">Kirim bukti pembayaran</button>
                        </form>
                    </div>
                </div>
            <?php elseif ($pending): ?>
                <div class="card p-5 flex gap-3 items-start bg-sky-50 ring-sky-200">
                    <i data-lucide="hourglass" class="w-5 h-5 text-sky-600 mt-0.5"></i>
                    <div class="text-sm text-sky-900"><b>Pembayaran sedang diverifikasi admin.</b><br>Kami akan memperbarui status secara otomatis setelah transfer dicek.</div>
                </div>
            <?php endif; ?>

            <!-- Item -->
            <div class="card">
                <div class="px-5 py-4 border-b border-slate-100 flex justify-between items-center">
                    <h2 class="font-bold">Barang dipesan</h2>
                    <?php if ($o['status'] === 'menunggu_bayar' && !$pending): ?>
                        <button type="button" id="btn-ubah-qty" class="btn-ghost btn-sm"><i data-lucide="pencil" class="w-3.5 h-3.5"></i> Ubah jumlah</button>
                    <?php endif; ?>
                </div>
                <form method="POST" action="<?= url('proses/order.php') ?>" id="form-qty">
                    <input type="hidden" name="aksi" value="ubah_qty">
                    <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                    <div class="divide-y divide-slate-100">
                        <?php foreach ($items as $it): ?>
                            <div class="p-5 flex gap-4 items-center">
                                <div class="w-16 h-16 rounded-md overflow-hidden shrink-0"><?= gambar_barang(['id' => $it['bid'], 'nama' => $it['nama'], 'foto' => $it['foto']], 'h-16') ?></div>
                                <div class="flex-1">
                                    <p class="font-semibold"><?= e($it['nama']) ?></p>
                                    <p class="text-xs text-slate-500">
                                        <span class="qty-teks"><?= $it['qty'] ?></span>
                                        <input type="number" name="qty[<?= $it['id'] ?>]" value="<?= $it['qty'] ?>" min="0" max="<?= $it['qty'] ?>" class="qty-input hidden w-16 input py-1 inline">
                                        × <?= rupiah($it['harga']) ?>
                                        <?php if ($o['belanja_final']): ?> · dibeli <?= $it['qty_dibeli'] ?>/<?= $it['qty'] ?><?php endif; ?>
                                    </p>
                                    <?php if ($it['catatan']): ?><p class="mt-1 text-xs text-slate-600"><span class="text-slate-400">Catatan:</span> <?= e($it['catatan']) ?></p><?php endif; ?>
                                </div>
                                <div class="text-right">
                                    <p class="font-bold"><?= rupiah($it['harga'] * $it['qty']) ?></p>
                                    <?php if ($it['status'] !== 'menunggu'): ?><div class="mt-1"><?= badge($it['status']) ?></div><?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div id="aksi-qty" class="hidden px-5 pb-5 flex gap-2 justify-end">
                        <button type="button" id="batal-ubah" class="btn-outline btn-sm">Batal</button>
                        <button class="btn-primary btn-sm">Simpan jumlah</button>
                    </div>
                </form>
            </div>

            <!-- Bukti pembelian (struk + foto order) -->
            <?php // pembeli bisa melihat struk toko dan foto barangnya sendiri, jadi yakin barangnya memang sudah dibeli ?>
            <?php if ($o['foto_bukti'] || $struk): ?>
                <div class="card p-5">
                    <h2 class="font-bold">Bukti pembelian</h2>
                    <div class="mt-4 grid sm:grid-cols-3 gap-4">
                        <?php if ($o['foto_bukti']): ?>
                            <a href="<?= e(foto_url($o['foto_bukti'])) ?>" target="_blank" class="block">
                                <img src="<?= e(foto_url($o['foto_bukti'])) ?>" class="h-36 w-full object-cover rounded-md ring-1 ring-slate-200">
                                <p class="text-xs mt-1 text-slate-500">Foto barang berlabel kode order · <?= badge($o['foto_status']) ?></p>
                            </a>
                        <?php endif; ?>
                        <?php foreach ($struk as $s): ?>
                            <a href="<?= e(foto_url($s['foto_struk'])) ?>" target="_blank" class="block">
                                <?php if ($s['foto_struk']): ?><img src="<?= e(foto_url($s['foto_struk'])) ?>" class="h-36 w-full object-cover rounded-md ring-1 ring-slate-200"><?php else: ?><div class="h-36 rounded-md bg-slate-100 grid place-items-center text-slate-400"><i data-lucide="receipt"></i></div><?php endif; ?>
                                <p class="text-xs mt-1 text-slate-500">Struk <?= e($s['nama_toko']) ?> · <?= rupiah($s['total_struk']) ?></p>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Ulasan -->
            <?php // [Anggota 1] ulasan: klik bintang = angka rating disimpan di input hidden ?>
            <?php // form ulasan hanya muncul setelah pesanan selesai, jadi setiap ulasan pasti dari pembeli sungguhan ?>
            <?php if ($o['status'] === 'selesai'): ?>
                <div id="ulasan" class="card p-5">
                    <h2 class="font-bold"><?= $ulasan ? 'Ulasan kamu' : 'Beri rating & ulasan' ?></h2>
                    <form method="POST" action="<?= url('proses/ulasan.php') ?>" class="mt-3 space-y-3">
                        <input type="hidden" name="aksi" value="simpan">
                        <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                        <input type="hidden" name="rating" id="rating" value="<?= (int) ($ulasan['rating'] ?? 5) ?>">
                        <div id="pilih-bintang" class="flex gap-1 text-3xl cursor-pointer select-none">
                            <?php for ($b = 1; $b <= 5; $b++): ?><span data-n="<?= $b ?>" class="bintang <?= $b <= ($ulasan['rating'] ?? 5) ? 'text-amber-400' : 'text-slate-300' ?>">★</span><?php endfor; ?>
                        </div>
                        <textarea name="komentar" class="input" rows="3" placeholder="Ceritakan pengalamanmu dengan jastiper ini..."><?= e($ulasan['komentar'] ?? '') ?></textarea>
                        <button class="btn-primary"><?= $ulasan ? 'Perbarui ulasan' : 'Kirim ulasan' ?></button>
                    </form>
                </div>
            <?php endif; ?>

            <!-- Timeline -->
            <div class="card p-5">
                <h2 class="font-bold">Riwayat status</h2>
                <ul class="timeline mt-4 space-y-4">
                    <?php // [Anggota 4] riwayat dari tabel order_status_log, terbaru di atas ?>
                    <?php foreach ($logs as $i => $l): ?>
                        <li>
                            <span class="absolute left-0 top-1 w-4 h-4 rounded-full <?= $i === 0 ? 'bg-brand-600 ring-4 ring-brand-100' : 'bg-slate-300' ?>"></span>
                            <div class="flex flex-wrap items-center gap-2"><?= badge($l['status']) ?><span class="text-xs text-slate-500"><?= tgl($l['created_at'], true) ?></span></div>
                            <p class="text-sm text-slate-700 mt-1"><?= e($l['keterangan']) ?></p>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <!-- Sidebar ringkasan -->
        <aside class="space-y-4 lg:sticky lg:top-24">
            <div class="card p-5 text-sm space-y-2">
                <h2 class="font-bold text-base mb-2">Rincian biaya</h2>
                <div class="flex justify-between"><span class="text-slate-500">Subtotal</span><span><?= rupiah($o['subtotal']) ?></span></div>
                <div class="flex justify-between"><span class="text-slate-500">Ongkir (<?= e($o['nama_zona']) ?>)</span><span><?= rupiah($o['ongkir']) ?></span></div>
                <div class="flex justify-between font-bold text-base pt-2 border-t border-slate-100"><span>Total</span><span><?= rupiah($o['total']) ?></span></div>
                <?php if ($o['skema'] === 'dp'): ?>
                    <div class="flex justify-between"><span class="text-slate-500">DP 50% subtotal</span><span><?= rupiah($o['dp']) ?></span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Pelunasan awal</span><span><?= rupiah($o['total'] - $o['dp']) ?></span></div>
                <?php endif; ?>
                <div class="pt-2 border-t border-dashed border-slate-200 space-y-2">
                    <div class="flex justify-between"><span class="text-slate-500">Pilihan bayar</span><span class="font-semibold"><?= $o['pilihan_bayar'] === 'dp' ? 'DP 50%' : 'Lunas' ?></span></div>
                    <div class="flex justify-between"><span class="text-slate-500">Sudah dibayar</span><span class="font-semibold text-teal-600"><?= rupiah($o['dibayar']) ?></span></div>
                    <?php if ($o['refund'] > 0): ?><div class="flex justify-between"><span class="text-slate-500">Refund ke kamu</span><span class="font-semibold text-sky-600"><?= rupiah($o['refund']) ?></span></div><?php endif; ?>
                    <?php if ($o['kompensasi'] > 0): ?><div class="flex justify-between"><span class="text-slate-500">DP hangus</span><span class="font-semibold text-rose-600"><?= rupiah($o['kompensasi']) ?></span></div><?php endif; ?>
                    <?php if ($o['status'] === 'barang_dibeli'): ?><div class="flex justify-between"><span class="text-slate-500">Sisa pelunasan</span><span class="font-bold text-brand-700"><?= rupiah($o['pelunasan']) ?></span></div><?php endif; ?>
                </div>
            </div>

            <div class="card p-5 text-sm">
                <h2 class="font-bold text-base mb-2">Pengiriman</h2>
                <p class="font-semibold"><?= e($o['nama_penerima']) ?> · <?= e($o['hp_penerima']) ?></p>
                <p class="text-slate-500"><?= nl2br(e($o['alamat'])) ?></p>
                <?php if ($o['catatan']): ?><p class="mt-2 text-xs text-slate-500">Catatan: <?= e($o['catatan']) ?></p><?php endif; ?>
                <?php if ($o['resi']): ?>
                    <div class="mt-3 rounded-md bg-cyan-50 ring-1 ring-cyan-200 p-3">
                        <p class="text-xs text-cyan-700"><?= e($o['kurir']) ?></p>
                        <p class="font-mono font-bold"><?= e($o['resi']) ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card p-5 space-y-2">
                <?php // [Anggota 4] konfirmasi diterima (tahap 2 cair) atau komplain (dana dibekukan) ?>
                <?php if ($o['status'] === 'dikirim'): ?>
                    <form method="POST" action="<?= url('proses/order.php') ?>" data-confirm="Pastikan barang sudah kamu terima dengan baik. Dana tahap 2 akan dicairkan ke jastiper. Lanjutkan?">
                        <input type="hidden" name="aksi" value="terima"><input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                        <button class="btn-success w-full"><i data-lucide="package-check" class="w-4 h-4"></i> Konfirmasi diterima</button>
                    </form>
                    <p class="text-[11px] text-slate-500 text-center">Otomatis dikonfirmasi <?= AUTO_TERIMA_HARI ?> hari setelah dikirim.</p>
                    <button type="button" id="btn-komplain" class="btn-outline w-full text-orange-600"><i data-lucide="message-square-warning" class="w-4 h-4"></i> Ajukan komplain</button>
                    <form id="form-komplain" method="POST" action="<?= url('proses/order.php') ?>" class="hidden space-y-2 pt-2">
                        <input type="hidden" name="aksi" value="komplain"><input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                        <input class="input" name="judul" placeholder="Judul masalah, mis. barang rusak" required>
                        <textarea class="input" name="isi" rows="3" placeholder="Jelaskan masalahnya..." required></textarea>
                        <button class="btn-pink w-full" onclick="return confirm('Kirim komplain? Dana akan dibekukan sampai admin memutuskan.')">Kirim komplain</button>
                    </form>
                <?php endif; ?>
                <?php // [Anggota 3] batal oleh pembeli ?>
                <?php if ($bisa_batal): ?>
                    <form method="POST" action="<?= url('proses/order.php') ?>" data-confirm="<?= $o['status'] === 'menunggu_bayar' ? 'Batalkan order ini? (gratis karena belum membayar)' : 'Pembayaran sudah diverifikasi. DP ' . rupiah(round($o['subtotal'] * PERSEN_DP)) . ' akan HANGUS sebagai kompensasi jastiper. Tetap batalkan?' ?>">
                        <input type="hidden" name="aksi" value="batal"><input type="hidden" name="order_id" value="<?= $o['id'] ?>">
                        <button class="btn-outline w-full text-rose-600"><i data-lucide="x-circle" class="w-4 h-4"></i> Batalkan order</button>
                    </form>
                <?php elseif ($o['status'] === 'menunggu_bayar' && $pending): ?>
                    <p class="text-xs text-slate-500 text-center leading-relaxed">Bukti pembayaran sedang diverifikasi admin, jadi order tidak bisa dibatalkan.</p>
                <?php endif; ?>
                <a href="<?= url('lacak.php?kode=' . urlencode($o['kode'])) ?>" class="btn-ghost w-full"><i data-lucide="radar" class="w-4 h-4"></i> Halaman lacak publik</a>
                <a href="<?= url('laporan_saya.php?terlapor=' . $o['jastiper_id'] . '&order=' . $o['id']) ?>" class="btn-ghost w-full text-slate-500"><i data-lucide="flag" class="w-4 h-4"></i> Laporkan jastiper</a>
                <?php if ($komplain): ?>
                    <div class="mt-2 text-xs rounded-md bg-orange-50 p-3 text-orange-900">
                        <p class="font-bold">Komplain: <?= e($komplain['judul']) ?> <?= badge($komplain['status']) ?></p>
                        <?php if ($komplain['catatan_admin']): ?><p class="mt-1">Keputusan admin: <?= e($komplain['catatan_admin']) ?></p><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </aside>
    </div>
</section>
<?php
$script_halaman = <<<'JS'
<script>
$(function () {
    // hitung mundur batas pembayaran
    var $hm = $('#hitung-mundur');
    if ($hm.length) {
        var batas = new Date($hm.data('batas'));
        // selisih batas waktu dan sekarang, ditampilkan ulang setiap detik
        var tick = function () {
            var s = batas - new Date();
            if (s <= 0) { $hm.text('Waktu habis'); return; }
            var j = Math.floor(s / 3600000), m = Math.floor(s % 3600000 / 60000), d = Math.floor(s % 60000 / 1000);
            $hm.text((j > 23 ? Math.floor(j / 24) + 'h ' + (j % 24) + 'j ' : j + 'j ') + m + 'm ' + d + 'd');
        };
        tick(); setInterval(tick, 1000);
    }
    // salin teks
    $('.salin').on('click', function () {
        var t = $(this).data('teks');
        if (navigator.clipboard) navigator.clipboard.writeText(t);
        toast('Disalin: ' + t, 'info');
    });
    // toggle form ubah jumlah & komplain
    $('#btn-ubah-qty, #batal-ubah').on('click', function () {
        $('.qty-input, #aksi-qty').toggleClass('hidden');
        $('.qty-teks').toggleClass('hidden');
    });
    $('#form-qty').on('submit', function () { return confirm('Simpan perubahan jumlah? Jumlah 0 = item dihapus.'); });
    $('#btn-komplain').on('click', function () { $('#form-komplain').slideToggle(150); });
    // pilih bintang rating
    // [Anggota 1] saat mouse lewat, bintang menyala sampai yang ditunjuk. Saat diklik, nilainya disimpan
    $('#pilih-bintang .bintang').on('click mouseenter', function (e) {
        var n = $(this).data('n');
        $('#pilih-bintang .bintang').each(function () { $(this).toggleClass('text-amber-400', $(this).data('n') <= n).toggleClass('text-slate-300', $(this).data('n') > n); });
        if (e.type === 'click') $('#rating').val(n);
    });
    $('#pilih-bintang').on('mouseleave', function () {
        var n = $('#rating').val();
        $('#pilih-bintang .bintang').each(function () { $(this).toggleClass('text-amber-400', $(this).data('n') <= n).toggleClass('text-slate-300', $(this).data('n') > n); });
    });
});
</script>
JS;
include 'includes/footer.php';
