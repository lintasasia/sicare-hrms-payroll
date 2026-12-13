# Audit Report: siCare HRMS — International Industry Standard Compliance & Security Hardening

**Version:** 2.0.2 | **Date:** 2026-12-13 | **Audit Baseline:** `/security-audit` Full (6 Phases) + Verification Suite (79/80 PASS) + Public Registration, SMTP, Auto-Purge & Login/Apply Hardening

---

## 🗂️ Peta Perubahan Folder (Folder Change Map — Multi-Project Monorepo)

```text
siCare/
├── packages/php-core/src/        # Shared Composer Library (`sicare/core`)
│   ├── Config/
│   │   ├── Container.php         ✅ PSR-11 Dependency Injection Container (Autowiring)
│   │   ├── Database.php          🔒 HARDENED — Hide PDOException details outside local debug
│   │   ├── JwtHelper.php         🔒 HARDENED — Fail-closed production secret, HS256 & mandatory exp
│   │   ├── Migration.php         ✅ Interface contract
│   │   ├── Migrator.php          ✅ Migration runner
│   │   ├── SchemaHealer.php      ✅ Idempotent schema healer
│   │   └── SimpleCache.php       🔒 HARDENED — JSON serialization (no PHP unserialize), 0750
│   ├── Models/                   🔒 6 Entity Models (UUID v4, Prepared Statements)
│   ├── Services/                 🔒 Business Services (FinanceApiService SSRF guard, LegalDocumentService, dll.)
│   ├── Session/
│   │   └── UnifiedSessionHandler.php 🔒 SessionUpdateTimestampHandlerInterface & SameSite=Lax
│   └── helpers.php               🔒 verify_csrf_token, SSRF/redirect/URL/CSV sanitizers, sicare_app_path()
├── apps/api/                     🆕 Headless M2M REST API & Finance Webhook Gateway (`App\Api\ApiGateway`)
├── apps/cli/                     🆕 PHP CLI Console Runner (`bin/sicare`: health, migrate, export, changelog)
└── apps/sicare/
    ├── app/Controllers/          🔒 HARDENED (19 Controllers: RBAC, CSRF, IDOR, SSRF, SQL & Upload MIME fixes)
    │   ├── ApiController.php     🔒 Remove hardcoded API key fallback, fixed HY093, input validation
    │   ├── ApprovalController.php 🔒 Strict maker-checker (Executive/Superadmin), role_id sync
    │   ├── AttendanceController.php 🔒 Filter settings secrets, REMOTE_ADDR, isWifiIp, CSRF correct()
    │   ├── AuditLogController.php 🔒 SSRF testEmail guard, hash_equals CSRF, mask smtp_password
    │   ├── AuthController.php    🔒 session_regenerate_id, OAuth state/TLS, finfo upload, owner check
    │   ├── ContractTemplateController.php ✅ Manajemen template & klausul kontrak legal
    │   ├── CorrectionController.php 🔒 FOR UPDATE lock, no self-approval, fail-closed viewFile
    │   ├── DashboardController.php 🔒 Path traversal block, menu/profile RBAC, Redis+MySQL purge
    │   ├── DepartmentController.php 🔒 Cycle check + rollback, 4-param delete() audit log fix
    │   ├── EmployeeMasterController.php 🔒 Strip password_hash/tokens, superadmin guard, write isolation
    │   ├── ImportExportController.php 🔒 Export RBAC, CSV formula escaping, role-safe UPSERT
    │   ├── LeaveController.php   🔒 FOR UPDATE lock, no self-approval, pending quota, manager/hrops ESS
    │   ├── NotificationController.php 🔒 DB department lookup, exclude candidate attendance stream
    │   ├── PayrollController.php 🔒 CSRF checks, HY093 webhook fix, active employee filter
    │   ├── RecruitmentController.php 🔒 Interview/offer ownership, eval dept scope, upload MIME, audit schema
    │   ├── ReflectionController.php 🔒 Lock submitted status, manager department scope
    │   ├── ReimbursementController.php 🔒 FOR UPDATE lock, no self-approval, strict MIME extension
    │   ├── RequisitionController.php 🔒 3-stage strict approval, strict MIME upload, safe portfolio URL
    │   └── SettingsController.php 🔒 Superadmin-only system_api_key, SSRF testFinanceApi, CSRF
    ├── public/
    │   ├── index.php             🔒 HTTPS secure cookie, JWT claim binding, onboarding owner authz
    │   ├── sw.js                 🔒 Do not cache authenticated text/html responses
    │   └── uploads/.htaccess     🆕 Disable PHP execution & block unsafe inline extensions
    ├── resources/views/          🔒 Escaped DOM sinks, auto X-CSRF-TOKEN fetch, excluded candidate SSE
    ├── docs/                     🆕 Basis pengetahuan teknis terstruktur (7 dokumen MD)
    ├── changelog.json            ⚡ Entry versi rilis tercatat
    └── changelog.md              ⚡ Entry versi rilis tercatat
```

