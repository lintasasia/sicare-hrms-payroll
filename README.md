# siCare — Sistem Informasi Manajemen Karyawan & Payroll (HRMS)

<p align="center">
  <img src="https://img.shields.io/badge/Version-2.0.2-indigo" alt="Version 2.0.2">
  <img src="https://img.shields.io/badge/Architecture-Multi--Project%20PHP%20Monorepo-0f172a" alt="Architecture Multi-Project PHP Monorepo">
  <img src="https://img.shields.io/badge/PHP-8.3%2B-777bb4" alt="PHP 8.3+">
  <img src="https://img.shields.io/badge/License-MIT-green" alt="License MIT">
</p>

**siCare** (Sistem Informasi Catatan, Presensi, Rekap, & Evaluasi) adalah platform Human Resource Management System (HRMS), Applicant Tracking System (ATS), dan portal karir terpadu untuk ekosistem **Lintas Asia Group**. Repositori ini mengadopsi standar arsitektur **Multi-Project Monorepo (Zero One Group Standard: Moonrepo v2 + pnpm + Oxc + Modular Docker Stacks)** dengan seluruh layanan backend dan library inti berjalan menggunakan **PHP 8.3+**.

---

## Struktur Multi-Project Monorepo

```text
.
├── .github/                     # Template PR/Issue, setup-sdk action, CI Quality Gate & deployment workflows
├── .moon/                       # Konfigurasi Moonrepo v2 (workspace, toolchains, global tasks, git hooks)
├── .vscode/                     # Konfigurasi formatter & rekomendasi ekstensi IDE
├── apps/                        # Aplikasi & service independen yang dapat dideploy terpisah
│   ├── sicare/                  # Web Portal HRMS, ESS, ATS & Admin (PHP 8.3+ MVC, port 8000)
│   ├── api/                     # Headless M2M REST API & Finance Webhook Gateway (port 8001)
│   └── cli/                     # PHP CLI Console Runner (migrasi, ekspor checklog, changelog, health)
├── packages/                    # Shared libraries lintas project
│   ├── php-core/                # Shared PHP Kernel (`sicare/core`: Config, Session, Models, Services, Helpers)
│   └── shared-config/           # Paket konfigurasi bersama workspace (`@sicare/shared-config`)
├── infra/
│   └── nginx/                   # Reverse proxy multi-project (routing `/` ke web & `/api/v1/` ke api)
├── docker/
│   ├── _stacks_/                # Service stack modular (mysql, redis, mailpit, sicare, api, jaeger, minio, postgres)
│   ├── nginx/                   # Konfigurasi CDN MinIO
│   └── postgres/                # Konfigurasi opsional PostgreSQL
├── compose.yaml                 # Docker Compose modular berbasis include
├── package.json                 # Skrip orkestrasi workspace, linting, & Docker Compose
├── pnpm-workspace.yaml          # Definisi workspace & catalog dependency pinning
└── server.php                   # Compatibility bridge PHP built-in server ke apps/sicare/public
```

---

## Arsitektur Layanan & Paket Bersama

| Project ID      | Lokasi                                                               | Jenis                                       | Fungsi Utama                                                                                                           | Dependensi |
| :-------------- | :------------------------------------------------------------------- | :------------------------------------------ | :--------------------------------------------------------------------------------------------------------------------- | :--------- |
| `php-core`      | [`packages/php-core/moon.yml`](packages/php-core/moon.yml)           | Shared Composer Library (`sicare/core`)     | `Database`, `JwtHelper`, `SchemaHealer`, `SimpleCache`, `UnifiedSessionHandler`, `Models`, `Services`, & `helpers.php` | —          |
| `shared-config` | [`packages/shared-config/moon.yml`](packages/shared-config/moon.yml) | Workspace Package (`@sicare/shared-config`) | Konvensi & metadata workspace bersama                                                                                  | —          |
| `sicare`        | [`apps/sicare/moon.yml`](apps/sicare/moon.yml)                       | PHP Web App (`port 8000`)                   | Portal HRMS, ESS, Rekrutmen/ATS, Payroll, & Dashboard 8 Role RBAC                                                      | `php-core` |
| `api`           | [`apps/api/moon.yml`](apps/api/moon.yml)                             | PHP REST API (`port 8001`)                  | Sinkronisasi mesin absensi (`/api/v1/attendance`), Webhook Finance ERP, & `/api/v1/health`                             | `php-core` |
| `cli`           | [`apps/cli/moon.yml`](apps/cli/moon.yml)                             | PHP CLI Console                             | Runner operasional (`health`, `migrate`, `export-checklogs`, `changelog`)                                              | `php-core` |
| `nginx`         | [`infra/nginx/moon.yml`](infra/nginx/moon.yml)                       | Infra Config                                | Template Nginx reverse proxy lintas service                                                                            | —          |

---

## Fitur Utama Platform

