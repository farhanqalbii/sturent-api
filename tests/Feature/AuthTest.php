<?php

namespace Tests\Feature;

use Tests\Support\ApiTestCase;

/**
 * @internal
 */
final class AuthTest extends ApiTestCase
{
    public function testRegisterBerhasil(): void
    {
        $res = $this->api('post', 'api/register', ['username' => 'Siti Aminah', 'email' => 'siti@example.com', 'password' => 'Rahasia123']);
        $res->assertStatus(201);
        $j = $this->json($res);
        $this->assertSame('siti@example.com', $j['data']['email']);
        $this->assertArrayNotHasKey('password_hash', $j['data']);

        $row = $this->db->table('users')->where('email', 'siti@example.com')->get()->getRowArray();
        $this->assertNotSame('Rahasia123', $row['password_hash']);
        $this->assertTrue(password_verify('Rahasia123', $row['password_hash']));
    }

    public function testRegisterDuplikatEmailDitolak(): void
    {
        $this->buatUser('dup@example.com');
        $res = $this->api('post', 'api/register', ['username' => 'Nama Lain', 'email' => 'dup@example.com', 'password' => 'Rahasia123']);
        $res->assertStatus(409);
    }

    public function testRegisterPasswordLemahDanEmailSalahDitolak(): void
    {
        $res = $this->api('post', 'api/register', ['username' => 'Ab', 'email' => 'bukan-email', 'password' => '123']);
        $res->assertStatus(422);
        $errors = $this->json($res)['errors'];
        $this->assertArrayHasKey('email', $errors);
        $this->assertArrayHasKey('username', $errors);
        $this->assertArrayHasKey('password', $errors);
    }

    public function testLoginBerhasilMengembalikanTokenTanpaHash(): void
    {
        $id = $this->buatUser();
        $res = $this->api('post', 'api/login', ['email' => 'budi@example.com', 'password' => 'Rahasia123']);
        $res->assertStatus(200);
        $d = $this->json($res)['data'];

        $this->assertSame($id, $d['id']);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $d['token']);
        $this->assertArrayNotHasKey('password_hash', $d);
        // Token disimpan sebagai hash, bukan plaintext
        $this->assertSame(0, $this->db->table('api_tokens')->where('token_hash', $d['token'])->countAllResults());
        $this->assertSame(1, $this->db->table('api_tokens')->where('token_hash', hash('sha256', $d['token']))->countAllResults());
    }

    public function testLoginPasswordSalahDanEmailTidakAdaPesanSama(): void
    {
        $this->buatUser();
        $a = $this->api('post', 'api/login', ['email' => 'budi@example.com', 'password' => 'salah-salah']);
        $b = $this->api('post', 'api/login', ['email' => 'tidakada' . uniqid() . '@example.com', 'password' => 'salah-salah']);
        $a->assertStatus(401);
        $b->assertStatus(401);
        $this->assertSame($this->json($a)['message'], $this->json($b)['message']);
    }

    public function testLoginAkunNonaktifDitolak(): void
    {
        $this->buatUser('off@example.com', 'Rahasia123', 'Akun Off', 0);
        $this->api('post', 'api/login', ['email' => 'off@example.com', 'password' => 'Rahasia123'])->assertStatus(403);
    }

    public function testLoginDibatasiRateLimit(): void
    {
        $email = 'rl' . uniqid() . '@example.com';
        $this->buatUser($email);
        $last = 0;
        for ($i = 0; $i < 7; $i++) {
            $last = $this->api('post', 'api/login', ['email' => $email, 'password' => 'salah-salah'])->response()->getStatusCode();
        }
        $this->assertSame(429, $last);
    }

    public function testEndpointButuhLoginTanpaToken(): void
    {
        $this->api('get', 'api/me')->assertStatus(401);
        $this->api('get', 'api/koleksi')->assertStatus(401);
        $this->api('get', 'api/sewa')->assertStatus(401);
        $this->api('post', 'api/sewa', [])->assertStatus(401);
        $this->api('get', 'api/me', [], str_repeat('a', 64))->assertStatus(401);
    }

    public function testMeDanLogoutMencabutToken(): void
    {
        [$id, $token] = $this->userLogin();
        $res = $this->api('get', 'api/me', [], $token);
        $res->assertStatus(200);
        $this->assertSame($id, $this->json($res)['data']['id']);

        $this->api('post', 'api/logout', [], $token)->assertStatus(200);
        $this->api('get', 'api/me', [], $token)->assertStatus(401);
    }

    public function testTokenKedaluwarsaDitolak(): void
    {
        [, $token] = $this->userLogin();
        $this->db->table('api_tokens')->update(['expires_at' => date('Y-m-d H:i:s', strtotime('-1 minute'))]);
        $this->api('get', 'api/me', [], $token)->assertStatus(401);
    }

    public function testLupaDanResetPassword(): void
    {
        [$id, $token] = $this->userLogin('lupa@example.com');

        // Permintaan untuk email tak dikenal tetap 200 (tidak membocorkan akun)
        $this->api('post', 'api/forgot-password', ['email' => 'asing' . uniqid() . '@example.com'])->assertStatus(200);
        $this->api('post', 'api/forgot-password', ['email' => 'lupa@example.com'])->assertStatus(200);

        $row = $this->db->table('users')->where('id', $id)->get()->getRowArray();
        $this->assertNotEmpty($row['reset_hash']);

        // Kode salah ditolak
        $this->api('post', 'api/reset-password', ['email' => 'lupa@example.com', 'kode' => '000000', 'password' => 'PasswordBaru1'])->assertStatus(400);

        // Pasang kode yang diketahui lalu reset
        $this->db->table('users')->where('id', $id)->update([
            'reset_hash'    => hash('sha256', '123456'),
            'reset_expires' => date('Y-m-d H:i:s', strtotime('+10 minutes')),
        ]);
        $this->api('post', 'api/reset-password', ['email' => 'lupa@example.com', 'kode' => '123456', 'password' => 'PasswordBaru1'])->assertStatus(200);

        // Sesi lama dicabut, password baru berlaku, kode tidak bisa dipakai ulang
        $this->api('get', 'api/me', [], $token)->assertStatus(401);
        $this->api('post', 'api/login', ['email' => 'lupa@example.com', 'password' => 'PasswordBaru1'])->assertStatus(200);
        $this->api('post', 'api/reset-password', ['email' => 'lupa@example.com', 'kode' => '123456', 'password' => 'LagiBaru123'])->assertStatus(400);
    }

    public function testKodeResetKedaluwarsaDitolak(): void
    {
        $id = $this->buatUser('exp@example.com');
        $this->db->table('users')->where('id', $id)->update([
            'reset_hash'    => hash('sha256', '654321'),
            'reset_expires' => date('Y-m-d H:i:s', strtotime('-1 minute')),
        ]);
        $this->api('post', 'api/reset-password', ['email' => 'exp@example.com', 'kode' => '654321', 'password' => 'PasswordBaru1'])->assertStatus(400);
    }

    public function testErrorTidakMembocorkanDetail(): void
    {
        $res = $this->withBody('{rusak')->withHeaders(['Content-Type' => 'application/json'])->post('api/login');
        $res->assertStatus(400);
        $this->assertStringNotContainsString('Stack', $res->getJSON());
    }
}
