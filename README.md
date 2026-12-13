# siCare — Sistem Informasi Manajemen Karyawan & Payroll (HRMS)

<p align="center">
  <img src="https://img.shields.io/badge/Version-2.0.2-indigo" alt="Version 2.0.2">
  <img src="https://img.shields.io/badge/Architecture-Monorepo-0f172a" alt="Architecture Monorepo">
  <img src="https://img.shields.io/badge/Platform-Web-blue" alt="Platform Web">
  <img src="https://img.shields.io/badge/License-MIT-green" alt="License MIT">
  <img src="https://img.shields.io/badge/Lintas%20Asia-Ecosystem-orange" alt="Lintas Asia Ecosystem">
</p>

**siCare** (Sistem Informasi Catatan, Presensi, Rekap, & Evaluasi) adalah platform Human Resource Management System (HRMS), Applicant Tracking System (ATS), dan portal karir terpadu untuk ekosistem **Lintas Asia Group**. Repositori ini mengadopsi standar arsitektur **Monorepo (Moonrepo v2 + pnpm + Oxc + Modular Docker Stacks)** guna menjamin konsistensi tooling, keamanan, dan skalabilitas pengembangan lintas layanan.

---

## Struktur Monorepo

```text
.
├── .moon/                       # Konfigurasi Moonrepo v2 (workspace, toolchains, global tasks)
├── .vscode/                     # Rekomendasi ekstensi & formatter workspace
├── apps/
│   └── sicare/                  # Aplikasi utama siCare HRMS & Payroll (PHP 8.3+ Custom MVC)
│       ├── app/                 # Controllers, Models, Services, Config, Session Handler
│       ├── database/            # Migrasi skema (update_schema.php) & seeder
│       ├── docs/                # Dokumentasi teknis arsitektur, RBAC, API, & audit keamanan
│       ├── public/              # Document root web (index.php, sw.js, uploads/)
│       ├── resources/views/     # Template PHP, layouts, dan navigasi sidebar per role
│       ├── storage/             # Secured storage & cache privat
│       ├── tests/               # Unit & workspace compliance test suites (PHPUnit 11)
│       ├── Dockerfile           # Container PHP 8.3 Apache + ekstensi Redis
│       └── moon.yml             # Task lifecycle aplikasi siCare
├── docker/
│   ├── _stacks_/                # Service stack modular (mysql, redis, mailpit, sicare, jaeger, minio, postgres)
│   ├── nginx/                   # Konfigurasi reverse proxy MinIO CDN
│   └── postgres/                # Konfigurasi & init script opsional PostgreSQL
├── infra/
│   └── nginx/                   # Template virtual host Nginx (sicare.conf.example)
├── packages/
│   └── shared-config/           # Paket konfigurasi bersama workspace (@sicare/shared-config)
├── compose.yaml                 # Entrypoint Docker Compose modular berbasis include
├── package.json                 # Skrip workspace & manajemen Docker Compose
├── pnpm-workspace.yaml          # Definisi workspace & catalog dependency pinning
└── server.php                   # Compatibility bridge PHP CLI server ke apps/sicare/public
```

---

## Fitur Utama (Key Features)

### 1. Manajemen Data Karyawan & RBAC 8 Role

- **Master Karyawan & Dual ID**: Penyimpanan profil lengkap menggunakan UUID v4 internal dan Employee ID operasional.
- **Role-Based Access Control (RBAC)**: Pemisahan hak akses terstruktur untuk `candidate`, `employee`, `recruiter`, `hiring_manager`, `hr_ops`, `admin`, `executive`, dan `superadmin` beserta alur persetujuan _maker-checker_.
- **Verifikasi Identitas & Onboarding**: Unggah berkas KTP, NPWP, foto profil, dan rekening bank secara terisolasi di `apps/sicare/storage/secured_storage/`.

### 2. Presensi, Cuti, & Reimbursement

- **Presensi Mandiri**: Check-in / check-out harian dengan deteksi metode kerja (WiFi kantor, geofencing GPS Haversine WFO/WFH, serta WFA terkontrol).
- **Pengajuan Cuti & Izin Digital**: Pengajuan cuti tahunan, sakit, melahirkan, dan izin khusus dengan transaksi atomik kuota serta anti _self-approval_.
- **Reimbursement**: Klaim pengeluaran operasional/medis dengan batas plafon departemen dan verifikasi nota di penyimpanan privat.
- **Refleksi Diri Kuartalan**: Evaluasi refleksi kuartalan karyawan beserta umpan balik manajer departemen.

### 3. Integrasi Payroll & Finance ERP (`finance.lintas.asia`)

- **Sinkronisasi Payroll Real-time**: Terhubung dengan API **Finance ERP Lintas Asia** melalui API Key privat dan validasi SSRF/TLS ketat.
- **Transparansi Slip Gaji Digital**: Breakdown gaji pokok, tunjangan, bonus, lembur, reimbursement disetujui, serta potongan resmi (BPJS TK, BPJS Kesehatan, PPh 21).
- **Inbound Webhook**: Penerimaan pembaruan status pembayaran (`SUDAH_DIBAYAR`) secara otomatis dari Finance ERP.

