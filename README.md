# JastipIn — Platform Jasa Titip dengan Rekening Bersama

Proyek Teknologi Web: **HTML, Tailwind CSS (CDN), JavaScript, jQuery, AJAX, PHP native, MySQL** — tanpa framework.

## Cara menjalankan (XAMPP)

1. Salin folder `tekweb_jastipIn` ke `C:\xampp\htdocs\`.
2. Jalankan **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Buka `http://localhost/phpmyadmin` → tab **Import** → pilih `database/jastipin.sql` → **Go**.
   (Database `jastipin` dibuat otomatis beserta data demo.)
4. Buka `http://localhost/tekweb_jastipIn/`.

Kalau user/password MySQL berbeda, ubah di `config/koneksi.php`.

### Akun demo (password semua: `password123`)

| Role | Email | Keterangan |
|---|---|---|
| Admin | admin@jastipin.id | verifikasi semua |
| Jastiper | rina@jastipin.id | badge **Terpercaya** (5 trip selesai, rating 4,8) |
| Jastiper | kevin@jastipin.id | trip Bangkok sedang **Berangkat** (ada Barang Live Jastip) |
| Jastiper | dimas@jastipin.id | **menunggu verifikasi** admin |
| Pembeli | budi@jastipin.id | punya order `JST-DEMO-0001` (DP menunggu verifikasi) |
| Pembeli | sari@jastipin.id | punya order `JST-DEMO-0002` (dana ditahan) |

## Struktur folder

```
config/koneksi.php      membuat object Database/User/Trip/Order/Auth + aturan bisnis (DP 50%, biaya 3%)
classes/                class OOP: Database, Model (induk), User/Trip/Order (turunan), Auth
includes/               header.php, menu.php (sidebar), footer.php, auth.php (cek role), fungsi.php (logika bisnis)
api/                    endpoint JSON {status, message, data} untuk AJAX
  cek_kuota.php         cek sisa kuota / stok Barang Live Jastip
  keranjang.php         keranjang di SESSION (GET lihat, POST tambah/ubah/hapus)
  lacak.php             Lacak Order tanpa reload
  trip_status.php       ubah status trip tanpa reload
  resi.php              input resi tanpa reload
  dashboard.php         data dashboard admin & jastiper
proses/                 handler form POST (CREATE / UPDATE / DELETE)
admin/                  panel admin platform
jastiper/               panel jastiper
*.php (root)            halaman publik & pembeli
assets/js/app.js        fungsi JS/jQuery bersama (toast, filter tabel, confirm, tab)
assets/js/dashboard.js  render dashboard dari AJAX
database/jastipin.sql   skema + data demo
uploads/                foto barang, bukti bayar, struk, foto order, bukti transfer
```

Aturan materi kelas yang dipenuhi: READ memakai GET; CREATE/UPDATE/DELETE memakai POST;
hapus/batal selalu lewat `confirm()`; koneksi dipisah di `config/koneksi.php`; header & menu
di-`include`; query memakai **mysqli prepared statement**; login memakai `$_SESSION` dan logout `session_destroy()`.

## Penerapan PHP OOP & Auth (materi 12)

| Materi | Penerapan di proyek |
|---|---|
| Class & object | `classes/*.php`, dibuat di `config/koneksi.php`: `$db = new Database(...)`, `$userModel = new User($db)`, `$auth = new Auth($userModel)` |
| Constructor | `Database::__construct()` membuka koneksi, `Model::__construct(Database $db)`, `Auth::__construct()` memulai session |
| Destructor | `Database::__destruct()` menutup koneksi di akhir script |
| Access modifier | `private $conn` (Database), `protected $db`, `protected $tabel` (Model), `private function hashPassword()` (User), method `public` lainnya |
| Inheritance | `abstract class Model`, lalu `User extends Model`, `Trip extends Model`, `Order extends Model` (mewarisi `find()`, `all()`, `create()`, `update()`, `delete()`) |
| Constants | `Database::CHARSET`, `User::ROLE_ADMIN`, `User::STATUS_AKTIF`, `Trip::ALUR`, `Order::STATUS_KOMPLAIN`, plus `define()` di koneksi.php |
| DRY: query generik | `$db->insert('laporan', [...])`, `$db->update('ulasan', [...], ['id' => 1])`, `$db->delete('ulasan', ['id' => 1])`, `$db->select('trips', [...])` |
| Session untuk login | `login.php` → `$auth->login()` membuat `$_SESSION`; `cek_login()` → `$auth->wajibLogin([...role])` di atas tiap halaman; `logout.php` → `$auth->logout()` |

Halaman yang langsung memakai object: `login.php`, `logout.php`, `register.php`, `profil.php`, `proses/laporan.php`, `proses/ulasan.php`, `proses/trip.php` (zona ongkir), `proses/admin.php` (status akun), `proses/order.php` (komplain), `api/trip_status.php`.
Fungsi lama `db_*()` dan `cek_login()` tetap ada, tetapi isinya meneruskan ke object tersebut.

