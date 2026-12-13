<?php

declare(strict_types=1);

namespace App\Api;

use App\Config\Database;
use App\Services\AttendanceService;
use PDO;
use Throwable;

/**
 * ApiGateway
 *
 * Stateless M2M HTTP request handler for siCare API microservice (biometric sync,
 * Finance ERP webhook ingestion, and service health diagnostics).
 */
class ApiGateway
{
    /**
     * Dispatch an incoming API request and return structured HTTP status + JSON body.
     *
     * @param string              $method
     * @param string              $uriPath
     * @param array<string,mixed> $headers
     * @param string              $rawBody
     * @param PDO|null            $db
     * @return array{status: int, body: array<string, mixed>}
     */
    public function dispatch(
        string $method,
        string $uriPath,
        array $headers = [],
        string $rawBody = '',
        ?PDO $db = null
    ): array {
        $method = strtoupper(trim($method));
        $path = trim($uriPath, '/');

        if ($method === 'GET' && ($path === '' || $path === 'health' || $path === 'api/v1/health')) {
            return [
                'status' => 200,
                'body'   => [
                    'success'     => true,
                    'service'     => 'sicare-api',
                    'php_version' => PHP_VERSION,
                    'core_loaded' => class_exists(AttendanceService::class),
                    'timestamp'   => gmdate('c'),
                ],
            ];
        }

        if ($method === 'POST' && $path === 'api/v1/attendance') {
            return $this->handleBiometricSync($headers, $rawBody, $db);
        }

        if ($method === 'POST' && in_array($path, ['api/v1/webhook/payroll-payment', 'api/v1/finance/push-slip'], true)) {
            return $this->handleFinanceWebhook($headers, $rawBody, $db);
        }

        return [
            'status' => 404,
            'body'   => [
                'success' => false,
                'message' => 'Endpoint API tidak ditemukan.',
            ],
        ];
    }

    /**
     * Validate X-API-Key header using constant-time comparison.
     *
     * @param array<string,mixed> $headers
     */
    public function validateApiKey(array $headers, ?PDO $db = null): bool
    {
        $normalized = array_change_key_case($headers, CASE_LOWER);
        $provided = (string)($normalized['x-api-key'] ?? $normalized['http_x_api_key'] ?? '');
        if ($provided === '') {
            return false;
        }

        $expected = (string)($_ENV['SYSTEM_API_KEY'] ?? '');
        if ($expected === '' && $db !== null) {
            try {
                $stmt = $db->prepare(
                    "SELECT `value` FROM global_settings WHERE `key` IN ('system_api_key', 'api_key') "
                    . "AND `value` IS NOT NULL AND `value` != '' LIMIT 1"
                );
                $stmt->execute();
                $expected = (string)$stmt->fetchColumn();
            } catch (Throwable $e) {
                return false;
            }
        }

        if ($expected === '') {
            return false;
        }

        return hash_equals($expected, $provided);
    }

    /**
     * Authorize request headers before touching database unless DB lookup is strictly required.
     *
     * @param array<string,mixed> $headers
     */
    private function authorizeM2m(array $headers, ?PDO &$conn): bool
    {
        $normalized = array_change_key_case($headers, CASE_LOWER);
        $provided = (string)($normalized['x-api-key'] ?? $normalized['http_x_api_key'] ?? '');
        if ($provided === '') {
            return false;
        }

        $envKey = (string)($_ENV['SYSTEM_API_KEY'] ?? '');
        if ($envKey !== '') {
            return hash_equals($envKey, $provided);
        }

        $conn = $conn ?? $this->safeDb();
        return $this->validateApiKey($headers, $conn);
    }

    /**
     * Handle POST /api/v1/attendance M2M sync payload.
     *
     * @param array<string,mixed> $headers
     * @return array{status: int, body: array<string, mixed>}
     */
    private function handleBiometricSync(array $headers, string $rawBody, ?PDO $db = null): array
    {
        $conn = $db;
        if (!$this->authorizeM2m($headers, $conn)) {
            return [
                'status' => 401,
                'body'   => ['success' => false, 'message' => 'Akses API Ditolak: X-API-Key tidak valid.'],
            ];
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload) || empty($payload)) {
            return [
                'status' => 400,
                'body'   => ['success' => false, 'message' => 'Format JSON payload tidak valid.'],
            ];
        }

