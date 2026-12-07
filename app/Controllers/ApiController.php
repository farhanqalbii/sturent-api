<?php

namespace App\Controllers;

use App\Models\ApiTokenModel;
use App\Models\KategoriModel;
use App\Models\KoleksiModel;
use App\Models\LokasiModel;
use App\Models\ProdukModel;
use App\Models\SewaModel;
use App\Models\UserModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\RESTful\ResourceController;
use InvalidArgumentException;
use Throwable;

/**
 * API Sturent.
 *
 * Format respons seragam:  { "status": <int>, "message": <string>, "data": <mixed>, "errors"?: {...} }
 * Autentikasi: header "Authorization: Bearer <token>" (token didapat dari POST /api/login).
 */
class ApiController extends ResourceController
{
    protected $format = 'json';

    private const TOKEN_TTL_DAYS   = 30;
    private const SEWA_MAX_DURASI  = 30;
    private const SEWA_MAX_JUMLAH  = 20;
    private const MAX_PER_PAGE     = 100;
    private const RESET_TTL_MENIT  = 30;

    private ?array $authUser = null;

    // ------------------------------------------------------------------
    // Infrastruktur
    // ------------------------------------------------------------------

    /** Semua method dibungkus agar error tidak membocorkan stack trace / info database. */
    public function _remap($method, ...$params)
    {
        try {
            if (! method_exists($this, $method)) {
                return $this->kirim(404, 'Endpoint tidak ditemukan.');
            }

            return $this->{$method}(...$params);
        } catch (InvalidArgumentException $e) {
            return $this->kirim(400, $e->getMessage());
        } catch (Throwable $e) {
            log_message('error', '[API] {class}: {message} @ {file}:{line}', [
                'class'   => get_class($e),
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
            ]);

            return $this->kirim(500, 'Terjadi kesalahan pada server.');
        }
    }

    private function kirim(int $status, string $message, $data = null, array $extra = []): ResponseInterface
    {
        $body = ['status' => $status, 'message' => $message];
        if ($data !== null) {
            $body['data'] = $data;
        }

        return $this->respond($body + $extra, $status);
    }

    private function gagalValidasi(array $errors): ResponseInterface
    {
        return $this->kirim(422, 'Data yang dikirim tidak valid.', null, ['errors' => $errors]);
    }

    /** Membaca body JSON (fallback ke form-data). */
    private function input(): array
    {
        $raw = trim((string) $this->request->getBody());
        if ($raw !== '' && ($raw[0] === '{' || $raw[0] === '[')) {
            $data = json_decode($raw, true);
            if (! is_array($data)) {
                throw new InvalidArgumentException('Body JSON tidak valid.');
            }

            return $data;
        }

        return $this->request->getPost() ?: [];
    }

    private function str(array $in, string $key): string
    {
        $v = $in[$key] ?? '';

        return is_scalar($v) ? trim((string) $v) : '';
    }

    /** Integer ketat: hanya angka bulat positif (string/int). */
    private function intPositif(array $in, string $key): ?int
    {
        $v = $in[$key] ?? null;
        if (is_int($v)) {
            return $v > 0 ? $v : null;
        }
        if (is_string($v) && preg_match('/^[1-9][0-9]{0,9}$/', trim($v))) {
            return (int) $v;
        }

        return null;
    }

    private function clientIp(): string
    {
        return $this->request->getIPAddress();
    }

    // ------------------------------------------------------------------
    // Autentikasi & token
    // ------------------------------------------------------------------

    /** Mengembalikan data user dari bearer token, atau null bila tidak sah. */
    private function authenticate(): ?array
    {
        if ($this->authUser !== null) {
            return $this->authUser;
        }

        $header = $this->request->getHeaderLine('Authorization');
        if (! preg_match('/^Bearer\s+([a-f0-9]{64})$/', $header, $m)) {
            return null;
        }

        $hash = hash('sha256', $m[1]);
        $row  = (new ApiTokenModel())
            ->where('token_hash', $hash)
            ->where('expires_at >', date('Y-m-d H:i:s'))
            ->first();
        if (! $row) {
            return null;
        }

        $user = (new UserModel())
            ->where('id', (int) $row['id_user'])
            ->where('active', 1)
            ->where('deleted_at', null)
            ->first();
        if (! $user) {
            return null;
        }

        return $this->authUser = [
            'id'         => (int) $user['id'],
            'email'      => $user['email'],
            'username'   => $user['username'],
            'token_hash' => $hash,
        ];
    }

