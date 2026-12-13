# Dokumentasi Teknis & Pengetahuan Sistem — siCare HRMS & Payroll (`v2.0.2`)

Selamat datang di pusat pengetahuan teknis **siCare HRMS & Payroll** (`lintasasia/sicare-hrms-payroll`, arsitektur **Multi-Project PHP Monorepo**). Dokumentasi di folder `apps/sicare/docs/` disusun untuk memberi gambaran menyeluruh bagi engineer, security reviewer, dan maintainer mengenai arsitektur, RBAC & menu, integrasi API, skema database, alur bisnis modul, serta hasil audit keamanan & perbaikannya.

> [!NOTE]
> Panduan workspace utama berada di root repository ([`README.md`](../../../README.md)). Dokumen arsitektur, kualitas, dan audit pendamping (`layers.md`, `alur-kerja.md`, `audit_report.md`, `guide-for-ide.md`, `ROADMAP.md`, `unit_test.md`, `SKILL.md`) berada di direktori `apps/sicare/`.

## Daftar Dokumen

| No  | Dokumen                                                                                        | Ringkasan Isi                                                                                                                                    |
| --- | ---------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| 00  | [README.md](./README.md)                                                                       | Ikhtisar proyek multi-project monorepo, tech stack, struktur direktori, dan panduan setup lokal.                                                 |
| 01  | [01-arsitektur-dan-alur-request.md](./01-arsitektur-dan-alur-request.md)                       | Siklus HTTP di `apps/sicare/public/index.php` & `apps/api/public/index.php`, sesi Redis+MySQL, JWT & CSRF, SPA routing, dan cache.               |
| 02  | [02-menu-dan-rbac.md](./02-menu-dan-rbac.md)                                                   | Matriks 8 role, pemetaan penuh menu sidebar (`app_sidebar.php`), aturan isolasi departemen, maker-checker, dan impersonasi.                      |
| 03  | [03-api-dan-integrasi-finance.md](./03-api-dan-integrasi-finance.md)                           | Endpoint REST internal/eksternal (`/api/v1/attendance`, webhook payroll, SSE `/sse/notifications`), `FinanceApiService`, dan kebijakan SSRF/TLS. |
| 04  | [04-skema-database-dan-migrasi.md](./04-skema-database-dan-migrasi.md)                         | Daftar tabel inti MySQL/MariaDB, konvensi UUID, kunci `global_settings`, mekanisme migrasi (CLI & HTTP), dan aturan seeding.                     |
| 05  | [05-alur-bisnis-modul.md](./05-alur-bisnis-modul.md)                                           | Alur bisnis Rekrutmen (FPTK 3-tahap & ATS), Onboarding, Presensi (WFO/WFH/WFA), Cuti, Reimbursement, Payroll, dan Refleksi Diri.                 |
| 06  | [06-ringkasan-audit-keamanan-dan-perbaikan.md](./06-ringkasan-audit-keamanan-dan-perbaikan.md) | Ringkasan hasil `/security-audit` (52 temuan terkonfirmasi), perbaikan bug keamanan/menu/API/SQL, dan hasil verifikasi.                          |

## Tech Stack Utama

- **Runtime & Bahasa**: PHP `>= 8.3.0` dengan shared kernel `sicare/core` (`App\` -> `packages/php-core/src/`) dan aplikasi independen `apps/sicare`, `apps/api`, serta `apps/cli`.
- **Orkestrasi Monorepo**: Moonrepo v2 (`.moon/`), `pnpm` workspace + catalog, serta `oxfmt` & `oxlint` untuk tooling workspace.
- **Dependensi Composer**: `vlucas/phpdotenv` (`^5.6`) & `dompdf/dompdf` (`^3.1`) dikelola terpusat di `packages/php-core/composer.json` dan ditautkan ke masing-masing app via path repository `../../packages/php-core`.
- **Database**: MySQL / MariaDB via `PDO` (`PDO::ATTR_EMULATE_PREPARES => false`).
- **Session Store**: Hybrid **Redis (`ext-redis`) + MySQL (`sessions`)** melalui `App\Session\UnifiedSessionHandler`.
- **Autentikasi Internal & API**:
    - Sesi stateful cookie (`HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, `Secure` otomatis pada HTTPS).
    - Token JWT HS256 (`App\Config\JwtHelper`) terikat ke `$_SESSION['user_id']` pada permintaan tulis (`POST`).
    - Token CSRF per sesi (`csrf_token()` / `verify_csrf_token()`) dengan `hash_equals()`.
    - Google OAuth 2.0 (`/auth/google`, `/auth/google/callback`) dengan parameter `state`.
    - Header `X-API-Key` (`hash_equals()`) untuk integrasi M2M biometrik & Finance ERP di `apps/api`.
