<?php

namespace App\Models;

use CodeIgniter\Model;

class SewaModel extends Model
{
    protected $table      = 'sewa';
    protected $primaryKey = 'id_sewa';
    protected $returnType = 'array';

    protected $allowedFields = [
        'id_user',
        'id_produk',
        'tanggal_sewa',
        'durasi',
        'tanggal_kembali',
        'total_harga',
        'status',
        'jumlah',
        'nama_penyewa',
        'no_telepon',
        'nik',
        'catatan',
    ];

    private function baseQuery()
    {
        return $this->db->table('sewa')
            ->select('sewa.*, produk.nama_produk, produk.gambar, produk.harga_sewa, lokasi.nama_lokasi')
            ->join('produk', 'produk.id_produk = sewa.id_produk')
            ->join('lokasi', 'lokasi.id_lokasi = produk.id_lokasi');
    }

    /** Riwayat sewa milik satu user (terbaru di atas). */
    public function riwayatByUser(int $idUser): array
    {
        return $this->baseQuery()
            ->where('sewa.id_user', $idUser)
            ->orderBy('sewa.id_sewa', 'DESC')
            ->get()->getResultArray();
    }

    /** Detail sewa, hanya jika milik user tersebut. */
    public function detailByUser(int $idSewa, int $idUser): ?array
    {
        $row = $this->baseQuery()
            ->where('sewa.id_sewa', $idSewa)
            ->where('sewa.id_user', $idUser)
            ->get()->getRowArray();

        return $row ?: null;
    }
}
