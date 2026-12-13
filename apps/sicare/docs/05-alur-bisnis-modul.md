# 05 — Alur Bisnis Modul Utama

## 1. Rekrutmen, FPTK 3-Tahap, ATS, & Onboarding

```text
[1] Hiring Manager -> POST /manager/requisitions/store
      status = 'pending_dept_clevel'
[2] Approval Level 1 -> POST /requisitions/approve
      Pimpinan departemen terkait -> status = 'pending_cfo_chro'
[3] Approval Level 2 -> POST /requisitions/approve
      Executive CFO & COO menyetujui keduanya -> status = 'pending_ceo'
[4] Approval Level 3 (Final) -> POST /requisitions/approve
      Executive CEO -> status = 'approved'
[5] Publikasi Lowongan -> POST /recruiter/requisitions/publish
      Recruiter -> status = 'published' (tampil di portal karir)
[6] Pelamaran -> POST /candidate/apply atau /job/apply (validasi lowongan 'published' & MIME PDF/DOC/DOCX)
      job_applications.status = 'submitted'
[7] Pipeline ATS & Wawancara -> screening -> shortlisted -> interview (Recruiter jadwal -> Candidate konfirmasi kepemilikan -> Manager departemen evaluasi rubrik)
[8] Penawaran & Onboarding -> Recruiter sendOffer (PDF/DOC/DOCX) -> Candidate respondOffer ('sign') -> status 'hired' -> submitOnboardingWizard -> HR Ops approveOnboarding -> role diubah dari 'candidate' ke 'employee'
```

## 2. Presensi Harian (`AttendanceController`)

- **Penentuan Metode & Mode Kerja**:
    1. IP klien diambil hanya dari `$_SERVER['REMOTE_ADDR']` (header `X-Real-IP` diabaikan untuk mencegah spoofing IP). Jika cocok dengan `office_wifi_prefix` atau `office_wifi_ipv6_prefix`, metode = `WIFI` (`WFO`).
    2. Untuk perangkat desktop tanpa GPS, fallback metode = `POP`. Untuk perangkat mobile dengan GPS, koordinat diukur via Haversine terhadap `home_latitude`/`home_longitude` (`WFH`, prioritas lebih tinggi jika overlap) dan koordinat kantor (`WFO`).
    3. Di luar radius rumah & kantor, sistem memeriksa `wfa_allowed` dan `wfa_days` untuk mengizinkan atau menolak `WFA`.
- **Status Masuk**: Membandingkan waktu saat ini (`$nowMin`) dengan `work_min_start_time` (jika aktif), `work_start_time`, dan `grace_period_min` -> `awal`, `tepat waktu`, atau `terlambat`.
- **Backfill & Koreksi**: Ketidakhadiran otomatis diisi `alpa` kecuali pada hari libur mingguan (`weekly_holidays`), `company_holidays`, atau cuti `approved`. Koreksi HR Ops / Manager (`/hrops/attendance/correct`) wajib CSRF dan dibatasi hirarki departemen untuk `hiring_manager`.

## 3. Cuti & Izin (`LeaveController`)

- Jenis cuti: `cuti tahunan`, `cuti sakit` _(wajib lampiran)_, `cuti melahirkan` _(durasi tetap 90 hari, wajib lampiran)_, `izin khusus`.
- Pengajuan `submit()` dapat diakses `employee`, `hiring_manager`, `hr_ops`, `admin`, `superadmin` (selaras dengan menu sidebar `Cuti & Izin Saya`), serta menghitung pengajuan `approved` **maupun `pending`** terhadap kuota tahunan dan batas bulanan agar tidak terjadi over-booking kuota.
- Pada `approve()`, transaksi SQL mengunci baris `employee_leave_requests` dan `users` (`FOR UPDATE`), menolak self-approval (`$request['user_id'] === $_SESSION['user_id']` kecuali superadmin), dan memotong `annual_leave_quota` secara atomik dengan syarat `annual_leave_quota >= duration` dan `status = 'pending'`.

## 4. Reimbursement (`ReimbursementController`)

- Kategori: `medis`, `transport`, `operasional`, `makan`.
- Plafon dicek berdasarkan override departemen terlebih dahulu (`departments.limit_<kategori>` dan `departments.reimbursement_limit`), lalu `global_settings` (`reimbursement_limit_<kategori>`).
- Nota/struk wajib ber-MIME asli `image/jpeg`, `image/png`, atau `application/pdf` (`<= 10MB`), disimpan di direktori privat, dan diakses lewat `/hrops/reimbursements/view_receipt`.
- `approve()` dan `reject()` menggunakan transaksi `FOR UPDATE`, menolak self-approval, dan menjaga konsistensi status `pending`.

## 5. Penggajian / Payroll (`PayrollController`)

- **Pembuatan Draf (`generate`)**: Memproses hanya user aktif (`role = 'employee' AND is_deleted = 0 AND is_suspended = 0`), menjumlahkan reimbursement `approved` bulan target, dan menghitung komponen:
    - Pendapatan: `base_salary`, `tunj_jabatan` (% dengan cap), `tunj_transport_makan`, `tunj_komunikasi`, `bonus`, `overtime`, `reimbursement`.
    - Potongan: absen `alpa` / cuti tak berbayar, denda keterlambatan, BPJS TK, BPJS Kesehatan, PPh21, dan `other_deduction`.
- **Edit Komponen & Status**: Bonus, lembur, dan potongan lain hanya dapat diubah/dihapus saat status `Draft`. Setelah `Approved` atau `Paid`, nominal terkunci.
- **Sinkronisasi Finance ERP**: Slip berstatus `Paid` dapat didorong secara real-time oleh Finance ERP via webhook atau ditarik via `sync-finance`.

## 6. Refleksi Diri Kuartalan (`ReflectionController`)

- Periode berbentuk `YYYY-Q1` s.d. `YYYY-Q4`.
- Setelah employee mengirim refleksi (`status = 'submitted'`), status tidak bisa diturunkan kembali ke `draft` dan record tidak lagi dapat diubah oleh employee (`ReflectionController::save()`).
- `hiring_manager` dapat memberikan umpan balik (`submitFeedback`) dan mengubah status menjadi `completed` khusus untuk karyawan di departemennya sendiri.
