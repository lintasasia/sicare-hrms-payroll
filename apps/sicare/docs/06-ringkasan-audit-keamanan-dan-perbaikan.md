# 06 — Ringkasan Audit Keamanan & Log Perbaikan (`v2.0.1`)

Dokumen ini merangkum hasil audit keamanan penuh (`/security-audit`) terhadap repository `lintasasia/sicare-hrms-payroll` (branch `fix/backend-issues`, commit dasar `c4b5933`) serta daftar perbaikan keamanan, perbaikan bug menu/API/RBAC/SQL yang diterapkan pada rilis SemVer **`2.0.1`** (`2026-12-09`, melampaui `002.000.000` di [`changelog.json`](../changelog.json)).

> [!NOTE]
> Pasca standarisasi multi-project monorepo (`v2.0.2`), lapisan bersama `Config/`, `Models/`, `Services/`, `Session/`, dan `helpers.php` telah diekstrak ke `packages/php-core/src/`, endpoint M2M `/api/v1/*` memiliki layanan terpisah di `apps/api/`, sementara `apps/sicare/` menaungi `app/Controllers/`, `public/`, `resources/`, `database/`, dan `storage/`.

## 1. Ringkasan Hasil Audit Baseline

Audit penuh 6 fase (`standard` profile) diselesaikan pada seluruh ruang lingkup aplikasi (`apps/sicare/{public,app/Controllers,resources,database}` & kernel inti di `packages/php-core/src/`):

- **Total Catatan Dievaluasi**: 57 catatan
- **Terkonfirmasi (Confirmed)**: **52 temuan**
    - Critical: **1** (`Unauthenticated Arbitrary File Upload to Webroot via Registration and Job Application Endpoints`)
    - High: **20**
    - Medium: **20**
    - Low: **10**
    - Informational: **1**
- **Perlu Validasi Lingkungan (`needs_validation`)**: 1 (deployment config-dependent)
- **Ditolak (`rejected`)**: 4

## 2. Daftar Perbaikan Utama yang Diterapkan

### A. Upload & Eksekusi Webroot (Critical & High)

- Menambahkan [`public/uploads/.htaccess`](../public/uploads/.htaccess) untuk mematikan PHP engine (`php_flag engine off`) dan menolak akses `.php`, `.phtml`, `.phar`, `.svg`, dan directory listing.
- Menutup upload tanpa validasi pada `AuthController::register`, `AuthController::updateCandidateProfile`, `RequisitionController::applyJob`, `RequisitionController::publish`, `RecruitmentController::sendOffer`, `RecruitmentController::submitOnboardingWizard`, `DashboardController::saveApp`, `SettingsController::save`, `CorrectionController::submit`, `LeaveController::submit`, dan `ReimbursementController::submit`:
    - Seluruhnya kini memvalidasi tipe asli lewat `finfo(FILEINFO_MIME_TYPE)`, menghapus `image/svg+xml` dari upload logo, membatasi ukuran file, dan menentukan ekstensi **hanya dari peta MIME server-side** (tidak memakai `pathinfo($file['name'], PATHINFO_EXTENSION)`).
- Menambahkan validasi kepemilikan & role pada endpoint pembacaan dokumen:
    - `AuthController::serveInlineDocument()` (`/document/view`)
    - Handler `/storage/secured_storage/onboarding/*` di `public/index.php`
    - Fail-closed di `CorrectionController::viewFile()` untuk berkas yang tidak terindeks (kecuali whitelist dummy resmi).

### B. Autentikasi, Sesi, JWT, & CSRF

