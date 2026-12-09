<?php

namespace App\Controllers;

use App\Config\Database;
use PDO;
use Exception;

class ApiController {

    private function getDb() {
        return Database::getInstance()->getConnection();
    }

    /**
     * Validate X-API-Key header against system global_settings or fallback default.
     */
    private function validateApiKey(): bool {
        $apiKey = '';
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            $apiKey = $headers['X-API-Key'] ?? $headers['x-api-key'] ?? '';
        }
        if (empty($apiKey)) {
            $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
        }

        if (empty($apiKey) || !is_string($apiKey)) {
            return false;
        }

        try {
            $db = $this->getDb();
            $stmt = $db->prepare("SELECT `value` FROM global_settings WHERE `key` IN ('system_api_key', 'api_key') AND `value` IS NOT NULL AND `value` != '' ORDER BY (`key` = 'system_api_key') DESC LIMIT 1");
            $stmt->execute();
            $validKey = (string)$stmt->fetchColumn();

            if (empty($validKey)) {
                $validKey = (string)($_ENV['SYSTEM_API_KEY'] ?? '');
            }
            if (empty($validKey)) {
                return false;
            }

            return hash_equals($validKey, $apiKey);
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Public REST API Endpoint: Synchronize biometric attendance logs via JSON POST.
     * Path: /api/v1/attendance
     */
    public function syncAttendance() {
        header('Content-Type: application/json; charset=utf-8');

        if (!$this->validateApiKey()) {
            header('HTTP/1.1 401 Unauthorized');
            echo json_encode([
                'success' => false,
                'message' => 'Akses API Ditolak: X-API-Key header tidak valid atau tidak disediakan.'
            ]);
            return;
        }

        $rawInput = file_get_contents('php://input');
        $json = json_decode($rawInput, true);

        if (empty($json) || !is_array($json)) {
            echo json_encode([
                'success' => false,
                'message' => 'Format JSON payload tidak valid. Harap sertakan array objek absensi.'
            ]);
            return;
        }

        // Support both single object and array of objects (max 500 records per request)
        $records = isset($json['records']) ? $json['records'] : (isset($json[0]) ? $json : [$json]);
        if (!is_array($records) || count($records) > 500) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'message' => 'Jumlah record maksimal 500 per permintaan sinkronisasi.'
            ]);
            return;
        }

        $syncedCount = 0;
        $errors = [];

        try {
            $db = $this->getDb();
            $db->beginTransaction();

            $stmtFindUser = $db->prepare("SELECT id FROM users WHERE (employee_id = :emp1 OR email = :emp2 OR id = :emp3) AND is_deleted = 0 AND is_suspended = 0 LIMIT 1");
            
            $stmtUpsert = $db->prepare("
                INSERT INTO employee_attendance 
                (id, user_id, attendance_date, clock_in, clock_out, status, work_mode, location_method, ip_address, created_at)
                VALUES (UUID(), :user_id, :att_date, :clock_in, :clock_out, :status, :work_mode, 'API_Biometric', :ip, NOW())
                ON DUPLICATE KEY UPDATE
                    clock_in = COALESCE(VALUES(clock_in), clock_in),
                    clock_out = COALESCE(VALUES(clock_out), clock_out),
                    status = VALUES(status),
                    work_mode = VALUES(work_mode),
                    updated_at = NOW()
            ");

            $allowedStatuses = ['hadir', 'tepat waktu', 'awal', 'terlambat', 'izin', 'sakit', 'cuti', 'alpa', 'wfa'];
            $allowedWorkModes = ['WFO', 'WFA', 'WFH'];

            foreach ($records as $idx => $rec) {
                if (!is_array($rec)) {
                    $errors[] = "Record #$idx: Format item tidak valid.";
                    continue;
                }
                $identifier = trim((string)($rec['user_id'] ?? $rec['employee_id'] ?? $rec['staff_id'] ?? ''));
                $attDate = trim((string)($rec['attendance_date'] ?? $rec['date'] ?? date('Y-m-d')));
                $clockIn = trim((string)($rec['clock_in'] ?? '')) ?: null;
                $clockOut = trim((string)($rec['clock_out'] ?? '')) ?: null;
                $status = strtolower(trim((string)($rec['status'] ?? 'tepat waktu')));
                if ($status === 'hadir') $status = 'tepat waktu';
                $workMode = strtoupper(trim((string)($rec['work_mode'] ?? 'WFO')));

                if (empty($identifier)) {
                    $errors[] = "Record #$idx: Identitas karyawan (user_id/employee_id) wajib diisi.";
                    continue;
                }
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attDate)) {
                    $errors[] = "Record #$idx: Format attendance_date harus YYYY-MM-DD.";
                    continue;
                }
                if ($clockIn !== null && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $clockIn)) {
                    $errors[] = "Record #$idx: Format clock_in tidak valid.";
                    continue;
                }
                if ($clockOut !== null && !preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $clockOut)) {
                    $errors[] = "Record #$idx: Format clock_out tidak valid.";
                    continue;
                }
                if (!in_array($status, $allowedStatuses, true)) {
                    $errors[] = "Record #$idx: Status presensi tidak valid.";
                    continue;
                }
                if (!in_array($workMode, $allowedWorkModes, true)) {
                    $errors[] = "Record #$idx: work_mode tidak valid (WFO/WFA/WFH).";
                    continue;
                }

                // Resolve user_id
                $stmtFindUser->execute(['emp1' => $identifier, 'emp2' => $identifier, 'emp3' => $identifier]);
                $targetUserId = $stmtFindUser->fetchColumn();

                if (!$targetUserId) {
                    $errors[] = "Record #$idx: Karyawan dengan ID '$identifier' tidak ditemukan.";
                    continue;
                }

                $stmtUpsert->execute([
                    'user_id' => $targetUserId,
                    'att_date' => $attDate,
                    'clock_in' => $clockIn,
                    'clock_out' => $clockOut,
                    'status' => $status,
                    'work_mode' => $workMode,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'
                ]);

                $syncedCount++;
            }

            $db->commit();

            echo json_encode([
                'success' => true,
                'message' => "Sinkronisasi presensi biometrik berhasil. $syncedCount rekaman diperbarui.",
                'synced_count' => $syncedCount,
                'errors' => $errors
            ]);
        } catch (Exception $e) {
            if (isset($db) && $db->inTransaction()) $db->rollBack();
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Gagal menyinkronkan API presensi.'
            ]);
        }
    }
}