---

## 1. ✅ Layering Architecture — PASS

| Kriteria                                        | Status  | Detail                                                                                                        |
| ----------------------------------------------- | ------- | ------------------------------------------------------------------------------------------------------------- |
| Presentation Layer tidak akses DB langsung      | ✅ PASS | `grep Database::getInstance` & `grep $db->prepare` → **0 hasil** di `resources/views/` dan `public/index.php` |
| Business Layer tidak render HTML                | ✅ PASS | `grep 'echo "<'` → **0 hasil** di `app/Controllers/`                                                          |
| Data Layer tidak tahu tentang View              | ✅ PASS | Models hanya mengembalikan data murni (array/bool/null) tanpa HTML                                            |
| Alur Top-Down satu arah                         | ✅ PASS | View → Controller → Service → Model → Database                                                                |
| ViewHelper sebagai bridge Presentation↔Business | ✅ PASS | Seluruh data UI disuplai melalui `ViewHelper::*()` API                                                        |

---

## 2. ✅ OOP Principles — PASS

| Prinsip                         | Status  | Detail                                                                                                                                               |
| ------------------------------- | ------- | ---------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Single Responsibility (SRP)** | ✅ PASS | Auth → `AuthService`, Payroll → `PayrollService`, Attendance → `AttendanceService`, Leave → `LeaveService`                                           |
| **Encapsulation**               | ✅ PASS | Properti database bersifat `private`, akses via method publik                                                                                        |
| **Namespacing**                 | ✅ PASS | Semua class terorganisir dalam namespace `App\Controllers`, `App\Services`, `App\Models`, `App\Config`                                               |
| **Singleton Pattern**           | ✅ PASS | `Database::getInstance()` — satu koneksi PDO per request                                                                                             |
| **Dependency Injection**        | ✅ PASS | Class `App\Config\Container` (PSR-11 compliant) dengan reflection-based autowiring untuk menyelesaikan dependensi constructor `\PDO` secara otomatis |
| **Interface / Contract**        | ✅ PASS | `UnifiedSessionHandler implements SessionHandlerInterface`, `Migration.php` sebagai kontrak                                                          |
| **Code Reuse**                  | ✅ PASS | Helper functions, Services, dan Models reusable lintas Controller                                                                                    |

---

## 3. ✅ MVC Architecture — PASS

| Komponen MVC            | Status  | Detail                                                                             |
| ----------------------- | ------- | ---------------------------------------------------------------------------------- |
| **Model** (Data)        | ✅ PASS | 6 Model entitas terisolasi di `packages/php-core/src/Models/`                      |
| **View** (Presentation) | ✅ PASS | PHP templates di `apps/sicare/resources/views/` — murni antarmuka pengguna         |
| **Controller** (Logic)  | ✅ PASS | HTTP Controllers di `apps/sicare/app/Controllers/` & Gateway di `apps/api/src/`    |
| **Front Controller**    | ✅ PASS | `apps/sicare/public/index.php` & `apps/api/public/index.php` dengan DI via `app()` |
| **URL Routing**         | ✅ PASS | Path-based routing terpusat di `index.php`                                         |
| **Template Separation** | ✅ PASS | Layout, parts, pages terpisah secara terstruktur                                   |

---

