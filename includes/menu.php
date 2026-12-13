<?php
// BAGIAN: Anggota 3
// ALUR: baca role dari session → susun daftar menu → hitung angka merah (badge) tiap menu
// PENJELASAN:
// File ini membuat menu samping di dashboard admin dan jastiper. Satu file untuk dua role, isinya dibedakan dengan if.
// Angka kecil di samping menu menunjukkan jumlah pekerjaan yang menunggu, misalnya 3 bukti transfer yang belum dicek.
// Jadi admin langsung tahu apa yang harus dikerjakan tanpa membuka halamannya satu per satu.
// Menu hanya mengatur yang terlihat. Yang benar-benar mengunci halaman adalah cek_login() di baris atas tiap halaman.
// =========================================================
// includes/menu.php — sidebar untuk admin & jastiper
// =========================================================
$role = $_SESSION['role'] ?? '';
// Menu ditulis sebagai array lalu dicetak dengan satu foreach di bawah. Menambah menu baru cukup menambah satu baris di sini.
$menu = [];

// angka di menu = jumlah data yang menunggu tindakan
if ($role === 'admin') {
    $n_user  = (int) db_val($conn, "SELECT COUNT(*) FROM users WHERE role = 'jastiper' AND status = 'menunggu'");
    $n_bayar = (int) db_val($conn, "SELECT COUNT(*) FROM payments WHERE status = 'menunggu'");
    $n_beli  = (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE status = 'dana_ditahan' AND belanja_final = 1 AND foto_status <> 'ditolak'")
             + (int) db_val($conn, "SELECT COUNT(*) FROM pembelian WHERE status = 'menunggu'");
    $n_tarik = (int) db_val($conn, "SELECT COUNT(*) FROM penarikan WHERE status IN ('diajukan','diproses')");
    $n_lapor = (int) db_val($conn, "SELECT COUNT(*) FROM laporan WHERE status = 'menunggu'");
    // format tiap menu: kunci, link, ikon, tulisan, angka
    $menu = [
        ['dashboard', 'admin/dashboard.php', 'layout-dashboard', 'Dashboard', 0],
        ['users', 'admin/users.php', 'users', 'Pengguna & Verifikasi', $n_user],
        ['pembayaran', 'admin/pembayaran.php', 'wallet', 'Verifikasi Pembayaran', $n_bayar],
        ['pembelian', 'admin/pembelian.php', 'receipt', 'Verifikasi Pembelian', $n_beli],
        ['trips', 'admin/trips.php', 'map', 'Semua Trip', 0],
        ['orders', 'admin/orders.php', 'package', 'Semua Order', 0],
        ['penarikan', 'admin/penarikan.php', 'banknote', 'Penarikan Saldo', $n_tarik],
        ['laporan', 'admin/laporan.php', 'shield-alert', 'Laporan & Komplain', $n_lapor],
        ['ulasan', 'admin/ulasan.php', 'star', 'Ulasan', 0],
    ];
} elseif ($role === 'jastiper') {
    $jid = (int) $_SESSION['user_id'];
    $n_kirim = (int) db_val($conn, "SELECT COUNT(*) FROM orders WHERE jastiper_id = ? AND status = 'siap_kirim'", 'i', [$jid]);
    // jastiper hanya melihat menu dan angka miliknya sendiri
    $menu = [
        ['dashboard', 'jastiper/dashboard.php', 'layout-dashboard', 'Dashboard', 0],
        ['trip', 'jastiper/trip.php', 'map', 'Trip Saya', 0],
        ['pesanan', 'jastiper/pesanan.php', 'package', 'Pesanan Masuk', $n_kirim],
        ['pembelian', 'jastiper/pembelian.php', 'receipt', 'Pembelian (Struk)', 0],
        ['saldo', 'jastiper/saldo.php', 'wallet', 'Saldo & Penarikan', 0],
        ['laporan', 'jastiper/laporan.php', 'bar-chart-3', 'Laporan Pendapatan', 0],
        ['profil', 'jastiper.php?id=' . $jid, 'badge-check', 'Profil Publik', 0],
    ];
}
?>
<div id="sidebar-overlay" class="hidden fixed inset-0 bg-slate-900/40 z-30 lg:hidden"></div>
<aside id="sidebar" class="fixed lg:sticky top-16 left-0 z-30 h-[calc(100vh-4rem)] w-64 shrink-0 bg-surface border-r border-slate-200 p-4 overflow-y-auto -translate-x-full lg:translate-x-0 transition-transform">
    <p class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400"><?= $role === 'admin' ? 'Admin Platform' : 'Panel Jastiper' ?></p>
    <nav class="space-y-1">
        <?php // $aktif diisi tiap halaman, menu yang cocok diberi warna ?>
        <?php foreach ($menu as [$key, $href, $ikon, $label, $jml]): ?>
            <a href="<?= url($href) ?>" class="side-link <?= $aktif === $key ? 'side-aktif' : '' ?>">
                <i data-lucide="<?= $ikon ?>" class="w-[18px] h-[18px]"></i>
                <span class="flex-1"><?= $label ?></span>
                <?php if ($jml > 0): ?><span class="px-2 py-0.5 rounded text-[11px] font-bold bg-brand-500 text-white"><?= $jml ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="mt-6 p-4 rounded-lg border border-slate-200 bg-slate-50 text-slate-700">
        <p class="text-xs opacity-80">Rekening Bersama</p>
        <p class="font-bold"><?= REK_PLATFORM_BANK ?> <?= REK_PLATFORM_NO ?></p>
        <p class="text-[11px] opacity-80 mt-1">Dana pembeli ditahan sampai barang diterima.</p>
    </div>
</aside>
