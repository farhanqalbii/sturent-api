<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migration ADITIF (tidak menghapus tabel/kolom/data):
 *  - tabel api_tokens (token autentikasi, disimpan sebagai hash SHA-256)
 *  - kolom data penyewa pada tabel sewa (nama, telepon, NIK, catatan)
 *  - index untuk kolom yang sering dipakai
 *  - UNIQUE (id_user, id_produk) pada koleksi, HANYA jika belum ada duplikasi.
 *    Jika ada duplikasi, index non-unique dibuat dan duplikasi harus dirapikan manual.
 */
class AddAuthAndRentalSupport extends Migration
{
    public function up(): void
    {
        // ---- api_tokens -------------------------------------------------
        $this->db->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS `api_tokens` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `id_user` int unsigned NOT NULL,
  `token_hash` char(64) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_api_tokens_hash` (`token_hash`),
  KEY `idx_api_tokens_user` (`id_user`),
  KEY `idx_api_tokens_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL);

        // ---- kolom tambahan pada sewa ----------------------------------
        $kolom = [
            'nama_penyewa' => 'varchar(100) NULL',
            'no_telepon'   => 'varchar(20) NULL',
            'nik'          => 'varchar(16) NULL',
            'catatan'      => 'varchar(255) NULL',
        ];
        foreach ($kolom as $nama => $definisi) {
            if (! $this->db->fieldExists($nama, 'sewa')) {
                $this->db->query("ALTER TABLE `sewa` ADD COLUMN `{$nama}` {$definisi}");
            }
        }

        // ---- index -------------------------------------------------------
        $this->addIndex('sewa', 'idx_sewa_user', '`id_user`');
        $this->addIndex('sewa', 'idx_sewa_produk_status', '`id_produk`, `status`, `tanggal_sewa`, `tanggal_kembali`');
        $this->addIndex('produk', 'idx_produk_kategori', '`id_kategori`');
        $this->addIndex('produk', 'idx_produk_lokasi', '`id_lokasi`');
        $this->addIndex('koleksi', 'idx_koleksi_produk', '`id_produk`');

        $duplikat = (int) $this->db->query(
            'SELECT COUNT(*) AS c FROM (SELECT 1 FROM `koleksi` GROUP BY `id_user`, `id_produk` HAVING COUNT(*) > 1) d'
        )->getRow()->c;

        if ($duplikat === 0) {
            $this->addIndex('koleksi', 'uq_koleksi_user_produk', '`id_user`, `id_produk`', true);
        } else {
            $this->addIndex('koleksi', 'idx_koleksi_user_produk', '`id_user`, `id_produk`');
            log_message('warning', "Migration: ada {$duplikat} kelompok koleksi duplikat; UNIQUE index belum dibuat.");
        }
    }

    public function down(): void
    {
        // Non-destruktif: hanya index/tabel token yang dilepas, data bisnis tidak dihapus.
        $this->db->query('DROP TABLE IF EXISTS `api_tokens`');
    }

    private function addIndex(string $tabel, string $nama, string $kolom, bool $unique = false): void
    {
        $ada = $this->db->query("SHOW INDEX FROM `{$tabel}` WHERE Key_name = ?", [$nama])->getNumRows() > 0;
        if (! $ada) {
            $tipe = $unique ? 'UNIQUE INDEX' : 'INDEX';
            $this->db->query("ALTER TABLE `{$tabel}` ADD {$tipe} `{$nama}` ({$kolom})");
        }
    }
}