1. **Manajemen Data Karyawan & RBAC 8 Role**: `candidate`, `employee`, `recruiter`, `hiring_manager`, `hr_ops`, `admin`, `executive`, dan `superadmin` dengan Dual ID (`UUID v4` + Employee ID), persetujuan _maker-checker_, serta isolasi dokumen sensitif di `apps/sicare/storage/secured_storage/`.
2. **Presensi, Cuti, Reimbursement, & Refleksi Kuartalan**: Deteksi kerja via WiFi kantor/GPS geofencing Haversine/WFA, kuota cuti atomik anti _self-approval_, plafon reimbursement per departemen, dan evaluasi refleksi kuartalan.
3. **Integrasi Payroll & Finance ERP (`finance.lintas.asia`)**: Sinkronisasi real-time via API privat, pemrosesan slip gaji (`Draft` -> `Approved` -> `Paid`), dan inbound webhook melalui layanan `apps/api`.
4. **Portal Rekrutmen, FPTK 3-Tahap, & ATS**: Persetujuan FPTK berjenjang 3 level, portal karir publik interaktif dengan visual Three.js, rubrik wawancara, hingga e-signature dan onboarding otomatis.

---

## Panduan Menjalankan Lokal

### 1. Clone Repositori & Instalasi Dependensi

```bash
git clone https://github.com/lintasasia/sicare-hrms-payroll.git
cd sicare-hrms-payroll
pnpm install

composer --working-dir=packages/php-core install
composer --working-dir=apps/sicare install
composer --working-dir=apps/api install
composer --working-dir=apps/cli install
```

### 2. Konfigurasi Environment

Salin konfigurasi environment untuk Web Portal dan API Gateway:

```bash
cp apps/sicare/.env.example apps/sicare/.env
cp apps/api/.env.example apps/api/.env
```

### Opsi A: Menjalankan via Modular Docker Stack (Direkomendasikan)

Menjalankan seluruh layanan terintegrasi (`sicare_app` di `:8000`, `sicare_api` di `:8001`, `mysql` di `:3306`, `redis` di `:6379`, dan `mailpit` di `:8025`):

```bash
pnpm compose:up
```

- `pnpm compose:down` — menghentikan seluruh layanan aktif.
- `pnpm compose:instrumented` — mengaktifkan stack + Jaeger OTLP (`http://localhost:16686`).
- `pnpm compose:cleanup` — menghentikan stack dan menghapus volume lokal.

### Opsi B: Menjalankan Layanan PHP Secara Terpisah

```bash
# 1. Cek kesehatan runtime & migrasi database via CLI
php apps/cli/bin/sicare health
php apps/cli/bin/sicare migrate

# 2. Jalankan Web Portal HRMS (port 8000)
pnpm run dev:web

# 3. Jalankan Headless API & Webhook Gateway (port 8001)
pnpm run dev:api
```

---

## Quality Gates, CI/CD & Pengujian Multi-Project

Seluruh pengecekan di bawah dijalankan secara otomatis pada setiap `push`/`pull_request` oleh [CI Quality Gate](.github/workflows/ci.yml) (menggunakan [setup-sdk](.github/setup-sdk/action.yml)), disertai pembersihan cache mingguan di [Cleanup Workflow](.github/workflows/cleanup.yml):

```bash
# Format & lint lintas workspace (Oxc)
pnpm format:check
pnpm lint:js

# Jalankan seluruh unit test di semua project PHP
pnpm run test:core
pnpm run test:api
pnpm run test:cli
pnpm run test:sicare
```

---

## Dokumentasi Teknis

- Panduan arsitektur, RBAC & menu, API Finance ERP, skema database, dan alur bisnis modul tersedia di [`apps/sicare/docs/README.md`](apps/sicare/docs/README.md).
- Ringkasan audit keamanan tersedia di [`apps/sicare/audit_report.md`](apps/sicare/audit_report.md) dan [`apps/sicare/docs/06-ringkasan-audit-keamanan-dan-perbaikan.md`](apps/sicare/docs/06-ringkasan-audit-keamanan-dan-perbaikan.md).
- Catatan rilis tersedia di [`apps/sicare/changelog.json`](apps/sicare/changelog.json) dan [`apps/sicare/changelog.md`](apps/sicare/changelog.md).
- Konfigurasi Nginx produksi multi-project tersedia di [`infra/nginx/sicare.conf.example`](infra/nginx/sicare.conf.example).
- Panduan paket bersama tersedia di [`packages/php-core/composer.json`](packages/php-core/composer.json) dan [`packages/shared-config/README.md`](packages/shared-config/README.md).

---

## Kepemilikan & Hak Cipta

Dikelola dan dikembangkan oleh Tim Pengembang **Lintas Asia Group**.  
Hak Cipta © 2026 **Lintas Asia Group**. Seluruh hak cipta dilindungi undang-undang.