- **JWT (`App\Config\JwtHelper` & `public/index.php`)**:
    - Fail-closed jika `JWT_SECRET` dan `APP_KEY` kosong di mode produksi (menghapus fallback statis `'siCare_jwt_fallback_key_change_me_in_dotenv'`).
    - Memvalidasi header `alg === 'HS256'` dan klaim `exp` wajib bertipe numerik belum kedaluwarsa.
    - Mengikat `$jwtPayload['user_id'] === $_SESSION['user_id']` dan menolak `$_COOKIE['jwt_token']` pada verifikasi `POST`.
    - Mengecualikan `api/v1/attendance` dari middleware JWT sesi agar autentikasi M2M murni menggunakan `X-API-Key`.
- **Sesi (`UnifiedSessionHandler`, `public/index.php`, `AuthController`, `DashboardController`)**:
    - Mengimplementasikan `SessionUpdateTimestampHandlerInterface` (`validateId`, `updateTimestamp`) untuk mendukung `session.use_strict_mode=1`.
    - Menambahkan `session.cookie_secure` dinamis saat HTTPS dan memperbaiki flag `SameSite=Lax` di seluruh pemanggilan `setcookie()`.
    - Memanggil `session_regenerate_id(true)` pada `login`, `googleCallback`, `processRememberMe`, `impersonate`, `stopImpersonating`, serta rotasi JWT & CSRF saat impersonasi.
    - Menambahkan helper `purge_user_sessions()` untuk mencabut sesi Redis + MySQL + `remember_token` saat ganti password, suspensi user, atau `DashboardController::executeUpdate()`.
- **Google OAuth & Redirect (`AuthController`)**:
    - Menambahkan parameter `state` (`hash_equals()`), menghapus fallback `CURLOPT_SSL_VERIFYPEER => false`, memblokir akun ter-suspend/terhapus, membuang ketergantungan pada `X-Forwarded-Host` yang bisa di-spoof, dan mengamankan `login()` redirect via `sanitize_redirect_path()`.
- **CSRF**:
    - Menambahkan `verify_csrf_token()` ke endpoint `SettingsController` (`save`, `addHoliday`, `deleteHoliday`, `updateHoliday`, `importGoogleHolidays`, `testFinanceApi`), `PayrollController` (`generate`, `updateBonus`, `updateOvertime`, `updateOtherDeduction`, `updateStatus`, `delete`, `syncFinance`), `AttendanceController::correct`, `AuthController` (`impersonate`, `recordLoginLocation`, `POST /auth/logout`), `RequisitionController` (`unpublishJob`, `updateApplicationStatus`, `applyJob`), dan `AuditLogController` (`hash_equals`).
    - Menyuntikkan `X-CSRF-TOKEN` otomatis di global `window.fetch` pada `resources/views/layouts/app.php`.

### C. Otorisasi (RBAC), Menu, & Isolasi Workflow

