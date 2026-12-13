<?php
// BAGIAN: Anggota 3
// ALUR: semua query di web ini ujungnya lewat method query() di class ini
// PENJELASAN:
// Class ini pintu utama menuju MySQL. Halaman lain tidak menyambung ke database sendiri, tapi minta lewat class ini.
// Isinya: buka dan tutup koneksi, menjalankan query dengan aman, fungsi siap pakai untuk tambah, ubah, hapus, dan ambil data,
// serta transaksi (beberapa query dianggap satu paket).
// Perumpamaannya seperti kasir: semua orang yang mau ambil atau simpan data harus lewat kasir, dan kasir yang memeriksa keamanannya.
// Dua hal yang paling penting di sini: prepared statement di method query(), dan transaksi di mulai(), simpan(), batal().
// =========================================================
// classes/Database.php — class koneksi & query (OOP)
//
// Materi PHP OOP yang dipakai:
//   - Class & object      : $db = new Database(...)
//   - Constructor         : membuka koneksi saat object dibuat
//   - Destructor          : menutup koneksi di akhir script
//   - Access modifier     : private $conn (hanya bisa diakses di class ini)
//   - Constant            : Database::CHARSET
//   - DRY                 : insert/update/delete cukup ditulis sekali, dipakai di semua halaman
//
// Contoh pemakaian:
//   $db->insert('laporan', ['judul' => 'Barang rusak', 'isi' => '...']);
//   $db->update('users', ['status' => 'aktif'], ['id' => 5]);
//   $db->delete('zona_ongkir', ['id' => 3]);
//   $rows = $db->select('trips', ['status' => 'open']);
// =========================================================

class Database
{
    const CHARSET = 'utf8mb4';
    const ZONA_WAKTU = '+07:00';

    // private = tidak bisa diakses dari luar class, harus lewat method (konsep encapsulation)
    // Encapsulation = data penting disembunyikan di dalam class. Halaman lain tidak bisa mengganti koneksi ini sembarangan.
    private $conn;          // object mysqli, sengaja private
    private $jumlahQuery = 0;

    // constructor: jalan otomatis saat "new Database(...)", tugasnya membuka koneksi
    public function __construct($host, $user, $pass, $nama)
    {
        // kalau query gagal, mysqli melempar exception supaya bisa ditangkap try/catch
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        // $this = object ini sendiri. Koneksi disimpan di $this->conn supaya bisa dipakai oleh semua method di bawah.
        $this->conn = new mysqli($host, $user, $pass, $nama);
        // utf8mb4 supaya huruf khusus dan emoji tersimpan dengan benar
        $this->conn->set_charset(self::CHARSET);
        $this->conn->query("SET time_zone = '" . self::ZONA_WAKTU . "'");
    }

    public function __destruct()
    {
        // dijalankan otomatis di akhir script
        if ($this->conn instanceof mysqli) {
            try { $this->conn->close(); } catch (Throwable $e) {}
        }
    }

    // object mysqli asli (untuk kode lama yang memakai $conn)
    public function getKoneksi()
    {
        return $this->conn;
    }

    public function getJumlahQuery()
    {
        return $this->jumlahQuery;
    }

    // ---------- Query dasar (prepared statement) ----------
    // INTI semua query. Prepared statement: SQL dan data dikirim terpisah,
    // jadi ketikan user tidak bisa berubah menjadi perintah SQL (anti SQL injection)
    // $types = tipe tiap data: i = integer, d = desimal, s = string
    // Contoh: query("SELECT * FROM users WHERE email = ?", 's', ['budi@jastipin.id']).
    // Tanda ? adalah tempat kosong untuk data. Kalau user mengetik ' OR '1'='1 di form login, tulisan itu
    // dianggap teks email biasa, bukan perintah SQL, sehingga login tidak bisa dibobol dengan cara itu.
    public function query($sql, $types = '', $params = [])
    {
        // langkah 1: SQL disiapkan dulu, posisi datanya masih tanda ?
        $stmt = $this->conn->prepare($sql);
        if ($types !== '') {
            // langkah 2: tanda ? diisi data. "...$params" memecah array jadi satu per satu argumen
            $stmt->bind_param($types, ...$params);
        }
        // langkah 3: query dijalankan
        $stmt->execute();
        $this->jumlahQuery++;
        return $stmt;
    }

    // all() = ambil BANYAK baris, hasilnya array berisi array
    // Dipakai untuk menampilkan daftar, misalnya daftar trip di beranda. Hasilnya tinggal diulang dengan foreach.
    public function all($sql, $types = '', $params = [])
    {
        $res = $this->query($sql, $types, $params)->get_result();
        return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    }

    // one() = ambil SATU baris, atau null kalau tidak ketemu
    // Dipakai untuk halaman detail, misalnya mengambil satu order. Tanda ?? null berarti: kalau baris pertama tidak ada, kembalikan null.
    public function one($sql, $types = '', $params = [])
    {
        $rows = $this->all($sql, $types, $params);
        return $rows[0] ?? null;
    }

    // val() = ambil SATU nilai saja, cocok untuk COUNT(*) atau SUM()
    public function val($sql, $types = '', $params = [])
    {
        $row = $this->one($sql, $types, $params);
        return $row ? array_values($row)[0] : null;
    }

    // exec() = untuk INSERT/UPDATE/DELETE, mengembalikan jumlah baris yang berubah
    public function exec($sql, $types = '', $params = [])
    {
        return $this->query($sql, $types, $params)->affected_rows;
    }

