<?php
// BAGIAN: Anggota 3
// ALUR: class anak menyebut nama tabelnya → otomatis punya find, all, create, update, delete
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
    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    public function getTabel()
    {
        return $this->tabel;
    }

    // READ satu baris berdasarkan primary key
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