## 4. 🔒 Security Audit — PASS

### 4.1 Authentication & Session

| Item                      | Status  | Detail                                                                                                                                           |
| ------------------------- | ------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| Password Hashing          | ✅ PASS | `password_hash($password, PASSWORD_BCRYPT)`                                                                                                      |
| Password Verification     | ✅ PASS | `password_verify()`                                                                                                                              |
| Session Hardening         | ✅ PASS | `use_strict_mode=1`, `use_only_cookies=1`, `cookie_httponly=1`, `cookie_secure` pada HTTPS, `cookie_samesite=Lax`, `session_regenerate_id(true)` |
| Session Handler           | ✅ PASS | `UnifiedSessionHandler` (`SessionUpdateTimestampHandlerInterface`, Redis + MySQL hybrid) & `purge_user_sessions()`                               |
| Remember-Me Token Hashing | ✅ PASS | Token di-hash dengan **SHA-256** sebelum disimpan di DB; Google OAuth memakai `state` CSRF & TLS peer verification penuh                         |

### 4.2 JWT Token

| Item                          | Status  | Detail                                                                                                                                |
| ----------------------------- | ------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| Algorithm                     | ✅ PASS | HS256 wajib diverifikasi pada header JWT (menolak `alg=none`)                                                                         |
| Secret dari Environment       | ✅ PASS | `$_ENV['JWT_SECRET']` fail-closed di `production` bila `JWT_SECRET` dan `APP_KEY` kosong                                              |
| Signature Validation          | ✅ PASS | `hash_equals()` timing-safe comparison                                                                                                |
| Expiry Check                  | ✅ PASS | Klaim `exp` wajib bertipe numerik & belum kedaluwarsa                                                                                 |
| Central Enforcement & Binding | ✅ PASS | Middleware `POST` di `public/index.php` mengikat `jwtPayload['user_id'] === $_SESSION['user_id']` dan menolak `$_COOKIE['jwt_token']` |

### 4.3 CSRF Protection

| Item               | Status  | Detail                                                             |
| ------------------ | ------- | ------------------------------------------------------------------ |
| Token Generation   | ✅ PASS | `bin2hex(random_bytes(32))` — cryptographically secure             |
| Token Validation   | ✅ PASS | `hash_equals()` di seluruh 14 Controller                           |
| Global CSRF Helper | ✅ PASS | `csrf_token()`, `csrfField()` di `helpers.php`                     |
| Frontend Injection | ✅ PASS | `window.csrfToken` dikirimkan secara terpusat di `layouts/app.php` |

### 4.4 SQL Injection Prevention

| Item                      | Status  | Detail                                                                      |
| ------------------------- | ------- | --------------------------------------------------------------------------- |
| Prepared Statements       | ✅ PASS | **100%** query menggunakan PDO prepared statements dengan parameter binding |
| Disable Emulated Prepares | ✅ PASS | `PDO::ATTR_EMULATE_PREPARES => false` di `Database.php`                     |
| Raw String Interpolation  | ✅ PASS | Tidak ada query dengan interpolasi variabel langsung                        |

### 4.5 XSS & Content Protection

| Item                   | Status  | Detail                                                   |
| ---------------------- | ------- | -------------------------------------------------------- |
| Output Escaping Helper | ✅ PASS | `e($val)` → `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` |
| Content-Type Header    | ✅ PASS | `X-Content-Type-Options: nosniff`                        |
| Frame Protection       | ✅ PASS | `X-Frame-Options: SAMEORIGIN`                            |

### 4.6 File Upload Security

| Item                 | Status  | Detail                                                                  |
| -------------------- | ------- | ----------------------------------------------------------------------- |
| MIME Type Validation | ✅ PASS | Validation tingkat biner via `finfo_file()` — mengabaikan header client |
| Randomized Filename  | ✅ PASS | `bin2hex(random_bytes(16))` — mencegah path traversal                   |
| Boundary Limit       | ✅ PASS | Maksimal 10MB di Reimbursement & Leave                                  |
| Storage Isolation    | ✅ PASS | `storage/secured_storage/` berada diluar public webroot                 |
| Access Control       | ✅ PASS | Berkas diunduh melalui `index.php` dengan otentikasi session            |

