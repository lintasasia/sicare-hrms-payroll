<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Config\JwtHelper;
use App\Config\SchemaHealer;
use App\Config\SimpleCache;
use App\Services\PayrollService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * CoreKernelTest
 *
 * Memverifikasi paket bersama packages/php-core (sicare/core) berfungsi mandiri
 * sebagai pustaka Composer lintas aplikasi PHP di dalam monorepo.
 */
class CoreKernelTest extends TestCase
{
    #[Test]
    public function corePackage_resolvesSicareAppPathCorrectly(): void
    {
        $resolved = sicare_app_path();

        $this->assertDirectoryExists($resolved);
        $this->assertFileExists(sicare_app_path('composer.json'));
        $this->assertDirectoryExists(sicare_app_path('storage/framework/cache'));
    }

    #[Test]
    public function corePackage_autoloadsModelsServicesAndConfig(): void
    {
        $this->assertTrue(class_exists(\App\Config\Database::class));
        $this->assertTrue(class_exists(\App\Config\JwtHelper::class));
        $this->assertTrue(class_exists(\App\Config\SimpleCache::class));
        $this->assertTrue(class_exists(\App\Session\UnifiedSessionHandler::class));
        $this->assertTrue(class_exists(\App\Models\User::class));
        $this->assertTrue(class_exists(\App\Services\AuthService::class));
        $this->assertTrue(class_exists(\App\Services\PayrollService::class));
        $this->assertTrue(function_exists('e'));
        $this->assertTrue(function_exists('csrf_token'));
    }

    #[Test]
    public function jwtHelper_createsAndValidatesHs256Tokens(): void
    {
        $_ENV['JWT_SECRET'] = 'test-monorepo-core-secret-key-32bytes';

        $token = JwtHelper::createToken(['user_id' => 'uuid-core-test', 'role' => 'employee'], 600);
        $payload = JwtHelper::validateToken($token);

        $this->assertIsArray($payload);
        $this->assertSame('uuid-core-test', $payload['user_id'] ?? null);
        $this->assertSame('employee', $payload['role'] ?? null);
    }

    #[Test]
    public function schemaHealerAndSimpleCache_targetAppsSicareStorage(): void
    {
        $flagPath = str_replace('\\', '/', SchemaHealer::getFlagPath());
        $this->assertStringContainsString('/apps/sicare/storage/framework/cache/schema_v', $flagPath);

        $cache = SimpleCache::getInstance();
        $key = 'core_kernel_unit_' . bin2hex(random_bytes(4));
        $this->assertTrue($cache->set($key, ['ok' => true], 60));
        $this->assertSame(['ok' => true], $cache->get($key));
        $this->assertTrue($cache->delete($key));
    }

    #[Test]
    public function payrollService_computesNetSalaryIndependently(): void
    {
        $payroll = new PayrollService();
        $net = $payroll->calculateNetSalary(5000000.0, 500000.0, 0.0, 0.0, 275000.0);

        $this->assertSame(5225000.0, $net);
    }
}
