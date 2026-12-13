<?php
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

    private $conn;          // object mysqli, sengaja private
    private $jumlahQuery = 0;

    public function __construct($host, $user, $pass, $nama)
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->conn = new mysqli($host, $user, $pass, $nama);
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
    public function query($sql, $types = '', $params = [])
    {
        $stmt = $this->conn->prepare($sql);
        if ($types !== '') {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        $this->jumlahQuery++;
        return $stmt;
    }

    public function all($sql, $types = '', $params = [])
    {
        $res = $this->query($sql, $types, $params)->get_result();
        return $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    }

    public function one($sql, $types = '', $params = [])
    {
        $rows = $this->all($sql, $types, $params);
        return $rows[0] ?? null;
    }

    public function val($sql, $types = '', $params = [])
    {
        $row = $this->one($sql, $types, $params);
        return $row ? array_values($row)[0] : null;
    }

    public function exec($sql, $types = '', $params = [])
    {
        return $this->query($sql, $types, $params)->affected_rows;
    }

    // ---------- CRUD generik: tabel & value sebagai parameter ----------
    // INSERT INTO $tabel (kolom...) VALUES (?...)  → mengembalikan id baru
    public function insert($tabel, array $data)
    {
        $kolom = array_keys($data);
        $sql = 'INSERT INTO ' . $this->nama($tabel) . ' (' . implode(', ', array_map([$this, 'nama'], $kolom)) . ')'
             . ' VALUES (' . implode(', ', array_fill(0, count($data), '?')) . ')';
        $this->query($sql, $this->tipe($data), array_values($data));
        return $this->conn->insert_id;
    }

    // UPDATE $tabel SET kolom = ? ... WHERE kunci = ?  → mengembalikan jumlah baris berubah
    public function update($tabel, array $data, array $where)
    {
        $set = implode(', ', array_map(fn($k) => $this->nama($k) . ' = ?', array_keys($data)));
        [$kondisi, $nilaiWhere] = $this->where($where);
        $nilai = array_merge(array_values($data), $nilaiWhere);
        $sql = 'UPDATE ' . $this->nama($tabel) . ' SET ' . $set . $kondisi;
        return $this->exec($sql, $this->tipe($nilai), $nilai);
    }

    // DELETE FROM $tabel WHERE kunci = ?
    public function delete($tabel, array $where)
    {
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
    public function mulai()
    {
        $this->conn->begin_transaction();
    }

    public function simpan()
    {
        $this->conn->commit();
    }

    public function batal()
    {
        try { $this->conn->rollback(); } catch (Throwable $e) {}
    }

    // ---------- Fungsi bantu internal (private) ----------
    // nama tabel/kolom tidak bisa di-bind, jadi divalidasi supaya aman dari SQL injection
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
        $bagian = array_map(fn($k) => $this->nama($k) . ' = ?', array_keys($where));
        return [' WHERE ' . implode(' AND ', $bagian), array_values($where)];
    }

    // tipe bind_param otomatis: i = integer, d = desimal, s = teks
    private function tipe(array $nilai)
    {
        return implode('', array_map(fn($v) => is_int($v) ? 'i' : (is_float($v) ? 'd' : 's'), $nilai));
    }
}
