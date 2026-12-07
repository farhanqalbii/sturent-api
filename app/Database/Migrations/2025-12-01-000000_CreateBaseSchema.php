<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Skema dasar Sturent (users, kategori, lokasi, produk, koleksi, sewa).
 *
 * AMAN untuk database yang sudah ada: semua tabel dibuat dengan
 * "CREATE TABLE IF NOT EXISTS", sehingga tabel/data existing tidak disentuh.
 * Migration ini terutama berguna untuk instalasi baru dan database test.
 */
class CreateBaseSchema extends Migration
{
    public function up(): void
    {
        $this->db->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS `users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `email` varchar(255) NOT NULL,
  `username` varchar(30) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `reset_hash` varchar(255) DEFAULT NULL,
  `reset_at` datetime DEFAULT NULL,
  `reset_expires` datetime DEFAULT NULL,
  `activate_hash` varchar(255) DEFAULT NULL,
  `status` varchar(255) DEFAULT NULL,
  `status_message` varchar(255) DEFAULT NULL,
  `active` tinyint(1) NOT NULL DEFAULT '0',
  `force_pass_reset` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `deleted_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL);

        $this->db->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS `kategori` (
  `id_kategori` int NOT NULL AUTO_INCREMENT,
  `nama_kategori` varchar(100) NOT NULL,
  `slug` varchar(100) DEFAULT NULL,
  `icon` varchar(50) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL);

        $this->db->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS `lokasi` (
  `id_lokasi` int NOT NULL AUTO_INCREMENT,
  `nama_lokasi` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_lokasi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL);

        $this->db->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS `produk` (
  `id_produk` int NOT NULL AUTO_INCREMENT,
  `id_kategori` int NOT NULL,
  `sub_kategori` varchar(50) DEFAULT NULL,
  `id_lokasi` int NOT NULL,
  `id_sub_kategori` int DEFAULT NULL,
  `tipe` varchar(50) DEFAULT NULL,
  `nama_produk` varchar(150) NOT NULL,
  `deskripsi` text,
  `spesifikasi` text,
  `rating` decimal(2,1) DEFAULT '0.0',
  `ulasan` int DEFAULT '0',
  `harga_sewa` int NOT NULL,
  `stok` int NOT NULL,
  `gambar` varchar(255) DEFAULT NULL,
  `is_popular` tinyint(1) DEFAULT '0',
  `status` enum('aktif','nonaktif') DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `rating_avg` decimal(2,1) DEFAULT '0.0',
  `rating_count` int DEFAULT '0',
  PRIMARY KEY (`id_produk`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL);

        $this->db->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS `koleksi` (
  `id_koleksi` int NOT NULL AUTO_INCREMENT,
  `id_user` int NOT NULL,
  `id_produk` int NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_koleksi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL);

        $this->db->query(<<<'SQL'
CREATE TABLE IF NOT EXISTS `sewa` (
  `id_sewa` int NOT NULL AUTO_INCREMENT,
  `id_user` int NOT NULL,
  `id_produk` int NOT NULL,
  `tanggal_sewa` date NOT NULL,
  `durasi` int NOT NULL,
  `tanggal_kembali` date NOT NULL,
  `total_harga` int DEFAULT NULL,
  `status` enum('pending','dipinjam','selesai','batal') DEFAULT 'pending',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `jumlah` int NOT NULL DEFAULT '1',
  PRIMARY KEY (`id_sewa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
SQL);
    }

    public function down(): void
    {
        // Sengaja kosong: migration ini tidak boleh menghapus tabel yang berisi data.
    }
}
