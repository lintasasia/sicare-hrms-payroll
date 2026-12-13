# siCare — Layer Architecture Mapping (3 Layer vs MVC)

> Alur bersifat **top-down dan satu arah**: Presentation → Business → Data.
> Tidak ada komunikasi balik antar layer (no bidirectional dependency).

---

## 🗺️ Peta Hubungan: 3-Layer Architecture vs Pattern MVC

```
┌─────────────────────────────────────────────────────────────────────────┐
│                        1. PRESENTATION LAYER                            │
│ ┌─────────────────────────────┐         ┌─────────────────────────────┐ │
│ │  View (HTML/PHP Templates)  │         │  Front Controller / Router  │ │
│ │  apps/sicare/resources/views│         │  apps/sicare/public/        │ │
│ │                             │         │  & apps/api/public/         │ │
│ └─────────────────────────────┘         └─────────────────────────────┘ │
└────────────────────────────────────┬────────────────────────────────────┘
                                     │  1. Request / User Input
                                     ▼
┌─────────────────────────────────────────────────────────────────────────┐
│                          2. BUSINESS LAYER                              │
│ ┌─────────────────────────────┐         ┌─────────────────────────────┐ │
│ │  Controllers / Gateways     │ ──────> │  Shared Services / Helpers  │ │
│ │  apps/sicare/app/Controllers│         │  packages/php-core/src/     │ │
│ │  apps/api/src/ & apps/cli/  │         │  Services/ & helpers.php    │ │
│ └─────────────────────────────┘         └─────────────────────────────┘ │
└────────────────────────────────────┬────────────────────────────────────┘
                                     │  2. Data Fetch / Query Request
                                     ▼
┌─────────────────────────────────────────────────────────────────────────┐
│                            3. DATA LAYER                                │
│ ┌─────────────────────────────┐         ┌─────────────────────────────┐ │
│ │  Shared Models / Entities   │ ──────> │  Database Connection (PDO)  │ │
│ │  packages/php-core/src/     │         │  packages/php-core/src/     │ │
│ │  Models/                    │         │  Config/Database.php        │ │
│ └─────────────────────────────┘         └─────────────────────────────┘ │
│                                         ┌─────────────────────────────┐ │
│                                         │  Tables (MySQL / MariaDB)   │ │
│                                         │  users, attendances, etc.   │ │
│                                         └─────────────────────────────┘ │
└─────────────────────────────────────────────────────────────────────────┘
```

---

## 📌 Penjelasan Pemetaan Component MVC ke 3 Layer

| 3 Layer                   | Komponen MVC / Codebase                                                                                                                                                                             | Peran & Tanggung Jawab Utama                                                                                                                                                                                     |
| ------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **1. Presentation Layer** | **View** (`apps/sicare/resources/views/`)<br>**Router / Entrypoints** (`apps/sicare/public/index.php`, `apps/api/public/index.php`)                                                                 | • Menampilkan antarmuka pengguna (UI/HTML)<br>• Menerima input dari browser/API client<br>• Meneruskan request HTTP ke Controller / ApiGateway<br>• **Dilarang keras** memanggil Database / PDO secara langsung! |
| **2. Business Layer**     | **Controllers & Runners** (`apps/sicare/app/Controllers/`, `apps/api/src/`, `apps/cli/src/`)<br>**Shared Kernel** (`packages/php-core/src/{Services,Session,Config/JwtHelper.php}`)                 | • Memproses aturan bisnis, perhitungan, validasi, dan otorisasi<br>• Menghubungkan permintaan dari View/Router ke Service/Model<br>• Mempersiapkan data murni untuk disajikan ke Presentation Layer              |
| **3. Data Layer**         | **Shared Models** (`packages/php-core/src/Models/`)<br>**PDO Singleton & Schema** (`packages/php-core/src/Config/{Database,SchemaHealer,Migrator}.php`)<br>**Migrations** (`apps/sicare/database/`) | • Menangani query SQL (SELECT, INSERT, UPDATE, DELETE)<br>• Menyimpan dan mengambil data mentah dari database<br>• **Dilarang** tahu tentang tampilan HTML/View                                                  |

---

## 🔄 Aturan Alur Data (Top-Down Unidirectional)

1. **User → Presentation Layer**: User melakukan aksi di browser (misal klik tombol _Clock In_ atau membuka halaman _Settings_).
2. **Presentation Layer → Business Layer**: `apps/sicare/public/index.php` (atau `apps/api/public/index.php`) mengarahkan request ke Controller / Gateway di Business Layer (misal `AttendanceController` atau `ApiGateway`).
3. **Business Layer Internal**: Controller memanggil Shared Service/Helper dari `packages/php-core` (`sicare/core`) untuk validasi, otorisasi, dan kalkulasi aturan bisnis.
4. **Business Layer → Data Layer**: Controller/Service meminta data dari Model/Database (`packages/php-core/src/Models/` atau `Database.php`).
5. **Data Layer**: Menjalankan query SQL ke database MySQL dan mengembalikan hasilnya kembali ke Business Layer.
6. **Business Layer → Presentation Layer**: Controller mengirimkan variabel data murni ke View untuk di-render menjadi HTML.

