<?php

namespace App\Models;

use CodeIgniter\Model;

class KoleksiModel extends Model
{
    protected $table         = 'koleksi';
    protected $primaryKey    = 'id_koleksi';
    protected $returnType    = 'array';
    protected $allowedFields = ['id_user', 'id_produk'];

    public function getKoleksiByUser(int $idUser): array
    {
        return $this->db->table('koleksi')
            ->select('koleksi.id_koleksi, produk.*, kategori.nama_kategori, lokasi.nama_lokasi')
            ->join('produk', 'produk.id_produk = koleksi.id_produk')
            ->join('kategori', 'kategori.id_kategori = produk.id_kategori')
            ->join('lokasi', 'lokasi.id_lokasi = produk.id_lokasi')
            ->where('koleksi.id_user', $idUser)
            ->orderBy('koleksi.id_koleksi', 'DESC')
            ->get()->getResultArray();
    }

    public function isBookmarked(int $idUser, int $idProduk): bool
    {
        return $this->db->table('koleksi')
            ->where('id_user', $idUser)->where('id_produk', $idProduk)
            ->countAllResults() > 0;
    }
}