    private function tidakLogin(): ResponseInterface
    {
        return $this->kirim(401, 'Sesi tidak valid atau sudah berakhir. Silakan login kembali.');
    }

    public function preflight()
    {
        return $this->response->setStatusCode(204);
    }

    public function register()
    {
        $in    = $this->input();
        $email = strtolower($this->str($in, 'email'));
        $nama  = $this->str($in, 'username');
        $pass  = is_string($in['password'] ?? null) ? $in['password'] : '';

        $err = [];
        if ($email === '' || strlen($email) > 255 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err['email'] = 'Format email tidak valid.';
        }
        if (mb_strlen($nama) < 3 || mb_strlen($nama) > 30 || ! preg_match('/^[\p{L}\p{N} ._-]+$/u', $nama)) {
            $err['username'] = 'Nama harus 3-30 karakter (huruf, angka, spasi, titik, garis bawah).';
        }
        if (strlen($pass) < 8 || strlen($pass) > 72) {
            $err['password'] = 'Password harus 8-72 karakter.';
        }
        if ($err) {
            return $this->gagalValidasi($err);
        }

        $users = new UserModel();
        if ($users->where('email', $email)->first()) {
            return $this->kirim(409, 'Email sudah digunakan.');
        }
        if ($users->where('username', $nama)->first()) {
            return $this->kirim(409, 'Nama pengguna sudah digunakan.');
        }

        $now = date('Y-m-d H:i:s');
        $id  = $users->insert([
            'email'         => $email,
            'username'      => $nama,
            'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
            'active'        => 1,
        ], true);
        if (! $id) {
            return $this->kirim(500, 'Registrasi gagal.');
        }
        db_connect()->table('users')->where('id', $id)->update(['created_at' => $now, 'updated_at' => $now]);

        return $this->kirim(201, 'Registrasi berhasil.', ['id' => (int) $id, 'email' => $email, 'username' => $nama]);
    }