---

## 1. Presentation Layer

Bertanggung jawab menampilkan UI kepada pengguna dan meneruskan input/request ke Business Layer.

### Entry Point & Router

| File                              | Peran                                                                                                |
| --------------------------------- | ---------------------------------------------------------------------------------------------------- |
| `apps/sicare/public/index.php`    | Front controller web utama: menangkap request portal, validasi JWT pada POST, dispatch ke controller |
| `apps/api/public/index.php`       | Entrypoint headless REST API (`/api/v1/*`) menuju `App\Api\ApiGateway`                               |
| `apps/sicare/public/.htaccess`    | Redirect seluruh request ke `index.php` (URL rewriting)                                              |
| `apps/sicare/public/sw.js`        | Service Worker — caching aset statis untuk PWA (tanpa caching HTML terautentikasi)                   |
| `apps/sicare/public/manifest.php` | PWA manifest dinamis berbasis branding & ikon perusahaan                                             |

### Views (Templates PHP)

| Direktori / File                                       | Konten                                                                    |
| ------------------------------------------------------ | ------------------------------------------------------------------------- |
| `resources/views/layouts/app.php`                      | Layout utama aplikasi (authenticated users): sidebar, header, slot konten |
| `resources/views/layouts/guest.php`                    | Layout halaman publik / tamu                                              |
| `resources/views/parts/app_sidebar.php`                | Navigasi sidebar — render menu berdasarkan role                           |
| `resources/views/parts/app_header.php`                 | Header aplikasi (notifikasi, profil)                                      |
| `resources/views/parts/guest_header.php`               | Header halaman publik                                                     |
| `resources/views/parts/guest_footer.php`               | Footer halaman publik                                                     |
| `resources/views/auth/`                                | Login, register, forgot password                                          |
| `resources/views/dashboard/`                           | Halaman dashboard per role                                                |
| `resources/views/pages/landing.php`                    | Landing page publik                                                       |
| `resources/views/pages/employee/attendance.php`        | Absensi ESS karyawan                                                      |
| `resources/views/pages/employee/leaves.php`            | Pengajuan cuti karyawan                                                   |
| `resources/views/pages/employee/finance.php`           | Slip gaji & keuangan karyawan                                             |
| `resources/views/pages/employee/profile.php`           | Profil & data diri karyawan                                               |
| `resources/views/pages/employee/reimbursements.php`    | Pengajuan reimbursement                                                   |
| `resources/views/pages/employee/reflection.php`        | Jurnal refleksi karyawan                                                  |
| `resources/views/pages/hrops/attendance.php`           | Manajemen absensi oleh HR Ops                                             |
| `resources/views/pages/hrops/employees.php`            | Data karyawan oleh HR Ops                                                 |
| `resources/views/pages/hrops/leaves.php`               | Manajemen cuti oleh HR Ops                                                |
| `resources/views/pages/hrops/payroll.php`              | Manajemen penggajian oleh HR Ops                                          |
| `resources/views/pages/hrops/settings.php`             | Pengaturan HR                                                             |
| `resources/views/pages/hrops/verifications.php`        | Verifikasi dokumen/data                                                   |
| `resources/views/pages/manager/approvals.php`          | Approval request oleh Manager                                             |
| `resources/views/pages/manager/team.php`               | Manajemen tim                                                             |
| `resources/views/pages/manager/reflection.php`         | Refleksi tim oleh Manager                                                 |
| `resources/views/pages/admin/users.php`                | Manajemen user oleh Admin                                                 |
| `resources/views/pages/admin/departments.php`          | Manajemen departemen                                                      |
| `resources/views/pages/admin/settings.php`             | Pengaturan sistem oleh Admin                                              |
| `resources/views/pages/superadmin/users.php`           | Manajemen user level Super Admin                                          |
| `resources/views/pages/superadmin/audit.php`           | Audit log sistem                                                          |
| `resources/views/pages/superadmin/global-approval.php` | Approval global                                                           |
| `resources/views/pages/superadmin/settings.php`        | Pengaturan global                                                         |
| `resources/views/pages/executive/approvals.php`        | Dashboard eksekutif                                                       |
| `resources/views/pages/errors/`                        | Halaman error (403, 404, dsb.)                                            |
| `resources/views/pages/changelogs.php`                 | Halaman changelog aplikasi                                                |

### Aset Frontend

