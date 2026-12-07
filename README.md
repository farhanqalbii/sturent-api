# Sturent API (CodeIgniter 4)

Backend REST API untuk aplikasi mobile **Sturent** (penyewaan peralatan studio foto/video).

---

## 1. Persyaratan
- PHP 8.2+ (dengan ekstensi `mysqli`, `intl`, `mbstring`)
- Composer
- MySQL / MariaDB (mis. melalui Laragon)

---

## 2. Konfigurasi Database & Environment
1. Salin atau sesuaikan file `.env` di root project (file `.env` sudah masuk `.gitignore` dan **tidak boleh** di-commit ke repository):
   ```ini
   CI_ENVIRONMENT = development

   database.default.hostname = localhost
   database.default.database = cobaweb2(mobile)
   database.default.username = <DB_USER>
   database.default.password = <DB_PASSWORD>
   database.default.DBDriver = MySQLi
   database.default.port = 3306

   # Opsional: daftar origin untuk Flutter Web / browser (pisahkan dengan koma)
   # cors.allowedOrigins = http://localhost:5000,https://app.domain-anda.com
   ```
2. Jalankan migration non-destruktif untuk menyiapkan tabel `api_tokens`, kolom tambahan pada `sewa` (`nama_penyewa`, `no_telepon`, `nik`, `catatan`), serta index:
   ```powershell
   php spark migrate
   ```
   > Migration bersifat **aditif** (`CREATE TABLE IF NOT EXISTS`, `ADD COLUMN` jika belum ada) sehingga tidak menghapus tabel atau data existing.

---

## 3. Cara Menjalankan Backend
Pastikan MySQL di Laragon sudah menyala, lalu jalankan:
```powershell
cd C:\laragon\www\sturent-api
php spark serve
```
Server berjalan di `http://localhost:8080`.

Agar bisa diakses dari **HP fisik** pada jaringan Wi-Fi yang sama:
```powershell
php spark serve --host 0.0.0.0 --port 8080
```

---

## 4. Mekanisme Autentikasi
- Login (`POST /api/login`) menghasilkan token acak 64 karakter hex.
- Database hanya menyimpan hash **SHA-256** token pada tabel `api_tokens` (masa berlaku 30 hari).
- Password disimpan menggunakan `password_hash()` (bcrypt/argon) dan tidak pernah dikembalikan pada response API.
- Endpoint yang membutuhkan login wajib menyertakan header:
  ```http
  Authorization: Bearer <token>
  ```
- Identitas user selalu diambil dari token di server; parameter `id_user` dari body request diabaikan.
- `POST /api/logout` mencabut token aktif di server.

---

## 5. Daftar Endpoint API

### Format Response Seragam
- **Sukses:**
  ```json
  {
    "status": 200,
    "message": "Pesan deskriptif",
    "data": {}
  }
  ```
- **Error Validasi (422):**
  ```json
  {
    "status": 422,
    "message": "Data yang dikirim tidak valid.",
    "errors": {
      "field": "Pesan error"
    }
  }
  ```

### Autentikasi
| Method | Endpoint | Auth | Keterangan |
|---|---|---|---|
| `POST` | `/api/register` | Publik | Registrasi akun (`username`, `email`, `password` min. 8 karakter) |
| `POST` | `/api/login` | Publik | Login (`email`, `password`), dibatasi rate limit 5x/menit |
| `POST` | `/api/logout` | Bearer | Mencabut token sesi aktif |
| `GET` | `/api/me` | Bearer | Mengambil profil user yang sedang login |
| `POST` | `/api/forgot-password` | Publik | Meminta kode reset 6 digit ke email (berlaku 30 menit) |
| `POST` | `/api/reset-password` | Publik | Mengganti password (`email`, `kode`, `password`) dan mencabut sesi lama |

### Katalog & Gambar
| Method | Endpoint | Auth | Keterangan |
|---|---|---|---|
| `GET` | `/api/produk` | Publik | Daftar produk aktif (opsional query: `kategori`, `lokasi`, `q`, `page`, `per_page`) |
| `GET` | `/api/produk/{id}` | Opsional | Detail produk + status `is_bookmarked` (404 jika tidak ditemukan/nonaktif) |
| `GET` | `/api/kategori` | Publik | Daftar semua kategori |
| `GET` | `/api/kategori/{id}/produk` | Publik | Produk per kategori (array kosong jika kategori tidak memiliki produk) |
| `GET` | `/api/koleksi/{id}` | Publik | Alias kompatibilitas untuk `/api/kategori/{id}/produk` |
| `GET` | `/api/lokasi` | Publik | Daftar semua lokasi |
| `GET` | `/api/produk-lokasi/{id}` | Publik | Produk per lokasi |
| `GET` | `/api/uploads/{filename}` | Publik | Menyajikan gambar dari `public/uploads/` (dilindungi dari path traversal) |

### Koleksi / Bookmark
| Method | Endpoint | Auth | Keterangan |
|---|---|---|---|
| `GET` | `/api/koleksi` | Bearer | Daftar koleksi milik user yang sedang login |
| `POST` | `/api/koleksi` | Bearer | Tambah bookmark (`{ "id_produk": 1 }`), idempoten tanpa duplikasi |
| `POST` | `/api/koleksi/toggle` | Bearer | Toggle bookmark (`{ "id_produk": 1 }`) |
| `DELETE` | `/api/koleksi/{id_produk}` | Bearer | Hapus bookmark berdasarkan `id_produk` |

### Penyewaan
| Method | Endpoint | Auth | Keterangan |
|---|---|---|---|
| `GET` | `/api/sewa` | Bearer | Riwayat penyewaan milik user yang sedang login |
| `GET` | `/api/sewa/{id}` | Bearer | Detail penyewaan milik user login |
| `POST` | `/api/sewa` | Bearer | Ajukan penyewaan baru (total harga dihitung server, stok divalidasi dengan transaksi + row lock) |
| `POST` | `/api/sewa/{id}/batal` | Bearer | Batalkan pengajuan yang masih berstatus `pending` |

**Contoh Request `POST /api/sewa`:**
```json
{
  "id_produk": 1,
  "tanggal_sewa": "2026-12-20",
  "durasi": 3,
  "jumlah": 1,
  "nama_penyewa": "Budi Santoso",
  "no_telepon": "081234567890",
  "nik": "3301123456789012",
  "catatan": "Ambil pukul 09.00"
}
```
> `total_harga` tidak perlu dikirim dari aplikasi; server selalu menghitung `harga_sewa × durasi × jumlah`.

---

## 6. Cara Menjalankan Test Backend
Pengujian berjalan menggunakan database terpisah `sturent_test` (grup koneksi `tests` di `app/Config/Database.php`), sehingga **tidak menyentuh** database development/production.

```powershell
cd C:\laragon\www\sturent-api
php vendor\bin\phpunit -c phpunit.dist.xml --no-coverage
```
