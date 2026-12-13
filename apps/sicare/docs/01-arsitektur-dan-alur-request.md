# 01 — Arsitektur & Alur Request

## 1. Front Controller (`apps/sicare/public/index.php` & `apps/api/public/index.php`)

Seluruh permintaan HTTP Web Portal masuk melalui `apps/sicare/public/index.php` (sedangkan endpoint M2M `/api/v1/*` dapat dilayani secara independen oleh `apps/api/public/index.php` -> `App\Api\ApiGateway` di Nginx upstream `:8001`). Urutan eksekusi di Web Portal adalah sebagai berikut:

1. **Autoload, `SICARE_APP_PATH`, & Environment**: Memuat `apps/sicare/vendor/autoload.php` (termasuk shared kernel `sicare/core` dari `packages/php-core/src/`), mendefinisikan konstanta `SICARE_APP_PATH` agar helper `sicare_app_path()` selalu mengarah ke direktori aplikasi `apps/sicare/`, memuat `.env` via `Dotenv\Dotenv::createImmutable`, dan menetapkan timezone ke `APP_TIMEZONE` (`Asia/Jakarta`).
2. **Konfigurasi Cookie & Sesi PHP**:
    - `session.use_strict_mode = 1`
    - `session.use_cookies = 1`, `session.use_only_cookies = 1`
    - `session.cookie_httponly = 1`
    - `session.cookie_secure` diaktifkan otomatis (`1`) saat HTTPS terdeteksi (`HTTPS` atau `X-Forwarded-Proto: https`)
    - `session.cookie_samesite = 'Lax'`
    - `session.gc_maxlifetime` & `session.cookie_lifetime` dibaca dari `SESSION_LIFETIME` (default `86400` detik / 24 jam).
3. **Custom Session Handler (`App\Session\UnifiedSessionHandler`)**:
    - Mengimplementasikan `SessionHandlerInterface` dan `SessionUpdateTimestampHandlerInterface` (`validateId()`, `updateTimestamp()`) agar `session.use_strict_mode=1` menolak ID sesi yang belum terinisialisasi (mencegah session fixation).
    - Menulis dan membaca sesi ke Redis (jika `ext-redis` + server Redis aktif) serta tabel `sessions` di MySQL secara sinkron.
4. **Auto-Login & Sinkronisasi Real-Time DB-to-Session**:
    - Memanggil `AuthController::processRememberMe()` bila cookie `remember_me_token` ada (token mentah di-hash SHA-256 dan dicocokkan ke `users.remember_token` dengan `is_deleted = 0 AND is_suspended = 0`, disertai `session_regenerate_id(true)`).
    - Setiap request user aktif (saat tidak sedang impersonasi) menyinkronkan `role`, `role_id`, `department_id`, dan `job_title` dari tabel `users`. Jika user tidak ditemukan, `is_deleted = 1`, atau `is_suspended = 1`, sesi langsung dihancurkan (`session_unset()`, `session_destroy()`) dan diarahkan ke `/signin`.
5. **Middleware Verifikasi JWT pada `POST` Terautentikasi**:
    - Semua rute `POST` saat `$_SESSION['user_id']` aktif wajib menyertakan JWT HS256 yang valid via header `X-JWT-Token` atau field `$_POST['jwt_token']` (kecuali endpoint publik/M2M di `$excludedRoutes`: `auth/login`, `auth/register`, `auth/record-login-location`, `api/v1/attendance`, `api/v1/webhook/payroll-payment`, `api/v1/finance/push-slip`).
    - `JwtHelper::validateToken()` memverifikasi tanda tangan HS256 (menolak `alg != HS256` / `none`), mewajibkan klaim `exp` numerik yang belum kedaluwarsa, dan `index.php` mengikat `$jwtPayload['user_id'] === $_SESSION['user_id']`.
    - Cookie `$_COOKIE['jwt_token']` **tidak diterima** sebagai otorisasi `POST` oleh middleware untuk mencegah CSRF berbasis cookie semata; client harus mengirimkannya secara eksplisit di header (`X-JWT-Token`) atau form (`jwt_token`).

## 2. Proteksi CSRF & Token Helper (`packages/php-core/src/helpers.php`)

- Setiap sesi memiliki `$_SESSION['csrf_token']` sepanjang 64 hex karakter (`bin2hex(random_bytes(32))`).
- `verify_csrf_token()` memeriksa `$_POST['csrf_token']` atau header `HTTP_X_CSRF_TOKEN` terhadap `$_SESSION['csrf_token']` dengan `hash_equals()`.
- Wrapper global `window.fetch` di `resources/views/layouts/app.php` otomatis menyisipkan `X-JWT-Token` dan `X-CSRF-TOKEN` untuk permintaan same-origin non-`GET` (`POST`, `PUT`, `PATCH`, `DELETE`).
- Logout mendukung `POST /auth/logout` dengan pengecekan CSRF (`invalid_token.php` juga mengirimkan `jwt_token` dan `csrf_token` via form POST).

## 3. Dynamic View & SPA Routing (`DashboardController`)

```text
Request GET /<path>
   ├── Route khusus terdaftar di public/index.php? (e.g. /dashboard, /sse/notifications, /hrops/payroll/list)
   │      └── Ya -> Eksekusi method controller spesifik
   └── Tidak -> Fallback ke DashboardController::genericPage($path)
          ├── Normalisasi path & blokir '..', '\', '\0', karakter non-whitelist
          ├── Cek refleksi kuartalan wajib (khusus role 'employee', grace period 60 hari untuk karyawan baru)
          ├── Evaluasi RBAC berdasarkan prefix role & pengecualian menu bersama
          ├── Pemetaan alias view:
          │      ├── superadmin/departments      -> pages/admin/departments
          │      ├── superadmin/approvals/manager -> pages/manager/approvals
          │      └── <role>/profile              -> pages/employee/profile
          ├── Verifikasi realpath() tetap di dalam resources/views/pages/
          └── Render partial (AJAX X-Requested-With) atau full layout (layouts/app.php / layouts/guest.php)
```

## 4. Storage Privat, Upload, & Service Worker

- **Upload Dokumen Publik (`public/uploads/`)**:
    - `public/uploads/.htaccess` menonaktifkan PHP engine (`php_flag engine off`) dan memblokir akses langsung ke skrip executable (`.php`, `.phtml`, `.phar`, `.svg`, dll.).
    - Setiap controller upload memvalidasi MIME menggunakan `finfo(FILEINFO_MIME_TYPE)` dan menetapkan ekstensi file **hanya dari peta MIME server-side** (tidak pernah mengambil ekstensi dari `$_FILES[...]['name']`).
- **Storage Privat (`storage/secured_storage/`)**:
    - Dokumen koreksi data (`CorrectionController::viewFile`), bukti cuti (`LeaveController::viewAttachment`), struk reimbursement (`ReimbursementController::viewReceipt`), serta berkas onboarding (`storage/secured_storage/onboarding/` di `public/index.php`) hanya dapat diakses setelah autentikasi sesi + validasi kepemilikan atau role manajemen/HR + pengecekan `Sec-Fetch-Site` / `Referer`.
- **Cache (`App\Config\SimpleCache`) & Service Worker (`public/sw.js`)**:
    - `SimpleCache` menyimpan cache file JSON (`json_encode`/`json_decode`) dengan izin direktori `0750` (menggantikan `serialize`/`unserialize`).
    - `public/sw.js` hanya men-cache aset statis (`.css`, `.js`, `.png`, `.jpg`, `.svg`, `.ico`, `/ringtones/`) dan **tidak men-cache halaman `text/html`** yang memuat sesi/token.