## Pemetaan fitur → file

| Fitur | File utama |
|---|---|
| Buku alamat pembeli (simpan, pilih saat checkout) | `alamat.php`, `proses/alamat.php`, `classes/Alamat.php` |
| Foto profil pembeli & jastiper (upload, ganti, hapus) | `profil.php`, fungsi `avatar()` di `includes/fungsi.php`, folder `uploads/profil` |
| Keranjang tersimpan di database (tidak hilang saat logout) | `classes/Keranjang.php`, `api/keranjang.php`, `config/koneksi.php` |
| Register, login session, redirect per role, logout | `register.php`, `login.php`, `logout.php`, `includes/auth.php` |
| Verifikasi jastiper, bekukan/blokir akun | `admin/users.php`, `proses/admin.php` |
| CRUD Trip + status (Open/Closed/Berangkat/Selesai) | `jastiper/trip.php`, `trip_form.php`, `trip_kelola.php`, `proses/trip.php`, `api/trip_status.php` |
| Ongkir flat per zona | tab *Ongkir* di `jastiper/trip_kelola.php` |
| Daftar Belanja otomatis | tab *Daftar Belanja* di `jastiper/trip_kelola.php` |
| CRUD Barang & Barang Live Jastip | `jastiper/barang_form.php`, `proses/barang.php` |
| Pencarian & filter jQuery | `index.php`, `trip.php`, semua tabel (`data-cari`, `data-saring`) |
| **Transaksi (POS)**: keranjang campur multi-trip (1 order per trip), cek kuota AJAX, checkout | `trip.php`, `keranjang.php`, `api/keranjang.php`, `api/cek_kuota.php`, `proses/order.php` |
| DP 50% / lunas, batas 24 jam / 2 jam, batal otomatis | `proses/order.php`, `jalankan_otomatis()` di `includes/fungsi.php` |
| Verifikasi pembayaran rekber | `admin/pembayaran.php` |
| Upload struk + rincian, **alokasi FIFO otomatis** | `jastiper/pembelian.php`, `proses/pembelian.php`, `realokasi_trip()` |
| Foto bukti per order | `jastiper/pesanan.php` |
| Pencairan tahap 1 + refund item gagal | `admin/pembelian.php`, `proses_tahap1()` |
| Pelunasan, resi, konfirmasi diterima (+otomatis 3 hari), tahap 2 | `pesanan_detail.php`, `api/resi.php`, `cair_tahap2()` |
| Lacak Order AJAX | `lacak.php`, `api/lacak.php` |
| Rating & ulasan | `pesanan_detail.php`, `proses/ulasan.php`, `admin/ulasan.php` |
| Profil & rekam jejak, badge Terpercaya | `jastiper.php`, `statistik_jastiper()` |
| Laporan & komplain (dana dibekukan) | `laporan_saya.php`, `proses/laporan.php`, `admin/laporan.php` |
| Saldo, mutasi (read-only), penarikan | `jastiper/saldo.php`, `proses/saldo.php`, `admin/penarikan.php` |
| Semua trip dari semua jastiper (filter per negara/status) | `admin/trips.php`, `admin/trip_detail.php` |
| Laporan pendapatan & rekap platform | `jastiper/laporan.php`, `admin/dashboard.php`, `admin/orders.php` |

## Skenario demo (±10 menit)

1. **Pembeli** `budi@` → Jelajah → buka *Tokyo Snack & Beauty Haul* → cari barang (jQuery) → ubah jumlah (cek kuota AJAX) → *Titip*.
2. Keranjang → pilih zona & DP/lunas → total dihitung langsung → **Checkout** → kirim bukti bayar.
3. **Admin** → *Verifikasi Pembayaran* → Valid (status jadi *Dana Ditahan*).
4. **Jastiper** `rina@` → *Trip Saya* → Kelola → **Tutup PO** (AJAX) → lihat *Daftar Belanja*.
5. *Pembelian (Struk)* → upload struk + rincian (sengaja kurangi 1 barang) → lihat alokasi FIFO → **Selesaikan belanja** → *Pesanan Masuk* → upload foto order.
6. **Admin** → *Verifikasi Pembelian* → Valid → tahap 1 cair, refund item gagal otomatis.
7. **Pembeli** bayar pelunasan → **Admin** verifikasi → **Jastiper** input resi (AJAX) → **Pembeli** *Konfirmasi diterima* → beri rating.
8. Buka `lacak.php` dengan kode order → riwayat status tampil tanpa reload. Cek saldo jastiper & dashboard admin.
9. Bonus: login `kevin@` (trip Berangkat) → tambah **Barang Live Jastip** → pembeli wajib lunas 2 jam.

## Batasan

Rekening bersama adalah **simulasi**: saldo hanya dicatat di database, transfer & verifikasi dilakukan manual oleh admin.
Proses otomatis (batal otomatis, tutup PO, konfirmasi 3 hari) dijalankan setiap ada halaman yang dibuka (tanpa cron).