    public function login()
    {
        $in    = $this->input();
        $email = strtolower($this->str($in, 'email'));
        $pass  = is_string($in['password'] ?? null) ? $in['password'] : '';

        if ($email === '' || $pass === '') {
            return $this->gagalValidasi(['email' => 'Email dan password wajib diisi.']);
        }

        // Rate limit: 5 percobaan / menit per kombinasi IP + email
        $throttler = service('throttler');
        $kunci     = 'login_' . md5($email . '|' . $this->clientIp());
        if ($throttler->check($kunci, 5, MINUTE) === false) {
            return $this->kirim(429, 'Terlalu banyak percobaan login. Coba lagi dalam beberapa saat.');
        }

        $user = (new UserModel())->where('email', $email)->where('deleted_at', null)->first();

        // Verifikasi selalu dijalankan agar waktu respons tidak membocorkan keberadaan akun.
        $hash  = $user['password_hash'] ?? '$2y$10$usesomesillystringforsalt0uYXz6yq1g9.m5Z8vJ0C8dFxQ5rZ1e6hK';
        $valid = password_verify($pass, $hash);

        if (! $user || ! $valid) {
            return $this->kirim(401, 'Email atau password salah.');
        }
        if ((int) $user['active'] !== 1) {
            return $this->kirim(403, 'Akun belum aktif atau dinonaktifkan.');
        }

        $throttler->remove($kunci);

        $token   = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', strtotime('+' . self::TOKEN_TTL_DAYS . ' days'));
        $tokens  = new ApiTokenModel();
        $tokens->where('id_user', (int) $user['id'])->where('expires_at <', date('Y-m-d H:i:s'))->delete();
        $tokens->insert([
            'id_user'    => (int) $user['id'],
            'token_hash' => hash('sha256', $token),
            'expires_at' => $expires,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $this->kirim(200, 'Login berhasil.', [
            'id'         => (int) $user['id'],
            'email'      => $user['email'],
            'username'   => $user['username'],
            'token'      => $token,
            'expires_at' => $expires,
        ]);
    }

    public function logout()
    {
        $user = $this->authenticate();
        if (! $user) {
            return $this->tidakLogin();
        }
        (new ApiTokenModel())->where('token_hash', $user['token_hash'])->delete();

        return $this->kirim(200, 'Logout berhasil.');
    }

    public function me()
    {
        $user = $this->authenticate();
        if (! $user) {
            return $this->tidakLogin();
        }

        return $this->kirim(200, 'Berhasil mengambil profil.', [
            'id' => $user['id'], 'email' => $user['email'], 'username' => $user['username'],
        ]);
    }

    /**
     * Lupa password: mengirim kode 6 digit via email (berlaku 30 menit).
     * Respons selalu sama agar keberadaan akun tidak bocor.
     */
    public function forgotPassword()
    {
        $in    = $this->input();
        $email = strtolower($this->str($in, 'email'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->gagalValidasi(['email' => 'Format email tidak valid.']);
        }

        $kunci = 'forgot_' . md5($email . '|' . $this->clientIp());
        if (service('throttler')->check($kunci, 3, 10 * MINUTE) === false) {
            return $this->kirim(429, 'Terlalu banyak permintaan. Coba lagi nanti.');
        }

        $pesan = 'Jika email terdaftar, kode reset password telah dikirim.';
        $users = new UserModel();
        $user  = $users->where('email', $email)->where('active', 1)->where('deleted_at', null)->first();
        if (! $user) {
            return $this->kirim(200, $pesan);
        }

        $kode = (string) random_int(100000, 999999);
        db_connect()->table('users')->where('id', (int) $user['id'])->update([
            'reset_hash'    => hash('sha256', $kode),
            'reset_at'      => null,
            'reset_expires' => date('Y-m-d H:i:s', strtotime('+' . self::RESET_TTL_MENIT . ' minutes')),
        ]);

        if (ENVIRONMENT !== 'testing') {
            try {
                $mail = service('email');
                $mail->setTo($email);
                $mail->setSubject('Kode Reset Password Sturent');
                $mail->setMessage("Kode reset password Anda: {$kode}\nBerlaku " . self::RESET_TTL_MENIT . ' menit. Abaikan jika Anda tidak memintanya.');
                if (! $mail->send(false)) {
                    log_message('warning', '[API] Email reset password gagal dikirim (periksa konfigurasi Config\\Email).');
                }
            } catch (Throwable $e) {
                log_message('warning', '[API] Email reset password gagal dikirim: {m}', ['m' => $e->getMessage()]);
            }
        }

        return $this->kirim(200, $pesan);
    }

    public function resetPassword()
    {
        $in    = $this->input();
        $email = strtolower($this->str($in, 'email'));
        $kode  = $this->str($in, 'kode');
        $pass  = is_string($in['password'] ?? null) ? $in['password'] : '';

        $err = [];
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err['email'] = 'Format email tidak valid.';
        }
        if (! preg_match('/^[0-9]{6}$/', $kode)) {
            $err['kode'] = 'Kode harus 6 digit.';
        }
        if (strlen($pass) < 8 || strlen($pass) > 72) {
            $err['password'] = 'Password harus 8-72 karakter.';
        }
        if ($err) {
            return $this->gagalValidasi($err);
        }

        $kunci = 'reset_' . md5($email . '|' . $this->clientIp());
        if (service('throttler')->check($kunci, 5, 10 * MINUTE) === false) {
            return $this->kirim(429, 'Terlalu banyak percobaan. Coba lagi nanti.');
        }

        $users = new UserModel();
        $user  = $users->where('email', $email)->where('active', 1)->where('deleted_at', null)->first();
        $ok    = $user
            && ! empty($user['reset_hash'])
            && ! empty($user['reset_expires'])
            && strtotime($user['reset_expires']) > time()
            && hash_equals($user['reset_hash'], hash('sha256', $kode));

        if (! $ok) {
            return $this->kirim(400, 'Kode tidak valid atau sudah kedaluwarsa.');
        }

        db_connect()->table('users')->where('id', (int) $user['id'])->update([
            'password_hash'    => password_hash($pass, PASSWORD_DEFAULT),
            'reset_hash'       => null,
            'reset_at'         => date('Y-m-d H:i:s'),
            'reset_expires'    => null,
            'force_pass_reset' => 0,
            'updated_at'       => date('Y-m-d H:i:s'),
        ]);
        // Cabut semua sesi lama
        (new ApiTokenModel())->where('id_user', (int) $user['id'])->delete();

        return $this->kirim(200, 'Password berhasil diubah. Silakan login.');
    }

    // ------------------------------------------------------------------
    // Katalog
    // ------------------------------------------------------------------

    /** Pagination opsional: bila per_page tidak dikirim, semua data dikembalikan. */
    private function daftarProduk(array $filter): ResponseInterface
    {
        $model   = new ProdukModel();
        $total   = $model->hitung($filter);
        $perPage = $this->request->getGet('per_page');
        $page    = max(1, (int) ($this->request->getGet('page') ?? 1));

        if ($perPage !== null && $perPage !== '') {
            $perPage = min(self::MAX_PER_PAGE, max(1, (int) $perPage));
            $data    = $model->cari($filter, $perPage, ($page - 1) * $perPage);
            $meta    = ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'total_pages' => (int) ceil($total / $perPage)];
        } else {
            $data = $model->cari($filter);
            $meta = ['page' => 1, 'per_page' => $total, 'total' => $total, 'total_pages' => 1];
        }

        return $this->kirim(200, 'Berhasil mengambil data produk.', $data, ['meta' => $meta]);
    }

    public function listProduk()
    {
        $filter = ['q' => $this->request->getGet('q')];
        foreach (['kategori' => 'id_kategori', 'lokasi' => 'id_lokasi'] as $param => $kolom) {
            $v = $this->request->getGet($param);
            if ($v !== null && $v !== '') {
                if (! ctype_digit((string) $v)) {
                    return $this->gagalValidasi([$param => 'Harus berupa angka.']);
                }
                $filter[$kolom] = (int) $v;
            }
        }

        return $this->daftarProduk($filter);
    }

    public function showProduk($id = null)
    {
        $produk = (new ProdukModel())->getDetailProduk((int) $id);
        if (! $produk) {
            return $this->kirim(404, 'Produk tidak ditemukan.');
        }

        // Autentikasi opsional: bila login, sertakan status bookmark.
        $user                 = $this->authenticate();
        $produk['is_bookmarked'] = $user ? (new KoleksiModel())->isBookmarked($user['id'], (int) $id) : false;

        return $this->kirim(200, 'Berhasil mengambil detail produk.', $produk);
    }

    public function getKategori()
    {
        return $this->kirim(200, 'Berhasil mengambil data kategori.', (new KategoriModel())->findAll());
    }

    public function getProdukByKategori($id = null)
    {
        if (! (new KategoriModel())->find((int) $id)) {
            return $this->kirim(404, 'Kategori tidak ditemukan.');
        }

        return $this->daftarProduk(['id_kategori' => (int) $id]);
    }

    public function getLokasi()
    {
        return $this->kirim(200, 'Berhasil mengambil data lokasi.', (new LokasiModel())->findAll());
    }

    public function getProdukByLokasi($id = null)
    {
        if (! (new LokasiModel())->find((int) $id)) {
            return $this->kirim(404, 'Lokasi tidak ditemukan.');
        }

        return $this->daftarProduk(['id_lokasi' => (int) $id]);
    }

    public function serveImage($filename = '')
    {
        $filename = rawurldecode((string) $filename);
        $mimeMap  = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];
        $ext      = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        $namaValid = $filename !== ''
            && $filename === basename($filename)
            && preg_match('/^[\w.\- ]+$/u', $filename)
            && isset($mimeMap[$ext]);

        $dir  = realpath(FCPATH . 'uploads');
        $path = ($namaValid && $dir) ? realpath($dir . DIRECTORY_SEPARATOR . $filename) : false;

        if (! $path || strpos($path, $dir . DIRECTORY_SEPARATOR) !== 0 || ! is_file($path)) {
            return $this->kirim(404, 'Gambar tidak ditemukan.');
        }

        return $this->response
            ->setStatusCode(200)
            ->setContentType($mimeMap[$ext])
            ->setHeader('Cache-Control', 'public, max-age=86400')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody(file_get_contents($path));
    }

