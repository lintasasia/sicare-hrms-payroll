# 03 — API Eksternal, Webhook Finance ERP, & SSE

Dokumen ini menjelaskan seluruh antarmuka API mesin-ke-mesin (M2M), integrasi dua arah dengan **Finance ERP (`finance.lintas.asia`)**, serta stream notifikasi real-time.

## 1. Integrasi Biometrik Presensi (Inbound M2M)

- **Entrypoint Layanan**: Dalam arsitektur multi-project monorepo, seluruh route `/api/v1/*` dilayani oleh microservice independen `apps/api/public/index.php` (`App\Api\ApiGateway::dispatch()`, port default `8001` lewat [infra/nginx/sicare.conf.example](../../../infra/nginx/sicare.conf.example)) sekaligus tetap kompatibel melalui controller di `apps/sicare` (`ApiController::syncAttendance()`).
- **Endpoint**: `POST /api/v1/attendance` -> `App\Api\ApiGateway::handleBiometricSync()` / `ApiController::syncAttendance()`
- **Autentikasi**: Wajib header `X-API-Key: <kunci>` (parameter query/body `api_key` ditolak untuk mencegah kebocoran token di log URL).
- **Sumber Kunci Valid**:
    1. `global_settings` di database dengan kunci `system_api_key` atau `api_key`.
    2. Fallback `$_ENV['SYSTEM_API_KEY']` jika DB belum diatur.
    3. **Fail-Closed**: Jika keduanya kosong, seluruh request ditolak (`401 Unauthorized`).
- **Format Payload JSON** _(maksimal 500 record per panggilan)_:
    ```json
    {
        "records": [
            {
                "employee_id": "EM-2026-0001",
                "attendance_date": "2026-12-09",
                "clock_in": "08:02:00",
                "clock_out": "17:05:00",
                "status": "tepat waktu",
                "work_mode": "WFO"
            }
        ]
    }
    ```
- **Validasi Input**:
    - `attendance_date`: format `YYYY-MM-DD`.
    - `clock_in` / `clock_out`: format `HH:MM` atau `HH:MM:SS`.
    - `status`: whitelist `['hadir', 'tepat waktu', 'awal', 'terlambat', 'izin', 'sakit', 'cuti', 'alpa', 'wfa']` (`hadir` dinormalisasi ke `tepat waktu`).
    - `work_mode`: whitelist `['WFO', 'WFA', 'WFH']`.
    - Identitas dicocokkan pada user aktif (`is_deleted = 0 AND is_suspended = 0`).

## 2. Integrasi Finance ERP (`packages/php-core/src/Services/FinanceApiService.php`)

Komunikasi berlangsung dua arah: siCare dapat menarik status pembayaran slip gaji (Outbound) maupun menerima push webhook real-time dari Finance ERP (Inbound).

### A. Outbound Client (`FinanceApiService`)

Mengambil konfigurasi dari `global_settings` (`finance_api_url`, `finance_api_key`, `finance_api_timeout`) atau `$_ENV['FINANCE_API_URL']`, `$_ENV['FINANCE_API_KEY']`, `$_ENV['FINANCE_API_TIMEOUT']`.

| Method Service                          | Endpoint Finance ERP        | Tujuan                                               |
| --------------------------------------- | --------------------------- | ---------------------------------------------------- |
| `verifyConnection()`                    | `GET /auth/verify`          | Memverifikasi API Key (`X-API-KEY`) dan konektivitas |
| `getEmployeePayrolls($empId, $filters)` | `GET /payroll/{employeeId}` | Mengambil riwayat slip karyawan dari Finance ERP     |
| `getPayrollSlip($payrollId)`            | `GET /payroll/slip/{id}`    | Mengambil detail 1 slip gaji                         |

- **Dipanggil oleh**:
    - `SettingsController::testFinanceApi()` (`POST /admin/settings/test-finance-api`, `/hrops/...`, `/superadmin/...`)
    - `PayrollController::syncFinance()` (`POST /hrops/payroll/sync-finance`, `/admin/...`, `/superadmin/...`) — hanya menyinkronkan karyawan aktif (`is_deleted = 0 AND is_suspended = 0`) dan slip berstatus `SUDAH_DIBAYAR` / `is_paid`.
- **Proteksi Keamanan**:
    - TLS penuh (`CURLOPT_SSL_VERIFYPEER => true`, `CURLOPT_SSL_VERIFYHOST => 2`), redirect HTTP dinonaktifkan (`CURLOPT_FOLLOWLOCATION => false`).
    - `validate_external_url_ssrf()` memblokir IP privat/loopback/link-local/metadata (`127.0.0.0/8`, `10.0.0.0/8`, `169.254.169.254`, `192.168.0.0/16`, dll.) serta skema selain `http`/`https`.
    - Di `testFinanceApi()`, jika pemanggil mengganti URL uji, wajib menyertakan API Key baru agar `finance_api_key` tersimpan tidak dapat dibocorkan ke host pihak ketiga.

### B. Inbound Webhook (`App\Api\ApiGateway::handleFinanceWebhook` / `PayrollController::receiveFinanceWebhook`)

- **Endpoint**: `POST /api/v1/webhook/payroll-payment` atau `POST /api/v1/finance/push-slip`
- **Autentikasi**: Header `X-API-Key` dicocokkan terhadap `global_settings.finance_api_key` atau `$_ENV['FINANCE_API_KEY']` via `hash_equals()`.
- **Perilaku Event**:
    - `event = "payroll.payment_cancelled"` atau `status_bayar = "BELUM_DIBAYAR"`: Menghapus record `employee_payroll` periode terkait agar slip yang dibatalkan tidak tampil di portal karyawan.
    - `status_bayar = "SUDAH_DIBAYAR"` atau `is_paid = true`: Melakukan upsert non-destruktif ke `employee_payroll` dengan status `Paid`.

## 3. Server-Sent Events (`NotificationController::stream`)

- **Endpoint**: `GET /sse/notifications` (`Content-Type: text/event-stream`).
- **Mekanisme**: Smart polling — membuka koneksi, mengirim 1 event JSON `{"notifications": [...]}` atau heartbeat `{"ping": 1}`, lalu menutup koneksi setelah `session_write_close()` agar tidak mengunci sesi AJAX lain.
- **Cakupan Notifikasi**:
    - `superadmin` dan `candidate`: hanya menerima heartbeat (`{"ping": 1}`), tidak menerima pengingat jadwal absensi internal.
    - `employee` / `hiring_manager` / `hr_ops` / `admin`: pengingat Clock-In / Clock-Out berdasarkan `global_settings`.
    - `hiring_manager`: jumlah pengajuan cuti & klaim `pending` departemennya (selalu mengambil `department_id` terbaru dari tabel `users`).
    - `recruiter`: jumlah lamaran masuk hari ini.
    - `employee`: pembaruan status cuti 24 jam terakhir.

## 4. Uji Koneksi SMTP (`AuditLogController::testEmail`)

- **Endpoint**: `POST /superadmin/settings/test-email` (khusus `superadmin` dengan CSRF + JWT).
- Memvalidasi `smtp_host` dan `smtp_port` (`1-65535`) dengan `validate_external_url_ssrf()` sebelum `fsockopen()` sehingga mencegah pemindaian port jaringan internal/loopback.