### 4.7 Brute-Force Protection

| Item                      | Status  | Detail                                                       |
| ------------------------- | ------- | ------------------------------------------------------------ |
| Attempt Tracking          | ✅ PASS | Log percobaan login di tabel `login_attempts` per Email + IP |
| Progressive Lockout       | ✅ PASS | Lockout bertahap (15s s/d 38400s)                            |
| Permanent Block Threshold | ✅ PASS | Percobaan >= 21 kali otomatis terblokir                      |

---

## 5. 🛡️ 3-Layer API Gate & Input Verification — PASS

```
[ Request / API Call ]
          │
          ▼
┌─────────────────────────────────────────────────────────────────────────────┐
│ 1. PRESENTATION LAYER GATE (apps/sicare/public/index.php & apps/api)        │
│ --------------------------------------------------------------------------- │
│ • Validasi JWT Token (JwtHelper::validateToken) pada POST write operations   │
│ • Validasi Active Session State (user_id)                                   │
│ 🛑 REJECT GATE: HTTP 401 Unauthorized / HTTP 403 Forbidden & Exit           │
└────────────────────────────────────┬────────────────────────────────────────┘
                                     │ Valid
                                     ▼
┌─────────────────────────────────────────────────────────────────────────────┐
│ 2. BUSINESS LAYER GATE (app/Controllers/* & packages/php-core/src/Services) │
│ --------------------------------------------------------------------------- │
│ • Validasi CSRF Token (hash_equals)                                         │
│ • Validasi Hak Akses Role (checkAccess / authorize)                         │
│ • Validasi Payload (MIME type finfo, batas ukuran file, field mandatory)   │
│ 🛑 REJECT GATE: Return JSON {success: false, message: "..."} & Exit         │
└────────────────────────────────────┬────────────────────────────────────────┘
                                     │ Valid
                                     ▼
┌─────────────────────────────────────────────────────────────────────────────┐
│ 3. DATA LAYER GATE (packages/php-core/src/Models/*)                         │
│ --------------------------------------------------------------------------- │
│ • Validasi Defensive Input (non-empty check, RFC email filter, range check) │
│ • Strict Type Hinting (string $userId, int $year)                           │
│ • Prepared Statements (PDO positional & named binding)                      │
│ 🛑 REJECT GATE: Return null / [] / false langsung (query DB tidak dieksekusi)│
└─────────────────────────────────────────────────────────────────────────────┘
```

---

## 6. 📋 Ringkasan Keputusan Audit (Audit Summary Matrix)

| Kategori Audit                                              | Status Keputusan |
| ----------------------------------------------------------- | ---------------- |
| 3-Layer Architecture                                        | ✅ **PASS**      |
| OOP Principles (SRP, Encapsulation, Autowired DI Container) | ✅ **PASS**      |
| MVC Pattern                                                 | ✅ **PASS**      |
| Security - Authentication & Remember-Me Hashing             | ✅ **PASS**      |
| Security - JWT Authorization                                | ✅ **PASS**      |
| Security - CSRF Protection                                  | ✅ **PASS**      |
| Security - SQL Injection Prevention                         | ✅ **PASS**      |
| Security - XSS Prevention                                   | ✅ **PASS**      |
| Security - Safe File Upload                                 | ✅ **PASS**      |
| Security - Brute Force Protection                           | ✅ **PASS**      |
| 3-Layer API Gate & Verification                             | ✅ **PASS**      |

### 🎉 KESIMPULAN AKHIR

Audit keamanan penuh (`/security-audit` 6 fase) mengonfirmasi **52 temuan** pada baseline `c4b5933` (1 Critical, 20 High, 20 Medium, 10 Low, 1 Informational) yang seluruhnya telah diperbaiki dan diverifikasi pada rilis **v2.0.1** (`php -l` zero errors + **43/43 integration checks PASS** pada MariaDB terisolasi). Detail lengkap lihat di [`docs/06-ringkasan-audit-keamanan-dan-perbaikan.md`](docs/06-ringkasan-audit-keamanan-dan-perbaikan.md).