| Direktori           | Konten                             |
| ------------------- | ---------------------------------- |
| `resources/css/`    | Sumber CSS sebelum diproses        |
| `resources/js/`     | Sumber JavaScript sebelum diproses |
| `public/css/`       | CSS publik (siap pakai)            |
| `public/js/`        | JavaScript publik (siap pakai)     |
| `public/images/`    | Gambar & ikon                      |
| `public/ringtones/` | Aset audio (notifikasi)            |

---

## 2. Business Layer

Menerima request dari Presentation Layer, menjalankan logika bisnis, validasi, otorisasi, kalkulasi, lalu mengambil/menyimpan data melalui Data Layer.

### Controllers (HTTP Logic per Fitur)

| File                                           | Tanggung Jawab                                                   |
| ---------------------------------------------- | ---------------------------------------------------------------- |
| `app/Controllers/AuthController.php`           | Login, logout, register, remember-me, reset password, JWT issue  |
| `app/Controllers/AttendanceController.php`     | Clock-in/out, validasi GPS/WiFi, rekap absensi, koreksi, holiday |
| `app/Controllers/LeaveController.php`          | Pengajuan, approval, penolakan, saldo cuti                       |
| `app/Controllers/PayrollController.php`        | Kalkulasi gaji, komponen payroll, slip gaji, export              |
| `app/Controllers/ReimbursementController.php`  | Pengajuan, review, approval reimbursement                        |
| `app/Controllers/ApprovalController.php`       | Workflow multi-level approval lintas fitur                       |
| `app/Controllers/CorrectionController.php`     | Koreksi data absensi & kehadiran                                 |
| `app/Controllers/DashboardController.php`      | Agregasi data ringkasan per role untuk dashboard                 |
| `app/Controllers/DepartmentController.php`     | CRUD departemen, struktur organisasi                             |
| `app/Controllers/EmployeeMasterController.php` | Master data karyawan, onboarding, dokumen                        |
| `app/Controllers/ReflectionController.php`     | Jurnal refleksi karyawan & review manajer                        |
| `app/Controllers/SettingsController.php`       | Pengaturan sistem (global settings, jam kerja, lokasi kantor)    |
| `app/Controllers/AuditLogController.php`       | Pencatatan & tampilan audit trail sistem                         |
| `app/Controllers/NotificationController.php`   | Push notification & in-app notification                          |

### Services & Helpers (`packages/php-core/src/` — Shared Composer Package `sicare/core`)

| File / Class                                              | Tanggung Jawab                                                                                      |
| --------------------------------------------------------- | --------------------------------------------------------------------------------------------------- |
| `packages/php-core/src/Services/ViewHelper.php`           | Jembatan penyedia data UI untuk Presentation Layer (settings, menu, user profile)                   |
| `packages/php-core/src/Services/AuthService.php`          | Autentikasi, brute-force protection, session initialization, remember-me token, password reset      |
| `packages/php-core/src/Services/AttendanceService.php`    | Kalkulasi jarak GPS (Haversine), validasi geofencing, evaluasi status keterlambatan, rekap harian   |
| `packages/php-core/src/Services/PayrollService.php`       | Kalkulasi BPJS TK (2%), BPJS Kes (1%), PPh21 (2.5%), gaji bersih (net salary)                       |
| `packages/php-core/src/Services/LeaveService.php`         | Kalkulasi durasi hari kerja (tanpa libur), deteksi overlapping cuti, saldo cuti tahunan             |
| `packages/php-core/src/Services/FinanceApiService.php`    | Klien integrasi API Finance ERP dengan validasi SSRF & TLS ketat                                    |
| `packages/php-core/src/Services/LegalDocumentService.php` | Render dokumen legal & kontrak digital berbasis DomPDF + template klausul                           |
| `packages/php-core/src/Services/SmtpMailer.php`           | Pengirim email verifikasi & notifikasi SMTP native                                                  |
| `packages/php-core/src/helpers.php`                       | Fungsi utilitas global (`e()`, `csrf_token()`, `sicare_app_path()`, `validate_external_url_ssrf()`) |
| `packages/php-core/src/Session/UnifiedSessionHandler.php` | Custom session handler (Database + Redis hybrid), remember-me                                       |
| `packages/php-core/src/Config/Container.php`              | Container DI (Dependency Injection) PSR-11 compliant dengan autowiring via Reflection               |
| `packages/php-core/src/Config/JwtHelper.php`              | Generate & validasi JWT token untuk otorisasi CRUD (HS256, env-based secret)                        |
| `packages/php-core/src/Config/SimpleCache.php`            | In-memory / file cache JSON ringan di `sicare_app_path('storage/framework/cache')`                  |

---

## 3. Data Layer

