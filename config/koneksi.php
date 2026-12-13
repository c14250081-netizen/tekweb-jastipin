<?php
// =========================================================
// config/koneksi.php — koneksi database & konfigurasi global
// Di-include oleh SEMUA halaman, proses, dan api.
// =========================================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
date_default_timezone_set('Asia/Jakarta');

// ---- Pengaturan database (sesuaikan dengan XAMPP / Laragon) ----
$db_host = 'localhost';
$db_user = 'root';
$db_pass = '';
$db_name = 'jastipin';

// ---- Class (OOP) ----
require_once __DIR__ . '/../classes/Database.php';
require_once __DIR__ . '/../classes/Model.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Trip.php';
require_once __DIR__ . '/../classes/Order.php';
require_once __DIR__ . '/../classes/Alamat.php';
require_once __DIR__ . '/../classes/Keranjang.php';
require_once __DIR__ . '/../classes/Auth.php';

try {
    // Membuat object Database → constructor langsung membuka koneksi
    $db = new Database($db_host, $db_user, $db_pass, $db_name);
    $conn = $db->getKoneksi();   // object mysqli, tetap tersedia untuk kode lama
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    die('<div style="font-family:sans-serif;padding:40px;max-width:560px;margin:auto">
        <h2>Koneksi database gagal</h2>
        <p>Pastikan MySQL sudah berjalan dan database <b>jastipin</b> sudah di-import dari
        <code>database/jastipin.sql</code>.</p><p style="color:#b91c1c">' . htmlspecialchars($e->getMessage()) . '</p></div>');
}

// ---- BASE_URL otomatis (misal: /tekweb_jastipIn/) ----
$__root = str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
$__app  = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
$__base = ($__root !== '' && stripos($__app, $__root) === 0) ? substr($__app, strlen($__root)) : '';
define('BASE_URL', rtrim($__base, '/') . '/');
define('ROOT_PATH', __DIR__ . '/..');

// ---- Aturan bisnis (bisa disesuaikan kelompok) ----
define('PERSEN_DP', 0.5);            // DP = 50% subtotal
define('BIAYA_LAYANAN', 0.03);       // 3% subtotal, dipotong saat pencairan tahap 2
define('BATAS_DP_JAM', 24);          // batas bayar DP / order skema DP
define('BATAS_TEMUAN_JAM', 2);       // batas bayar Barang Live Jastip
define('BATAS_PELUNASAN_HARI', 3);   // batas pelunasan setelah barang dibeli
define('AUTO_TERIMA_HARI', 3);       // konfirmasi otomatis setelah dikirim
define('MAKS_ORDER_BELUM_BAYAR', 3);

// Rekening bersama platform (simulasi)
define('REK_PLATFORM_BANK', 'BCA');
define('REK_PLATFORM_NO', '888 0123 456');
define('REK_PLATFORM_NAMA', 'PT JastipIn Rekber Indonesia');

require_once __DIR__ . '/../includes/fungsi.php';

// ---- Object yang dipakai di semua halaman ----
$userModel  = new User($db);
$tripModel  = new Trip($db);
$orderModel = new Order($db);
$alamatModel = new Alamat($db);
$keranjangModel = new Keranjang($db);
$auth       = new Auth($userModel);

// Proses otomatis (batal otomatis, tutup PO, konfirmasi otomatis, dst.)
jalankan_otomatis($conn);

// Keranjang pembeli diambil dari database setiap request, jadi tetap ada
// walaupun logout lalu login lagi (atau login di browser lain).
if ($auth->sudahLogin() && $auth->role() === User::ROLE_PEMBELI) {
    $_SESSION['keranjang'] = ['items' => $keranjangModel->ambil($auth->id())];
}
