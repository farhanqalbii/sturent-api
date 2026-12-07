<?php

namespace Tests\Feature;

use Tests\Support\ApiTestCase;

/**
 * @internal
 */
final class KoleksiTest extends ApiTestCase
{
    private int $kat;
    private int $lok;
    private int $p1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kat = $this->buatKategori();
        $this->lok = $this->buatLokasi();
        $this->p1  = $this->buatProduk($this->kat, $this->lok);
    }

    public function testToggleTambahLaluHapus(): void
    {
        [$id, $token] = $this->userLogin();

        $res = $this->api('post', 'api/koleksi/toggle', ['id_produk' => $this->p1], $token);
        $res->assertStatus(200);
        $this->assertTrue($this->json($res)['is_bookmarked']);
        $this->assertSame(1, $this->db->table('koleksi')->where('id_user', $id)->countAllResults());

        $res = $this->api('post', 'api/koleksi/toggle', ['id_produk' => $this->p1], $token);
        $this->assertFalse($this->json($res)['is_bookmarked']);
        $this->assertSame(0, $this->db->table('koleksi')->countAllResults());
    }

    public function testTambahBerulangTidakMembuatDuplikat(): void
    {
        [$id, $token] = $this->userLogin();
        $this->api('post', 'api/koleksi', ['id_produk' => $this->p1], $token)->assertStatus(200);
        $this->api('post', 'api/koleksi', ['id_produk' => $this->p1], $token)->assertStatus(200);
        $this->assertSame(1, $this->db->table('koleksi')->where('id_user', $id)->countAllResults());
    }

    public function testHapusEksplisit(): void
    {
        [, $token] = $this->userLogin();
        $this->api('post', 'api/koleksi', ['id_produk' => $this->p1], $token);
        $this->api('delete', "api/koleksi/{$this->p1}", [], $token)->assertStatus(200);
        $this->assertSame([], $this->json($this->api('get', 'api/koleksi', [], $token))['data']);
    }

    public function testIdUserDariBodyDiabaikan(): void
    {
        [$idA, $tokenA] = $this->userLogin('a@example.com');
        $idB            = $this->buatUser('b@example.com');

        $this->api('post', 'api/koleksi/toggle', ['id_produk' => $this->p1, 'id_user' => $idB], $tokenA)->assertStatus(200);

        $this->assertSame(1, $this->db->table('koleksi')->where('id_user', $idA)->countAllResults());
        $this->assertSame(0, $this->db->table('koleksi')->where('id_user', $idB)->countAllResults());
    }

    public function testUserTidakBisaMelihatKoleksiUserLain(): void
    {
        [, $tokenA] = $this->userLogin('a@example.com');
        $this->buatUser('b@example.com');
        $tokenB = $this->loginToken('b@example.com');

        $this->api('post', 'api/koleksi', ['id_produk' => $this->p1], $tokenA);

        $this->assertCount(1, $this->json($this->api('get', 'api/koleksi', [], $tokenA))['data']);
        $this->assertCount(0, $this->json($this->api('get', 'api/koleksi', [], $tokenB))['data']);

        // User B menghapus bookmark yang sama tidak mempengaruhi milik A
        $this->api('delete', "api/koleksi/{$this->p1}", [], $tokenB)->assertStatus(200);
        $this->assertCount(1, $this->json($this->api('get', 'api/koleksi', [], $tokenA))['data']);
    }

    public function testProdukTidakAdaDanInputSalah(): void
    {
        [, $token] = $this->userLogin();
        $this->api('post', 'api/koleksi', ['id_produk' => 9999], $token)->assertStatus(404);
        $this->api('post', 'api/koleksi', ['id_produk' => 'abc'], $token)->assertStatus(422);
        $this->api('post', 'api/koleksi', [], $token)->assertStatus(422);
    }
}