Bertanggung jawab atas seluruh akses ke penyimpanan data: database, migrasi skema, dan seeding. **Tidak pernah berkomunikasi langsung dengan Presentation Layer.**

### Koneksi & Konfigurasi Database

| File                                        | Tanggung Jawab                                                      |
| ------------------------------------------- | ------------------------------------------------------------------- |
| `packages/php-core/src/Config/Database.php` | Singleton PDO — satu koneksi MySQL/MariaDB untuk seluruh aplikasi   |
| `apps/sicare/.env` & `apps/api/.env`        | Variabel lingkungan: DB_HOST, DB_DATABASE, DB_USERNAME, DB_PASSWORD |

### Migrasi & Skema

| File                                            | Tanggung Jawab                                                            |
| ----------------------------------------------- | ------------------------------------------------------------------------- |
| `packages/php-core/src/Config/Migration.php`    | Kontrak/interface migrasi                                                 |
| `packages/php-core/src/Config/Migrator.php`     | Runner migrasi — eksekusi file migrasi secara berurutan                   |
| `packages/php-core/src/Config/SchemaHealer.php` | Auto-healing skema idempoten saat boot koneksi                            |
| `apps/sicare/database/update_schema.php`        | Script update skema incremental (dipanggil via `/database/migrate` & CLI) |
| `apps/cli/bin/sicare`                           | CLI runner operasional (`php apps/cli/bin/sicare migrate`)                |

### Model

| File                                             | Tanggung Jawab                                                       |
| ------------------------------------------------ | -------------------------------------------------------------------- |
| `packages/php-core/src/Models/User.php`          | Representasi entitas User (relasi data, query user, UUID generation) |
| `packages/php-core/src/Models/Attendance.php`    | Representasi entitas presensi (clock-in/out per user per tanggal)    |
| `packages/php-core/src/Models/LeaveRequest.php`  | Representasi entitas pengajuan cuti (query per user, pending count)  |
| `packages/php-core/src/Models/Payroll.php`       | Representasi entitas penggajian (query slip per user & tahun)        |
| `packages/php-core/src/Models/Reimbursement.php` | Representasi entitas klaim reimbursement (query per user)            |
| `packages/php-core/src/Models/Department.php`    | Representasi entitas departemen (getAll, getLevel1)                  |

### Tabel Database Utama

| Tabel                 | Keterangan                                                            |
| --------------------- | --------------------------------------------------------------------- |
| `users`               | Data seluruh karyawan & akun sistem                                   |
| `roles`               | Definisi role: superadmin, admin, hrops, manager, employee, executive |
| `sys_menus`           | Menu navigasi & permission akses per role                             |
| `departments`         | Struktur departemen organisasi                                        |
| `attendances`         | Rekaman absensi harian karyawan                                       |
| `leaves`              | Pengajuan dan histori cuti                                            |
| `leave_balances`      | Saldo cuti per karyawan per tahun                                     |
| `payroll_components`  | Komponen gaji (tunjangan, potongan)                                   |
| `payroll_runs`        | Rekap penggajian per periode                                          |
| `reimbursements`      | Pengajuan dan status reimbursement                                    |
| `approvals`           | Workflow approval lintas fitur                                        |
| `reflections`         | Jurnal refleksi karyawan                                              |
| `global_settings`     | Konfigurasi sistem (jam kerja, lokasi, dll.)                          |
| `audit_logs`          | Log seluruh aksi penting di sistem                                    |
| `login_attempts`      | Guard brute-force login                                               |
| `company_holidays`    | Hari libur perusahaan                                                 |
| `portal_applications` | Aplikasi yang ditampilkan di portal karyawan                          |

---

## Alur Request End-to-End (Contoh: Karyawan Clock-In)

```
[Browser Karyawan]
      │  POST /attendance/clock-in  (+ JWT token di header)
      ▼
┌─────────────────────────────┐
│   PRESENTATION LAYER        │
│  public/index.php           │  ← Validasi JWT, dispatch request
│  resources/views/           │  ← Tampilkan response (HTML/JSON)
└──────────────┬──────────────┘
               │
               ▼
┌─────────────────────────────┐
│   BUSINESS LAYER            │
│  AttendanceController       │  ← Validasi GPS, WiFi, jam kerja
│  helpers.php                │  ← Hitung status: Tepat Waktu / Terlambat
│  JwtHelper.php              │  ← Verifikasi token
│  SimpleCache.php            │  ← Cache settings kantor
└──────────────┬──────────────┘
               │
               ▼
┌─────────────────────────────┐
│   DATA LAYER                │
│  Database.php (PDO)         │  ← INSERT ke tabel attendances
│  global_settings table      │  ← READ konfigurasi kantor
│  audit_logs table           │  ← INSERT log aksi
└─────────────────────────────┘
```
