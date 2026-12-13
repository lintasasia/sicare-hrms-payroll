# 02 — Menu Aplikasi & Matriks RBAC

Seluruh navigasi menu di sidebar didefinisikan secara terpusat di [`resources/views/parts/app_sidebar.php`](../resources/views/parts/app_sidebar.php) dan dikawal otorisasinya oleh `DashboardController::genericPage()` serta masing-masing controller domain.

## 1. Daftar 8 Role Sistem

1. `candidate` — Pelamar eksternal & kandidat dalam proses rekrutmen/onboarding.
2. `employee` — Karyawan aktif yang menggunakan fitur Employee Self-Service (ESS).
3. `recruiter` — Tim rekrutmen yang memublikasikan lowongan, mengelola pipeline ATS, wawancara, dan offering.
4. `hiring_manager` (folder URL: `manager`) — Kepala divisi/departemen yang membawahi tim, mengajukan FPTK, meninjau kandidat, serta menyetujui cuti/klaim/refleksi tim.
5. `hr_ops` (folder URL: `hrops`) — Operasional HR: penggajian (payroll), verifikasi reimbursement, koreksi data karyawan, onboarding, master karyawan, dan sinkronisasi Finance.
6. `admin` — Administrator operasional: struktur departemen, manajemen pengguna, sinkronisasi Finance, dan pengaturan sistem.
7. `executive` — Eksekutif/C-Level (CEO, CFO, COO): analitik perusahaan, persetujuan anggaran FPTK multi-tahap, persetujuan mutasi jabatan/role (maker-checker), dan analitik refleksi.
8. `superadmin` — Akses penuh seluruh sistem: kontrak/dokumen legal, user management (termasuk impersonasi), global settings, system API key, audit log, dan pembaruan sistem.

## 2. Pemetaan Lengkap Menu Sidebar (`app_sidebar.php`)

### Menu Bersama (Semua Role Terautentikasi)

| Menu Sidebar                 | URL                       | Keterangan Akses                                                                                      |
| ---------------------------- | ------------------------- | ----------------------------------------------------------------------------------------------------- |
| **Beranda**                  | `/<roleFolder>/dashboard` | Dashboard sesuai role (`manager` untuk `hiring_manager`, `hrops` untuk `hr_ops`)                      |
| **Changelog Rilis**          | `/changelogs`             | Riwayat versi sistem                                                                                  |
| **Pedoman Penomoran**        | `/changelogs/guide`       | Khusus `superadmin` dan `admin`                                                                       |
| **Profil Widget** _(footer)_ | `/<roleFolder>/profile`   | Profil pengguna (`candidate` -> `pages/candidate/profile`; role internal -> `pages/employee/profile`) |

### Menu Spesifik per Role

#### `candidate`

- Dashboard Lowongan (`/candidate/jobs`)
- Jadwal Wawancara (`/candidate/interviews`)
- Penawaran & Kontrak (`/candidate/offerings`)
- Wizard Onboarding (`/candidate/onboarding`)

#### `employee`

- Profil Pribadi (`/employee/profile`)
- Menu Presensi (`/employee/attendance`)
- Cuti & Izin (`/employee/leaves`)
- Finansial Mandiri (`/employee/finance`)
- Reimbursement (`/employee/reimbursements`)
- Refleksi Diri (`/employee/reflection`) — _Wajib diisi per kuartal; menu lain dikunci di sidebar sampai status `submitted`/`completed` (kecuali karyawan baru < 60 hari)._

#### `recruiter`

- Manajemen Lowongan (`/recruiter/jobs`)
- Pipeline ATS (`/recruiter/ats`)
- Jadwal Wawancara (`/recruiter/interviews`)
- Kontrak & Offering (`/recruiter/offerings`)

#### `hiring_manager`

- Presensi Mandiri (`/employee/attendance`) _(menu bersama ESS)_
- Cuti & Izin Saya (`/employee/leaves`) _(menu bersama ESS)_
- Anggota Tim (`/manager/team`)
- Permintaan Tenaga Kerja (`/manager/requisitions`)
- Review Kandidat (`/manager/candidates`)
- Lembar Wawancara (`/manager/interviews`)
- Persetujuan Tim (`/manager/approvals`)
- Refleksi Tim (`/manager/reflection`)

