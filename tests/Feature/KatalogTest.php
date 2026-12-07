<?php

namespace Tests\Feature;

use Tests\Support\ApiTestCase;

/**
 * @internal
 */
final class KatalogTest extends ApiTestCase
{
    private function seed(): array
    {
        $kamera = $this->buatKategori('Camera');
        $light  = $this->buatKategori('Lighting');
        $kosong = $this->buatKategori('Modifier');
        $cil    = $this->buatLokasi('Cilacap');
        $bnm    = $this->buatLokasi('Banyumas');
        $p1     = $this->buatProduk($kamera, $cil, ['nama_produk' => 'Canon 90D']);
        $p2     = $this->buatProduk($kamera, $bnm, ['nama_produk' => 'Sony A6400']);
        $p3     = $this->buatProduk($light, $cil, ['nama_produk' => 'Godox SK400']);
        $p4     = $this->buatProduk($kamera, $cil, ['nama_produk' => 'Produk Mati', 'status' => 'nonaktif']);

        return compact('kamera', 'light', 'kosong', 'cil', 'bnm', 'p1', 'p2', 'p3', 'p4');
    }

    private function ids(array $json): array
    {
        return array_map('intval', array_column($json['data'], 'id_produk'));
    }

    public function testFilterKategoriHanyaKategoriYangDiminta(): void
    {
        $s   = $this->seed();
        $res = $this->api('get', "api/kategori/{$s['kamera']}/produk");
        $res->assertStatus(200);
        $this->assertSame([$s['p1'], $s['p2']], $this->ids($this->json($res)));
    }

    public function testAliasLamaKoleksiNumTetapBerfungsi(): void
    {
        $s = $this->seed();
        $this->assertSame([$s['p3']], $this->ids($this->json($this->api('get', "api/koleksi/{$s['light']}"))));
    }

    public function testKategoriKosongMengembalikanArrayKosongBukanSemuaProduk(): void
    {
        $s   = $this->seed();
        $res = $this->api('get', "api/kategori/{$s['kosong']}/produk");
        $res->assertStatus(200);
        $this->assertSame([], $this->json($res)['data']);
    }

    public function testKategoriDanLokasiTidakAdaMengembalikan404(): void
    {
        $this->seed();
        $this->api('get', 'api/kategori/9999/produk')->assertStatus(404);
        $this->api('get', 'api/produk-lokasi/9999')->assertStatus(404);
    }

    public function testFilterLokasi(): void
    {
        $s = $this->seed();
        $this->assertSame([$s['p1'], $s['p3']], $this->ids($this->json($this->api('get', "api/produk-lokasi/{$s['cil']}"))));
        $this->assertSame([$s['p2']], $this->ids($this->json($this->api('get', "api/produk-lokasi/{$s['bnm']}"))));
    }

    public function testDetailProdukDanProdukTidakValid(): void
    {
        $s   = $this->seed();
        $res = $this->api('get', "api/produk/{$s['p1']}");
        $res->assertStatus(200);
        $d = $this->json($res)['data'];
        $this->assertSame('Canon 90D', $d['nama_produk']);
        $this->assertFalse($d['is_bookmarked']);

        $this->api('get', 'api/produk/9999')->assertStatus(404);
        $this->api('get', "api/produk/{$s['p4']}")->assertStatus(404); // nonaktif
    }

    public function testDetailProdukMenampilkanStatusBookmarkUserLogin(): void
    {
        $s = $this->seed();
        [$id, $token] = $this->userLogin();
        $this->db->table('koleksi')->insert(['id_user' => $id, 'id_produk' => $s['p1']]);

        $this->assertTrue($this->json($this->api('get', "api/produk/{$s['p1']}", [], $token))['data']['is_bookmarked']);
        $this->assertFalse($this->json($this->api('get', "api/produk/{$s['p2']}", [], $token))['data']['is_bookmarked']);
    }

    public function testDaftarProdukPagination(): void
    {
        $s   = $this->seed();
        $res = $this->api('get', 'api/produk?per_page=2&page=2');
        $res->assertStatus(200);
        $j = $this->json($res);
        $this->assertSame([$s['p3']], $this->ids($j));
        $this->assertSame(3, $j['meta']['total']); // nonaktif tidak dihitung
        $this->assertSame(2, $j['meta']['total_pages']);

        $this->api('get', 'api/produk?kategori=abc')->assertStatus(422);
    }

    public function testDaftarKategoriDanLokasi(): void
    {
        $this->seed();
        $this->assertCount(3, $this->json($this->api('get', 'api/kategori'))['data']);
        $this->assertCount(2, $this->json($this->api('get', 'api/lokasi'))['data']);
    }

    // ---- Gambar ----------------------------------------------------------

    public function testGambarValidDisajikan(): void
    {
        $dir = FCPATH . 'uploads';
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $file = $dir . DIRECTORY_SEPARATOR . '__phpunit_tmp.png';
        file_put_contents($file, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

        try {
            $res = $this->api('get', 'api/uploads/__phpunit_tmp.png');
            $res->assertStatus(200);
            $this->assertStringContainsString('image/png', $res->response()->getHeaderLine('Content-Type'));
        } finally {
            @unlink($file);
        }
    }

    public function testGambarPathTraversalDanFileTerlarangDitolak(): void
    {
        foreach (['..%2F..%2F.env', '..%2Findex.php', 'tidak-ada.png', '.htaccess', '..%5C..%5C.env'] as $nama) {
            try {
                $this->api('get', 'api/uploads/' . $nama)->assertStatus(404);
            } catch (\CodeIgniter\Exceptions\PageNotFoundException | \CodeIgniter\HTTP\Exceptions\BadRequestException) {
                // URL ditolak framework (route tidak cocok / karakter terlarang) -> aman.
                $this->addToAssertionCount(1);
            }
        }
        // File ada tetapi bukan gambar
        $this->api('get', 'api/uploads/index.html')->assertStatus(404);
    }

    public function testCorsMengizinkanOriginLocalhostSaatDevelopment(): void
    {
        $ok = $this->withHeaders(['Origin' => 'http://localhost:5000'])->get('api/kategori');
        $this->assertSame('http://localhost:5000', $ok->response()->getHeaderLine('Access-Control-Allow-Origin'));
    }

    public function testCorsMenolakOriginAsing(): void
    {
        $asing = $this->withHeaders(['Origin' => 'https://jahat.example'])->get('api/kategori');
        $this->assertSame('', $asing->response()->getHeaderLine('Access-Control-Allow-Origin'));
    }
}
