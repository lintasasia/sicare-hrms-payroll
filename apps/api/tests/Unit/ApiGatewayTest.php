<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\ApiGateway;
use PDO;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * ApiGatewayTest
 *
 * Menguji layanan independen apps/api secara terisolasi maupun dengan SQLite in-memory PDO.
 */
class ApiGatewayTest extends TestCase
{
    private function createInMemoryDb(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE users (id TEXT PRIMARY KEY, employee_id TEXT, is_deleted INTEGER DEFAULT 0)');
        $pdo->exec(
            'CREATE TABLE employee_attendance ('
            . 'id TEXT PRIMARY KEY, user_id TEXT, attendance_date TEXT, '
            . 'clock_in TEXT, clock_out TEXT, status TEXT, location_method TEXT, notes TEXT)'
        );
        $pdo->exec('CREATE TABLE payrolls (id TEXT PRIMARY KEY, status TEXT, updated_at TEXT)');
        $pdo->exec('CREATE TABLE global_settings (`key` TEXT PRIMARY KEY, `value` TEXT)');

        $pdo->exec("INSERT INTO users (id, employee_id, is_deleted) VALUES ('u-1', 'EM-2026-0001', 0)");
        $pdo->exec("INSERT INTO payrolls (id, status) VALUES ('pay-1', 'Approved')");
        $pdo->exec("INSERT INTO global_settings (`key`, `value`) VALUES ('system_api_key', 'db-secret-key')");

        return $pdo;
    }

    #[Test]
    public function healthEndpoint_returns200WithCoreStatus(): void
    {
        $gateway = new ApiGateway();
        $res = $gateway->dispatch('GET', '/api/v1/health');

        $this->assertSame(200, $res['status']);
        $this->assertTrue($res['body']['success'] ?? false);
        $this->assertSame('sicare-api', $res['body']['service'] ?? null);
        $this->assertTrue($res['body']['core_loaded'] ?? false);
    }

    #[Test]
    public function biometricSync_rejectsMissingOrInvalidApiKey(): void
    {
        $_ENV['SYSTEM_API_KEY'] = 'secret-monorepo-api-key';
        $gateway = new ApiGateway();

        $missing = $gateway->dispatch('POST', '/api/v1/attendance', [], '{"employee_id":"EM-2026-0001"}');
        $wrong = $gateway->dispatch('POST', '/api/v1/attendance', ['X-API-Key' => 'invalid'], '{"employee_id":"EM-2026-0001"}');

        $this->assertSame(401, $missing['status']);
        $this->assertSame(401, $wrong['status']);
    }

    #[Test]
    public function biometricSync_rejectsMalformedJsonPayload(): void
    {
        $_ENV['SYSTEM_API_KEY'] = 'secret-monorepo-api-key';
        $gateway = new ApiGateway();

        $res = $gateway->dispatch('POST', '/api/v1/attendance', ['X-API-Key' => 'secret-monorepo-api-key'], '{broken');

        $this->assertSame(400, $res['status']);
        $this->assertFalse($res['body']['success'] ?? true);
    }

    #[Test]
    public function biometricSync_persistsAttendanceUsingDbApiKeyAndSharedCore(): void
    {
        unset($_ENV['SYSTEM_API_KEY']);
        $db = $this->createInMemoryDb();
        $gateway = new ApiGateway();

        $payload = json_encode([
            'employee_id'     => 'EM-2026-0001',
            'attendance_date' => '2026-12-13',
            'clock_in'        => '07:55:00',
            'status'          => 'tepat waktu',
        ], JSON_THROW_ON_ERROR);

        $res = $gateway->dispatch('POST', '/api/v1/attendance', ['X-API-Key' => 'db-secret-key'], $payload, $db);

        $this->assertSame(200, $res['status']);
        $this->assertSame(1, $res['body']['processed'] ?? 0);
        $count = (int)$db->query('SELECT COUNT(*) FROM employee_attendance')->fetchColumn();
        $this->assertSame(1, $count);
    }

    #[Test]
    public function financeWebhook_rejectsUnauthorizedAndUpdatesPaidSlip(): void
    {
        $_ENV['SYSTEM_API_KEY'] = 'secret-monorepo-api-key';
        $db = $this->createInMemoryDb();
        $gateway = new ApiGateway();

        $unauth = $gateway->dispatch('POST', '/api/v1/webhook/payroll-payment', [], '{"payroll_id":"pay-1"}', $db);
        $this->assertSame(401, $unauth['status']);

        $ok = $gateway->dispatch(
            'POST',
            '/api/v1/webhook/payroll-payment',
            ['X-API-Key' => 'secret-monorepo-api-key'],
            '{"payroll_id":"pay-1"}',
            $db
        );
        $this->assertSame(200, $ok['status']);
        $this->assertSame(1, $ok['body']['updated'] ?? 0);
        $this->assertSame('Paid', $db->query("SELECT status FROM payrolls WHERE id = 'pay-1'")->fetchColumn());
    }

    #[Test]
    public function unknownRoute_returns404Json(): void
    {
        $gateway = new ApiGateway();
        $res = $gateway->dispatch('GET', '/api/v1/unknown-endpoint');

        $this->assertSame(404, $res['status']);
        $this->assertFalse($res['body']['success'] ?? true);
    }
}