#### `hr_ops`

- Presensi Mandiri (`/employee/attendance`) _(menu bersama ESS)_
- Cuti & Izin Saya (`/employee/leaves`) _(menu bersama ESS)_
- Pemrosesan Penggajian (`/hrops/payroll`)
- Verifikasi Klaim (`/hrops/reimbursements`)
- Sinkronisasi Finance (`/hrops/finance-sync`)
- Master Data Karyawan (`/hrops/employees`)
- Verifikasi Onboarding (`/hrops/onboarding`)
- Verifikasi Data (`/hrops/verifications`)
- Refleksi Karyawan (`/hrops/reflection`)

#### `admin`

- Struktur Departemen (`/admin/departments`)
- Manajemen Pengguna (`/admin/users`)
- Sinkronisasi Finance (`/admin/finance-sync`)
- Pengaturan Sistem (`/admin/settings`)

#### `executive`

- Dashboard Analitik (`/executive/analytics`)
- Persetujuan Anggaran (`/executive/budgets`)
- Persetujuan Mutasi (`/executive/approvals`)
- Persetujuan Rekrutmen (`/executive/requisitions`)
- Persetujuan Payroll (`/executive/payroll` — _khusus transisi `Draft -> Approved`_)
- Data Karyawan (`/executive/employees` — _read-only_)
- Laporan Absensi (`/executive/attendance` — _read-only_)
- Cuti & Reimbursement (`/executive/hr-requests` — _read-only_)
- Sinkronisasi Finance (`/executive/finance-sync` — _read-only_)
- Audit Log & Security (`/superadmin/audit` — _read-only_)
- Analitik Refleksi (`/executive/reflection`)

#### `superadmin`

- Pratinjau Dokumen Legal (`/superadmin/contracts`)
- Manajemen Pengguna (`/superadmin/users`)
- Sinkronisasi Finance (`/superadmin/finance-sync`)
- Konfigurasi Global (`/superadmin/settings`)
- Pengaturan Sistem (`/superadmin/system-settings`)
- Audit Log & Security (`/superadmin/audit`)
- Pembaruan Sistem (`/superadmin/update`)
- Refleksi Karyawan (`/superadmin/reflection`)

## 3. Aturan Keamanan RBAC & Hierarki

1. **Sinkronisasi Session dengan DB**: `public/index.php` memperbarui `role`, `role_id`, `department_id`, dan `job_title` di setiap request dari tabel `users` sehingga perubahan role/suspensi langsung berlaku tanpa menunggu logout.
2. **Isolasi Departemen (`hiring_manager`)**:
    - `EmployeeMasterController::list()` hanya mengembalikan staf di departemen manajer beserta turunannya (read-only; method tulis `save`/`delete`/`restore`/`toggleSuspend` menolak `hiring_manager`).
    - `LeaveController`, `ReimbursementController`, `AttendanceController`, `RecruitmentController::submitEvaluation()`, dan `ReflectionController::submitFeedback()` memverifikasi departemen target terhadap hirarki departemen manajer.
3. **Pemisahan Maker-Checker (`ApprovalController` & `EmployeeMasterController`)**:
    - Ketika `admin`/`hr_ops` mengubah `role`, `department_id`, atau `job_title`, sistem membuat entri `approval_requests` berstatus `PENDING`.
    - `ApprovalController::approve()`/`reject()` hanya mengizinkan `executive` dan `superadmin`, menolak self-approval (`target_user_id === session user_id` atau `requester_id === session user_id`), melindungi akun `superadmin`, dan menjaga sinkronisasi kolom `users.role` + `users.role_id`.
4. **Proteksi Akun `superadmin`**:
    - Non-superadmin dilarang membuat, mengubah, mereset password, mengekspor/UPSERT menimpa, menangguhkan, menghapus sementara/permanen, atau memulihkan akun ber-role `superadmin`.
5. **Impersonasi (`AuthController::impersonate`)**:
    - Hanya `superadmin`, wajib `POST` dengan CSRF + JWT valid, meregenerasi ID sesi, dan merotasi `$_SESSION['jwt_token']` agar klaim `user_id` di JWT selalu konsisten dengan user yang sedang disimulasikan.
