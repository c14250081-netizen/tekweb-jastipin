<?php
// BAGIAN: Anggota 3
// ALUR: class anak menyebut nama tabelnya → otomatis punya find, all, create, update, delete
// PENJELASAN:
// Model adalah class induk untuk semua tabel. Isinya pekerjaan yang selalu sama di tiap tabel: cari, ambil semua, hitung, tambah, ubah, hapus.
// User, Trip, Order, Alamat, dan Keranjang mewarisi (extends) class ini, jadi kelimanya langsung punya method itu tanpa menulis ulang.
// Ini yang disebut inheritance atau pewarisan. Perumpamaannya orang tua menurunkan kemampuan ke anak:
// anak otomatis bisa melakukan hal yang sama, lalu boleh punya kemampuan tambahan sendiri. Misalnya User punya method register().
// =========================================================
// classes/Model.php — class induk (parent) untuk tabel database
//
// - abstract  : Model tidak dibuat langsung, hanya diturunkan (extends)
// - protected : $db dan $tabel bisa dipakai oleh class anak (User, Trip, Order)
// - Inheritance: class anak otomatis punya find(), all(), create(), update(), delete()
// =========================================================

// abstract: "new Model()" tidak bisa, hanya boleh dipakai lewat class anak (extends)
abstract class Model
{
    // protected = bisa dipakai class ini dan class anaknya, tapi tidak dari luar
    protected $db;              // object Database
    protected $tabel = '';      // nama tabel, diisi oleh class anak
    protected $kunci = 'id';    // primary key

    // object Database dititipkan dari luar (lihat config/koneksi.php), jadi koneksinya tidak dibuat ulang
    // Tulisan "Database $db" berarti yang boleh dititipkan hanya object dari class Database. Kalau bukan, PHP langsung menolak.
    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    public function getTabel()
    {
        return $this->tabel;
    }

    // READ satu baris berdasarkan primary key
    // Contoh: $userModel->find(5) mengambil user nomor 5, $tripModel->find(5) mengambil trip nomor 5. Method-nya sama, tabelnya berbeda.
    public function find($id)
    {
        // $this->tabel mengikuti class anaknya: User → users, Order → orders
        // (int) memastikan id selalu berupa angka
        return $this->db->one("SELECT * FROM `{$this->tabel}` WHERE `{$this->kunci}` = ?", 'i', [(int) $id]);
    }

    // READ banyak baris dengan syarat sederhana
    public function all(array $where = [], $urut = '')
    {
        return $this->db->select($this->tabel, $where, $urut);
    }

    public function count(array $where = [])
    {
        return $this->db->count($this->tabel, $where);
    }

    // CREATE
    // class anak langsung punya method ini tanpa menulis ulang (inheritance / pewarisan)
    // create, find, update, delete = CRUD (Create, Read, Update, Delete), yaitu 4 pekerjaan dasar pada data.
    public function create(array $data)
    {
        return $this->db->insert($this->tabel, $data);
    }

    // UPDATE
    public function update($id, array $data)
    {
        return $this->db->update($this->tabel, $data, [$this->kunci => (int) $id]);
    }

    // DELETE
    public function delete($id)
    {
        return $this->db->delete($this->tabel, [$this->kunci => (int) $id]);
    }
}