    // ---------- CRUD generik: tabel & value sebagai parameter ----------
    // INSERT INTO $tabel (kolom...) VALUES (?...)  → mengembalikan id baru
    // Generik = satu method untuk semua tabel. Tambah user, alamat, atau ulasan memakai method yang sama, yang berbeda hanya nama tabel dan datanya.
    public function insert($tabel, array $data)
    {
        // nama kolom diambil dari key array, misal ['nama' => 'Budi'] → kolom nama
        $kolom = array_keys($data);
        // dirangkai jadi: INSERT INTO `users` (`nama`, `email`) VALUES (?, ?)
        $sql = 'INSERT INTO ' . $this->nama($tabel) . ' (' . implode(', ', array_map([$this, 'nama'], $kolom)) . ')'
             . ' VALUES (' . implode(', ', array_fill(0, count($data), '?')) . ')';
        $this->query($sql, $this->tipe($data), array_values($data));
        // insert_id = id baris yang baru saja dibuat
        return $this->conn->insert_id;
    }

    // UPDATE $tabel SET kolom = ? ... WHERE kunci = ?  → mengembalikan jumlah baris berubah
    // Contoh: update('users', ['status' => 'aktif'], ['id' => 5]) artinya ubah status jadi aktif untuk user nomor 5.
    public function update($tabel, array $data, array $where)
    {
        // dirangkai jadi: `status` = ?, `nama` = ?
        $set = implode(', ', array_map(fn($k) => $this->nama($k) . ' = ?', array_keys($data)));
        [$kondisi, $nilaiWhere] = $this->where($where);
        // urutan nilai harus sama dengan urutan tanda ?: data SET dulu, baru WHERE
        $nilai = array_merge(array_values($data), $nilaiWhere);
        $sql = 'UPDATE ' . $this->nama($tabel) . ' SET ' . $set . $kondisi;
        return $this->exec($sql, $this->tipe($nilai), $nilai);
    }

    // DELETE FROM $tabel WHERE kunci = ?
    public function delete($tabel, array $where)
    {
        // pengaman: DELETE tanpa WHERE akan menghapus seluruh isi tabel, jadi ditolak
        if (!$where) throw new InvalidArgumentException('DELETE tanpa WHERE tidak diizinkan.');
        [$kondisi, $nilai] = $this->where($where);
        return $this->exec('DELETE FROM ' . $this->nama($tabel) . $kondisi, $this->tipe($nilai), $nilai);
    }

    // SELECT * FROM $tabel WHERE ... ORDER BY ...
    public function select($tabel, array $where = [], $urut = '')
    {
        [$kondisi, $nilai] = $this->where($where);
        $sql = 'SELECT * FROM ' . $this->nama($tabel) . $kondisi;
        if ($urut !== '') {
            // ORDER BY tidak bisa memakai tanda ?, jadi teksnya dicek hanya berisi nama kolom + ASC/DESC
            if (!preg_match('/^[a-z_]+( (ASC|DESC))?(, ?[a-z_]+( (ASC|DESC))?)*$/i', $urut)) throw new InvalidArgumentException('Urutan tidak valid.');
            $sql .= ' ORDER BY ' . $urut;
        }
        return $this->all($sql, $this->tipe($nilai), $nilai);
    }

    public function count($tabel, array $where = [])
    {
        [$kondisi, $nilai] = $this->where($where);
        return (int) $this->val('SELECT COUNT(*) FROM ' . $this->nama($tabel) . $kondisi, $this->tipe($nilai), $nilai);
    }

    // ---------- Transaksi ----------
    // transaksi = beberapa query dianggap satu paket: berhasil semua atau batal semua
    // Contoh saat checkout: data order dan barang-barangnya harus tersimpan dua-duanya. Kalau barangnya gagal disimpan,
    // order-nya ikut dibatalkan. Tanpa transaksi bisa ada order tanpa barang. Perumpamaannya transfer bank: uang keluar dan masuk harus sepasang.
    public function mulai()
    {
        $this->conn->begin_transaction();
    }

    // commit: semua perubahan disimpan permanen
    public function simpan()
    {
        $this->conn->commit();
    }

    // rollback: semua perubahan sejak mulai() dibatalkan
    public function batal()
    {
        try { $this->conn->rollback(); } catch (Throwable $e) {}
    }

    // ---------- Fungsi bantu internal (private) ----------
    // nama tabel/kolom tidak bisa di-bind, jadi divalidasi supaya aman dari SQL injection
    // private = method ini hanya dipakai di dalam class. Nama tabel hanya boleh berisi huruf, angka, dan garis bawah.
    private function nama($nama)
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $nama)) {
            throw new InvalidArgumentException("Nama tabel/kolom tidak valid: $nama");
        }
        return '`' . $nama . '`';
    }

    private function where(array $where)
    {
        if (!$where) return ['', []];
        // ['id' => 5, 'status' => 'aktif'] menjadi: WHERE `id` = ? AND `status` = ?
        $bagian = array_map(fn($k) => $this->nama($k) . ' = ?', array_keys($where));
        return [' WHERE ' . implode(' AND ', $bagian), array_values($where)];
    }

    // tipe bind_param otomatis: i = integer, d = desimal, s = teks
    private function tipe(array $nilai)
    {
        return implode('', array_map(fn($v) => is_int($v) ? 'i' : (is_float($v) ? 'd' : 's'), $nilai));
    }
}