    // ------------------------------------------------------------------
    // Koleksi / bookmark
    // ------------------------------------------------------------------

    public function getKoleksi()
    {
        $user = $this->authenticate();
        if (! $user) {
            return $this->tidakLogin();
        }

        return $this->kirim(200, 'Berhasil mengambil koleksi.', (new KoleksiModel())->getKoleksiByUser($user['id']));
    }

    public function addKoleksi()
    {
        return $this->ubahKoleksi('tambah');
    }

    public function toggleKoleksi()
    {
        return $this->ubahKoleksi('toggle');
    }

    public function removeKoleksi($idProduk = null)
    {
        return $this->ubahKoleksi('hapus', (int) $idProduk);
    }

    /** Identitas user SELALU dari token; id_user dari body diabaikan. */
    private function ubahKoleksi(string $aksi, ?int $idProduk = null): ResponseInterface
    {
        $user = $this->authenticate();
        if (! $user) {
            return $this->tidakLogin();
        }

        if ($idProduk === null) {
            $idProduk = $this->intPositif($this->input(), 'id_produk');
        }
        if (! $idProduk) {
            return $this->gagalValidasi(['id_produk' => 'id_produk wajib berupa angka positif.']);
        }

        $db = db_connect();
        $db->transBegin();
        // Kunci baris user agar dua request bersamaan tidak membuat duplikasi.
        $db->query('SELECT id FROM users WHERE id = ? FOR UPDATE', [$user['id']]);

        $ada = $db->table('koleksi')->where('id_user', $user['id'])->where('id_produk', $idProduk)->get()->getRowArray();

        if ($aksi === 'hapus' || ($aksi === 'toggle' && $ada)) {
            $db->table('koleksi')->where('id_user', $user['id'])->where('id_produk', $idProduk)->delete();
            $db->transCommit();

            return $this->kirim(200, 'Produk dihapus dari koleksi.', ['is_bookmarked' => false], ['is_bookmarked' => false]);
        }

        if (! $ada) {
            $produk = $db->table('produk')->where('id_produk', $idProduk)->where('status', 'aktif')->get()->getRowArray();
            if (! $produk) {
                $db->transRollback();

                return $this->kirim(404, 'Produk tidak ditemukan.');
            }
            $db->table('koleksi')->insert(['id_user' => $user['id'], 'id_produk' => $idProduk]);
        }
        $db->transCommit();

        return $this->kirim(200, 'Produk ditambahkan ke koleksi.', ['is_bookmarked' => true], ['is_bookmarked' => true]);
    }

