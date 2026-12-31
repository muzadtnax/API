# API untuk frontend

Base URL lokal:

```text
http://127.0.0.1:8000/api
```

## Login dan token

Login menggunakan `POST /auth/login` dengan JSON:

```json
{
  "email": "wali@example.com",
  "password": "password"
}
```

Login admin menggunakan endpoint terpisah `POST /admin/login` dengan format JSON yang sama. Endpoint ini hanya menerima akun dengan role `admin`.

Kedua endpoint mengembalikan token Sanctum bertipe Bearer yang berlaku 30 hari. API menggunakan autentikasi token stateless (bukan sesi/cookie browser), jadi request frontend tidak memerlukan CSRF cookie. Sertakan token itu pada request berikutnya:

```http
Authorization: Bearer <token>
Accept: application/json
```

Endpoint autentikasi:

| Method | Path | Keterangan |
|---|---|---|
| POST | `/auth/login` | Login pengguna; dibatasi 5 percobaan per menit |
| GET | `/auth/me` | Profil pengguna yang sedang login |
| POST | `/auth/logout` | Cabut token yang sedang digunakan |
| POST | `/admin/login` | Login admin; dibatasi 5 percobaan per menit |
| POST | `/admin/logout` | Cabut token admin yang sedang digunakan |

## Endpoint admin

Semua endpoint pada bagian ini memerlukan Bearer token. Endpoint yang mengubah data admin serta daftar santri dan jenis penarikan dibatasi ke role `admin`; endpoint data lainnya menerapkan pembatasan akses sesuai role pengguna. Daftar data mendukung `page` dan `per_page` (maksimum 100).

| Method | Path | Keterangan |
|---|---|---|
| GET | `/santri` | Daftar santri aktif, wali, dan saldo |
| GET | `/santri?status=semua` | Daftar santri aktif dan nonaktif |
| POST | `/santri` | Tambah santri beserta saldo awal nol |
| PUT | `/santri/{id}` | Ubah data santri |
| DELETE | `/santri/{id}` | Nonaktifkan santri tanpa menghapus riwayat |
| PATCH | `/santri/{id}/status` | Set status santri (`aktif` atau `nonaktif`) |
| GET | `/wali-santri` | Daftar wali |
| GET | `/saldo` | Daftar saldo |
| GET | `/saldo/{saldoId}/details` | Riwayat saldo |
| GET | `/transaksi` | Daftar transaksi |
| POST | `/transaksi/manual` | Catat setoran atau penarikan manual |
| PUT | `/transaksi/manual/{id}` | Ubah transaksi manual dan catat koreksi saldo |
| DELETE | `/transaksi/manual/{id}` | Batalkan transaksi manual dan balikkan saldo; transaksi dan riwayat ledger tetap tersimpan |
| POST | `/transaksi/{id}/approve` | Setujui transaksi masuk yang pending |
| GET | `/request-penarikan` | Daftar request penarikan |
| POST | `/request-penarikan/{id}/decision` | Setujui atau tolak request pending |
| GET | `/jenis-penarikan` | Daftar jenis penarikan |
| POST | `/jenis-penarikan` | Tambah jenis penarikan |
| PUT | `/jenis-penarikan/{id}` | Ubah nama dan deskripsi jenis penarikan |
| PATCH | `/jenis-penarikan/{id}/status` | Aktifkan/nonaktifkan jenis penarikan |

Contoh tambah santri:

```json
{
  "wali_santri_id": 1,
  "nis": "S-001",
  "nama_santri": "Nama Santri",
  "kelas": "VII",
  "kamar": "A1",
  "limit_jajan": 50000
}
```

Contoh transaksi manual:

```json
{
  "santri_id": 1,
  "arah": "masuk",
  "nominal": 50000,
  "metode": "tunai",
  "tanggal": "2026-12-30"
}
```

`arah` menerima `masuk` atau `keluar`; `metode` menerima `tunai` atau `transfer`. Penarikan langsung gagal dengan respons validasi jika saldo tidak cukup, tanpa mengubah saldo maupun membuat transaksi.

Contoh keputusan request penarikan:

```json
{
  "decision": "approve",
  "catatan_admin": "Disetujui"
}
```

`decision` menerima `approve` atau `reject`. Persetujuan mengurangi saldo secara atomik dan mencatat transaksi.

## Data

Semua endpoint berikut memerlukan Bearer token. Data wali dibatasi ke wali yang sedang login; admin dapat melihat semua data. Endpoint `/auth/users` khusus admin.

| Method | Path | Keterangan |
|---|---|---|
| GET | `/auth/users` | Daftar pengguna (admin) |
| GET | `/wali-santri` | Profil wali yang diizinkan |
| GET | `/wali-santri/{id}` | Detail wali; wali hanya dapat melihat profilnya sendiri |
| GET | `/saldo` | Saldo santri yang terhubung ke wali |
| GET | `/saldo/{id}/details` | Riwayat saldo; dibatasi ke pemilik |
| GET | `/transaksi` | Transaksi santri yang terhubung ke wali |
| GET | `/request-penarikan` | Request penarikan yang diizinkan |

Daftar endpoint mendukung `page` dan `per_page` (maksimum 100), misalnya `GET /saldo?page=1&per_page=20`. Respons daftar menggunakan bentuk `success`, `message`, `data`, dan `pagination`.

## Contoh frontend JavaScript

```js
const API_URL = "http://127.0.0.1:8000/api";

const loginResponse = await fetch(`${API_URL}/auth/login`, {
  method: "POST",
  headers: { "Content-Type": "application/json", Accept: "application/json" },
  body: JSON.stringify({ email, password }),
});
const login = await loginResponse.json();
if (!loginResponse.ok) throw new Error(login.message);

const token = login.data.token;
const balanceResponse = await fetch(`${API_URL}/saldo`, {
  headers: { Authorization: `Bearer ${token}`, Accept: "application/json" },
});
const balances = await balanceResponse.json();
```

Simpan token dengan mempertimbangkan risiko XSS; jangan masukkan token ke source code atau commit. Frontend admin lokal tersedia di `/aplikasi/index.html` dan memakai base URL `http://127.0.0.1:8000/api`; sesuaikan `API_BASE` pada `public/aplikasi/script.js` di project frontend bila alamat API berbeda. Pastikan `FRONTEND_URLS` mengizinkan origin frontend (pisahkan beberapa origin dengan koma). Untuk produksi, gunakan HTTPS, set `APP_ENV=production` dan `APP_DEBUG=false`, serta konfigurasikan kredensial MySQL melalui environment deployment.

Migration `2026_12_30_000000_add_limit_jajan_and_metode_columns.php` menambahkan kolom `santri.limit_jajan` dan `transaksi.metode`. Pada database lokal yang memiliki migration lama berstatus pending, rekonsiliasi riwayat migration terlebih dahulu sebelum menjalankan seluruh migration; jangan menjalankan `php artisan migrate` tanpa memastikan migration lama tidak mencoba membuat ulang tabel yang sudah ada.
