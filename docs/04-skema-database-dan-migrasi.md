# 04 — Skema Database & Migrasi

Database siCare menggunakan **MySQL / MariaDB** dengan karakter set `utf8mb4` dan primary key **UUID v4 (`CHAR(36)`)** pada mayoritas tabel entitas. Koneksi dikelola secara singleton oleh `App\Config\Database` dengan `PDO::ATTR_EMULATE_PREPARES => false` (native prepared statements; artinya satu placeholder bernama seperti `:uid` tidak boleh dipakai berulang dalam satu kueri—harus `:uid1`, `:uid2`, dst.).

## 1. Daftar Tabel Utama (`database/update_schema.php` & `database/migrations/`)

| Kelompok                       | Tabel                                                                                                          | Deskripsi & Kolom Kunci                                                                                                                                                          |
| ------------------------------ | -------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Identitas & RBAC**           | `roles`, `users`, `user_emails`, `sys_menus`, `menu_permissions`                                               | Data akun (`password_hash`, `role`, `role_id`, `department_id`, `is_deleted`, `is_suspended`, `remember_token`), profil PII, plafon, dan otorisasi menu.                         |
| **Keamanan & Sesi**            | `sessions`, `login_attempts`, `login_logs`, `audit_logs`                                                       | Penyimpanan sesi persisten, tracking brute-force login, riwayat IP/lokasi akses, serta log audit (`id, user_id, action, table_name, ip_address, created_at`).                    |
| **Organisasi**                 | `departments`, `approval_requests`, `employment_history`                                                       | Hierarki departemen multi-level (`parent_id`, `level`, plafon per kategori), antrean approval mutasi maker-checker, dan riwayat jabatan.                                         |
| **Presensi & Kalender**        | `employee_attendance`, `company_holidays`                                                                      | Catatan clock-in/out (`work_mode`, `work_mode_out`, koordinat GPS, `location_method`, `correction_reason`), hari libur perusahaan.                                               |
| **ESS (Cuti, Klaim, Koreksi)** | `employee_leave_requests`, `employee_reimbursement_claims`, `employee_data_correction_requests`                | Permohonan cuti/izin, klaim reimburse per kategori, dan permintaan koreksi profil terkunci dengan file pendukung privat.                                                         |
| **Payroll**                    | `employee_payroll`                                                                                             | Slip gaji bulanan (`user_id`, `month_year`, gaji pokok, tunjangan, bonus, lembur, reimbursement, BPJS, PPh21, potongan lain, `net_salary`, `status`: `Draft`/`Approved`/`Paid`). |
| **Rekrutmen & ATS**            | `job_requisitions`, `job_requisition_approvals`, `job_applications`, `job_interviews`, `job_offers`            | Siklus lengkap FPTK 3-tahap, pelamaran publik/kandidat, jadwal & rubrik wawancara, serta penawaran kerja/kontrak bertanda tangan digital.                                        |
| **Refleksi & Portal**          | `self_reflections`, `mood_pulses`, `personal_journals`, `portal_applications`, `changelogs`, `global_settings` | Penilaian kinerja kuartalan, ekosistem aplikasi portal, rilis sistem, dan konfigurasi key-value aplikasi.                                                                        |

## 2. Kunci Penting di `global_settings`

- **Presensi & Lokasi**: `office_lat`, `office_lng`, `office_radius_m`, `home_radius_m`, `work_start_time`, `work_min_start_time`, `work_min_start_time_enabled`, `work_end_time`, `work_min_end_time`, `work_min_end_time_enabled`, `grace_period_min`, `checkout_grace_period_min`, `office_wifi_prefix`, `office_wifi_ipv6_prefix`, `wfa_allowed`, `wfa_days`, `weekly_holidays`.
- **Kebijakan Payroll & Reimburse**: `payroll_tunj_jabatan_pct`, `payroll_tunj_jabatan_cap`, `payroll_tunj_transport`, `payroll_tunj_komunikasi`, `payroll_late_deduction`, `payroll_bpjs_tk_pct`, `payroll_bpjs_kes_pct`, `payroll_pph21_pct`, `reimbursement_limit_medis`, `reimbursement_limit_transport`, `reimbursement_limit_operasional`, `reimbursement_limit_makan`, `reimbursement_limit_department_default`.
- **Integrasi & Branding (Sensitif — Hanya Superadmin/Admin)**:
    - `system_api_key` _(khusus writable oleh `superadmin` via UI System Settings)_
    - `finance_api_url`, `finance_api_key`, `finance_api_timeout`
    - `smtp_host`, `smtp_port`, `smtp_encryption`, `smtp_username`, `smtp_password`, `smtp_from_address`, `smtp_from_name`
    - `google_maps_api_key`, `app_name`, `app_company_name`, `app_logo_icon`, `app_logo_type`, `app_logo_image`, `app_idle_timeout_sec`, `app_idle_countdown_sec`.

## 3. Mekanisme Migrasi & Aturan Seeding

- **Auto-Healing Skema (`App\Config\SchemaHealer`)**: Sejak `26.12.00002`, `Database::getConnection()` memanggil `SchemaHealer::ensure($pdo)` yang dilindungi flag versi `storage/framework/cache/schema_v26_12_00002.flag`. Pada request pertama setelah deployment (ketika flag belum ada), tabel krusial (`employment_contracts`, `legal_document_templates`, `legal_document_clauses`, `company_holidays`, `changelogs`, `global_settings`, `sessions`, `login_attempts`, `login_logs`, `audit_logs`, `portal_applications`), kolom yang hilang, dan indeks performa dibuat secara idempoten. Request berikutnya melewati pengecekan tanpa DDL (`0` kueri DDL).
- **Endpoint HTTP Migrasi**: `GET /database/migrate` (dibatasi ketat hanya untuk sesi aktif ber-role `superadmin`) atau tombol Update Sistem (`POST /superadmin/update/execute`) memanggil `database/update_schema.php`.
- **Migrasi Inkremental**: File di `database/migrations/*.php` dieksekusi oleh runner migrasi untuk riwayat perubahan skema (`2026_06_16_*` hingga `2026_12_10_000015_*`).
- **Kontrol Demo Seed**: Pada `database/update_schema.php`, pembuatan akun demo (`admin@lintas.asia`, `hrops@lintas.asia`, `superadmin@lintas.asia`, dll. dengan kata sandi default) hanya berjalan bila `APP_ENV !== 'production'` atau `SEED_DEMO_USERS === 'true'`, sehingga environment produksi tidak pernah terekspos akun kredensial lemah secara otomatis.