### 4. Portal Rekrutmen, FPTK 3-Tahap, & ATS

- Pengajuan permintaan tenaga kerja (FPTK) dengan persetujuan berjenjang 3 level (`hiring_manager` -> pimpinan divisi/CFO & COO -> CEO).
- Etalase lowongan kerja publik interaktif dengan visual 3D Three.js, pipeline ATS, penjadwalan wawancara, rubrik penilaian, hingga e-signature kontrak.

---

## Arsitektur & Teknologi (Tech Stack)

- **Backend**: PHP 8.3+ (Custom OOP MVC Architecture, Composer PSR-4)
- **Database & Cache**: MySQL 8.0 / MariaDB 10.5+, Redis (Hybrid `UnifiedSessionHandler` & cache)
- **Frontend**: HTML5, TailwindCSS, Vanilla JavaScript (ES6+), Material Symbols, SweetAlert2, Three.js
- **Monorepo & Tooling**: Moonrepo v2 (`moon`), `pnpm` workspaces, Oxlint & Oxfmt (Oxc), EditorConfig
- **Container & Deployment**: Docker Compose modular (`compose.yaml`), Nginx + PHP-FPM / Apache, GitHub Actions

---

## Panduan Menjalankan Lokal

### 1. Clone Repositori & Instalasi Workspace

```bash
git clone https://github.com/lintasasia/sicare-hrms-payroll.git
cd sicare-hrms-payroll
pnpm install
```

### 2. Konfigurasi Environment Aplikasi (`apps/sicare/.env`)

Salin berkas contoh ke `apps/sicare/.env` dan sesuaikan kredensialnya:

```bash
cp apps/sicare/.env.example apps/sicare/.env
```

```env
APP_NAME=siCare
APP_ENV=local
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sicare_db
DB_USERNAME=root
DB_PASSWORD=

# Session & Redis
SESSION_DRIVER=hybrid
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=

# Integrasi Finance ERP Lintas Asia
FINANCE_API_URL=https://finance.lintas.asia/api/v1
FINANCE_API_KEY=YOUR_PRIVATE_API_KEY
```

### Opsi A: Menjalankan via Modular Docker Stack (Direkomendasikan)

Stack Docker akan menjalankan `sicare_app` (port `8000`), `mysql` (`3306`), `redis` (`6379`), dan `mailpit` (SMTP `1025` / Web UI `http://localhost:8025`) secara terpadu:

```bash
pnpm compose:up
```

Perintah manajemen stack lainnya:

- `pnpm compose:down` — menghentikan seluruh layanan aktif.
- `pnpm compose:instrumented` — mengaktifkan stack + Jaeger OTLP (`http://localhost:16686`).
- `pnpm compose:cleanup` — menghentikan stack dan menghapus volume lokal.

### Opsi B: Menjalankan via PHP & Composer Lokal

```bash
composer --working-dir=apps/sicare install
php apps/sicare/database/update_schema.php
php -S 0.0.0.0:8000 -t apps/sicare/public
```

Atau dari root repository menggunakan compatibility bridge:

```bash
php -S 0.0.0.0:8000 server.php
```

---

## Quality Gates & Testing

Pastikan seluruh pemeriksaan berikut lulus sebelum melakukan commit (commit message wajib mengikuti standar **Conventional Commits**):

```bash
# Format check (Oxfmt)
pnpm format:check

# JavaScript linting (Oxlint)
pnpm lint:js

# Unit & workspace compliance test suite (PHPUnit 11)
php apps/sicare/vendor/bin/phpunit -c apps/sicare/phpunit.xml --testdox
```

---

## Dokumentasi Teknis

- Panduan arsitektur lengkap, RBAC & menu, API Finance ERP, skema database, dan alur modul tersedia di [`apps/sicare/docs/README.md`](apps/sicare/docs/README.md).
- Ringkasan audit keamanan & hardening tersedia di [`apps/sicare/audit_report.md`](apps/sicare/audit_report.md) serta [`apps/sicare/docs/06-ringkasan-audit-keamanan-dan-perbaikan.md`](apps/sicare/docs/06-ringkasan-audit-keamanan-dan-perbaikan.md).
- Catatan rilis tersedia di [`apps/sicare/changelog.json`](apps/sicare/changelog.json) dan [`apps/sicare/changelog.md`](apps/sicare/changelog.md).
- Contoh konfigurasi web server produksi tersedia di [`infra/nginx/sicare.conf.example`](infra/nginx/sicare.conf.example).
- Konvensi paket konfigurasi bersama workspace terdokumentasi di [`packages/shared-config/README.md`](packages/shared-config/README.md).

---

## Kepemilikan & Hak Cipta

Dikelola dan dikembangkan oleh Tim Pengembang **Lintas Asia Group**.  
Hak Cipta © 2026 **Lintas Asia Group**. Seluruh hak cipta dilindungi undang-undang.
