# Dokumentasi Teknis & Pengetahuan Sistem — siCare HRMS & Payroll (`v2.0.1`)

Selamat datang di pusat pengetahuan teknis **siCare HRMS & Payroll** (`lintasasia/sicare-hrms-payroll`, branch `fix/backend-issues`, rilis `2.0.1`). Dokumentasi di folder `docs/` disusun untuk memberi gambaran menyeluruh bagi engineer, security reviewer, dan maintainer mengenai arsitektur, RBAC & menu, integrasi API, skema database, alur bisnis modul, serta hasil audit keamanan & perbaikannya.

> [!NOTE]
> Dokumen lama di root repository (`README.md`, `layers.md`, `alur-kerja.md`, `audit_report.md`, `guide-for-ide.md`, `ROADMAP.md`, `unit_test.md`, `SKILL.md`) tetap dipertahankan. Folder `docs/` ini menjadi referensi teknis terstruktur pasca-audit dan perbaikan.

## Daftar Dokumen

| No  | Dokumen                                                                                        | Ringkasan Isi                                                                                                                                    |
| --- | ---------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| 00  | [README.md](./README.md)                                                                       | Ikhtisar proyek, tech stack, struktur direktori, dan panduan setup lokal.                                                                        |
| 01  | [01-arsitektur-dan-alur-request.md](./01-arsitektur-dan-alur-request.md)                       | Siklus HTTP di front-controller `public/index.php`, sesi Redis+MySQL, JWT & CSRF, SPA routing, dan cache.                                        |
| 02  | [02-menu-dan-rbac.md](./02-menu-dan-rbac.md)                                                   | Matriks 8 role, pemetaan penuh menu sidebar (`app_sidebar.php`), aturan isolasi departemen, maker-checker, dan impersonasi.                      |
| 03  | [03-api-dan-integrasi-finance.md](./03-api-dan-integrasi-finance.md)                           | Endpoint REST internal/eksternal (`/api/v1/attendance`, webhook payroll, SSE `/sse/notifications`), `FinanceApiService`, dan kebijakan SSRF/TLS. |
| 04  | [04-skema-database-dan-migrasi.md](./04-skema-database-dan-migrasi.md)                         | Daftar tabel inti MySQL/MariaDB, konvensi UUID, kunci `global_settings`, mekanisme migrasi, dan aturan seeding.                                  |
| 05  | [05-alur-bisnis-modul.md](./05-alur-bisnis-modul.md)                                           | Alur bisnis Rekrutmen (FPTK 3-tahap & ATS), Onboarding, Presensi (WFO/WFH/WFA), Cuti, Reimbursement, Payroll, dan Refleksi Diri.                 |
| 06  | [06-ringkasan-audit-keamanan-dan-perbaikan.md](./06-ringkasan-audit-keamanan-dan-perbaikan.md) | Ringkasan hasil `/security-audit` (52 temuan terkonfirmasi), perbaikan bug keamanan/menu/API/SQL, dan hasil verifikasi.                          |

## Tech Stack Utama

- **Runtime & Bahasa**: PHP `>= 8.3.0` (custom MVC dengan PSR-4 autoloading `App\\` -> `app/`).
- **Dependensi Composer**: `vlucas/phpdotenv` (`^5.6`) untuk pemuatan `.env`.
- **Database**: MySQL / MariaDB via `PDO` (`PDO::ATTR_EMULATE_PREPARES => false`).
- **Session Store**: Hybrid **Redis (`ext-redis`) + MySQL (`sessions`)** melalui `App\Session\UnifiedSessionHandler`.
- **Autentikasi Internal & API**:
    - Sesi stateful cookie (`HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, `Secure` otomatis pada HTTPS).
    - Token JWT HS256 (`App\Config\JwtHelper`) terikat ke `$_SESSION['user_id']` pada permintaan tulis (`POST`).
    - Token CSRF per sesi (`csrf_token()` / `verify_csrf_token()`) dengan `hash_equals()`.
    - Google OAuth 2.0 (`/auth/google`, `/auth/google/callback`) dengan parameter `state`.
    - Header `X-API-Key` (`hash_equals()`) untuk integrasi M2M biometrik & Finance ERP.
- **Frontend**: Server-rendered PHP Views (`resources/views/`) dengan navigasi SPA partial (`X-Requested-With: XMLHttpRequest`), Tailwind CSS, SweetAlert2, Leaflet / Google Maps, dan Service Worker (`public/sw.js` hanya untuk aset statis).

## Struktur Direktori Ringkas

```text
.
├── app/
│   ├── Config/         # Database.php, JwtHelper.php, SimpleCache.php
│   ├── Controllers/    # 15 controller domain (Auth, Dashboard, EmployeeMaster, Payroll, Attendance, ...)
│   ├── Models/         # User.php, dll.
│   ├── Services/       # AttendanceService.php, FinanceApiService.php, ViewHelper.php
│   ├── Session/        # UnifiedSessionHandler.php (Redis + MySQL + SessionUpdateTimestampHandlerInterface)
│   └── helpers.php     # Helper global: csrf_token(), verify_csrf_token(), validate_external_url_ssrf(), purge_user_sessions(), dll.
├── database/
│   ├── migrations/     # Migrasi inkremental & konsolidasi skema
│   └── update_schema.php # Pembuatan/verifikasi tabel inti & seeding terkendali
├── docs/               # Basis pengetahuan teknis (folder ini)
├── public/             # Document root web: index.php, sw.js, uploads/ (.htaccess anti-eksekusi PHP)
├── resources/views/    # layouts/ (app.php, guest.php), parts/app_sidebar.php, pages/<role>/
└── storage/            # File privat (onboarding, bukti koreksi, cuti, struk) & cache/
```

## Panduan Setup & Verifikasi Lokal

1. Pastikan PHP (`>= 8.3`, ekstensi `pdo_mysql`, `curl`, `fileinfo`, `mbstring`), Composer, dan MySQL/MariaDB tersedia.
2. Instal dependensi jika belum ada:
    ```bash
    composer install
    ```
3. Buat file `.env` lokal dari konfigurasi environment Anda (jangan pernah commit `.env` ke Git). Parameter penting:
    - `APP_ENV=local` (`APP_DEBUG=true` hanya untuk debugging lokal; set `APP_ENV=production` dan `APP_DEBUG=false` di produksi)
    - `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
    - `JWT_SECRET` (wajib minimal acak kuat di produksi; aplikasi fail-closed jika `JWT_SECRET` dan `APP_KEY` kosong pada mode non-local)
    - `SYSTEM_API_KEY`, `FINANCE_API_URL`, `FINANCE_API_KEY` (opsional / bisa dikonfigurasi dari UI Superadmin)
4. Buat database kosong dan jalankan inisialisasi skema:
    - Di mode non-produksi, `database/update_schema.php` dapat dijalankan untuk membuat semua tabel inti.
    - Akun demo (`password`) hanya di-seed bila `APP_ENV !== 'production'` atau `SEED_DEMO_USERS=true`.
5. Jalankan server pengembangan PHP dari direktori `public/`:
    ```bash
    php -S localhost:8000 -t public
    ```