    // ------------------------------------------------------------------
    // Penyewaan
    // ------------------------------------------------------------------

    public function riwayatSewa()
    {
        $user = $this->authenticate();
        if (! $user) {
            return $this->tidakLogin();
        }

        return $this->kirim(200, 'Berhasil mengambil riwayat penyewaan.', (new SewaModel())->riwayatByUser($user['id']));
    }

    public function detailSewa($id = null)
    {
        $user = $this->authenticate();
        if (! $user) {
            return $this->tidakLogin();
        }
        $sewa = (new SewaModel())->detailByUser((int) $id, $user['id']);
        if (! $sewa) {
            return $this->kirim(404, 'Data penyewaan tidak ditemukan.');
        }

        return $this->kirim(200, 'Berhasil mengambil detail penyewaan.', $sewa);
    }

    /** User hanya boleh membatalkan pengajuan yang masih berstatus pending. */
    public function batalSewa($id = null)
    {
        $user = $this->authenticate();
        if (! $user) {
            return $this->tidakLogin();
        }
        $model = new SewaModel();
        $sewa  = $model->detailByUser((int) $id, $user['id']);
        if (! $sewa) {
            return $this->kirim(404, 'Data penyewaan tidak ditemukan.');
        }
        if ($sewa['status'] !== 'pending') {
            return $this->kirim(409, 'Hanya pengajuan berstatus pending yang dapat dibatalkan.');
        }
        $model->update((int) $id, ['status' => 'batal']);

        return $this->kirim(200, 'Pengajuan sewa dibatalkan.', $model->detailByUser((int) $id, $user['id']));
    }