- **Menu & Routing (`DashboardController::genericPage`, `LeaveController`)** _(tanpa menambah/mengurangi menu di `app_sidebar.php`)_:
    - Memblokir path traversal (`..`, `\`, `\0`) dan mengunci include view dengan `realpath()` di dalam `resources/views/pages/`.
    - Memperbaiki menu yang sebelumnya terblokir 403/404:
        - `hiring_manager` dan `hr_ops` kini diizinkan mengakses menu sidebar `employee/attendance` dan `employee/leaves` (termasuk `LeaveController::submit/cancel`).
        - Widget profil `/<role>/profile` untuk `recruiter`, `manager`, `hrops`, `admin`, `executive`, dan `superadmin` kini dipetakan dengan aman ke `pages/employee/profile`.
        - Rute `/superadmin/settings/*` dan `/superadmin/holidays/*` didaftarkan lengkap di `public/index.php`.
        - Override `*/apps` hanya berlaku jika `$allowed === true` dan bukan `candidate`.
- **Master Karyawan & Mutasi (`EmployeeMasterController`, `ApprovalController`, `ImportExportController`)**:
    - Menghilangkan `SELECT u.*` di `EmployeeMasterController::list()` agar `password_hash`, `remember_token`, dan token reset tidak pernah dikirim ke client.
    - Membatasi operasi tulis (`save`, `delete`, `deletePermanent`, `restore`, `toggleSuspend`, `emptyTrash`) agar tidak dapat dijalankan oleh `hiring_manager`, serta melindungi akun `superadmin` dari pengambilalihan oleh `admin`/`hr_ops`.
    - Memisahkan maker-checker pada `ApprovalController` (hanya `executive` dan `superadmin`, blokir self-approval, sinkronisasi `role_id`, locking `FOR UPDATE`).
    - Memperbaiki `ImportExportController`: proteksi role pada `exportEmployees()`, formula CSV escaping (`sanitize_csv_cell()`), penolakan overwrite akun ber-role tinggi, serta perbaikan kolom `password_hash` & `role_id` UUID saat insert.
- **Workflow ESS, Rekrutmen, & Departemen**:
    - Locking `FOR UPDATE` + status transition guard `AND status = 'pending'` + larangan self-approval di `CorrectionController`, `LeaveController`, dan `ReimbursementController`.
    - Perhitungan pending leave di `LeaveController::submit()`, pengecekan cycle + rollback di `DepartmentController::save()`, dan perbaikan jumlah parameter di `DepartmentController::delete()`.
    - Pembuatan approval 3-tahap `RequisitionController::approve()` menjadi ketat per level & departemen, penggantian `'c_level'` menjadi `'executive'`, serta validasi kepemilikan/departemen di `RecruitmentController` (`respondInterview`, `respondOffer`, `submitEvaluation`, `approveOnboarding`) dan `ReflectionController` (`save`, `submitFeedback`).

### D. API, Integrasi Finance ERP, SQL Bug, SSRF, & Frontend XSS

- **SQL & Placeholder Bugs**:
    - Memperbaiki placeholder PDO bernama yang berulang (penyebab `SQLSTATE[HY093]` dengan `ATTR_EMULATE_PREPARES => false`) di `ApiController::syncAttendance()` (`:emp1`, `:emp2`, `:emp3`), `ImportExportController::importEmployeesUPSERT()`, dan `PayrollController::receiveFinanceWebhook()` (`:nama1`, `:nama2` + prepared query untuk mengambil ID baru).
    - Memperbaiki kolom `audit_logs` pada `RecruitmentController::approveOnboarding()` agar sesuai skema (`table_name` alih-alih kolom `details` yang tidak ada).
    - Memperbaiki `$nowMin` yang sebelumnya tidak terdefinisi di `AttendanceController::clockIn()` saat `work_min_start_time_enabled = 'false'`, serta menyamakan pengecekan WiFi `clockOut()` menggunakan `isWifiIp()`.
- **Rahasia & SSRF**:
    - Menghapus fallback statis `'siCare_API_Secret_Key_2026'` di `ApiController` dan `system-settings.php`; mengizinkan update `system_api_key` khusus `superadmin` tanpa menghapus `wfa_days`/`weekly_holidays`.
    - Menyaring JSON `settings` di `AttendanceController::hrLogs()`/`memberMonthly()` agar tidak membocorkan `finance_api_key`, `system_api_key`, atau `smtp_password`.
    - Memvalidasi URL/host terhadap SSRF (`validate_external_url_ssrf`) di `SettingsController::save()`, `testFinanceApi()`, `FinanceApiService::request()`, dan `AuditLogController::testEmail()`.
- **Frontend XSS & Cache**:
    - Mengamankan `viewAttachmentGlobal`, `showLeafletMap`, dan notifikasi SSE (`text:` bukan `html:`) di `resources/views/layouts/app.php`.
    - Menutup DOM XSS & URL `javascript:` pada `apps/index.php`, `manager/candidates.php`, `recruiter/ats.php`, `manager/requisitions.php`, `hrops/verifications.php`, `hrops/payroll.php`, `admin/departments.php`, `executive/approvals.php`, dan `employee/profile.php`.
    - Menghentikan caching halaman `text/html` terautentikasi di `public/sw.js`.