- **Frontend**: Server-rendered PHP Views (`apps/sicare/resources/views/`) dengan navigasi SPA partial (`X-Requested-With: XMLHttpRequest`), Tailwind CSS, SweetAlert2, Leaflet / Google Maps, Three.js, dan Service Worker (`apps/sicare/public/sw.js` hanya untuk aset statis).

## Struktur Direktori Monorepo

```text
.
├── .github/                      # Templates PR/Issue, setup-sdk, CI Quality Gate, cleanup & deploy workflows
├── .moon/                        # Konfigurasi Moonrepo v2 (workspace, toolchains, global tasks)
├── packages/
│   ├── php-core/src/             # Shared Kernel Composer (`sicare/core`): Config, Models, Services, Session, helpers.php
│   └── shared-config/            # Paket konvensi workspace (`@sicare/shared-config`)
├── apps/
│   ├── sicare/                   # Web Portal HRMS, ESS, ATS & Admin (port 8000)
│   │   ├── app/Controllers/      # 15 HTTP Controllers domain
│   │   ├── database/             # migrations/, update_schema.php, export_checklogs.php
│   │   ├── docs/                 # Basis pengetahuan teknis (folder ini)
│   │   ├── public/               # Webroot: index.php, manifest.php, sw.js, uploads/ (.htaccess anti-PHP)
│   │   ├── resources/views/      # layouts/, parts/app_sidebar.php, pages/<role>/
│   │   ├── storage/              # secured_storage/ (file privat) & framework/cache/
│   │   └── tests/Unit/           # Suite unit test layanan & arsitektur workspace
│   ├── api/                      # Headless M2M REST API & Finance ERP Webhook Gateway (port 8001)
│   └── cli/                      # PHP CLI Console Runner (`bin/sicare`: health, migrate, export-checklogs, changelog)
├── infra/nginx/                  # Konfigurasi reverse proxy Nginx (`/` -> sicare, `/api/v1/` -> api)
├── docker/_stacks_/              # Modular Docker stacks (mysql, redis, mailpit, sicare, api, instrumentation, minio, postgres)
└── compose.yaml                  # Orkestrasi Docker Compose root (`include:`)
```

## Panduan Setup & Verifikasi Lokal

1. Pastikan PHP (`>= 8.3`, ekstensi `pdo_mysql`, `pdo_sqlite`, `curl`, `fileinfo`, `mbstring`, `gd`, `intl`, `zip`), Composer, Node.js + `pnpm`, dan MySQL/MariaDB (atau Docker Compose) tersedia.
2. Instal dependensi dari root workspace:
    ```bash
    pnpm install
    composer --working-dir=packages/php-core install
    composer --working-dir=apps/sicare install
    composer --working-dir=apps/api install
    composer --working-dir=apps/cli install
    ```
3. Salin `.env.example` di `apps/sicare/.env` dan `apps/api/.env`. Parameter penting:
    - `APP_ENV=local` (`APP_DEBUG=true` hanya untuk debugging lokal; set `APP_ENV=production` dan `APP_DEBUG=false` di produksi)
    - `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
    - `JWT_SECRET` (wajib acak kuat di produksi; aplikasi fail-closed jika `JWT_SECRET` dan `APP_KEY` kosong pada mode non-local)
    - `SYSTEM_API_KEY`, `FINANCE_API_URL`, `FINANCE_API_KEY` (opsional / bisa dikonfigurasi dari UI Superadmin)
4. Buat database kosong lalu jalankan migrasi skema:
    ```bash
    php apps/cli/bin/sicare health
    php apps/cli/bin/sicare migrate
    ```
    - Akun demo (`password`) hanya di-seed bila `APP_ENV !== 'production'` atau `SEED_DEMO_USERS=true`.
5. Jalankan layanan development atau Docker stack:
    ```bash
    # Opsi Docker terpadu (Web :8000, API :8001, MySQL, Redis, Mailpit)
    pnpm compose:up

    # Atau jalankan terpisah secara lokal
    pnpm run dev:web
    pnpm run dev:api
    ```
6. Jalankan seluruh unit test & quality checks:
    ```bash
    pnpm format:check
    pnpm lint:js
    pnpm run test:core
    pnpm run test:api
    pnpm run test:cli
    pnpm run test:sicare
    ```
