<?php

namespace Tests\Support;

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

/**
 * Basis test API. Seluruh test berjalan pada database `sturent_test`
 * (grup koneksi "tests"), TIDAK PERNAH pada database development.
 */
abstract class ApiTestCase extends CIUnitTestCase
{
    use FeatureTestTrait;

    private static bool $schemaReady = false;

    // Catatan: properti $db sudah dideklarasikan oleh CIUnitTestCase (tanpa tipe).

    protected function setUp(): void
    {
        parent::setUp();

        // Singleton response/request dipakai ulang antar test -> reset agar header tidak bocor.
        \Config\Services::resetSingle('response');
        \Config\Services::resetSingle('request');
        \Config\Services::resetSingle('incomingrequest');
        $this->db = db_connect();
        $this->assertSame('sturent_test', $this->db->getDatabase(), 'Test harus memakai database sturent_test.');

        if (! self::$schemaReady) {
            $migrasi = service('migrations');
            $migrasi->setNamespace('App');
            $migrasi->latest();
            self::$schemaReady = true;
        }

        $this->db->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['api_tokens', 'koleksi', 'sewa', 'produk', 'kategori', 'lokasi', 'users'] as $tabel) {
            $this->db->query("TRUNCATE TABLE `{$tabel}`");
        }
        $this->db->query('SET FOREIGN_KEY_CHECKS = 1');
    }

    // ---- Data helper -----------------------------------------------------

    protected function buatUser(string $email = 'budi@example.com', string $pass = 'Rahasia123', string $nama = 'Budi Santoso', int $aktif = 1): int
    {
        $this->db->table('users')->insert([
            'email'         => $email,
            'username'      => $nama,
            'password_hash' => password_hash($pass, PASSWORD_BCRYPT, ['cost' => 4]),
            'active'        => $aktif,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->insertID();
    }

    protected function loginToken(string $email = 'budi@example.com', string $pass = 'Rahasia123'): string
    {
        $res = $this->withBodyFormat('json')->post('api/login', ['email' => $email, 'password' => $pass]);
        $res->assertStatus(200);

        return (string) json_decode($res->getJSON(), true)['data']['token'];
    }

    /** @return array{0:int,1:string} [idUser, token] */
    protected function userLogin(string $email = 'budi@example.com'): array
    {
        $id = $this->buatUser($email);

        return [$id, $this->loginToken($email)];
    }

    protected function buatKategori(string $nama = 'Camera'): int
    {
        $this->db->table('kategori')->insert(['nama_kategori' => $nama, 'slug' => strtolower($nama)]);

        return (int) $this->db->insertID();
    }

    protected function buatLokasi(string $nama = 'Cilacap'): int
    {
        $this->db->table('lokasi')->insert(['nama_lokasi' => $nama, 'slug' => strtolower($nama)]);

        return (int) $this->db->insertID();
    }

    protected function buatProduk(int $kat, int $lok, array $o = []): int
    {
        $this->db->table('produk')->insert($o + [
            'id_kategori' => $kat,
            'id_lokasi'   => $lok,
            'nama_produk' => 'Canon EOS 90D',
            'harga_sewa'  => 150000,
            'stok'        => 5,
            'status'      => 'aktif',
        ]);

        return (int) $this->db->insertID();
    }

    // ---- Request helper --------------------------------------------------

    protected function api(string $method, string $uri, array $body = [], ?string $token = null): TestResponse
    {
        $req = $this->withBodyFormat('json');
        if ($token !== null) {
            $req = $req->withHeaders(['Authorization' => 'Bearer ' . $token]);
        }

        return $req->call($method, $uri, $body);
    }

    protected function json(TestResponse $res): array
    {
        return json_decode($res->getJSON(), true) ?? [];
    }

    protected function payloadSewa(int $idProduk, array $o = []): array
    {
        return $o + [
            'id_produk'    => $idProduk,
            'tanggal_sewa' => date('Y-m-d', strtotime('+10 days')),
            'durasi'       => 3,
            'jumlah'       => 1,
            'nama_penyewa' => 'Budi Santoso',
            'no_telepon'   => '081234567890',
            'nik'          => '3301123456789012',
        ];
    }
}