        $records = isset($payload['records']) ? $payload['records'] : (isset($payload[0]) ? $payload : [$payload]);
        if (!is_array($records) || count($records) > 500) {
            return [
                'status' => 422,
                'body'   => ['success' => false, 'message' => 'Maksimal 500 log absensi per request.'],
            ];
        }

        $conn = $conn ?? $this->safeDb();
        if ($conn === null) {
            return [
                'status' => 503,
                'body'   => ['success' => false, 'message' => 'Koneksi database tidak tersedia.'],
            ];
        }

        $processed = 0;
        $stmtUser = $conn->prepare('SELECT id FROM users WHERE employee_id = :eid AND is_deleted = 0 LIMIT 1');
        $stmtCheck = $conn->prepare('SELECT id FROM employee_attendance WHERE user_id = :uid AND attendance_date = :dt LIMIT 1');
        $stmtInsert = $conn->prepare(
            'INSERT INTO employee_attendance (id, user_id, attendance_date, clock_in, clock_out, status, location_method, notes) '
            . 'VALUES (:id, :uid, :dt, :cin, :cout, :st, :method, :notes)'
        );
        $stmtUpdate = $conn->prepare(
            'UPDATE employee_attendance SET clock_out = COALESCE(:cout, clock_out) WHERE id = :id'
        );

        foreach ($records as $row) {
            $eid = trim((string)($row['employee_id'] ?? ''));
            $date = trim((string)($row['attendance_date'] ?? date('Y-m-d')));
            if ($eid === '') {
                continue;
            }

            $stmtUser->execute(['eid' => $eid]);
            $uid = $stmtUser->fetchColumn();
            if (!$uid) {
                continue;
            }

            $stmtCheck->execute(['uid' => $uid, 'dt' => $date]);
            $existingId = $stmtCheck->fetchColumn();
            if ($existingId) {
                $stmtUpdate->execute(['cout' => $row['clock_out'] ?? null, 'id' => $existingId]);
            } else {
                $uuid = sprintf(
                    '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
                    random_int(0, 0xffff),
                    random_int(0, 0xffff),
                    random_int(0, 0xffff),
                    random_int(0, 0x0fff) | 0x4000,
                    random_int(0, 0x3fff) | 0x8000,
                    random_int(0, 0xffff),
                    random_int(0, 0xffff),
                    random_int(0, 0xffff)
                );
                $stmtInsert->execute([
                    'id'     => $uuid,
                    'uid'    => $uid,
                    'dt'     => $date,
                    'cin'    => $row['clock_in'] ?? null,
                    'cout'   => $row['clock_out'] ?? null,
                    'st'     => $row['status'] ?? 'tepat waktu',
                    'method' => 'BIOMETRIC_API',
                    'notes'  => $row['notes'] ?? 'Synced via siCare API Service',
                ]);
            }
            $processed++;
        }

        return [
            'status' => 200,
            'body'   => ['success' => true, 'processed' => $processed],
        ];
    }

    /**
     * Handle Finance ERP inbound webhook for payroll payment confirmation.
     *
     * @param array<string,mixed> $headers
     * @return array{status: int, body: array<string, mixed>}
     */
    private function handleFinanceWebhook(array $headers, string $rawBody, ?PDO $db = null): array
    {
        $conn = $db;
        if (!$this->authorizeM2m($headers, $conn)) {
            return [
                'status' => 401,
                'body'   => ['success' => false, 'message' => 'Webhook tidak terotorisasi.'],
            ];
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload) || empty($payload['payroll_id'])) {
            return [
                'status' => 400,
                'body'   => ['success' => false, 'message' => 'Payload webhook payroll_id tidak valid.'],
            ];
        }

        $conn = $conn ?? $this->safeDb();
        if ($conn === null) {
            return [
                'status' => 503,
                'body'   => ['success' => false, 'message' => 'Koneksi database tidak tersedia.'],
            ];
        }

        $stmt = $conn->prepare("UPDATE payrolls SET status = 'Paid', updated_at = :now WHERE id = :id");
        $stmt->execute([
            'now' => date('Y-m-d H:i:s'),
            'id'  => (string)$payload['payroll_id'],
        ]);

        return [
            'status' => 200,
            'body'   => ['success' => true, 'updated' => $stmt->rowCount()],
        ];
    }

    private function safeDb(): ?PDO
    {
        if (($_ENV['APP_ENV'] ?? '') === 'testing') {
            return null;
        }
        try {
            return Database::getInstance()->getConnection();
        } catch (Throwable $e) {
            return null;
        }
    }
}
