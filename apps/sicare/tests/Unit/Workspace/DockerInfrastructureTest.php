<?php

declare(strict_types=1);

namespace Tests\Unit\Workspace;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Unit\BaseTestCase;

/**
 * DockerInfrastructureTest
 *
 * Memverifikasi standarisasi modular Docker stacks (Part 3):
 * - File legacy docker-compose.yml & Dockerfile di root sudah dihapus
 * - compose.yaml memakai modular `include:` ke docker/_stacks_/ & network `sicare_network`
 * - Seluruh file stack (mysql, redis, mailpit, sicare, instrumentation, minio, postgres) valid LF & terhubung ke sicare_network
 * - apps/sicare/Dockerfile memasang PHP 8.3 Apache + ekstensi pdo_mysql & redis + HEALTHCHECK
 * - apps/sicare/.dockerignore melindungi rahasia, vendor, tests, dan secured_storage
 */
class DockerInfrastructureTest extends BaseTestCase
{
    private static ?string $cachedRoot = null;

    /**
     * Mencari root workspace monorepo dengan berjalan naik hingga menemukan .moon/workspace.yml.
     */
    private static function root(): string
    {
        if (self::$cachedRoot !== null) {
            return self::$cachedRoot;
        }

        $dir = __DIR__;
        while (true) {
            if (is_file($dir . DIRECTORY_SEPARATOR . '.moon' . DIRECTORY_SEPARATOR . 'workspace.yml')) {
                self::$cachedRoot = $dir;
                return $dir;
            }
            $parent = dirname($dir);
            if ($parent === $dir) {
                throw new RuntimeException('Root workspace dengan .moon/workspace.yml tidak ditemukan.');
            }
            $dir = $parent;
        }
    }

    /**
     * Membaca isi file relatif dari root workspace.
     */
    private function read(string $rel): string
    {
        $path = self::root() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
        $this->assertFileExists($path, "File wajib tidak ditemukan: {$rel}");

        $content = file_get_contents($path);
        $this->assertIsString($content, "Gagal membaca file: {$rel}");

        return $content;
    }

    #[Test]
    public function legacyRootDockerFiles_areRemoved(): void
    {
        $root = self::root();
        $this->assertFileDoesNotExist($root . DIRECTORY_SEPARATOR . 'docker-compose.yml');
        $this->assertFileDoesNotExist($root . DIRECTORY_SEPARATOR . 'Dockerfile');
    }

    #[Test]
    public function rootComposeYaml_usesModularStacksAndSicareNetwork(): void
    {
        $compose = $this->read('compose.yaml');

        $this->assertStringNotContainsString("\r\n", $compose);
        $this->assertMatchesRegularExpression('/^name:\s*sicare\b/m', $compose);
        $this->assertMatchesRegularExpression('/^\s*sicare_network:\s*$/m', $compose);
        $this->assertMatchesRegularExpression('/^include:\s*$/m', $compose);

        foreach (['mysql.yaml', 'redis.yaml', 'mailpit.yaml', 'sicare.yaml', 'instrumentation.yaml'] as $stack) {
            $this->assertStringContainsString("./docker/_stacks_/{$stack}", $compose);
        }
    }

    /**
     * Daftar stack modular di docker/_stacks_/.
     *
     * @return array<string, array{0: string}>
     */
    public static function stackFilesProvider(): array
    {
        $stacks = [
            'docker/_stacks_/mysql.yaml',
            'docker/_stacks_/redis.yaml',
            'docker/_stacks_/mailpit.yaml',
            'docker/_stacks_/sicare.yaml',
            'docker/_stacks_/instrumentation.yaml',
            'docker/_stacks_/minio.yaml',
            'docker/_stacks_/postgres.yaml',
        ];

        $dataset = [];
        foreach ($stacks as $stack) {
            $dataset[$stack] = [$stack];
        }

        return $dataset;
    }

    #[Test]
    #[DataProvider('stackFilesProvider')]
    public function modularStack_existsUsesLfAndJoinsSicareNetwork(string $relPath): void
    {
        $content = $this->read($relPath);

        $this->assertStringNotContainsString("\r\n", $content, "{$relPath} wajib memakai LF.");
        $this->assertTrue(str_ends_with($content, "\n"), "{$relPath} wajib diakhiri newline.");
        $this->assertMatchesRegularExpression('/^services:\s*$/m', $content);
        $this->assertStringContainsString('sicare_network', $content);
    }

    #[Test]
    public function sicareAppStack_connectsToMysqlAndRedisWithAppBuildContext(): void
    {
        $sicareStack = $this->read('docker/_stacks_/sicare.yaml');

        $this->assertStringContainsString('context: ../../apps/sicare', $sicareStack);
        $this->assertStringContainsString('dockerfile: Dockerfile', $sicareStack);
        $this->assertStringContainsString('DB_HOST: mysql', $sicareStack);
        $this->assertStringContainsString('REDIS_HOST: redis', $sicareStack);
        $this->assertStringContainsString('condition: service_healthy', $sicareStack);
    }

    #[Test]
    public function instrumentationStack_matchesPackageJsonProfile(): void
    {
        $instr = $this->read('docker/_stacks_/instrumentation.yaml');
        $pkg = json_decode($this->read('package.json'), true, 512, JSON_THROW_ON_ERROR);

        $this->assertStringContainsString("profiles: ['instrumented']", $instr);
        $this->assertStringContainsString('--profile instrumented', $pkg['scripts']['compose:instrumented'] ?? '');
        $this->assertStringContainsString('--profile instrumented', $pkg['scripts']['compose:down'] ?? '');
    }

    #[Test]
    public function sicareDockerfile_installsPhp83RedisExtensionAndHealthcheck(): void
    {
        $dockerfile = $this->read('apps/sicare/Dockerfile');

        $this->assertStringContainsString('FROM php:8.3-apache', $dockerfile);
        $this->assertStringContainsString('pdo_mysql', $dockerfile);
        $this->assertStringContainsString('pecl install redis', $dockerfile);
        $this->assertStringContainsString('docker-php-ext-enable redis', $dockerfile);
        $this->assertStringContainsString('APACHE_DOCUMENT_ROOT=/var/www/html/public', $dockerfile);
        $this->assertStringContainsString('chown -R www-data:www-data', $dockerfile);
        $this->assertStringContainsString('HEALTHCHECK', $dockerfile);
        $this->assertStringContainsString('EXPOSE 80', $dockerfile);
    }

    #[Test]
    public function sicareDockerignore_protectsSecretsVendorAndStorage(): void
    {
        $ignore = $this->read('apps/sicare/.dockerignore');

        foreach (['.env', '.env.*', '!.env.example', 'vendor/', 'tests/', 'uiux/', 'storage/secured_storage/*', 'public/uploads/*'] as $rule) {
            $this->assertStringContainsString($rule, $ignore, "apps/sicare/.dockerignore wajib memuat '{$rule}'.");
        }
    }
}
