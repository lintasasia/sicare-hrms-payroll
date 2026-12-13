content = """# Roadmap Pengembangan Sistem HRIS & ATS (Corporate Edition)

> **PETUNJUK UNTUK AI DEVELOPER:**
> Kerjakan pengembangan aplikasi ini **Tepat Sesuai Urutan Bab (Step-by-Step)**. Jangan melompat ke Bab berikutnya sebelum seluruh fitur, logika bisnis, dan pengamanan (_security constraints_) di Bab yang sedang dikerjakan selesai 100% dan diuji. Setiap bab di bawah ini telah dilengkapi dengan detail Menu, Relasi Antar-Menu, dan Logika Alur Programnya.

---

## BAB 1: FONDASI & SISTEM MIGRASI KEBAL (IDEMPOTENT MIGRATIONS)

_Fokus Utama: Membangun skrip migrasi database yang aman dari kegagalan saat terjadi loncat versi._

- **Menu Terkait:** (Belum ada menu UI, fokus pada _Backend CLI/Script_).
- **Logika Alur Program:**
    1. Eksekusi skrip migrasi menggunakan perintah `CREATE TABLE IF NOT EXISTS`.
    2. Untuk modifikasi (_Alter_), _query_ wajib mengecek tabel `INFORMATION_SCHEMA.COLUMNS` terlebih dahulu. Jika kolom belum ada, baru eksekusi `ALTER TABLE ADD`.
    3. _Generate_ struktur awal tabel: `users`, `user_profiles`, `roles`, `departments`, `sys_menus`, `menu_permissions`, `audit_logs`, `approval_requests`.
    4. Tetapkan konfigurasi _helper_ keamanan: `csrf_token()`, XSS `e()`, dan fungsi validasi file `finfo_open(FILEINFO_MIME_TYPE)`.

---

## BAB 2: AUTENTIKASI & KENDALI "SUPERADMIN" (GOD MODE)

_Fokus Utama: Mengamankan gerbang masuk, membangun dasbor absolut, dan mewariskan SELURUH fitur aplikasi secara terstruktur agar tidak berantakan._

- **Menu Terkait (Spesifik Superadmin):**
    - _Global Audit Logs_ (Pusat pemantauan seluruh aktivitas).
    - _System Configuration_ (Pengaturan server, SMTP, batasan ukuran file).
    - _Menu & Role Builder_ (Pembuatan navigasi dan hak akses dinamis).
- **Menu Terkait (Warisan/Inherited dari Seluruh Role Bawah):**
    - **Grup Admin:** Manajemen Organisasi 5 Level, Manajemen Pengguna.
    - **Grup Eksekutif:** Executive Dashboard (Analitik), Matriks Persetujuan (Bypass view), Board Portal.
    - **Grup HR Ops:** Verifikasi Onboarding, Koreksi Data Karyawan, Payroll Engine.
    - **Grup Recruiter:** ATS Pipeline, Loker, Penjadwalan, Rubrik Wawancara.
    - **Grup Karyawan (ESS):** Log Presensi Keseluruhan, Data Cuti Keseluruhan.
- **Relasi Menu:** `superadmin` tidak terikat oleh UUID Departemen mana pun. Memiliki akses lintas batas (_cross-boundary_) ke semua data secara absolut.
- **Logika Alur Program:**
    1. **Flow Login:** _User_ memasukkan Email & Password -> Validasi _Bcrypt_ -> Set Session.
    2. **Flow Omni-Render Sidebar (Anti-Berantakan):**
        - Jika `role == superadmin`, sistem **MEM-BYPASS** pengecekan tabel `menu_permissions`.
        - _Query_ langsung mengambil seluruh data dari `sys_menus` (`SELECT * FROM sys_menus ORDER BY group, order_num`).
        - Render UI akan mengelompokkan menu ke dalam kategori yang rapi (Contoh: _Folder_ "System Tools", _Folder_ "HR Operations", _Folder_ "Recruitment", dll) agar _sidebar_ superadmin tidak panjang dan berantakan.
    3. **Flow Bypass Approval:** Jika `superadmin` melakukan CRUD (misal merubah peran/role karyawan), abaikan (_bypass_) alur `approval_requests`. Langsung lakukan `UPDATE` ke tabel utama `users` dan catat ke `audit_logs`.
    4. **Flow Clear Logs:** Saat superadmin mengeksekusi _Clear Logs_, sistem melakukan `TRUNCATE audit_logs`, lalu otomatis menjalankan `INSERT` log kesaksian (_"Superadmin telah menghapus seluruh log..."_).

---

## BAB 3: DYNAMIC MENU ENGINE & MASTER DATA (ANTI-HARDCODE)

_Fokus Utama: Membuat sistem menu yang skalabel untuk pengguna SELAIN superadmin._

- **Menu Terkait:**
    - Diwarisi ke Bab 2 (Menu & Role Builder).
- **Relasi Menu:** _Superadmin_ menentukan menu apa yang tampil untuk ke-7 _role_ lainnya berdasarkan tabel `menu_permissions`.
- **Logika Alur Program:**
    1. **Flow Menu Builder:** CRUD ke tabel `sys_menus` (URL _route_, ikon).
    2. **Flow ACL:** Menyimpan matriks hak akses ke `menu_permissions` (UUID Menu + UUID Role + UUID Dept).
    3. **Flow Render Sidebar (Non-Superadmin):** Sistem menjalankan _query_ filter: `SELECT * FROM sys_menus JOIN menu_permissions WHERE role_id = ? AND (department_id = ? OR department_id IS NULL)`.
    4. **Flow Cache Invalidation:** Perubahan menu akan memicu `$cache->delete('sidebar_menu')`.

---

## BAB 4: MANAJEMEN ORGANISASI & USER (ROLE: ADMIN)

_Fokus Utama: Membangun struktur departemen dan penempatan karyawan awal._

- **Menu Terkait:**
    - _Manajemen Organisasi_ (Hierarki Divisi 5 Level).
    - _Manajemen Pengguna_ (Data internal karyawan).
- **Relasi Menu:** _Dropdown_ yang dihasilkan digunakan di seluruh aplikasi (Filter ATS, filter HR, filter Ess).
- **Logika Alur Program:**
    1. **Flow Dept Builder:** Penyimpanan menggunakan konsep _Adjacency List_.
    2. **Flow Edit User (Trigger Approval):** Jika _Admin_ yang mengedit role/jabatan, data WAJIB ditahan ke `approval_requests` (Status: PENDING). (Berbeda dengan _Superadmin_ yang datanya langsung berubah).

---

## BAB 5: MATRIKS PERSETUJUAN & ISOLASI (WORKFLOW ACC)

_Fokus Utama: Memproses antrean persetujuan dari Admin (oleh Eksekutif) dan mengisolasi akses Kepala Divisi._

- **Menu Terkait:**
    - _Approval Center_ (Eksekutif & Superadmin).
- **Relasi Menu:** Menerima _payload_ perubahan dari modul Admin dan Hiring Manager.
- **Logika Alur Program:**
    1. **Flow ACC Mutasi:** Eksekutif klik "Approve" -> `$db->beginTransaction()` -> `UPDATE users SET role_id = JSON_VAL` -> `INSERT employment_history` -> `UPDATE approval_requests` -> `$db->commit()`.
    2. **Flow Isolasi Horizontal (Hiring Manager):** Gunakan rekursif (_CTE_) agar manajer hanya bisa melihat data cuti/presensi staf dengan UUID departemen di bawah rantai komandonya (_descendants_).

---

## BAB 6: CORE HRIS & ONBOARDING (ROLE: HR OPS)

_Fokus Utama: Pengelolaan kelengkapan legal profil dan pemrosesan penggajian._

- **Menu Terkait:**
    - _Verifikasi Onboarding_ (HR Ops & Superadmin).
    - _Data Correction Queue_ (HR Ops & Superadmin).
    - _Payroll Engine_ (HR Ops, Eksekutif Keuangan, & Superadmin).
- **Relasi Menu:** Mengonversi data Kandidat menjadi Karyawan.
- **Logika Alur Program:**
    1. **Flow Verifikasi:** Terima KTP -> `UPDATE users SET role_id = Employee, employee_id = [Generated]` -> Profil aktif.
    2. **Flow Payroll:** Sum presensi bulanan -> potong pajak (PTKP) -> _Generate_ PDF Slip Gaji.

---

## BAB 7: APPLICANT TRACKING SYSTEM (RECRUITER & CANDIDATE)

_Fokus Utama: Membuka gerbang portal publik dan mengelola seleksi pelamar._

- **Menu Terkait:**
    - _Manpower Requisition_, _Portal Loker_, _ATS Pipeline_, _Scoring Rubric_. (Semua terbaca oleh Superadmin).
- **Logika Alur Program:**
    1. **Flow Lamaran (Candidate):** _Upload_ CV (Maks 10MB divalidasi `finfo`) -> Simpan ke direktori `private/` -> Status: `APPLIED`.
    2. **Flow ATS Pipeline (Recruiter):** Modul visual Kanban Board. Menggeser kartu kandidat akan men- _trigger_ eksekusi pembaruan status pelamar.

---

## BAB 8: EMPLOYEE SELF-SERVICE (ESS)

_Fokus Utama: Portal kemandirian untuk seluruh lini karyawan operasional._

- **Menu Terkait:**
    - _Presensi Digital_, _Cuti & Klaim Reimbursement_, _Pengajuan Koreksi Data_.
- **Logika Alur Program:**
    1. **Flow Presensi:** Tombol _Clock-In/Out_ yang mengunci UUID Karyawan, menyalin koordinat GPS dan _Timestamp_.
    2. **Flow Anti-Peer-to-Peer:** Middleware _Backend_ wajib menghentikan setiap aksi di mana `target_user_id == session_user_id` pada tombol "Approve" agar HR/Manajer tidak bisa menyetujui cutinya sendiri.

---

## BAB 9: ANALITIK & EKSEKUTIF DASHBOARD

_Fokus Utama: Pelaporan makro dan pengawasan level atas._

- **Menu Terkait:**
    - _Executive Dashboard_ & _Board Portal_ (Eksekutif & Superadmin).
- **Logika Alur Program:**
    1. **Flow Analitik Makro:** Pengumpulan _Aggregate_ dari ATS, HRIS, dan Payroll. Ditampilkan secara visual (grafik pie, bar) dengan akses `Read-Only`.

---

## BAB 10: OPTIMASI, EXCEL & PENYELESAIAN AKHIR

_Fokus Utama: Fitur integrasi massal dan penyesuaian visualisasi UI/UX._

- **Menu Terkait:**
    - _Import/Export Data Massal_ (Admin, HR Ops, & Superadmin).
- **Logika Alur Program:**
    1. **Flow Import Excel (UPSERT):** Looping baris data -> Cek kolom UUID -> Lakukan `UPDATE` jika ada -> Lakukan `INSERT` (buat UUID v4 baru) jika kosong -> Lemparkan _Error_ jika UUID terisi tapi fiktif.
    2. **Flow API:** Endpoint `/api/v1/attendance` JSON. Dilindungi validasi `X-API-Key`.
       """

with open("roadmap.md", "w") as f:
f.write(content)
print("Updated roadmap.md with tidy Superadmin inheritance written successfully")
