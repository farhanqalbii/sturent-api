<?php

namespace Tests\Feature;

use Tests\Support\ApiTestCase;

/**
 * @internal
 */
final class SewaTest extends ApiTestCase
{
    private int $kat;
    private int $lok;
    private int $produk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->kat    = $this->buatKategori();
        $this->lok    = $this->buatLokasi();
        $this->produk = $this->buatProduk($this->kat, $this->lok, ['harga_sewa' => 150000, 'stok' => 2]);
    }

    public function testSewaBerhasilDanTotalDihitungServer(): void
    {
        [$id, $token] = $this->userLogin();
        $body = $this->payloadSewa($this->produk, ['durasi' => 3, 'jumlah' => 2, 'total_harga' => 1]); // total palsu dari klien

        $res = $this->api('post', 'api/sewa', $body, $token);
        $res->assertStatus(201);
        $d = $this->json($res)['data'];

        $this->assertSame(150000 * 3 * 2, (int) $d['total_harga']);
        $this->assertSame('pending', $d['status']);
        $this->assertSame($id, (int) $d['id_user']);
        $this->assertSame('Budi Santoso', $d['nama_penyewa']);
        $this->assertSame('081234567890', $d['no_telepon']);
        $this->assertSame('3301123456789012', $d['nik']);
        $this->assertSame(date('Y-m-d', strtotime('+13 days')), $d['tanggal_kembali']);
    }

    public function testIdUserDariBodyDiabaikan(): void
    {
        [$idA, $token] = $this->userLogin('a@example.com');
        $idB           = $this->buatUser('b@example.com');

        $this->api('post', 'api/sewa', $this->payloadSewa($this->produk, ['id_user' => $idB]), $token)->assertStatus(201);
        $this->assertSame(1, $this->db->table('sewa')->where('id_user', $idA)->countAllResults());
        $this->assertSame(0, $this->db->table('sewa')->where('id_user', $idB)->countAllResults());
    }

    public function testValidasiInput(): void
    {
        [, $token] = $this->userLogin();
        $kasus = [
            'nik pendek'      => [['nik' => '123'], 'nik'],
            'nik huruf'       => [['nik' => 'abcdefghijklmnop'], 'nik'],
            'telepon salah'   => [['no_telepon' => '12345'], 'no_telepon'],
            'nama kosong'     => [['nama_penyewa' => ''], 'nama_penyewa'],
            'durasi nol'      => [['durasi' => 0], 'durasi'],
            'durasi negatif'  => [['durasi' => -2], 'durasi'],
            'durasi terlalu'  => [['durasi' => 999], 'durasi'],
            'jumlah nol'      => [['jumlah' => 0], 'jumlah'],
            'tanggal lampau'  => [['tanggal_sewa' => date('Y-m-d', strtotime('-1 day'))], 'tanggal_sewa'],
            'tanggal ngawur'  => [['tanggal_sewa' => '2026-13-45'], 'tanggal_sewa'],
            'format tanggal'  => [['tanggal_sewa' => '05/12/2026'], 'tanggal_sewa'],
        ];
        foreach ($kasus as $nama => [$override, $field]) {
            $res = $this->api('post', 'api/sewa', $this->payloadSewa($this->produk, $override), $token);
            $this->assertSame(422, $res->response()->getStatusCode(), $nama);
            $this->assertArrayHasKey($field, $this->json($res)['errors'], $nama);
        }
        $this->assertSame(0, $this->db->table('sewa')->countAllResults());
    }

    public function testProdukTidakAdaAtauNonaktif(): void
    {
        [, $token] = $this->userLogin();
        $this->api('post', 'api/sewa', $this->payloadSewa(9999), $token)->assertStatus(404);

        $mati = $this->buatProduk($this->kat, $this->lok, ['status' => 'nonaktif']);
        $this->api('post', 'api/sewa', $this->payloadSewa($mati), $token)->assertStatus(404);
    }

    public function testStokTidakBolehDilampaui(): void
    {
        [, $token] = $this->userLogin();
        $res = $this->api('post', 'api/sewa', $this->payloadSewa($this->produk, ['jumlah' => 3]), $token);
        $res->assertStatus(409);
        $this->assertSame(2, $this->json($res)['tersedia']);
    }

    public function testPeriodeBeririsanMenghabiskanStok(): void
    {
        [, $token] = $this->userLogin();
        $this->api('post', 'api/sewa', $this->payloadSewa($this->produk, ['jumlah' => 2]), $token)->assertStatus(201);

        // Periode sama -> stok habis
        $this->api('post', 'api/sewa', $this->payloadSewa($this->produk, ['jumlah' => 1]), $token)->assertStatus(409);

        // Periode tidak beririsan (mulai tepat di tanggal kembali) -> boleh
        $mulaiBaru = date('Y-m-d', strtotime('+13 days'));
        $this->api('post', 'api/sewa', $this->payloadSewa($this->produk, ['tanggal_sewa' => $mulaiBaru, 'jumlah' => 2]), $token)->assertStatus(201);
    }

    public function testSewaBatalMembebaskanStok(): void
    {
        [, $token] = $this->userLogin();
        $id = $this->json($this->api('post', 'api/sewa', $this->payloadSewa($this->produk, ['jumlah' => 2]), $token))['data']['id_sewa'];

        $this->api('post', 'api/sewa', $this->payloadSewa($this->produk), $token)->assertStatus(409);
        $this->api('post', "api/sewa/{$id}/batal", [], $token)->assertStatus(200);
        $this->api('post', 'api/sewa', $this->payloadSewa($this->produk), $token)->assertStatus(201);
    }

    public function testRiwayatHanyaMilikSendiri(): void
    {
        [, $tokenA] = $this->userLogin('a@example.com');
        $this->buatUser('b@example.com');
        $tokenB = $this->loginToken('b@example.com');

        $idA = $this->json($this->api('post', 'api/sewa', $this->payloadSewa($this->produk), $tokenA))['data']['id_sewa'];

        $this->assertCount(1, $this->json($this->api('get', 'api/sewa', [], $tokenA))['data']);
        $this->assertCount(0, $this->json($this->api('get', 'api/sewa', [], $tokenB))['data']);

        $this->api('get', "api/sewa/{$idA}", [], $tokenA)->assertStatus(200);
        $this->api('get', "api/sewa/{$idA}", [], $tokenB)->assertStatus(404);
        $this->api('post', "api/sewa/{$idA}/batal", [], $tokenB)->assertStatus(404);
    }

    public function testRiwayatMemuatInfoProduk(): void
    {
        [, $token] = $this->userLogin();
        $this->api('post', 'api/sewa', $this->payloadSewa($this->produk), $token);
        $row = $this->json($this->api('get', 'api/sewa', [], $token))['data'][0];
        $this->assertSame('Canon EOS 90D', $row['nama_produk']);
        $this->assertSame('Cilacap', $row['nama_lokasi']);
    }

    public function testBatalHanyaUntukPending(): void
    {
        [, $token] = $this->userLogin();
        $id = $this->json($this->api('post', 'api/sewa', $this->payloadSewa($this->produk), $token))['data']['id_sewa'];
        $this->db->table('sewa')->where('id_sewa', $id)->update(['status' => 'dipinjam']);

        $this->api('post', "api/sewa/{$id}/batal", [], $token)->assertStatus(409);
    }
}