    /**
     * Alur status: pending (diajukan) -> dipinjam (disetujui admin) -> selesai; atau batal.
     * Stok produk tidak dikurangi saat pengajuan; ketersediaan dihitung dari total jumlah sewa
     * berstatus pending/dipinjam yang periodenya beririsan.
     * Total harga SELALU dihitung server: harga_sewa x durasi x jumlah.
     */
    public function tambahSewa()
    {
        $user = $this->authenticate();
        if (! $user) {
            return $this->tidakLogin();
        }

        $in       = $this->input();
        $idProduk = $this->intPositif($in, 'id_produk');
        $durasi   = $this->intPositif($in, 'durasi');
        $jumlah   = array_key_exists('jumlah', $in) ? $this->intPositif($in, 'jumlah') : 1;
        $tanggal  = $this->str($in, 'tanggal_sewa');
        $nama     = $this->str($in, 'nama_penyewa');
        $telepon  = preg_replace('/[\s-]/', '', $this->str($in, 'no_telepon'));
        $nik      = $this->str($in, 'nik');
        $catatan  = $this->str($in, 'catatan');

        $err = [];
        if (! $idProduk) {
            $err['id_produk'] = 'Produk wajib dipilih.';
        }
        if (! $durasi || $durasi > self::SEWA_MAX_DURASI) {
            $err['durasi'] = 'Durasi harus 1-' . self::SEWA_MAX_DURASI . ' hari.';
        }
        if (! $jumlah || $jumlah > self::SEWA_MAX_JUMLAH) {
            $err['jumlah'] = 'Jumlah harus 1-' . self::SEWA_MAX_JUMLAH . '.';
        }
        $dt = \DateTime::createFromFormat('!Y-m-d', $tanggal);
        if (! $dt || $dt->format('Y-m-d') !== $tanggal) {
            $err['tanggal_sewa'] = 'Format tanggal harus YYYY-MM-DD.';
        } elseif ($tanggal < date('Y-m-d')) {
            $err['tanggal_sewa'] = 'Tanggal sewa tidak boleh di masa lalu.';
        }
        if (mb_strlen($nama) < 3 || mb_strlen($nama) > 100) {
            $err['nama_penyewa'] = 'Nama penyewa wajib diisi (3-100 karakter).';
        }
        if (! preg_match('/^(\+62|62|0)8[0-9]{8,12}$/', $telepon)) {
            $err['no_telepon'] = 'Nomor telepon tidak valid (contoh: 081234567890).';
        }
        if (! preg_match('/^[0-9]{16}$/', $nik)) {
            $err['nik'] = 'NIK harus 16 digit angka.';
        }
        if (mb_strlen($catatan) > 255) {
            $err['catatan'] = 'Catatan maksimal 255 karakter.';
        }
        if ($err) {
            return $this->gagalValidasi($err);
        }

        $kembali = date('Y-m-d', strtotime($tanggal . " +{$durasi} days"));

        $db = db_connect();
        $db->transBegin();

        // Kunci baris produk: request bersamaan untuk produk yang sama diproses bergantian.
        $produk = $db->query('SELECT * FROM produk WHERE id_produk = ? FOR UPDATE', [$idProduk])->getRowArray();
        if (! $produk || $produk['status'] !== 'aktif') {
            $db->transRollback();

            return $this->kirim(404, 'Produk tidak ditemukan atau tidak tersedia.');
        }

        $terpakai = (int) $db->query(
            "SELECT COALESCE(SUM(jumlah), 0) AS s FROM sewa
              WHERE id_produk = ? AND status IN ('pending','dipinjam')
                AND tanggal_sewa < ? AND tanggal_kembali > ?",
            [$idProduk, $kembali, $tanggal]
        )->getRow()->s;

        $tersedia = (int) $produk['stok'] - $terpakai;
        if ($jumlah > $tersedia) {
            $db->transRollback();

            return $this->kirim(409, 'Stok tidak mencukupi untuk periode tersebut. Tersedia: ' . max(0, $tersedia) . '.', null, ['tersedia' => max(0, $tersedia)]);
        }

        $total = (int) $produk['harga_sewa'] * $durasi * $jumlah;

        $db->table('sewa')->insert([
            'id_user'         => $user['id'],
            'id_produk'       => $idProduk,
            'tanggal_sewa'    => $tanggal,
            'durasi'          => $durasi,
            'tanggal_kembali' => $kembali,
            'total_harga'     => $total,
            'status'          => 'pending',
            'jumlah'          => $jumlah,
            'nama_penyewa'    => $nama,
            'no_telepon'      => $telepon,
            'nik'             => $nik,
            'catatan'         => $catatan !== '' ? $catatan : null,
        ]);
        $idSewa = (int) $db->insertID();
        $db->transCommit();

        return $this->kirim(
            201,
            'Penyewaan berhasil diajukan, menunggu konfirmasi admin.',
            (new SewaModel())->detailByUser($idSewa, $user['id'])
        );
    }
}
