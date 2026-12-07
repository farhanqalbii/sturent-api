<?php

namespace App\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;

class ProdukModel extends Model
{
    protected $table         = 'produk';
    protected $primaryKey    = 'id_produk';
    protected $returnType    = 'array';
    protected $allowedFields = ['id_kategori', 'id_lokasi', 'nama_produk', 'deskripsi', 'spesifikasi', 'harga_sewa', 'stok', 'gambar', 'status', 'sub_kategori'];

    /** Query dasar: hanya produk aktif, lengkap dengan nama kategori & lokasi. */
    private function baseQuery(array $filter): BaseBuilder
    {
        $b = $this->db->table('produk')
            ->select('produk.*, kategori.nama_kategori, lokasi.nama_lokasi')
            ->join('kategori', 'kategori.id_kategori = produk.id_kategori')
            ->join('lokasi', 'lokasi.id_lokasi = produk.id_lokasi')
            ->where('produk.status', 'aktif');

        if (! empty($filter['id_kategori'])) {
            $b->where('produk.id_kategori', (int) $filter['id_kategori']);
        }
        if (! empty($filter['id_lokasi'])) {
            $b->where('produk.id_lokasi', (int) $filter['id_lokasi']);
        }
        if (isset($filter['q']) && trim((string) $filter['q']) !== '') {
            $b->like('produk.nama_produk', trim((string) $filter['q']));
        }

        return $b;
    }

    /** Daftar produk aktif (opsional filter & pagination). */
    public function cari(array $filter = [], ?int $limit = null, int $offset = 0): array
    {
        $b = $this->baseQuery($filter)->orderBy('produk.id_produk', 'ASC');
        if ($limit !== null) {
            $b->limit($limit, $offset);
        }

        return $b->get()->getResultArray();
    }

    public function hitung(array $filter = []): int
    {
        return (int) $this->baseQuery($filter)->countAllResults();
    }

    public function getDetailProduk(int $id): ?array
    {
        $row = $this->baseQuery([])->where('produk.id_produk', $id)->get()->getRowArray();

        return $row ?: null;
    }
}
